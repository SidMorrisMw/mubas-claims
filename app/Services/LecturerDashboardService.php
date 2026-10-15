<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\ClaimStatus;
use App\Enums\Qualification;
use App\Exceptions\TimetableRefreshFailedException;
use App\Models\Department;
use App\Models\HourlyRate;
use App\Models\Module;
use App\Models\School;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Builds the view model for the lecturer dashboard: resolves the local
 * timetable record, fetches sessions (cached by default), and resolves
 * department/school/module names — so the controller stays thin and the
 * Blade view stays free of queries.
 */
class LecturerDashboardService
{
    protected const DAY_ORDER = [
        'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4,
        'friday' => 5, 'saturday' => 6, 'sunday' => 7,
    ];

    public function __construct(protected TimetableApiClient $client) {}

    public function build(User $user, bool $fresh = false, string $q = '', string $status = 'all'): LecturerDashboardData
    {
        if (! $user->timetable_username) {
            return $this->emptyData($user, notLinked: true, q: $q, status: $status);
        }

        $username = trim($user->timetable_username);
        $lecturerRecord = TimetableLecturer::where('username', $username)->first();

        if (! $lecturerRecord) {
            return $this->emptyData($user, noLocalRecord: true, q: $q, status: $status);
        }

        $claims = $this->claimsWithRejectionInfo($user, $q, $status);
        $paidThisYear = $this->paidThisYear($user);

        $refreshFailed = false;

        try {
            $sessions = $this->client->getLecturerSessions($lecturerRecord->username, $fresh);
        } catch (TimetableRefreshFailedException) {
            $refreshFailed = true;
            $sessions = $this->client->cachedSessionsOnly($lecturerRecord->username);
        }

        $department = $lecturerRecord->department_code
            ? Department::where('code', $lecturerRecord->department_code)->first()
            : null;

        $school = $department?->school_code
            ? School::where('code', $department->school_code)->first()
            : null;

        return new LecturerDashboardData(
            user: $user,
            notLinked: false,
            noLocalRecord: false,
            refreshFailed: $refreshFailed,
            sessions: $sessions,
            sessionsByDay: $this->groupByDay($sessions),
            weeklyHours: (float) $sessions->sum('hours'),
            claims: $claims,
            pendingClaimValue: $this->pendingClaimValue($user),
            paidThisYearTotal: $paidThisYear['total'],
            paidThisYearCount: $paidThisYear['count'],
            departmentName: $department?->name,
            schoolName: $school?->name,
            qualificationLabel: $this->qualificationLabel($user->qualification),
            ratePerHour: $this->currentRatePerHour($user->qualification),
            modulesAssigned: $this->modulesAssigned($lecturerRecord),
            lastFetchedAt: $this->client->lastFetchedAt($lecturerRecord->username),
        );
    }

    protected function emptyData(User $user, bool $notLinked = false, bool $noLocalRecord = false, string $q = '', string $status = 'all'): LecturerDashboardData
    {
        $claims = $this->claimsWithRejectionInfo($user, $q, $status);
        $paidThisYear = $this->paidThisYear($user);

        return new LecturerDashboardData(
            user: $user,
            notLinked: $notLinked,
            noLocalRecord: $noLocalRecord,
            refreshFailed: false,
            sessions: collect(),
            sessionsByDay: collect(),
            weeklyHours: 0.0,
            claims: $claims,
            pendingClaimValue: $this->pendingClaimValue($user),
            paidThisYearTotal: $paidThisYear['total'],
            paidThisYearCount: $paidThisYear['count'],
            departmentName: null,
            schoolName: null,
            qualificationLabel: $this->qualificationLabel($user->qualification),
            ratePerHour: $this->currentRatePerHour($user->qualification),
            modulesAssigned: collect(),
            lastFetchedAt: null,
        );
    }

    /**
     * The combined total_amount of every claim still moving through
     * approval: submitted but not yet paid. Read from each claim's own
     * stored total, never recalculated here, and never narrowed by the
     * list's search or filter.
     */
    protected function pendingClaimValue(User $user): float
    {
        return (float) $user->claims()
            ->whereIn('status', [ClaimStatus::Submitted, ClaimStatus::HodApproved, ClaimStatus::DeanApproved])
            ->sum('total_amount');
    }

