<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\SessionSource;
use App\Models\AppSetting;
use App\Models\Claim;
use App\Models\ClaimSession;
use Illuminate\Support\Collection;

/**
 * The single formula for turning confirmed sessions + extra duties into a
 * claim total, used by the builder preview, recalculateTotals(), submission
 * and the summary and review builders, so what the lecturer sees can never
 * diverge from what gets stored. Duty hours are paid at the same rate as
 * teaching; student counts never enter the calculation.
 *
 * Marking is the one exception: when a scripts-per-hour value applies, a
 * claim's marking hours are its TOTAL scripts divided by that value, rounded
 * once. With no value (a claim submitted before this existed) marking rows
 * count their stored hours like any other duty.
 */
class ClaimTotalCalculator
{
    /**
     * @param  Collection<int, array{hours: float|string}>  $sessions  confirmed teaching sessions
     * @param  Collection<int, array{hours: float|string}>  $duties  extra duty rows
     * @param  Collection<int, array{hours: float|string}>  $odelSessions  manually entered ODeL contact sessions
     * @param  int  $markingHours  already-rounded marking hours, added on top of the duty hours
     * @return array{teaching_hours: float, duty_hours: float, odel_hours: float, marking_hours: float, total_hours: float, rate_per_hour: float, total_amount: float}
     */
    public function calculate(Collection $sessions, Collection $duties, float|string $ratePerHour, ?Collection $odelSessions = null, int $markingHours = 0): array
    {
        $odelSessions ??= collect();

        $teachingHours = (float) $sessions->sum(fn ($session) => (float) $session['hours']);
        $dutyHours = (float) $duties->sum(fn ($duty) => (float) $duty['hours']);
        $odelHours = (float) $odelSessions->sum(fn ($odel) => (float) $odel['hours']);
        $totalHours = $teachingHours + $dutyHours + $odelHours + $markingHours;
        $rate = (float) $ratePerHour;

        return [
            'teaching_hours' => $teachingHours,
            'duty_hours' => $dutyHours,
            'odel_hours' => $odelHours,
            'marking_hours' => (float) $markingHours,
            'total_hours' => $totalHours,
            'rate_per_hour' => $rate,
            'total_amount' => round($totalHours * $rate, 2),
        ];
    }

    /**
     * The scripts-per-hour that applies to a claim right now: the live
     * setting while it can still be edited (a draft, or a rejected claim
     * being revised), the frozen snapshot once submitted. Null means legacy.
     */
    public function scriptsPerHourFor(Claim $claim): ?int
    {
        if ($claim->isEditable()) {
            return AppSetting::scriptsPerHour();
        }

        return $claim->scripts_per_hour_snapshot;
    }

    /**
     * Whether a row is marking that is paid from its scripts. Without a
     * scripts-per-hour (a legacy claim) no row is: marking rows are then
     * ordinary duties with their stored hours.
     */
    public function isScriptMarking(ClaimSession $row, ?int $scriptsPerHour): bool
    {
        return $scriptsPerHour !== null
            && $row->source === SessionSource::Manual
            && ! $row->is_odel
            && $row->activity_type === ActivityType::Marking;
    }

    /**
     * Totals for a persisted claim, worked out from its confirmed rows.
     *
     * @return array{teaching_hours: float, duty_hours: float, odel_hours: float, marking_hours: float, marking_scripts: int, scripts_per_hour: ?int, total_hours: float, rate_per_hour: float, total_amount: float}
     */
    public function forClaim(Claim $claim, float|string $ratePerHour, ?int $scriptsPerHour): array
    {
        $rows = $claim->sessions()->where('confirmed', true)->get();

        $isMarking = fn ($row) => $this->isScriptMarking($row, $scriptsPerHour);

        $markingRows = $rows->filter($isMarking);
        $rest = $rows->reject($isMarking);

        $markingScripts = (int) $markingRows->sum('script_count');
        $markingHours = $scriptsPerHour !== null ? MarkingHours::forScripts($markingScripts, $scriptsPerHour) : 0;

        $toHours = fn ($row) => ['hours' => (float) $row->hours];
        $manual = $rest->where('source', SessionSource::Manual);

        $totals = $this->calculate(
            $rest->where('source', SessionSource::Timetable)->map($toHours),
            $manual->where('is_odel', false)->map($toHours),
            $ratePerHour,
            $manual->where('is_odel', true)->map($toHours),
            $markingHours,
        );

        return $totals + ['marking_scripts' => $markingScripts, 'scripts_per_hour' => $scriptsPerHour];
    }
}
