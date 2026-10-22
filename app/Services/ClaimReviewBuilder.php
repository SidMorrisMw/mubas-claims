<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\SessionSource;
use App\Models\Claim;
use App\Models\ClaimSession;
use App\Models\Department;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Builds the read-only view model for a reviewer looking at one claim —
 * HOD, Dean, or Finance. Only ever called for a claim past draft, so
 * rate/qualification always come from the frozen snapshot — never a live
 * re-resolution that could have drifted from what the lecturer actually
 * saw when they submitted.
 */
class ClaimReviewBuilder
{
    public function __construct(
        protected ClaimSessionExpander $expander,
        protected ClaimTotalCalculator $calculator,
        protected SemesterClaimMonths $semesterMonths,
    ) {}

    public function build(Claim $claim): ClaimReviewData
    {
        $claim->loadMissing(['sessions', 'lecturer', 'approvals.approver']);
        $lecturer = $claim->lecturer;

        $timetableSessions = $claim->sessions
            ->where('source', SessionSource::Timetable)
            ->sortBy('session_date')
            ->values();

        $confirmedSessions = $timetableSessions->where('confirmed', true)->values();

        $scriptsPerHour = $this->calculator->scriptsPerHourFor($claim);
        $allDuties = $claim->duties();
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

        // Same formula as submission, from the frozen snapshot: a legacy
        // claim (null snapshot) comes out exactly as it was stored.
        $totals = $this->calculator->forClaim($claim, $claim->rate_snapshot ?? 0, $scriptsPerHour);

        $department = $lecturer->department_code
            ? Department::where('code', $lecturer->department_code)->first()
            : null;

        // The "timetable scheduled" figure is only meaningful for a claim
        // with timetable sessions, and is a nicety: if the live call fails
        // it is left out rather than failing the review page.
        $scheduledHours = null;

        if ($claim->period_type !== 'semester' && $lecturer->timetable_username && $timetableSessions->isNotEmpty()) {
            try {
                $scheduledHours = (float) $this->expander
                    ->expand($lecturer->timetable_username, $claim->period_start, $claim->period_end)
                    ->sum('hours');
            } catch (Throwable) {
                $scheduledHours = null;
            }
        }

        // Chronological, decided-only — a Dean sees the HOD's decision in
        // here, Finance sees the HOD's and the Dean's. A pending row (no
        // decision yet) is deliberately excluded; there's nothing to show
        // for one.
        $decidedApprovals = $claim->approvals
            ->whereNotNull('decision')
            ->sortBy('decided_at')
            ->values();

        return new ClaimReviewData(
            claim: $claim,
            lecturer: $lecturer,
            departmentName: $department?->name ?? $lecturer->department_code ?? 'Not set',
            moduleSummaries: $moduleSummaries,
            allTimetableSessions: $timetableSessions,
            duties: $duties,
            odelSessions: $odelSessions,
            classSummaries: $classSummaries,
            ratePerHour: $claim->rate_snapshot,
            qualificationLabel: $claim->qualification_snapshot?->label(),
            totalHours: (float) $claim->total_hours,
            totalAmount: (float) $claim->total_amount,
            scheduledHours: $scheduledHours,
            teachingHours: (float) $confirmedSessions->sum('hours'),
            dutyHours: $totals['duty_hours'],
            odelHours: (float) $odelSessions->sum('hours'),
            decidedApprovals: $decidedApprovals,
            markingHours: $totals['marking_hours'],
            markingScripts: $totals['marking_scripts'],
            scriptsPerHour: $totals['scripts_per_hour'],
            markingDuties: $markingDuties,
            invigilationHours: (float) $duties
                ->filter(fn (ClaimSession $d) => $d->activity_type === ActivityType::Invigilation)
                ->sum('hours'),
            // Stored values only, never recomputed from the current periods.
            overriddenSessions: $confirmedSessions
                ->filter(fn (ClaimSession $s) => filled($s->override_reason))
                ->values(),
            months: $claim->period_type === 'semester'
                ? $this->semesterMonths->group($claim, $claim->rate_snapshot ?? 0, $scriptsPerHour)
                : null,
        );
    }
}