    /**
     * @return array{total: float, count: int}
     */
    protected function paidThisYear(User $user): array
    {
        $paid = $user->claims()
            ->where('status', ClaimStatus::Paid)
            ->whereYear('paid_at', now()->year)
            ->selectRaw('count(*) as total, sum(total_amount) as amount')
            ->first();

        return ['total' => (float) ($paid->amount ?? 0), 'count' => (int) ($paid->total ?? 0)];
    }

    /**
     * The lecturer's claims for the list: searched on reference and period,
     * filtered by status, paged, each carrying its most recent rejection
     * (if any) eager-loaded so the page shows why a claim was returned
     * without a query per row.
     */
    protected function claimsWithRejectionInfo(User $user, string $q = '', string $status = 'all'): LengthAwarePaginator
    {
        return $user->claims()
            ->searchOwn($q)
            ->when($status !== 'all', fn ($query) => match ($status) {
                'draft' => $query->where('status', ClaimStatus::Draft),
                'submitted' => $query->where('status', ClaimStatus::Submitted),
                'in_approval' => $query->whereIn('status', [ClaimStatus::HodApproved, ClaimStatus::DeanApproved]),
                'paid' => $query->where('status', ClaimStatus::Paid),
                'rejected' => $query->where('status', ClaimStatus::Rejected),
                default => $query,
            })
            ->with(['approvals' => fn ($query) => $query
                ->where('decision', ApprovalDecision::Rejected)
                ->orderByDesc('decided_at')
                ->with('approver'),
            ])
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();
    }

    /**
     * The rate currently applicable to the lecturer's qualification — same
     * resolution the claim builder uses (HourlyRate::resolveFor), so the
     * dashboard and a claim never disagree about what the rate is. Null,
     * not zero, when nothing resolves — the view falls back to "Not set yet".
     */
    protected function currentRatePerHour(?Qualification $qualification): ?string
    {
        if (! $qualification) {
            return null;
        }

        return HourlyRate::resolveFor($qualification, now())?->rate_per_hour;
    }

    /**
     * Sessions sorted by day-of-week then time, grouped under each day name.
     *
     * The API's day casing/whitespace is inconsistent (mirrors the same
     * quirk ClaimSessionExpander::WEEKDAYS works around), so raw values are
     * normalized before both the sort lookup and the group key — otherwise
     * an unmatched variant silently falls to the end of the week, and the
     * same weekday can split into two separate groups.
     */
    protected function groupByDay(Collection $sessions): Collection
    {
        return $sessions
            ->map(fn ($session) => [...$session, 'day' => $this->normalizeDayName($session['day'] ?? null)])
            ->sortBy(fn ($session) => sprintf(
                '%d-%s',
                self::DAY_ORDER[strtolower($session['day'] ?? '')] ?? 8,
                $session['time'] ?? ''
            ))
            ->groupBy(fn ($session) => $session['day'] ?? 'Unscheduled');
    }

    protected function normalizeDayName(?string $day): ?string
    {
        $day = trim((string) $day);

        return $day === '' ? null : ucfirst(strtolower($day));
    }

    /**
     * The lecturer's assigned modules (from their own record, not sessions —
     * so a module with no scheduled sessions yet still shows up), with full
     * names resolved from the local modules reference table where possible.
     */
    protected function modulesAssigned(TimetableLecturer $lecturerRecord): Collection
    {
        $rawModules = collect($lecturerRecord->modules ?? [])
            ->filter(fn ($module) => isset($module['module_code']))
            ->unique(fn ($module) => $module['module_code'].'|'.($module['class_code'] ?? ''))
            ->values();

        $moduleCodes = $rawModules->pluck('module_code')->unique();
        $moduleNames = Module::whereIn('code', $moduleCodes)->get()->keyBy('code');

        return $rawModules->map(fn ($module) => [
            'code' => $module['module_code'],
            'name' => $moduleNames->get($module['module_code'])?->name,
            'class_code' => $module['class_code'] ?? null,
        ]);
    }

    protected function qualificationLabel(?Qualification $qualification): ?string
    {
        return $qualification?->label();
    }
}
