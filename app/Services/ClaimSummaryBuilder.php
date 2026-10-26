<?php

namespace App\Services;

use App\Enums\SessionSource;
use App\Exceptions\NoApplicableRateException;
use App\Models\Claim;
use App\Models\ClaimSession;
use App\Models\HourlyRate;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Builds the read-only view model shared by the pre-submit summary page
 * and the post-submit detail page — the same shape either way, so the
 * summary a lecturer approves is demonstrably the same thing rendered
 * back to them afterwards, not a separately-maintained view.
 */
class ClaimSummaryBuilder
{
    public function __construct(
        protected ClaimSessionExpander $expander,
        protected NonTeachingSessionGuard $nonTeaching,
        protected ClaimTotalCalculator $calculator,
        protected SemesterClaimMonths $semesterMonths,
        protected ClaimDraftService $drafts,
    ) {}

    public function build(Claim $claim): ClaimSummaryData
    {
        $claim->loadMissing(['sessions', 'lecturer']);
        $lecturer = $claim->lecturer;

        $confirmedSessions = $claim->sessions
            ->where('source', SessionSource::Timetable)
            ->where('confirmed', true)
            ->sortBy('session_date')
            ->values();

        $scriptsPerHour = $this->calculator->scriptsPerHourFor($claim);
        $allDuties = $claim->duties();
        // Marking paid from scripts is shown as its own block; the other
        // duties keep their card. A legacy claim has no such rows.
        $markingDuties = $allDuties->filter(fn (ClaimSession $d) => $this->calculator->isScriptMarking($d, $scriptsPerHour))->values();
        $duties = $allDuties->reject(fn (ClaimSession $d) => $markingDuties->contains('id', $d->id))->values();
        $odelSessions = $claim->odelSessions();

        $moduleSummaries = $confirmedSessions
            ->groupBy(fn (ClaimSession $s) => ($s->module_code ?? '').'|'.($s->module_name ?? ''))
            ->map(function (Collection $group) {
                $first = $group->first();

                return [
                    'module_code' => $first->module_code,
                    'module_name' => $first->module_name,
                    'session_count' => $group->count(),
                    'hours' => (float) $group->sum('hours'),
                ];
            })
            ->values()
            ->sortBy('module_code')
            ->values();

        $classSummaries = $confirmedSessions
            ->filter(fn (ClaimSession $s) => filled($s->class_code) && filled($s->module_code))
            ->unique(fn (ClaimSession $s) => $s->class_code.'|'.$s->module_code)
            ->map(fn (ClaimSession $s) => [
                'class_code' => $s->class_code,
                'module_code' => $s->module_code,
                'module_name' => $s->module_name,
                'student_count' => $s->student_count,
            ])
            ->sortBy('module_code')
            ->values();

        if ($claim->isEditable()) {
            // Draft or rejected-and-being-revised: rate and bank details
            // are shown live, since resubmission re-snapshots both fresh —
            // the figures a lecturer reviews here must be the figures that
            // are about to be committed, not what a past (possibly
            // rejected) submission happened to freeze.
            [$rateError, $ratePerHour, $qualificationLabel] = $this->resolveLiveRate($claim, $lecturer);
            $totals = $this->calculator->forClaim($claim, $ratePerHour ?? 0, $scriptsPerHour);
            $totalHours = $totals['total_hours'];
            $totalAmount = $ratePerHour ? $totals['total_amount'] : null;

            $bankName = $lecturer->bank_name;
            $bankBranch = $lecturer->bank_branch;
            $accountNumber = $lecturer->account_number;
            $accountHolderName = $lecturer->account_holder_name;
        } else {
            // Frozen at submission — a later rate or bank-detail change must
            // never alter what this claim shows from here on.
            $rateError = null;
            $ratePerHour = $claim->rate_snapshot;
            $qualificationLabel = $claim->qualification_snapshot?->label();
            $totalHours = (float) $claim->total_hours;
            $totalAmount = (float) $claim->total_amount;
            $totals = $this->calculator->forClaim($claim, $ratePerHour ?? 0, $scriptsPerHour);

            $bankName = $claim->bank_name_snapshot;
            $bankBranch = $claim->bank_branch_snapshot;
            $accountNumber = $claim->account_number_snapshot;
            $accountHolderName = $claim->account_holder_name_snapshot;
        }

        return new ClaimSummaryData(
            claim: $claim,
            moduleSummaries: $moduleSummaries,
            classSummaries: $classSummaries,
            confirmedSessions: $confirmedSessions,
            duties: $duties,
            odelSessions: $odelSessions,
            ratePerHour: $ratePerHour,
            qualificationLabel: $qualificationLabel,
            rateError: $rateError,
            totalHours: $totalHours,
            totalAmount: $totalAmount,
            markingHours: $totals['marking_hours'],
            markingScripts: $totals['marking_scripts'],
            scriptsPerHour: $scriptsPerHour,
            markingDuties: $markingDuties,
            bankName: $bankName,
            bankBranch: $bankBranch,
            accountNumber: $accountNumber,
            accountHolderName: $accountHolderName,
            sessionsNeedingReason: $claim->isEditable() ? $this->nonTeaching->missingReason($claim)->count() : 0,
            // Stored values only, never recomputed from the current periods.
            overriddenSessions: $confirmedSessions
                ->filter(fn (ClaimSession $s) => filled($s->override_reason))
                ->values(),
            months: $claim->period_type === 'semester'
                ? $this->semesterMonths->group($claim, $ratePerHour ?? 0, $scriptsPerHour)
                : null,
            markingElsewhere: $claim->isEditable() ? $this->drafts->markingElsewhere($claim) : new Collection,
        );
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string} [rateError, ratePerHour, qualificationLabel]
     */
    protected function resolveLiveRate(Claim $claim, User $lecturer): array
    {
        if (! $lecturer->qualification) {
            return ["Your qualification isn't set yet, so we can't work out a rate. Contact your Head of Department.", null, null];
        }

        try {
            $rateResolutionDate = $this->expander->effectivePeriodEnd($claim->period_end);
            $ratePerHour = HourlyRate::resolveRatePerHourOrFail($lecturer->qualification, $rateResolutionDate);

            return [null, $ratePerHour, $lecturer->qualification->label()];
        } catch (NoApplicableRateException) {
            return ['No hourly rate is set for your qualification yet. Contact an administrator before submitting this claim.', null, null];
        }
    }
}
