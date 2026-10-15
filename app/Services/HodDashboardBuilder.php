<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the HOD dashboard analytics from aggregate queries, scoped to the
 * HOD's own department. A claim belongs to a semester when its period
 * starts inside it. Nothing is recomputed from sessions or looped per
 * claim: totals are the stored claim totals.
 */
class HodDashboardBuilder
{
    protected const STATUSES = ['submitted', 'hod_approved', 'dean_approved', 'paid', 'rejected'];

    public function __construct(protected ClaimSessionExpander $expander) {}

    public function build(User $hod, ?int $semesterId = null): HodDashboardData
    {
        $semesters = $this->semestersWithClaims($hod);
        $selected = $this->selectedSemester($semesters, $semesterId);

        $inSemester = fn (Builder $q) => $selected
            ? $q->whereDate('claims.period_start', '>=', $selected['start'])->whereDate('claims.period_start', '<=', $selected['end'])
            : $q->whereRaw('1 = 0');

        $statusCounts = array_fill_keys(self::STATUSES, 0);

        $this->department($hod)
            ->tap($inSemester)
            ->whereIn('claims.status', self::STATUSES)
            ->selectRaw('claims.status as status, count(*) as total')
            ->groupBy('claims.status')
            ->get()
            ->each(function ($row) use (&$statusCounts) {
                $statusCounts[$row->status instanceof ClaimStatus ? $row->status->value : $row->status] = (int) $row->total;
            });

        $monthlyPaid = $this->monthlyPaid($hod);

        return new HodDashboardData(
            semesters: $semesters->map(fn ($s) => ['id' => $s['id'], 'label' => $s['label'], 'claims' => $s['claims']])->values(),
            selectedSemester: $selected ? ['id' => $selected['id'], 'label' => $selected['label']] : null,
            statusCounts: $statusCounts,
            monthlyPaid: $monthlyPaid,
            maxMonthlyPaid: (float) $monthlyPaid->max('amount'),
            averageDaysToPaid: $selected ? $this->averageDaysToPaid($hod, $inSemester) : null,
            waitingByLecturer: $this->waitingByLecturer($hod),
        );
    }

    /**
     * Claims of the HOD's own department, never drafts. Nothing outside
     * the department can reach any aggregate built from this.
     */
    protected function department(User $hod): Builder
    {
        return Claim::query()
            ->join('users', 'users.id', '=', 'claims.lecturer_id')
            ->where('users.department_code', $hod->department_code)
            ->where('claims.status', '!=', ClaimStatus::Draft->value);
    }

    /**
     * Semesters (de-duplicated by name and dates) that have at least one
     * department claim starting inside them, latest first.
     *
     * @return Collection<int, array{id: int, label: string, start: string, end: string, claims: int}>
     */
    protected function semestersWithClaims(User $hod): Collection
    {
        $startsByDate = $this->department($hod)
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
     * contains today, otherwise the latest with claims.
     *
     * @param  Collection<int, array<string, mixed>>  $semesters
     * @return array<string, mixed>|null
     */
    protected function selectedSemester(Collection $semesters, ?int $semesterId): ?array
    {
        $today = ClaimDay::today()->toDateString();

        return $semesters->firstWhere('id', $semesterId)
            ?? $semesters->first(fn ($s) => $s['start'] <= $today && $today <= $s['end'])
            ?? $semesters->first();
    }

    /**
     * Amount paid in each of the last six calendar months, oldest first,
     * zero-filled.
     *
     * @return Collection<int, array{label: string, amount: float}>
     */
    protected function monthlyPaid(User $hod): Collection
    {
        $first = ClaimDay::today()->startOfMonth()->subMonths(5);

        $monthExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', claims.paid_at)"
            : "DATE_FORMAT(claims.paid_at, '%Y-%m')";

        $paid = $this->department($hod)
            ->where('claims.status', ClaimStatus::Paid->value)
            ->where('claims.paid_at', '>=', $first->copy()->startOfDay())
            ->selectRaw("{$monthExpression} as month, sum(claims.total_amount) as amount")
            ->groupBy(DB::raw($monthExpression))
            ->pluck('amount', 'month');

        return collect(range(0, 5))->map(function (int $offset) use ($first, $paid) {
            $month = $first->copy()->addMonths($offset);

            return ['label' => $month->format('M Y'), 'amount' => (float) ($paid[$month->format('Y-m')] ?? 0)];
        });
    }

    /**
     * Average days from submission to payment for the paid claims in the
     * semester, or null when there are none.
     */
    protected function averageDaysToPaid(User $hod, callable $inSemester): ?float
    {
        $days = DB::connection()->getDriverName() === 'sqlite'
            ? 'avg(julianday(claims.paid_at) - julianday(claims.submitted_at))'
            : 'avg(timestampdiff(SECOND, claims.submitted_at, claims.paid_at)) / 86400';

        $average = $this->department($hod)
            ->tap($inSemester)
            ->where('claims.status', ClaimStatus::Paid->value)
            ->whereNotNull('claims.paid_at')
            ->whereNotNull('claims.submitted_at')
            ->selectRaw("{$days} as average_days")
            ->value('average_days');

        return $average === null ? null : round((float) $average, 1);
    }

    /**
     * Lecturers with claims waiting at the HOD: how many, and how long the
     * oldest has waited.
     *
     * @return Collection<int, array{name: string, count: int, oldest_days: int}>
     */
    protected function waitingByLecturer(User $hod): Collection
    {
        $groups = Claim::awaitingHodDecision($hod)
            ->selectRaw('claims.lecturer_id as lecturer_id, count(*) as total, min(claims.submitted_at) as oldest')
            ->groupBy('claims.lecturer_id')
            ->get();

        $names = User::whereIn('id', $groups->pluck('lecturer_id'))->pluck('name', 'id');
        $now = now();

        return $groups
            ->map(fn ($group) => [
                'name' => $names[$group->lecturer_id] ?? 'Unknown',
                'count' => (int) $group->total,
                'oldest_days' => $group->oldest ? (int) Carbon::parse($group->oldest)->diffInDays($now) : 0,
            ])
            ->sortByDesc('oldest_days')
            ->values();
    }
}
