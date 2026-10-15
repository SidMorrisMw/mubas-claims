<?php

namespace App\Services;

use App\Models\Semester;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which semesters a set of claims falls in, for the HOD, Dean and lecturer
 * overviews.
 *
 * The rule: a claim belongs to the semester each of its timetable sessions
 * references (the session's own semester_id, mapped through external_id),
 * so a claim holding sessions of two concurrent semesters appears under
 * both, and each is labelled "Semester N (YYYY/YYYY)". A claim with no
 * timetable session (duties only) falls back to its start date, but only
 * when exactly one semester label covers that date; otherwise it belongs to
 * none. A reference that maps to no semester row groups nothing, and the
 * list is built only from semesters the claims actually reference, never by
 * walking every semester record. Records with the same year and number are
 * one group.
 */
class ClaimSemesters
{
    public function __construct(protected ClaimSessionExpander $expander) {}

    /**
     * Semesters that have at least one of the given claims, latest first.
     *
     * @param  Builder  $claims  a claims query already scoped to the department or school
     * @return Collection<int, array{id: int, label: string, start: string, end: string, claims: int, claim_ids: array<int, int>}>
     */
    public function withClaims(Builder $claims): Collection
    {
        $claimRows = (clone $claims)->select('claims.id', 'claims.period_start')->get();

        if ($claimRows->isEmpty()) {
            return collect();
        }

        // Each claim's distinct semester references, in one query.
        $references = DB::table('claim_sessions')
            ->where('source', 'timetable')
            ->whereNotNull('semester_id')
            ->whereIn('claim_id', (clone $claims)->select('claims.id'))
            ->select('claim_id', 'semester_id')
            ->distinct()
            ->get()
            ->groupBy('claim_id')
            ->map(fn (Collection $rows) => $rows->pluck('semester_id')->map(fn ($id) => (string) $id)->unique()->values());

        $semesters = Semester::query()->get();
        $byExternal = $semesters->keyBy(fn (Semester $s) => (string) $s->external_id);

        // One group per label, so two records with the same year and number are one.
        $windows = $semesters->map(function (Semester $semester) {
            return [
                'label' => $semester->fullLabel(),
                'external_id' => (int) $semester->external_id,
                'start' => $this->expander->parseDate($semester->start_date)?->toDateString(),
                'end' => $this->expander->parseDate($semester->end_date)?->toDateString(),
            ];
        });

        $groups = [];

        foreach ($claimRows as $claim) {
            $labels = collect();

            if ($references->has($claim->id)) {
                foreach ($references[$claim->id] as $externalId) {
                    if ($semester = $byExternal->get($externalId)) {
                        $labels->push($semester->fullLabel());
                    }
                }
            } else {
                $date = $this->expander->parseDate((string) $claim->getRawOriginal('period_start'))?->toDateString();
                $covering = $windows
                    ->filter(fn ($w) => $date && $w['start'] && $w['end'] && $w['start'] <= $date && $date <= $w['end'])
                    ->pluck('label')->unique();

                if ($covering->count() === 1) {
                    $labels->push($covering->first());
                }
            }

            foreach ($labels->unique() as $label) {
                $groups[$label][] = (int) $claim->id;
            }
        }

        return collect($groups)
            ->map(function (array $claimIds, string $label) use ($windows) {
                $members = $windows->where('label', $label);

                return [
                    'id' => (int) $members->min('external_id'),
                    'label' => $label,
                    'start' => (string) $members->pluck('start')->filter()->min(),
                    'end' => (string) $members->pluck('end')->filter()->max(),
                    'claims' => count($claimIds),
                    'claim_ids' => array_values(array_unique($claimIds)),
                ];
            })
            ->sortByDesc(fn ($group) => $group['start'].'|'.str_pad((string) $group['id'], 8, '0', STR_PAD_LEFT))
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
            ?? $semesters->first(fn ($s) => $s['start'] !== '' && $s['start'] <= $today && $today <= $s['end'])
            ?? $semesters->first();
    }

    /**
     * Narrows a claims query (or any query with a claim id column) to the
     * claims of the selected semester group.
     *
     * @param  Builder|QueryBuilder  $query
     * @param  array<string, mixed>|null  $selected
     */
    public static function within($query, ?array $selected, string $column = 'claims.id')
    {
        return $selected
            ? $query->whereIn($column, $selected['claim_ids'])
            : $query->whereRaw('1 = 0');
    }
}
