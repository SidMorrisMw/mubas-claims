<?php

namespace App\Services;

use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\Department;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Dean's school overview and grouped queue. Everything is scoped to
 * the departments of the Dean's own school, and built from aggregate
 * queries on stored claim totals. Searching narrows only the queue, never
 * the summary.
 */
class DeanOverviewBuilder
{
    /** Days a claim may wait for the Dean before it is flagged. */
    public const OVERDUE_AFTER_DAYS = 7;

    public function __construct(protected ClaimSemesters $semesters) {}

    public function build(User $dean, ?int $semesterId = null): DeanOverviewData
    {
        $names = $this->departmentNames($dean);
        $codes = $names->keys()->all();

        $semesters = $this->semesters->withClaims($this->schoolClaims($codes));
        $selected = $this->semesters->select($semesters, $semesterId);

        $inSemester = fn (Builder $q) => $selected
            ? $q->whereDate('claims.period_start', '>=', $selected['start'])->whereDate('claims.period_start', '<=', $selected['end'])
            : $q->whereRaw('1 = 0');

        $departments = $this->departmentRows($codes, $names, $inSemester);
        $committed = $this->committed($codes, $names);
        $monthlyPaid = PaidByMonth::last($this->schoolClaims($codes));

        return new DeanOverviewData(
            semesters: $semesters->map(fn ($s) => ['id' => $s['id'], 'label' => $s['label'], 'claims' => $s['claims']])->values(),
            selectedSemester: $selected ? ['id' => $selected['id'], 'label' => $selected['label']] : null,
            departments: $departments,
            totals: [
                'claims' => (int) $departments->sum('claims'),
                'hours' => (float) $departments->sum('hours'),
                'amount' => (float) $departments->sum('amount'),
            ],
            committed: $committed,
            committedTotal: (float) $committed->sum('amount'),
            ageing: $this->ageing($dean, $names),
            hoursByType: $selected ? $this->hoursByType($codes, $selected) : $this->emptyHours(),
            monthlyPaid: $monthlyPaid,
            maxMonthlyPaid: (float) $monthlyPaid->max('amount'),
        );
    }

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

    /**
     * Non-draft claims whose lecturer is in one of the school's departments.
     *
     * @param  array<int, string>  $codes
     */
    protected function schoolClaims(array $codes): Builder
    {
        return Claim::query()
            ->join('users', 'users.id', '=', 'claims.lecturer_id')
            ->whereIn('users.department_code', $codes === [] ? [''] : $codes)
            ->where('claims.status', '!=', ClaimStatus::Draft->value);
    }

    /**
     * @param  array<int, string>  $codes
     * @return Collection<int, array<string, mixed>>
     */
    protected function departmentRows(array $codes, Collection $names, callable $inSemester): Collection
    {
        $rows = $this->schoolClaims($codes)
            ->tap($inSemester)
            ->selectRaw('users.department_code as dept, claims.status as status, count(*) as total, sum(claims.total_hours) as hours, sum(claims.total_amount) as amount')
            ->groupBy('users.department_code', 'claims.status')
            ->get();

        return $rows->groupBy('dept')->map(function (Collection $group, string $code) use ($names) {
            $byStatus = $group->mapWithKeys(fn ($row) => [
                ($row->status instanceof ClaimStatus ? $row->status->value : $row->status) => (int) $row->total,
            ]);

            return [
                'code' => $code,
                'name' => $names[$code] ?? $code,
                'claims' => (int) $group->sum('total'),
                'hours' => (float) $group->sum('hours'),
                'amount' => (float) $group->sum('amount'),
                'submitted' => $byStatus->get('submitted', 0),
                'awaiting_dean' => $byStatus->get('hod_approved', 0),
                'dean_approved' => $byStatus->get('dean_approved', 0),
                'paid' => $byStatus->get('paid', 0),
                'rejected' => $byStatus->get('rejected', 0),
            ];
        })->sortBy('name')->values();
    }

