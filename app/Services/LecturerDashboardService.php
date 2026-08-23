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
        'Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3, 'Thursday' => 4,
        'Friday' => 5, 'Saturday' => 6, 'Sunday' => 7,
    ];

    public function __construct(protected TimetableApiClient $client) {}

    public function build(User $user, bool $fresh = false): LecturerDashboardData
    {
        if (! $user->timetable_username) {
            return $this->emptyData($user, notLinked: true);
        }

        $username = trim($user->timetable_username);
        $lecturerRecord = TimetableLecturer::where('username', $username)->first();

        if (! $lecturerRecord) {
            return $this->emptyData($user, noLocalRecord: true);
        }

        $claims = $this->claimsWithRejectionInfo($user);
        $paidThisYear = $this->paidThisYear($claims);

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
            pendingClaimValue: $this->pendingClaimValue($claims),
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

    protected function emptyData(User $user, bool $notLinked = false, bool $noLocalRecord = false): LecturerDashboardData
    {
        $claims = $this->claimsWithRejectionInfo($user);
        $paidThisYear = $this->paidThisYear($claims);

        return new LecturerDashboardData(
            user: $user,
            notLinked: $notLinked,
            noLocalRecord: $noLocalRecord,
            refreshFailed: false,
            sessions: collect(),
            sessionsByDay: collect(),
            weeklyHours: 0.0,
            claims: $claims,
            pendingClaimValue: $this->pendingClaimValue($claims),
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
     * approval — submitted but not yet paid. Read from each claim's own
     * snapshot total (frozen at submission), never recalculated here.
     */
    protected function pendingClaimValue(Collection $claims): float
    {
        return (float) $claims
            ->whereIn('status', [ClaimStatus::Submitted, ClaimStatus::HodApproved, ClaimStatus::DeanApproved])
            ->sum('total_amount');
    }

    /**
     * @return array{total: float, count: int}
     */
    protected function paidThisYear(Collection $claims): array
    {
        $paidThisYear = $claims
            ->where('status', ClaimStatus::Paid)
            ->filter(fn ($claim) => $claim->paid_at?->year === now()->year);

        return [
            'total' => (float) $paidThisYear->sum('total_amount'),
            'count' => $paidThisYear->count(),
        ];
    }

    /**
     * The lecturer's claims, each carrying its most recent rejection (if
     * any) eager-loaded — so the dashboard can show why a claim was
     * returned without an N+1 query per row.
     */
    protected function claimsWithRejectionInfo(User $user): Collection
    {
        return $user->claims()
            ->with(['approvals' => fn ($query) => $query
                ->where('decision', ApprovalDecision::Rejected)
                ->orderByDesc('decided_at')
                ->with('approver'),
            ])
            ->orderByDesc('updated_at')
            ->get();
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
     */
    protected function groupByDay(Collection $sessions): Collection
    {
        return $sessions
            ->sortBy(fn ($session) => sprintf(
                '%d-%s',
                self::DAY_ORDER[$session['day']] ?? 8,
                $session['time'] ?? ''
            ))
            ->groupBy(fn ($session) => $session['day'] ?? 'Unscheduled');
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
