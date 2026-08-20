<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Exceptions\ClaimDecisionNotAllowedException;
use App\Mail\ClaimApprovedByHodMail;
use App\Mail\ClaimRejectedMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The HOD's two decisions. Both re-verify authorization and claim state
 * from the database inside the transaction — never trust that a page
 * rendered five minutes ago still describes reality — and both write the
 * approval record and the status change together, so neither can happen
 * without the other.
 */
class ClaimDecisionService
{
    /**
     * @throws ClaimDecisionNotAllowedException
     */
    public function approve(Claim $claim, User $hod, ?string $comment): Claim
    {
        return DB::transaction(function () use ($claim, $hod, $comment) {
            $freshClaim = Claim::query()->where('id', $claim->id)->lockForUpdate()->firstOrFail();

            Gate::forUser($hod)->authorize('review', $freshClaim);

            $pending = $this->pendingHodApproval($freshClaim);

            $pending->update([
                'decision' => ApprovalDecision::Approved,
                'approver_id' => $hod->id,
                'decided_at' => now(),
                'comment' => $comment,
            ]);

            $freshClaim->status = ClaimStatus::HodApproved;
            $freshClaim->save();

            ClaimApproval::create([
                'claim_id' => $freshClaim->id,
                'approver_id' => null,
                'stage' => ApprovalStage::Dean,
                'decision' => null,
                'comment' => null,
                'decided_at' => null,
            ]);

            return $freshClaim;
        });
    }

    /**
     * @throws ClaimDecisionNotAllowedException
     */
    public function reject(Claim $claim, User $hod, string $comment): Claim
    {
        return DB::transaction(function () use ($claim, $hod, $comment) {
            $freshClaim = Claim::query()->where('id', $claim->id)->lockForUpdate()->firstOrFail();

            Gate::forUser($hod)->authorize('review', $freshClaim);

            $pending = $this->pendingHodApproval($freshClaim);

            $pending->update([
                'decision' => ApprovalDecision::Rejected,
                'approver_id' => $hod->id,
                'decided_at' => now(),
                'comment' => $comment,
            ]);

            $freshClaim->status = ClaimStatus::Rejected;
            $freshClaim->save();

            return $freshClaim;
        });
    }

    /**
     * Dean resolution, three tiers: an actual Dean user account mapped to
     * the school (the "school_dean" relationship — role=dean with
     * school_code set, the same shape a HOD's own department_code takes),
     * then the school's general contact email, then nothing — logged for
     * admin attention rather than blocking the HOD's approval.
     */
    public function notifyDean(Claim $claim): void
    {
        $email = $this->resolveDeanEmail($claim);

        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send(new ClaimApprovedByHodMail($claim));
        } catch (Throwable $e) {
            Log::error('Failed to send Dean notification email for an approved claim.', [
                'claim_id' => $claim->id,
                'dean_email' => $email,
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function notifyLecturer(Claim $claim): void
    {
        $claim->loadMissing('lecturer');

        try {
            Mail::to($claim->lecturer->email)->send(new ClaimRejectedMail($claim));
        } catch (Throwable $e) {
            Log::error('Failed to send lecturer notification email for a rejected claim.', [
                'claim_id' => $claim->id,
                'lecturer_email' => $claim->lecturer->email,
                'message' => $e->getMessage(),
            ]);
        }
    }

    protected function resolveDeanEmail(Claim $claim): ?string
    {
        $claim->loadMissing('lecturer');

        $departmentCode = $claim->lecturer->department_code;
        $department = $departmentCode ? Department::where('code', $departmentCode)->first() : null;
        $schoolCode = $department?->school_code;

        if (! $schoolCode) {
            Log::warning("Could not resolve a Dean for claim #{$claim->id} — the lecturer's department has no school_code.", [
                'claim_id' => $claim->id,
                'department_code' => $departmentCode,
            ]);

            return null;
        }

        $deans = User::where('role', UserRole::Dean)->where('school_code', $schoolCode)->get();

        if ($deans->count() > 1) {
            Log::warning("More than one Dean user account is mapped to school {$schoolCode} — exactly one is expected.", [
                'school_code' => $schoolCode,
                'dean_user_ids' => $deans->pluck('id')->all(),
            ]);
        }

        if ($deans->isNotEmpty()) {
            return $deans->first()->email;
        }

        $school = School::where('code', $schoolCode)->first();

        if ($school && filled($school->email)) {
            return $school->email;
        }

        Log::warning("No Dean is resolvable for school {$schoolCode} — neither a Dean user account nor a school contact email exists. Needs admin attention.", [
            'claim_id' => $claim->id,
            'school_code' => $schoolCode,
        ]);

        return null;
    }

    /**
     * @throws ClaimDecisionNotAllowedException
     */
    protected function pendingHodApproval(Claim $claim): ClaimApproval
    {
        if ($claim->status !== ClaimStatus::Submitted) {
            throw new ClaimDecisionNotAllowedException(
                "Claim #{$claim->id} is not awaiting a HOD decision (status: {$claim->status->value})."
            );
        }

        $pending = $claim->approvals()
            ->where('stage', ApprovalStage::Hod)
            ->whereNull('decision')
            ->lockForUpdate()
            ->first();

        if (! $pending) {
            throw new ClaimDecisionNotAllowedException(
                "Claim #{$claim->id} has no pending HOD approval row to decide."
            );
        }

        return $pending;
    }
}
