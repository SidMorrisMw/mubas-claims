<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * The single formula for turning confirmed sessions + extra duties into a
 * claim total — used both for the initial page render and (later) at actual
 * submission, so what the lecturer sees can never diverge from what gets
 * stored. Duty hours are paid at the same rate as teaching; script counts
 * and student counts never enter the calculation.
 */
class ClaimTotalCalculator
{
    /**
     * @param  Collection<int, array{hours: float|string}>  $sessions  confirmed teaching sessions
     * @param  Collection<int, array{hours: float|string}>  $duties  extra duty rows
     * @param  Collection<int, array{hours: float|string}>  $odelSessions  manually entered ODeL contact sessions
     * @return array{teaching_hours: float, duty_hours: float, odel_hours: float, total_hours: float, rate_per_hour: float, total_amount: float}
     */
    public function calculate(Collection $sessions, Collection $duties, float|string $ratePerHour, ?Collection $odelSessions = null): array
    {
        $odelSessions ??= collect();

        $teachingHours = (float) $sessions->sum(fn ($session) => (float) $session['hours']);
        $dutyHours = (float) $duties->sum(fn ($duty) => (float) $duty['hours']);
        $odelHours = (float) $odelSessions->sum(fn ($odel) => (float) $odel['hours']);
        $totalHours = $teachingHours + $dutyHours + $odelHours;
        $rate = (float) $ratePerHour;

        return [
            'teaching_hours' => $teachingHours,
            'duty_hours' => $dutyHours,
            'odel_hours' => $odelHours,
            'total_hours' => $totalHours,
            'rate_per_hour' => $rate,
            'total_amount' => round($totalHours * $rate, 2),
        ];
    }
}
