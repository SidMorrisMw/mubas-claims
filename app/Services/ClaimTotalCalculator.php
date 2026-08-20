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
     * @return array{teaching_hours: float, duty_hours: float, total_hours: float, rate_per_hour: float, total_amount: float}
     */
    public function calculate(Collection $sessions, Collection $duties, float|string $ratePerHour): array
    {
        $teachingHours = (float) $sessions->sum(fn ($session) => (float) $session['hours']);
        $dutyHours = (float) $duties->sum(fn ($duty) => (float) $duty['hours']);
        $totalHours = $teachingHours + $dutyHours;
        $rate = (float) $ratePerHour;

        return [
            'teaching_hours' => $teachingHours,
            'duty_hours' => $dutyHours,
            'total_hours' => $totalHours,
            'rate_per_hour' => $rate,
            'total_amount' => round($totalHours * $rate, 2),
        ];
    }
}
