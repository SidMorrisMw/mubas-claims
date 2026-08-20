<?php

namespace App\Http\Controllers\Lecturer;

use App\Exceptions\NoApplicableRateException;
use App\Http\Controllers\Controller;
use App\Models\HourlyRate;
use App\Services\ClaimSessionExpander;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Throwable;

class ClaimBuilderController extends Controller
{
    public function __construct(protected ClaimSessionExpander $expander) {}

    public function selectPeriod(Request $request): View
    {
        $user = $request->user();

        if (! $user->timetable_username) {
            return view('lecturer.claims.create', ['notLinked' => true, 'periods' => collect()]);
        }

        return view('lecturer.claims.create', [
            'notLinked' => false,
            'periods' => $this->expander->availablePeriods($user->timetable_username),
        ]);
    }

    public function confirmSessions(Request $request): View
    {
        $request->validate(['period' => ['required', 'string']]);

        $parsed = $this->parsePeriodKey($request->string('period')->toString());

        if (! $parsed) {
            abort(400, 'Invalid period selection.');
        }

        [$periodType, $periodStart, $periodEnd, $periodLabel] = $parsed;

        $user = $request->user();
        $rateError = null;
        $ratePerHour = null;

        if (! $user->timetable_username) {
            $rateError = "Your account isn't linked to the timetable system yet. Contact your Head of Department.";
        } elseif (! $user->qualification) {
            $rateError = "Your qualification isn't set yet, so we can't work out a rate. Contact your Head of Department.";
        } else {
            // Resolved against the period's END (clipped to today, same rule
            // expand() uses), not its start: a claim is made after the work
            // is done, so the rate in effect when the period actually
            // finished is the one that applied for most of it. A rate
            // introduced partway through the period must not block the claim.
            $rateResolutionDate = $this->expander->effectivePeriodEnd($periodEnd);

            try {
                $ratePerHour = HourlyRate::resolveRatePerHourOrFail($user->qualification, $rateResolutionDate);
            } catch (NoApplicableRateException) {
                $rateError = "No hourly rate is set for your qualification yet. Contact an administrator before starting a claim.";
            }
        }

        $sessions = collect();
        $sessionsByWeek = collect();

        if (! $rateError) {
            $sessions = $this->expander->expand($user->timetable_username, $periodStart, $periodEnd);
            $sessionsByWeek = $this->expander->groupByWeek($sessions);
        }

        return view('lecturer.claims.confirm', [
            'periodType' => $periodType,
            'periodLabel' => $periodLabel,
            'rateError' => $rateError,
            'ratePerHour' => $ratePerHour,
            'sessions' => $sessions,
            'sessionsByWeek' => $sessionsByWeek,
        ]);
    }

    /**
     * @return array{0: string, 1: Carbon, 2: Carbon, 3: string}|null
     */
    protected function parsePeriodKey(string $key): ?array
    {
        $parts = explode('|', $key, 4);

        if (count($parts) !== 4 || ! in_array($parts[0], ['monthly', 'semester'], true)) {
            return null;
        }

        [$type, $start, $end, $label] = $parts;

        try {
            $periodStart = Carbon::parse($start)->startOfDay();
            $periodEnd = Carbon::parse($end)->endOfDay();
        } catch (Throwable) {
            return null;
        }

        return [$type, $periodStart, $periodEnd, $label];
    }
}
