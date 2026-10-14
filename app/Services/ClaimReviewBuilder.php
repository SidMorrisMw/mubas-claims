<?php

namespace App\Services;

use App\Enums\SessionSource;
use App\Models\Claim;
use App\Models\ClaimSession;
use App\Models\Department;
use Illuminate\Support\Collection;

/**
 * Builds the read-only view model for a reviewer looking at one claim —
 * HOD, Dean, or Finance. Only ever called for a claim past draft, so
 * rate/qualification always come from the frozen snapshot — never a live
 * re-resolution that could have drifted from what the lecturer actually
 * saw when they submitted.
 */
class ClaimReviewBuilder
{
    public function __construct(protected ClaimSessionExpander $expander) {}

    public function build(Claim $claim): ClaimReviewData
    {
        $claim->loadMissing(['sessions', 'lecturer', 'approvals.approver']);
        $lecturer = $claim->lecturer;

        $timetableSessions = $claim->sessions
            ->where('source', SessionSource::Timetable)
            ->sortBy('session_date')
            ->values();

        $confirmedSessions = $timetableSessions->where('confirmed', true)->values();

        $duties = $claim->duties();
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

        $department = $lecturer->department_code
            ? Department::where('code', $lecturer->department_code)->first()
            : null;

        $scheduledHours = 0.0;

        if ($lecturer->timetable_username) {
            $scheduledHours = (float) $this->expander
                ->expand($lecturer->timetable_username, $claim->period_start, $claim->period_end)
                ->sum('hours');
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
            dutyHours: (float) $duties->sum('hours'),
            odelHours: (float) $odelSessions->sum('hours'),
            decidedApprovals: $decidedApprovals,
            // Stored values only, never recomputed from the current periods.
            overriddenSessions: $confirmedSessions
                ->filter(fn (ClaimSession $s) => filled($s->override_reason))
                ->values(),
        );
    }
}
