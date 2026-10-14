<?php

namespace App\Services;

use App\Models\NonTeachingPeriod;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The one lookup for dates with no teaching: public holidays and longer
 * ranges such as a midsemester break. Periods are loaded once per request
 * (this class is bound as scoped), so checking many sessions costs one
 * query. Periods are university-wide, so nothing here knows about semesters.
 */
class NonTeachingPeriods
{
    /** @var Collection<int, NonTeachingPeriod>|null */
    protected ?Collection $periods = null;

    /**
     * The period covering $date, or null for an ordinary teaching day.
     * When periods overlap, the one starting first wins, then the lowest
     * id, so a session only ever gets one notice.
     */
    public function forDate(CarbonInterface|string $date): ?NonTeachingPeriod
    {
        $day = $date instanceof CarbonInterface ? $date->toDateString() : Carbon::parse($date)->toDateString();

        return $this->all()->first(
            fn (NonTeachingPeriod $p) => $p->start_date->toDateString() <= $day && $day <= $p->end_date->toDateString()
        );
    }

    /**
     * @return Collection<int, NonTeachingPeriod> ordered by start date, then id
     */
    public function all(): Collection
    {
        return $this->periods ??= NonTeachingPeriod::query()->orderBy('start_date')->orderBy('id')->get();
    }

    /**
     * The first period that has not finished yet, for the admin dashboard.
     */
    public function nextUpcoming(CarbonInterface $today): ?NonTeachingPeriod
    {
        return $this->all()->first(fn (NonTeachingPeriod $p) => $p->end_date->toDateString() >= $today->toDateString());
    }

    public function add(string $name, string $startDate, ?string $endDate = null): NonTeachingPeriod
    {
        return NonTeachingPeriod::create([
            'name' => $name,
            'start_date' => $startDate,
            'end_date' => $endDate ?: $startDate,
        ]);
    }

    public function remove(NonTeachingPeriod $period): void
    {
        $period->delete();
    }

    /**
     * Drop the per-request copy. The model calls this whenever a period is
     * saved or deleted, so a change is never hidden behind a stale list.
     */
    public function flush(): void
    {
        $this->periods = null;
    }
}