    /**
     * Amount approved by the Dean and not yet paid, per department.
     *
     * @param  array<int, string>  $codes
     * @return Collection<int, array{name: string, amount: float}>
     */
    protected function committed(array $codes, Collection $names): Collection
    {
        return $this->schoolClaims($codes)
            ->where('claims.status', ClaimStatus::DeanApproved->value)
            ->selectRaw('users.department_code as dept, sum(claims.total_amount) as amount')
            ->groupBy('users.department_code')
            ->get()
            ->map(fn ($row) => ['name' => $names[$row->dept] ?? $row->dept, 'amount' => (float) $row->amount])
            ->sortBy('name')
            ->values();
    }

    /**
     * Days each claim waiting for the Dean has waited since the HOD
     * approved it, longest first.
     *
     * @return Collection<int, array{reference: string, lecturer: string, department: string, days: int, overdue: bool}>
     */
    protected function ageing(User $dean, Collection $names): Collection
    {
        return Claim::awaitingDeanDecision($dean)
            ->with('lecturer')
            ->select('claims.*')
            ->addSelect(DB::raw($this->hodApprovedAtSql().' as hod_approved_at'))
            ->get()
            ->map(function (Claim $claim) use ($names) {
                $days = $this->daysSince($claim->getAttribute('hod_approved_at') ?? $claim->submitted_at);

                return [
                    'reference' => (string) $claim->reference,
                    'lecturer' => $claim->lecturer->name,
                    'department' => $names[$claim->lecturer->department_code] ?? (string) $claim->lecturer->department_code,
                    'days' => $days,
                    'overdue' => $days > self::OVERDUE_AFTER_DAYS,
                ];
            })
            ->sortByDesc('days')
            ->values();
    }

    /**
     * Hours by duty type for the school and semester. Teaching, ODeL,
     * invigilation and other duties are their stored row hours; marking is
     * each claim's scripts over its own frozen scripts-per-hour, rounded
     * once per claim (a legacy claim keeps its stored marking hours).
     *
     * @param  array<int, string>  $codes
     * @param  array<string, mixed>  $semester
     * @return array<string, float>
     */
    protected function hoursByType(array $codes, array $semester): array
    {
        $rows = fn () => DB::table('claim_sessions as s')
            ->join('claims as c', 'c.id', '=', 's.claim_id')
            ->join('users as u', 'u.id', '=', 'c.lecturer_id')
            ->whereIn('u.department_code', $codes === [] ? [''] : $codes)
            ->where('c.status', '!=', ClaimStatus::Draft->value)
            ->where('s.confirmed', true)
            ->whereDate('c.period_start', '>=', $semester['start'])
            ->whereDate('c.period_start', '<=', $semester['end']);

        $type = "CASE
            WHEN s.is_odel = 1 THEN 'odel'
            WHEN s.source = 'timetable' THEN 'teaching'
            WHEN s.activity_type = 'invigilation' THEN 'invigilation'
            WHEN s.activity_type = 'marking' THEN 'marking'
            ELSE 'other' END";

        $hours = $this->emptyHours();

        $rows()
            ->where(fn ($q) => $q->where('s.activity_type', '!=', 'marking')->orWhereNull('c.scripts_per_hour_snapshot')->orWhere('s.is_odel', 1))
            ->selectRaw("{$type} as type, sum(s.hours) as hours")
            ->groupBy(DB::raw($type))
            ->get()
            ->each(function ($row) use (&$hours) {
                $hours[$row->type] += (float) $row->hours;
            });

        // Script-paid marking: rounded once per claim, so scripts are summed
        // per claim and the rule applied to each total.
        $rows()
            ->where('s.activity_type', 'marking')
            ->where('s.source', 'manual')
            ->where('s.is_odel', 0)
            ->whereNotNull('c.scripts_per_hour_snapshot')
            ->selectRaw('c.id as claim_id, c.scripts_per_hour_snapshot as per_hour, sum(s.script_count) as scripts')
            ->groupBy('c.id', 'c.scripts_per_hour_snapshot')
            ->get()
            ->each(function ($row) use (&$hours) {
                $hours['marking'] += MarkingHours::forScripts((int) $row->scripts, max(1, (int) $row->per_hour));
            });

        return $hours;
    }

    /**
     * @return array<string, float>
     */
    protected function emptyHours(): array
    {
        return ['teaching' => 0.0, 'marking' => 0.0, 'invigilation' => 0.0, 'odel' => 0.0, 'other' => 0.0];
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
