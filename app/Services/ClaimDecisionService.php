<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Exceptions\ApprovalReferenceGenerationException;
use App\Exceptions\ClaimDecisionNotAllowedException;
use App\Mail\ClaimApprovalOverriddenMail;
use App\Mail\ClaimApprovedByDeanMail;
use App\Mail\ClaimApprovedByHodMail;
use App\Mail\ClaimPaidMail;
use App\Mail\ClaimProgressMail;
use App\Mail\ClaimRejectedMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Every decision in the approval chain — HOD, Dean, and Finance's
 * "mark as paid" (structurally the same act: fill a pending approval row
 * and advance the claim) — goes through here. Both approve() and reject()
 * re-verify authorization and claim state from the database inside the
 * transaction, never trusting that a page rendered five minutes ago still
 * describes reality, and write the approval record and the status change
 * together, so neither can happen without the other.
 */
class ClaimDecisionService
{
    protected const MAX_REFERENCE_ATTEMPTS = 20;

    public function __construct(protected ApprovalReferenceGenerator $referenceGenerator) {}

    /**
     * @throws ClaimDecisionNotAllowedException
     */
    public function approve(Claim $claim, User $approver, ApprovalStage $stage, ?string $comment, ?string $paymentReference = null): Claim
    {
        $paymentReference = filled($paymentReference) ? trim($paymentReference) : null;

        return DB::transaction(function () use ($claim, $approver, $stage, $comment, $paymentReference) {
            $freshClaim = Claim::query()->where('id', $claim->id)->lockForUpdate()->firstOrFail();

            Gate::forUser($approver)->authorize('review', $freshClaim);

            $pending = $this->pendingApproval($freshClaim, $stage);

            if ($stage === ApprovalStage::Finance && $paymentReference === null) {
                throw new ClaimDecisionNotAllowedException(
                    "Claim #{$freshClaim->id} cannot be marked as paid without a payment transaction ID or voucher number."
                );
            }

            $pending->update([
                'decision' => ApprovalDecision::Approved,
                'approver_id' => $approver->id,
                'decided_at' => now(),
                'comment' => $comment,
                'payment_reference' => $stage === ApprovalStage::Finance ? $paymentReference : null,
            ]);

            $this->assignReferenceIfApprovalStage($pending);

            $freshClaim->status = $stage->statusAfterApproval();

            if ($stage === ApprovalStage::Finance) {
                $freshClaim->paid_at = now();
            }

            $freshClaim->save();

            if ($next = $stage->nextStage()) {
                ClaimApproval::create([
                    'claim_id' => $freshClaim->id,
                    'approver_id' => null,
                    'stage' => $next,
                    'decision' => null,
                    'comment' => null,
                    'decided_at' => null,
                ]);
            }

            return $freshClaim;
        });
    }

    /**
     * @throws ClaimDecisionNotAllowedException
     */
    public function reject(Claim $claim, User $approver, ApprovalStage $stage, string $comment): Claim
    {
        // Required here as well as in the form request, so no caller can
        // reject a claim without saying why.
        $comment = trim($comment);

        if ($comment === '') {
            throw ValidationException::withMessages(['comment' => 'Say why you are rejecting this claim.']);
        }

        if (mb_strlen($comment) > 2000) {
            throw ValidationException::withMessages(['comment' => 'Keep the reason to 2000 characters or less.']);
        }

        return DB::transaction(function () use ($claim, $approver, $stage, $comment) {
            $freshClaim = Claim::query()->where('id', $claim->id)->lockForUpdate()->firstOrFail();

            Gate::forUser($approver)->authorize('review', $freshClaim);

            $pending = $this->pendingApproval($freshClaim, $stage);

            $pending->update([
                'decision' => ApprovalDecision::Rejected,
                'approver_id' => $approver->id,
                'decided_at' => now(),
                'comment' => $comment,
            ]);

            $this->assignReferenceIfApprovalStage($pending);

            $freshClaim->status = ClaimStatus::Rejected;
            $freshClaim->save();

            return $freshClaim;
        });
    }

    /**
     * Best-effort, post-commit notification for an approval — who hears
     * about it depends entirely on which stage just approved.
     */
    public function notifyOnApproval(Claim $claim, ApprovalStage $stage): void
    {
        match ($stage) {
            ApprovalStage::Hod => $this->notifyDean($claim),
            ApprovalStage::Dean => $this->notifyFinance($claim),
            ApprovalStage::Finance => $this->notifyLecturerPaid($claim),
        };

        // Paid has its own mail; HOD and Dean approvals get a progress update.
        if ($stage !== ApprovalStage::Finance) {
            $claim->loadMissing('lecturer');
            $this->send($claim->lecturer->email, new ClaimProgressMail($claim, $stage->value), 'lecturer progress notification');
        }
    }

    /**
     * Best-effort, post-commit notification for a rejection: the lecturer
     * always, plus every earlier-stage approver whose judgement this
     * rejection overrides — they'll see the claim again on resubmission
     * and deserve to know what happened to it in the meantime.
     */
    public function notifyOnRejection(Claim $claim, ClaimApproval $rejection): void
    {
        $this->notifyLecturerRejected($claim, $rejection);

        foreach ($this->priorApprovalStages($rejection->stage) as $priorStage) {
            $this->notifyPriorApprover($claim, $priorStage, $rejection);
        }
    }

