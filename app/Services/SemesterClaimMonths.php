<?php

namespace App\Services;

use App\Enums\SessionSource;
use App\Models\Claim;
use App\Models\ClaimSession;
use Illuminate\Support\Collection;

/**
 * A whole-semester claim is one claim, shown month by month: each month's
 * sessions and duties with a subtotal, under the claim's own grand total.
 *
 * A row belongs to the month of its date. A row with no date (marking has
 * none) belongs to the month the claim ends in. Marking hours are worked out
 * once over the claim's total scripts, so they are spread over the months by
 * running total: each month gets the difference the running total makes, and
 * the months always add up to the claim's marking hours exactly.
 */
class SemesterClaimMonths
{
    public function __construct(protected ClaimTotalCalculator $calculator) {}

    /**
     * @return Collection<int, array{key: string, label: string, start: \Illuminate\Support\Carbon, sessions: Collection, duties: Collection, markingDuties: Collection, odelSessions: Collection, teaching_hours: float, duty_hours: float, odel_hours: float, marking_hours: float, marking_scripts: int, hours: float, amount: float}>
     */
    public function group(Claim $claim, float|string $ratePerHour, ?int $scriptsPerHour): Collection
    {
        $claim->loadMissing('sessions');
        $fallback = $claim->period_end;

        $byMonth = $claim->sessions
            ->where('confirmed', true)
            ->groupBy(fn (ClaimSession $row) => ($row->session_date ?? $fallback)->format('Y-m'))
            ->sortKeys();

        $scriptsSoFar = 0;
        $markedSoFar = 0;

        return $byMonth->map(function (Collection $rows, string $key) use ($ratePerHour, $scriptsPerHour, &$scriptsSoFar, &$markedSoFar) {
            $marking = $rows->filter(fn (ClaimSession $r) => $this->calculator->isScriptMarking($r, $scriptsPerHour))->values();
            $rest = $rows->reject(fn (ClaimSession $r) => $marking->contains('id', $r->id));
            $manual = $rest->where('source', SessionSource::Manual);

            $scripts = (int) $marking->sum('script_count');
            $scriptsSoFar += $scripts;
            $markedTotal = $scriptsPerHour !== null ? MarkingHours::forScripts($scriptsSoFar, $scriptsPerHour) : 0;
            $markingHours = $markedTotal - $markedSoFar;
            $markedSoFar = $markedTotal;

            $teaching = (float) $rest->where('source', SessionSource::Timetable)->sum('hours');
            $duty = (float) $manual->where('is_odel', false)->sum('hours');
            $odel = (float) $manual->where('is_odel', true)->sum('hours');
            $hours = $teaching + $duty + $odel + $markingHours;
            $start = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $key.'-01')->startOfDay();

            return [
                'key' => $key,
                'label' => $start->format('F Y'),
                'start' => $start,
                'sessions' => $rest->where('source', SessionSource::Timetable)->sortBy('session_date')->values(),
                'duties' => $manual->where('is_odel', false)->sortBy('id')->values(),
                'markingDuties' => $marking,
                'odelSessions' => $manual->where('is_odel', true)->sortBy('id')->values(),
                'teaching_hours' => $teaching,
                'duty_hours' => $duty,
                'odel_hours' => $odel,
                'marking_hours' => (float) $markingHours,
                'marking_scripts' => $scripts,
                'hours' => $hours,
                'amount' => round($hours * (float) $ratePerHour, 2),
            ];
        })->values();
    }
}
