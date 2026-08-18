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
    /** Days after a semester's start_date during which it's considered "settling". */
    protected const SETTLING_WINDOW_DAYS = 21;

    protected const SETTLING_CACHE_TTL_MINUTES = 60;

    protected const STABLE_CACHE_TTL_MINUTES = 60 * 24;

    protected const NO_SEMESTER_CACHE_TTL_MINUTES = 60 * 24;

    protected const SETTLING_SYNC_CRON = '0 */6 * * *';

    protected const STABLE_SYNC_CRON = '0 2 * * *';

    protected const NO_SEMESTER_SYNC_CRON = '0 2 * * 0';

    /**
     * Minutes a cached result should live for, given the semesters it covers.
     * Takes the tightest (shortest) TTL across all of them — a lecturer with
     * one settling semester and one stable one gets refreshed on the settling
     * semester's schedule, since that's the one still likely to change.
     *
     * @param  Collection<int, Semester>  $semesters
     */
    public function cacheTtlMinutesFor(Collection $semesters): int
    {
        if ($semesters->isEmpty()) {
            return self::NO_SEMESTER_CACHE_TTL_MINUTES;
        }

        return $semesters
            ->map(fn (Semester $semester) => $this->isSettling($this->parseDate($semester->start_date))
                ? self::SETTLING_CACHE_TTL_MINUTES
                : self::STABLE_CACHE_TTL_MINUTES)
            ->min();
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

        return abs(now()->diffInDays($startDate, false)) <= self::SETTLING_WINDOW_DAYS;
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