    protected function notifyDean(Claim $claim): void
    {
        $email = $this->resolveDeanEmail($claim);

        if (! $email) {
            return;
        }

        $this->send($email, new ClaimApprovedByHodMail($claim), 'Dean notification for a HOD-approved claim');
    }

    protected function notifyFinance(Claim $claim): void
    {
        $emails = User::where('role', UserRole::Finance)->pluck('email');

        if ($emails->isEmpty()) {
            Log::warning("Claim #{$claim->id} approved by Dean but no Finance user accounts exist to notify. Needs admin attention.", [
                'claim_id' => $claim->id,
            ]);

            return;
        }

        foreach ($emails as $email) {
            $this->send($email, new ClaimApprovedByDeanMail($claim), 'Finance notification for a Dean-approved claim');
        }
    }

    protected function notifyLecturerPaid(Claim $claim): void
    {
        $claim->loadMissing('lecturer');
        $this->send($claim->lecturer->email, new ClaimPaidMail($claim), 'payment notification');
    }

    protected function notifyLecturerRejected(Claim $claim, ClaimApproval $rejection): void
    {
        $claim->loadMissing('lecturer');
        $this->send($claim->lecturer->email, new ClaimRejectedMail($claim, $rejection), 'lecturer notification for a rejected claim');
    }

    protected function notifyPriorApprover(Claim $claim, ApprovalStage $stage, ClaimApproval $rejection): void
    {
        $approval = $claim->approvals()
            ->where('stage', $stage)
            ->where('decision', ApprovalDecision::Approved)
            ->orderByDesc('decided_at')
            ->with('approver')
            ->first();

        if (! $approval || ! $approval->approver) {
            Log::warning("Could not notify the {$stage->value} approver of a downstream rejection — no prior approval found.", [
                'claim_id' => $claim->id,
                'stage' => $stage->value,
            ]);

            return;
        }

        $this->send($approval->approver->email, new ClaimApprovalOverriddenMail($claim, $rejection), "{$stage->value} override notification");
    }

    /**
     * @return array<int, ApprovalStage>
     */
    protected function priorApprovalStages(ApprovalStage $rejectedAtStage): array
    {
        return match ($rejectedAtStage) {
            ApprovalStage::Hod => [],
            ApprovalStage::Dean => [ApprovalStage::Hod],
            ApprovalStage::Finance => [ApprovalStage::Hod, ApprovalStage::Dean],
        };
    }

    /** Sends best-effort: a failure is logged, never thrown. Returns whether it was sent. */
    public function send(string $email, Mailable $mailable, string $description): bool
    {
        try {
            Mail::to($email)->send($mailable);

            return true;
        } catch (Throwable $e) {
            Log::error("Failed to send {$description}.", [
                'email' => $email,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Dean resolution, three tiers: an actual Dean user account mapped to
     * the school (the "school_dean" relationship — role=dean with
     * school_code set, the same shape a HOD's own department_code takes),
     * then the school's general contact email, then nothing — logged for
     * admin attention rather than blocking the HOD's approval.
     */
    public function resolveDeanEmail(Claim $claim): ?string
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
     * HOD and Dean decisions get a unique approval reference, Finance
     * doesn't, it processes payment rather than approving, see Task 2's
     * payment transaction ID for Finance's own equivalent.
     *
     * @throws ApprovalReferenceGenerationException
     */
    protected function assignReferenceIfApprovalStage(ClaimApproval $approval): void
    {
        if ($approval->stage === ApprovalStage::Finance) {
            return;
        }

        for ($attempt = 0; $attempt < self::MAX_REFERENCE_ATTEMPTS; $attempt++) {
            $approval->reference = $this->referenceGenerator->generate(now(), $attempt);

            try {
                $approval->save();

                return;
            } catch (QueryException $e) {
                if (! $this->isUniqueConstraintViolation($e)) {
                    throw $e;
                }
            }
        }

        throw new ApprovalReferenceGenerationException("Could not generate a unique reference for claim approval #{$approval->id}.");
    }

    protected function isUniqueConstraintViolation(QueryException $e): bool
    {
        return $e->getCode() === '23000';
    }

    /**
     * @throws ClaimDecisionNotAllowedException
     */
    protected function pendingApproval(Claim $claim, ApprovalStage $stage): ClaimApproval
    {
        if ($claim->status !== $stage->requiredCurrentStatus()) {
            throw new ClaimDecisionNotAllowedException(
                "Claim #{$claim->id} is not awaiting a {$stage->value} decision (status: {$claim->status->value})."
            );
        }

        $pending = $claim->approvals()
            ->where('stage', $stage)
            ->whereNull('decision')
            ->lockForUpdate()
            ->first();

        if (! $pending) {
            throw new ClaimDecisionNotAllowedException(
                "Claim #{$claim->id} has no pending {$stage->value} approval row to decide."
            );
        }

        return $pending;
    }
}
