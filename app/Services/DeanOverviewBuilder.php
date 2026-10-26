<?php

namespace App\Services;

use App\Enums\ApprovalStage;
use App\Models\Claim;
use App\Models\Department;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Dean's queue, grouped by department. Everything is scoped to the
 * departments of the Dean's own school. The school-wide figures are on
 * the Reports page.
 */
class DeanOverviewBuilder
{
    /**
     * The Dean's queue, oldest HOD approval first, with the search applied
     * on top of the school-scoped query.
     */
    public function queue(User $dean, string $q, int $perPage): LengthAwarePaginator
    {
        return Claim::awaitingDeanDecision($dean)
            ->search($q)
            ->with('lecturer')
            ->select('claims.*')
            ->addSelect(DB::raw($this->hodApprovedAtSql().' as hod_approved_at'))
            ->orderByRaw($this->hodApprovedAtSql())
            ->orderBy('claims.id')
            ->paginate($perPage);
    }

    /**
     * The page's claims grouped by department, departments with the
     * oldest waiting claim first. Header counts and amounts cover every
     * matching claim in the department, not just this page.
     *
     * @param  Collection<int, Claim>  $pageClaims
     * @return Collection<int, array<string, mixed>>
     */
    public function queueGroups(User $dean, string $q, Collection $pageClaims): Collection
    {
        $names = $this->departmentNames($dean);

        $headers = Claim::awaitingDeanDecision($dean)
            ->search($q)
            ->selectRaw('claims.lecturer_id as lecturer_id, count(*) as total, sum(claims.total_amount) as amount, min('.$this->hodApprovedAtSql().') as oldest')
            ->groupBy('claims.lecturer_id')
            ->get();

        $departmentOf = User::whereIn('id', $headers->pluck('lecturer_id'))->pluck('department_code', 'id');

        $byDepartment = $headers->groupBy(fn ($row) => $departmentOf[$row->lecturer_id] ?? '')
            ->map(fn (Collection $rows) => [
                'count' => (int) $rows->sum('total'),
                'amount' => (float) $rows->sum('amount'),
                'oldest' => $rows->pluck('oldest')->filter()->min(),
            ]);

        return $pageClaims
            ->groupBy(fn (Claim $claim) => $claim->lecturer->department_code ?? '')
            ->map(function (Collection $claims, string $code) use ($names, $byDepartment) {
                $header = $byDepartment[$code] ?? ['count' => $claims->count(), 'amount' => (float) $claims->sum('total_amount'), 'oldest' => null];

                return [
                    'code' => $code,
                    'name' => $names[$code] ?? ($code !== '' ? $code : 'No department'),
                    'count' => $header['count'],
                    'amount' => $header['amount'],
                    'oldest' => $header['oldest'],
                    'oldest_days' => $header['oldest'] ? $this->daysSince($header['oldest']) : null,
                    'claims' => $claims->values(),
                ];
            })
            ->sortBy(fn ($group) => $group['oldest'] ?? '9999')
            ->values();
    }

    /**
     * @return Collection<string, string> department code => name, this school only
     */
    protected function departmentNames(User $dean): Collection
    {
        if ($dean->school_code === null) {
            return collect();
        }

        return Department::where('school_code', $dean->school_code)->orderBy('name')->pluck('name', 'code');
    }

    protected function hodApprovedAtSql(): string
    {
        $stage = ApprovalStage::Hod->value;

        return "(select max(a.decided_at) from claim_approvals a where a.claim_id = claims.id and a.stage = '{$stage}' and a.decision = 'approved')";
    }

    protected function daysSince(mixed $moment): int
    {
        return (int) floor(Carbon::parse($moment)->diffInDays(now()));
    }
}
