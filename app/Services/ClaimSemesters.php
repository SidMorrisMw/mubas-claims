<?php

namespace App\Services;

use App\Models\Semester;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which semesters a set of claims falls in, for the HOD and Dean
 * dashboards. A claim belongs to a semester when its period starts inside
 * it. Semesters with the same name and dates (the API carries stale
 * duplicates) are listed once.
 */
class ClaimSemesters
{
    public function __construct(protected ClaimSessionExpander $expander) {}

    /**
     * Semesters that have at least one of the given claims, latest first.
     *
     * @param  Builder  $claims  a claims query already scoped to the department or school
     * @return Collection<int, array{id: int, label: string, start: string, end: string, claims: int}>
     */
    public function withClaims(Builder $claims): Collection
    {
        $startsByDate = (clone $claims)
            ->selectRaw('date(claims.period_start) as d, count(*) as total')
            ->groupBy(DB::raw('date(claims.period_start)'))
            ->pluck('total', 'd');

        return Semester::query()->orderBy('start_date')->get()
            ->map(function (Semester $semester) use ($startsByDate) {
                $start = $this->expander->parseDate($semester->start_date)?->toDateString();
                $end = $this->expander->parseDate($semester->end_date)?->toDateString();

                if (! $start || ! $end) {
                    return null;
                }

                return [
                    'id' => (int) $semester->external_id,
                    'label' => $semester->pickerLabel(),
                    'start' => $start,
                    'end' => $end,
                    'claims' => (int) $startsByDate->filter(fn ($total, $date) => $date >= $start && $date <= $end)->sum(),
                    'key' => $semester->cleanName().'|'.$start.'|'.$end,
                ];
            })
            ->filter()
            ->unique('key')
            ->filter(fn ($semester) => $semester['claims'] > 0)
            ->sortByDesc('start')
            ->values();
    }

    /**
     * The requested semester if it has claims, otherwise the one that
     * contains today (Blantyre), otherwise the latest with claims.
     *
     * @param  Collection<int, array<string, mixed>>  $semesters
     * @return array<string, mixed>|null
     */
    public function select(Collection $semesters, ?int $semesterId): ?array
    {
        $today = ClaimDay::today()->toDateString();

        return $semesters->firstWhere('id', $semesterId)
            ?? $semesters->first(fn ($s) => $s['start'] <= $today && $today <= $s['end'])
            ?? $semesters->first();
    }
}
