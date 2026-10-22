<?php

namespace App\Services;

use App\Models\Semester;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Semester-aware freshness thresholds for cached class-timetable data.
 * Early in a semester, timetables are still settling and churn often;
 * once things stabilize, cached data can be trusted for longer.
 */
class TimetableFreshnessPolicy
{
    protected const SETTLING_SYNC_CRON = '0 */6 * * *';

    protected const STABLE_SYNC_CRON = '0 2 * * *';

    protected const NO_SEMESTER_SYNC_CRON = '0 2 * * 0';

    /**
     * Minutes a cached result should live for, given the semesters it covers
     * (values in config/timetable.php): the settling TTL until the settling
     * window after the semester start has passed, the running TTL until the
     * semester end, and the ended TTL after it, by Blantyre date. Takes the
     * shortest across all of them, so a lecturer with one settling semester
     * and one ended one is refreshed on the settling semester's schedule.
     *
     * @param  Collection<int, Semester>  $semesters
     */
    public function cacheTtlMinutesFor(Collection $semesters): int
    {
        $ttl = config('timetable.cache_ttl_minutes');

        if ($semesters->isEmpty()) {
            return (int) $ttl['settling'];
        }

        $today = ClaimDay::today()->toDateString();
        $settlingUntil = fn (string $start) => Carbon::parse($start)->addDays($this->settlingDays())->toDateString();

        return (int) $semesters->map(function (Semester $semester) use ($ttl, $today, $settlingUntil) {
            $start = $this->blantyreDate($semester->start_date);
            $end = $this->blantyreDate($semester->end_date);

            return match (true) {
                $end !== null && $today > $end => $ttl['ended'],
                $start === null || $today < $settlingUntil($start) => $ttl['settling'],
                default => $ttl['running'],
            };
        })->min();
    }

    /**
     * Cron expression for the background refresh job, based on the currently
     * active local semester(s). Falls back to the safest (most frequent)
     * schedule if the semesters table can't be read for any reason — e.g.
     * this is evaluated before migrations have run.
     */
    public function recommendedCronExpression(): string
    {
        try {
            $activeStartDates = Semester::where('status', 'active')
                ->pluck('start_date')
                ->map(fn (?string $date) => $this->parseDate($date))
                ->filter();
        } catch (Throwable $e) {
            Log::warning('TimetableFreshnessPolicy: could not read semesters, defaulting to the settling-period schedule', [
                'message' => $e->getMessage(),
            ]);

            return self::SETTLING_SYNC_CRON;
        }

        if ($activeStartDates->isEmpty()) {
            return self::NO_SEMESTER_SYNC_CRON;
        }

        return $activeStartDates->contains(fn (Carbon $date) => $this->isSettling($date))
            ? self::SETTLING_SYNC_CRON
            : self::STABLE_SYNC_CRON;
    }

    public function isSettling(?Carbon $startDate): bool
    {
        if (! $startDate) {
            return false;
        }

        return abs(now()->diffInDays($startDate, false)) <= $this->settlingDays();
    }

    protected function settlingDays(): int
    {
        return (int) config('timetable.settling_days');
    }

    /** The calendar date a semester timestamp means in Blantyre (they arrive as UTC instants of local midnight). */
    protected function blantyreDate(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return preg_match('/\d[T ]\d{2}:\d{2}/', $value)
                ? Carbon::parse($value)->setTimezone(ClaimDay::TIMEZONE)->toDateString()
                : Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    protected function parseDate(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
