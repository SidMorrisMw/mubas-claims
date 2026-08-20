<?php

namespace App\Services;

use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Exceptions\BankDetailsMissingException;
use App\Exceptions\ClaimNotEditableException;
use App\Exceptions\ClaimOverlapException;
use App\Exceptions\ClaimReferenceGenerationException;
use App\Exceptions\NoApplicableRateException;
use App\Mail\ClaimSubmittedMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\HourlyRate;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Turns a draft into a locked, submitted claim. Every check that matters
 * (draft status, overlap, rate, total) is re-verified from the database
 * inside the transaction, never trusted from whatever the lecturer's
 * browser last showed them — the summary page can go stale between paint
 * and click, and this is the point nothing stale is allowed to survive.
 */
class ClaimSubmissionService
{
    protected const MAX_REFERENCE_ATTEMPTS = 20;

    public function __construct(
        protected ClaimOverlapGuard $overlapGuard,
        protected ClaimReferenceGenerator $referenceGenerator,
    ) {}

    /**
     * @throws ClaimNotEditableException|ClaimOverlapException|NoApplicableRateException|BankDetailsMissingException
     */
    public function submit(Claim $claim, User $lecturer): Claim
    {
        if ($claim->lecturer_id !== $lecturer->id) {
            throw new ClaimNotEditableException("Claim #{$claim->id} does not belong to lecturer #{$lecturer->id}.");
        }

        if (! $lecturer->hasBankDetails()) {
            throw new BankDetailsMissingException(
                'Add your bank details before submitting a claim — that is where this claim will be paid.'
            );
        }

        $submitted = DB::transaction(function () use ($claim, $lecturer) {
            // Row-locked so two near-simultaneous submit clicks on the same
            // claim can't both pass the draft check and both commit.
            $freshClaim = Claim::query()->where('id', $claim->id)->lockForUpdate()->firstOrFail();

            if ($freshClaim->status !== ClaimStatus::Draft) {
                throw new ClaimNotEditableException("Claim #{$freshClaim->id} is no longer a draft.");
            }

            if ($this->overlapGuard->overlaps($lecturer, $freshClaim->period_start, $freshClaim->period_end, excluding: $freshClaim)) {
                throw new ClaimOverlapException(
                    "Claim #{$freshClaim->id} now overlaps another claim submitted since it was started."
                );
            }

            $qualification = $lecturer->qualification
                ?? throw new NoApplicableRateException("Lecturer #{$lecturer->id} has no qualification set — cannot resolve an hourly rate.");

            $ratePerHour = HourlyRate::resolveRatePerHourOrFail($qualification, now());

            $freshClaim->loadMissing('sessions');
            $confirmedHours = (float) $freshClaim->sessions->where('confirmed', true)->sum('hours');
            $totalAmount = round($confirmedHours * (float) $ratePerHour, 2);

            $freshClaim->fill([
                'qualification_snapshot' => $qualification,
                'rate_snapshot' => $ratePerHour,
                'bank_name_snapshot' => $lecturer->bank_name,
                'bank_branch_snapshot' => $lecturer->bank_branch,
                'account_number_snapshot' => $lecturer->account_number,
                'account_holder_name_snapshot' => $lecturer->account_holder_name,
                'total_hours' => $confirmedHours,
                'total_amount' => $totalAmount,
                'status' => ClaimStatus::Submitted,
                'submitted_at' => now(),
            ]);

            $this->saveWithUniqueReference($freshClaim);

            ClaimApproval::create([
                'claim_id' => $freshClaim->id,
                'approver_id' => null,
                'stage' => ApprovalStage::Hod,
                'decision' => null,
                'comment' => null,
                'decided_at' => null,
            ]);

            return $freshClaim;
        });

        return $submitted;
    }

    /**
     * Best-effort HOD notification — called after the submission
     * transaction has already committed, so nothing here can affect
     * whether the claim was accepted. A missing department email is
     * logged for admin attention rather than surfaced to the lecturer:
     * their submission already succeeded.
     */
    public function notifyHod(Claim $claim): void
    {
        $claim->loadMissing('lecturer');
        $departmentCode = $claim->lecturer->department_code;
        $department = $departmentCode ? Department::where('code', $departmentCode)->first() : null;

        if (! $department || blank($department->email)) {
            Log::warning('Claim submitted with no resolvable HOD email — needs admin attention.', [
                'claim_id' => $claim->id,
                'lecturer_id' => $claim->lecturer_id,
                'department_code' => $departmentCode,
            ]);

            return;
        }

        try {
            Mail::to($department->email)->send(new ClaimSubmittedMail($claim));
        } catch (Throwable $e) {
            Log::error('Failed to send HOD notification email for a submitted claim.', [
                'claim_id' => $claim->id,
                'department_email' => $department->email,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Saves $claim with a freshly generated reference, retrying with the
     * next candidate on a genuine unique-constraint collision — the only
     * way two submissions can compute the same "next" sequence is a real
     * race, and this is what keeps that from failing either submission.
     */
    protected function saveWithUniqueReference(Claim $claim): void
    {
        for ($attempt = 0; $attempt < self::MAX_REFERENCE_ATTEMPTS; $attempt++) {
            $claim->reference = $this->referenceGenerator->generate(now(), $attempt);

            try {
                $claim->save();

                return;
            } catch (QueryException $e) {
                if (! $this->isUniqueConstraintViolation($e)) {
                    throw $e;
                }
            }
        }

        throw new ClaimReferenceGenerationException("Could not generate a unique reference for claim #{$claim->id}.");
    }

    protected function isUniqueConstraintViolation(QueryException $e): bool
    {
        return $e->getCode() === '23000';
    }
}
