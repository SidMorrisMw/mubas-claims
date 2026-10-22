<?php

namespace App\Services;

use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Enums\InvigilationType;
use App\Enums\SessionSource;
use App\Exceptions\BankDetailsMissingException;
use App\Exceptions\ClaimNotEditableException;
use App\Exceptions\ClaimNotReadyException;
use App\Exceptions\ClaimOverlapException;
use App\Exceptions\ClaimReferenceGenerationException;
use App\Exceptions\DutyDateException;
use App\Exceptions\FutureSessionException;
use App\Exceptions\NoApplicableRateException;
use App\Exceptions\NonTeachingOverrideException;
use App\Exceptions\OdelSessionDateException;
use App\Mail\ClaimProgressMail;
use App\Mail\ClaimSubmittedMail;
use App\Models\AppSetting;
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
        protected NonTeachingSessionGuard $nonTeaching,
        protected ClaimTotalCalculator $calculator,
        protected ClaimReadinessChecker $readiness,
    ) {}

    /**
     * ODeL hours are paid, so every ODeL session needs a date that falls
     * inside the claim period and has already happened. Without this a
     * claim could be paid for another month, or for a session that hasn't
     * taken place yet.
     *
     * @throws OdelSessionDateException
     */
    protected function assertOdelSessionDatesAreValid(Claim $claim): void
    {
        $claim->loadMissing('sessions');

        $problems = $claim->odelSessions()
            ->map(function ($session) use ($claim) {
                $label = $session->module_code ?: 'An ODeL session';

                return match (true) {
                    $session->session_date === null => "{$label} has no date.",
                    $session->session_date->lt($claim->period_start) || $session->session_date->gt($claim->period_end) => "{$label} on {$session->session_date->format('d M Y')} falls outside this claim's period ({$claim->period_start->format('d M')} to {$claim->period_end->format('d M Y')}).",
                    $session->session_date->gt(ClaimDay::today()) => "{$label} on {$session->session_date->format('d M Y')} is in the future.",
                    default => null,
                };
            })
            ->filter();

        if ($problems->isNotEmpty()) {
            throw new OdelSessionDateException('Fix your ODeL session dates before submitting: '.$problems->implode(' '));
        }
    }

    /**
     * A semester claim may sit beside monthly claims, so the range guard is
     * not enough: none of its ticked sessions may also be ticked on another
     * live claim, and the semester must have ended (Blantyre time).
     *
     * @throws ClaimOverlapException
     */
    protected function assertNotClaimedElsewhere(Claim $claim): void
    {
        if ($claim->period_type !== 'semester') {
            return;
        }

        if ($claim->period_end->gte(ClaimDay::today())) {
            throw new ClaimOverlapException('A whole-semester claim can only be submitted after the semester has ended.');
        }

        $taken = app(ClaimDraftService::class)->claimedElsewhere($claim)->flip();
        $own = $claim->sessions()->where('source', SessionSource::Timetable)->where('confirmed', true)->get();

        $duplicates = $own->filter(fn ($s) => $taken->has(app(ClaimDraftService::class)->keyFor($s)));

        if ($duplicates->isNotEmpty()) {
            throw new ClaimOverlapException("{$duplicates->count()} of these sessions are already on another of your claims. Open your claim to refresh it, then submit again.");
        }
    }

    /**
     * A ticked timetable session dated after today cannot be paid. The
     * expander never produces one; this is the server-side backstop so a
     * stored row (an old draft, a crafted write) can never be submitted.
     *
     * @throws FutureSessionException
     */
    protected function assertNoFutureSessions(Claim $claim): void
    {
        $future = $claim->sessions()
            ->where('source', SessionSource::Timetable)
            ->where('confirmed', true)
            ->whereDate('session_date', '>', ClaimDay::today()->toDateString())
            ->count();

        if ($future > 0) {
            throw new FutureSessionException(
                $future === 1
                    ? 'One session is dated after today, so it cannot be claimed yet. Open your claim to review your sessions, then submit again.'
                    : "{$future} sessions are dated after today, so they cannot be claimed yet. Open your claim to review your sessions, then submit again."
            );
        }
    }

    /**
     * Any duty that carries a date (invigilation always does, the others
     * may) must sit inside the claim period and not be in the future, the
     * same rule as an ODeL session. A duty with no date is left alone here;
     * whether it needs one is the readiness check's business.
     *
     * @throws DutyDateException
     */
    protected function assertDutyDatesAreValid(Claim $claim): void
    {
        $claim->loadMissing('sessions');

        $problems = $claim->duties()
            ->filter(fn ($duty) => $duty->session_date !== null)
            ->map(function ($duty) use ($claim) {
                $sitting = InvigilationType::tryFrom((string) $duty->getRawOriginal('invigilation_type'));
                $label = $sitting ? "{$sitting->label()} invigilation" : $duty->activity_type->label();
                $date = $duty->session_date;

                return match (true) {
                    $date->lt($claim->period_start) || $date->gt($claim->period_end) => "{$label} on {$date->format('d M Y')} falls outside this claim's period ({$claim->period_start->format('d M')} to {$claim->period_end->format('d M Y')}).",
                    $date->gt(ClaimDay::today()) => "{$label} on {$date->format('d M Y')} is in the future.",
                    default => null,
                };
            })
            ->filter();

        if ($problems->isNotEmpty()) {
            throw new DutyDateException('Fix the dates on your duties before submitting: '.$problems->implode(' '));
        }
    }

    /**
     * The server-side counterpart of the builder's Continue rules, so a
     * claim posted straight to submit cannot skip them. Student counts are
     * deliberately not enforced here: they are for the HOD to verify and
     * have never blocked a submission.
     *
     * @throws ClaimNotReadyException
     */
    protected function assertReady(Claim $claim, float $totalHours): void
    {
        $claim->loadMissing('sessions');

        $duties = $claim->duties()->map(fn ($duty) => [
            'type' => $duty->activity_type->value,
            // Raw, so a value that is not a known type is reported, not thrown on.
            'invigilation_type' => $duty->getRawOriginal('invigilation_type'),
            'hours' => $duty->hours,
            'description' => $duty->description,
            'script_count' => $duty->script_count,
            'date' => $duty->session_date,
        ]);

        // ODeL sessions are something to claim too, though they are not duties.
        $confirmedSessions = $claim->sessions
            ->where('source', SessionSource::Timetable)
            ->where('confirmed', true)
            ->concat($claim->odelSessions());

        $missing = $this->readiness->missingRequirements($confirmedSessions, collect(), [], $duties, 0, $totalHours);

        if ($missing !== []) {
            throw new ClaimNotReadyException($missing);
        }
    }

    /**
     * @throws ClaimNotEditableException|ClaimOverlapException|NoApplicableRateException|BankDetailsMissingException|OdelSessionDateException|NonTeachingOverrideException|DutyDateException|ClaimNotReadyException|FutureSessionException
     */
    public function submit(Claim $claim, User $lecturer): Claim
    {
        if ($claim->lecturer_id !== $lecturer->id) {
            throw new ClaimNotEditableException("Claim #{$claim->id} does not belong to lecturer #{$lecturer->id}.");
        }

        if (! $lecturer->hasBankDetails()) {
            throw new BankDetailsMissingException(
                'Add your bank details before submitting a claim. This is where it will be paid.'
            );
        }

        $submitted = DB::transaction(function () use ($claim, $lecturer) {
            // Row-locked so two near-simultaneous submit clicks on the same
            // claim can't both pass the draft check and both commit.
            $freshClaim = Claim::query()->where('id', $claim->id)->lockForUpdate()->firstOrFail();

            if (! $freshClaim->isEditable()) {
                throw new ClaimNotEditableException("Claim #{$freshClaim->id} is not a draft or a rejected claim awaiting revision.");
            }

            // Re-checked here, not only when the claim was first started —
            // a rejected claim is excluded from this guard while it sits
            // rejected, so another claim can legitimately come to cover the
            // same period in the meantime. Revising and resubmitting the
            // rejected one must not silently create two active claims for
            // the same work.
            $conflicting = $this->overlapGuard->findOverlapping($lecturer, $freshClaim->period_start, $freshClaim->period_end, $freshClaim, $freshClaim->period_type, $freshClaim->period_label);

            if ($conflicting) {
                throw new ClaimOverlapException(
                    "Claim #{$freshClaim->id} now overlaps claim {$conflicting->reference} ({$conflicting->status->value}), which already covers this period.",
                    conflictingClaimId: $conflicting->id,
                );
            }

            $this->assertNotClaimedElsewhere($freshClaim);
            $this->assertNoFutureSessions($freshClaim);
            $this->assertOdelSessionDatesAreValid($freshClaim);
            $this->assertDutyDatesAreValid($freshClaim);
            $this->nonTeaching->assertSubmittable($freshClaim);

            $qualification = $lecturer->qualification
                ?? throw new NoApplicableRateException("Lecturer #{$lecturer->id} has no qualification set — cannot resolve an hourly rate.");

            $ratePerHour = HourlyRate::resolveRatePerHourOrFail($qualification, now());

            // Frozen with the rate, so a later settings change never alters
            // what this claim was submitted for.
            $scriptsPerHour = AppSetting::scriptsPerHour();
            $totals = $this->calculator->forClaim($freshClaim, $ratePerHour, $scriptsPerHour);

            $this->assertReady($freshClaim, $totals['total_hours']);

            $freshClaim->fill([
                'qualification_snapshot' => $qualification,
                'rate_snapshot' => $ratePerHour,
                'scripts_per_hour_snapshot' => $scriptsPerHour,
                'bank_name_snapshot' => $lecturer->bank_name,
                'bank_branch_snapshot' => $lecturer->bank_branch,
                'account_number_snapshot' => $lecturer->account_number,
                'account_holder_name_snapshot' => $lecturer->account_holder_name,
                'total_hours' => $totals['total_hours'],
                'total_amount' => $totals['total_amount'],
                'status' => ClaimStatus::Submitted,
                'submitted_at' => now(),
            ]);

            // Same claim, same conversation: a resubmission keeps the
            // reference it already has rather than being issued a new one.
            if ($freshClaim->reference) {
                $freshClaim->save();
            } else {
                $this->saveWithUniqueReference($freshClaim);
            }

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

        // Older returned claims over this period can no longer be revised.
        app(ClaimDraftService::class)->archiveSuperseded($submitted);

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
        $this->notifyLecturerSubmitted($claim);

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

    protected function notifyLecturerSubmitted(Claim $claim): void
    {
        try {
            Mail::to($claim->lecturer->email)->send(new ClaimProgressMail($claim, ClaimProgressMail::STAGE_SUBMITTED));
        } catch (Throwable $e) {
            Log::error('Failed to send lecturer progress email for a submitted claim.', [
                'claim_id' => $claim->id,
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
