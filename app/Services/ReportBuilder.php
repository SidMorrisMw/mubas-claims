<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Reports page and its PDF, for the lecturer, HOD, Dean and Finance.
 * One query service feeds both, so the page and the PDF cannot disagree.
 *
 * Every figure comes from the stored claim totals, scoped by role: a
 * lecturer sees their own claims, a HOD their department, a Dean their
 * school, Finance everything. Drafts are never counted.
 *
 * Filters: a semester (ClaimSemesters grouping, none = all combined), a
 * month, and what the month means. "Month claimed for" matches claims with
 * a confirmed session dated in the month; "Month paid" matches paid claims
 * whose payment fell in the month (Blantyre time). Open-claim sections
 * (waiting lists, the payment backlog) are unpaid by nature, so the month
 * only narrows them on the "claimed for" basis.
 */
class ReportBuilder
{
    public const BACKLOG_BUCKETS = ['0-7 days', '8-14 days', '15+ days'];

    protected const WAITING_LIST_LIMIT = 10;

    /**
     * The amount a claim adds to a headline total, per-lecturer total or
     * per-department total: rejected claims are returned, not owed, so they add nothing.
     */
    protected const COUNTED_AMOUNT = "case when claims.status = 'rejected' then 0 else claims.total_amount end";

    /** A claim waiting longer than this many days is flagged under "Needs attention". */
    protected const ATTENTION_DAYS = 7;

    /** Semester groups of the user's whole scope, worked out once per build. */
    protected ?Collection $semesterGroups = null;

    public function __construct(protected ClaimSemesters $semesters) {}

    public function build(User $user, ReportFilters $filters): ReportData
    {
        $this->semesterGroups = null;

        $body = match ($user->role) {
            UserRole::Lecturer => $this->lecturer($user, $filters),
            UserRole::Hod => $this->hod($user, $filters),
            UserRole::Dean => $this->dean($user, $filters),
            UserRole::Finance => $this->finance($user, $filters),
            default => abort(403),
        };

        return new ReportData(
            role: $user->role->value,
            title: $user->role->label().' report',
            scope: $this->scopeLabel($user),
            filterSummary: $this->filterSummary($user, $filters),
            body: $body,
            generatedAt: now()->timezone(ClaimDay::TIMEZONE),
            filterSentence: $this->filterSentence($filters),
            paidBasis: $filters->paidBasis(),
            monthChosen: $filters->month !== null,
        );
    }

    /** The active month filter in plain words, for the top of the page and the PDF header. */
    protected function filterSentence(ReportFilters $f): string
    {
        if ($f->month === null) {
            return 'Showing claims from all months.';
        }

        $month = Carbon::parse($f->month.'-01')->format('F Y');

        return $f->paidBasis()
            ? "Showing claims paid in {$month}."
            : "Showing claims claimed for {$month}.";
    }

    /**
     * What the filter form offers this user.
     *
     * @return array{semesters: Collection<int, array{id: int, label: string}>, departments: Collection<string, string>, hasDepartment: bool}
     */
    public function options(User $user): array
    {
        $this->semesterGroups = null;

        return [
            'semesters' => $this->groups($user)->map(fn ($s) => ['id' => $s['id'], 'label' => $s['label']])->values(),
            'departments' => $this->departmentChoices($user),
            'hasDepartment' => $this->hasDepartmentFilter($user),
        ];
    }

    public function hasDepartmentFilter(User $user): bool
    {
        return in_array($user->role, [UserRole::Dean, UserRole::Finance], true);
    }

    // Lecturer

    /** @return array<string, mixed> */
    protected function lecturer(User $user, ReportFilters $f): array
    {
        $claims = $this->scope($user, $f)
            ->with('paymentApproval')
            ->select('claims.*')
            ->orderByDesc('claims.period_start')
            ->orderByDesc('claims.id')
            ->get();

        $paid = $claims->where('status', ClaimStatus::Paid);
        $pending = $claims->whereIn('status', [ClaimStatus::Submitted, ClaimStatus::HodApproved, ClaimStatus::DeanApproved]);

        $last = $paid->filter(fn (Claim $c) => $c->paid_at)->sortByDesc(fn (Claim $c) => $c->paid_at->getTimestamp())->first();

        return [
            'attention' => $this->lecturerAttention($claims, $pending),
            'paid_amount' => (float) $paid->sum('total_amount'),
            'pending_amount' => (float) $pending->sum('total_amount'),
            'average_days_to_paid' => $this->averageDaysToPaid($paid),
            'average_days_to_paid_count' => $this->averageDaysToPaidCount($paid),
            'last_payment' => $last ? [
                'amount' => (float) $last->total_amount,
                'paid_on' => $last->paid_at->timezone(ClaimDay::TIMEZONE)->format('j M Y'),
                'payment_reference' => $last->paymentReference(),
            ] : null,
            'by_status' => $this->statusRows($claims->groupBy(fn (Claim $c) => $c->status->value)->map->count()),
            'paid_by_month' => $this->paidByMonth($paid),
            'claims' => $claims->map(fn (Claim $c) => [
                'reference' => (string) $c->reference,
                'period' => (string) ($c->period_label ?? $c->period_start->format('M Y')),
                'status' => $c->status->label(),
                'hours' => (float) $c->total_hours,
                'amount' => (float) $c->total_amount,
                'paid_on' => $c->paid_at?->timezone(ClaimDay::TIMEZONE)->format('j M Y'),
                'payment_reference' => $c->paymentReference(),
            ])->values(),
        ];
    }

    /**
     * @param  Collection<int, Claim>  $claims
     * @param  Collection<int, Claim>  $pending
     * @return list<string>
     */
    protected function lecturerAttention(Collection $claims, Collection $pending): array
    {
        $notes = [];
        $oldest = $pending->filter(fn (Claim $c) => $c->submitted_at)->sortBy(fn (Claim $c) => $c->submitted_at->getTimestamp())->first();

        if ($oldest && ($days = $this->daysSince($oldest->submitted_at)) > self::ATTENTION_DAYS) {
            $notes[] = "Your oldest unpaid claim, {$oldest->reference}, has been waiting ".Days::label($days).".";
        }

        $returned = $claims->where('status', ClaimStatus::Rejected)->whereNull('archived_at')->count();

        if ($returned > 0) {
            $notes[] = $returned === 1
                ? 'One claim was returned for changes. Fix it and submit it again.'
                : "{$returned} claims were returned for changes. Fix them and submit them again.";
        }

        return $notes;
    }

    /**
     * Claims currently returned to lecturers and not removed from their list.
     */
    protected function returnedCount(User $user, ReportFilters $f): int
    {
        return $this->scope($user, $f)->where('claims.status', ClaimStatus::Rejected->value)->whereNull('claims.archived_at')->count();
    }

    /**
     * @param  Collection<int, array{reference: string, lecturer: string, days: int}>  $waiting  oldest first
     * @return list<string>
     */
    protected function approverAttention(Collection $waiting, string $who, int $returned): array
    {
        $notes = [];
        $oldest = $waiting->first();

        if ($oldest && $oldest['days'] > self::ATTENTION_DAYS) {
            $notes[] = "Claim {$oldest['reference']} from {$oldest['lecturer']} has been waiting for {$who} for ".Days::label($oldest['days']).".";
        }

        if ($returned > 0) {
            $notes[] = $returned === 1
                ? 'One claim is returned to its lecturer and not submitted again yet.'
                : "{$returned} claims are returned to their lecturers and not submitted again yet.";
        }

        return $notes;
    }

    /**
     * Claims and amount for the chosen month against the month before it,
     * or null when no month is chosen or nothing was claimed before.
     *
     * @return ?array{label: string, claims: array{current: int, previous: int}, amount: array{current: float, previous: float}}
     */
    protected function change(User $user, ReportFilters $f, int $claims, float $amount): ?array
    {
        $previous = $f->previousMonth();

        if ($previous === null) {
            return null;
        }

        $row = $this->scope($user, $previous)->toBase()
            ->selectRaw('count(*) as claims, coalesce(sum('.self::COUNTED_AMOUNT.'), 0) as amount')
            ->first();

        if ($row === null || (int) $row->claims === 0) {
            return null;
        }

        return [
            'label' => Carbon::parse($previous->month.'-01')->format('F Y'),
            'claims' => ['current' => $claims, 'previous' => (int) $row->claims],
            'amount' => ['current' => $amount, 'previous' => (float) $row->amount],
        ];
    }

    // HOD

    /** @return array<string, mixed> */
    protected function hod(User $user, ReportFilters $f): array
    {
        $waiting = $this->scope($user, $f, open: true)
            ->where('claims.status', ClaimStatus::Submitted->value)
            ->wherePendingAt(ApprovalStage::Hod)
            ->with('lecturer')
            ->select('claims.*')
            ->get()
            ->map(fn (Claim $c) => [
                'reference' => (string) $c->reference,
                'lecturer' => $c->lecturer->name,
                'amount' => (float) $c->total_amount,
                'days' => $this->daysSince($c->submitted_at),
                'id' => $c->id,
            ])
            ->sortBy([['days', 'desc'], ['id', 'asc']])->values();

        $perLecturer = $this->scope($user, $f)->toBase()
            ->selectRaw('users.name as lecturer, users.id as lecturer_id, claims.status as status, count(*) as total, sum(claims.total_hours) as hours, sum(claims.total_amount) as amount')
            ->groupBy('users.id', 'users.name', 'claims.status')
            ->get()
            ->groupBy('lecturer_id')
            ->map(fn (Collection $rows) => [
                'lecturer' => $rows->first()->lecturer,
                'claims' => (int) $rows->sum('total'),
                'hours' => (float) $rows->sum('hours'),
                'amount' => (float) $this->countedRows($rows)->sum('amount'),
                'statuses' => $this->orderedStatuses($rows)->map(fn ($row) => [
                    'status' => ClaimStatus::from($row->status)->label(),
                    'claims' => (int) $row->total,
                    'hours' => (float) $row->hours,
                    'amount' => (float) $row->amount,
                ])->values(),
            ])
            ->sortBy('lecturer', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $paid = $this->scope($user, $f)
            ->where('claims.status', ClaimStatus::Paid->value)
            ->select('claims.*')
            ->get();

        $rejections = ClaimApproval::query()
            ->where('decision', ApprovalDecision::Rejected->value)
            ->whereIn('claim_id', $this->scope($user, $f)->select('claims.id'))
            ->with(['claim.lecturer'])
            ->orderByDesc('decided_at')->orderByDesc('id')
            ->get();

        $stageAverages = $this->stageAverages($this->scope($user, $f));
        $totalClaims = (int) $perLecturer->sum('claims');
        $totalAmount = (float) $perLecturer->sum('amount');

        return [
            'attention' => $this->approverAttention($waiting, 'you', $this->returnedCount($user, $f)),
            'change' => $this->change($user, $f, $totalClaims, $totalAmount),
            'stage_days' => $stageAverages['days'],
            'stage_days_claims' => $stageAverages['claims'],
            'waiting' => $waiting,
            'waiting_amount' => (float) $waiting->sum('amount'),
            'waiting_by_lecturer' => $waiting->groupBy('lecturer')
                ->map(fn (Collection $rows, string $name) => ['lecturer' => $name, 'claims' => $rows->count(), 'oldest_days' => (int) $rows->max('days')])
                ->sortBy([['oldest_days', 'desc'], ['lecturer', 'asc']])->values(),
            'by_status' => $this->statusRows($this->statusCounts($this->scope($user, $f))),
            'average_days_to_paid' => $this->averageDaysToPaid($paid),
            'average_days_to_paid_count' => $this->averageDaysToPaidCount($paid),
            'open_note' => $this->openNote($f),
            'paid_by_month' => $this->paidByMonth($paid),
            'per_lecturer' => $perLecturer,
            'totals' => [
                'claims' => (int) $perLecturer->sum('claims'),
                'hours' => (float) $perLecturer->sum('hours'),
                'amount' => (float) $perLecturer->sum('amount'),
            ],
            'rejection_count' => $rejections->count(),
            // The reasons are shown only where one was actually stored.
            'rejections' => $rejections->filter(fn (ClaimApproval $a) => filled($a->comment))->map(fn (ClaimApproval $a) => [
                'reference' => (string) $a->claim->reference,
                'lecturer' => $a->claim->lecturer->name,
                'stage' => $a->stage->label(),
                'date' => $a->decided_at?->timezone(ClaimDay::TIMEZONE)->format('j M Y'),
                'reason' => (string) $a->comment,
            ])->values(),
        ];
    }

    // Dean

    /** @return array<string, mixed> */
    protected function dean(User $user, ReportFilters $f): array
    {
        $open = $this->statusCounts($this->scope($user, $f, open: true)
            ->whereIn('claims.status', [ClaimStatus::Submitted->value, ClaimStatus::HodApproved->value, ClaimStatus::DeanApproved->value]));
        $paid = $this->statusCounts($this->scope($user, $f)->where('claims.status', ClaimStatus::Paid->value));

        $oldest = $this->scope($user, $f, open: true)
            ->where('claims.status', ClaimStatus::HodApproved->value)
            ->wherePendingAt(ApprovalStage::Dean)
            ->with('lecturer')
            ->select('claims.*')
            ->addSelect(DB::raw($this->approvedAtSql(ApprovalStage::Hod).' as hod_approved_at'))
            ->get()
            ->map(fn (Claim $c) => [
                'reference' => (string) $c->reference,
                'lecturer' => $c->lecturer->name,
                'department' => $this->departmentLabel($c->lecturer->department_code),
                'amount' => (float) $c->total_amount,
                'days' => $this->daysSince($c->getAttribute('hod_approved_at') ?? $c->submitted_at),
                'id' => $c->id,
            ])
            ->sortBy([['days', 'desc'], ['id', 'asc']])->values();

        $departments = $this->departmentRows($this->scope($user, $f));

        $committed = $this->scope($user, $f, open: true)
            ->where('claims.status', ClaimStatus::DeanApproved->value)
            ->toBase()
            ->selectRaw('users.department_code as dept, sum(claims.total_amount) as amount')
            ->groupBy('users.department_code')
            ->get()
            ->map(fn ($row) => ['department' => $this->departmentLabel($row->dept), 'amount' => (float) $row->amount])
            ->sortBy('department', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $paidClaims = $this->scope($user, $f)->where('claims.status', ClaimStatus::Paid->value)->select('claims.*')->get();

        $stageAverages = $this->stageAverages($this->scope($user, $f));

        $departmentTotals = [
            'claims' => (int) $departments->sum('claims'),
            'hours' => (float) $departments->sum('hours'),
            'amount' => (float) $departments->sum('amount'),
        ];

        return [
            'attention' => $this->approverAttention($oldest, 'you', $this->returnedCount($user, $f)),
            'change' => $this->change($user, $f, $departmentTotals['claims'], $departmentTotals['amount']),
            'rejection_count' => ClaimApproval::query()
                ->where('decision', ApprovalDecision::Rejected->value)
                ->whereIn('claim_id', $this->scope($user, $f)->select('claims.id'))
                ->count(),
            'waiting_amount' => (float) $oldest->sum('amount'),
            'stages' => [
                'With the HOD' => $open->get('submitted', 0),
                'With the Dean' => $open->get('hod_approved', 0),
                'With Finance' => $open->get('dean_approved', 0),
                'Paid' => $paid->get('paid', 0),
            ],
            'waiting_total' => $oldest->count(),
            'oldest' => $oldest->take(self::WAITING_LIST_LIMIT)->values(),
            'stage_days' => $stageAverages['days'],
            'stage_days_claims' => $stageAverages['claims'],
            'open_note' => $this->openNote($f),
            'committed' => $committed,
            'committed_total' => (float) $committed->sum('amount'),
            'hours_by_type' => $this->hoursByType($this->scope($user, $f)),
            'paid_by_month' => $this->paidByMonth($paidClaims),
            'departments' => $departments,
            'totals' => [
                'claims' => (int) $departments->sum('claims'),
                'hours' => (float) $departments->sum('hours'),
                'amount' => (float) $departments->sum('amount'),
            ],
        ];
    }

    // Finance

    /** @return array<string, mixed> */
    protected function finance(User $user, ReportFilters $f): array
    {
        $backlog = $this->scope($user, $f, open: true)
            ->where('claims.status', ClaimStatus::DeanApproved->value)
            ->wherePendingAt(ApprovalStage::Finance)
            ->with('lecturer')
            ->select('claims.*')
            ->addSelect(DB::raw($this->approvedAtSql(ApprovalStage::Dean).' as dean_approved_at'))
            ->get()
            ->map(fn (Claim $c) => [
                'reference' => (string) $c->reference,
                'lecturer' => $c->lecturer->name,
                'department' => $this->departmentLabel($c->lecturer->department_code),
                'amount' => (float) $c->total_amount,
                'days' => $this->daysSince($c->getAttribute('dean_approved_at') ?? $c->submitted_at),
                'id' => $c->id,
            ])
            ->sortBy([['days', 'desc'], ['id', 'asc']])->values();

        $buckets = collect(self::BACKLOG_BUCKETS)->mapWithKeys(fn (string $label) => [$label => ['count' => 0, 'amount' => 0.0]])->all();

        foreach ($backlog as $row) {
            $label = $row['days'] <= 7 ? self::BACKLOG_BUCKETS[0] : ($row['days'] <= 14 ? self::BACKLOG_BUCKETS[1] : self::BACKLOG_BUCKETS[2]);
            $buckets[$label] = ['count' => $buckets[$label]['count'] + 1, 'amount' => $buckets[$label]['amount'] + $row['amount']];
        }

        $paidClaims = $this->scope($user, $f)
            ->where('claims.status', ClaimStatus::Paid->value)
            ->with(['lecturer', 'paymentApproval'])
            ->select('claims.*')
            ->orderBy('claims.paid_at')->orderBy('claims.id')
            ->get();

        $byDepartment = $paidClaims
            ->groupBy(fn (Claim $c) => (string) $c->lecturer->department_code)
            ->map(fn (Collection $g, string $code) => [
                'department' => $this->departmentLabel($code),
                'count' => $g->count(),
                'amount' => (float) $g->sum('total_amount'),
            ])
            ->sortBy('department', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $overdue = $backlog->filter(fn (array $row) => $row['days'] > self::ATTENTION_DAYS);
        $attention = [];

        if ($overdue->isNotEmpty()) {
            $oldest = $backlog->first();
            $attention[] = $overdue->count().' '.($overdue->count() === 1 ? 'claim worth' : 'claims worth').' MWK '.number_format((float) $overdue->sum('amount'), 2)
                ." {$this->waitedPhrase($overdue->count())} more than ".self::ATTENTION_DAYS." days for payment. The oldest is {$oldest['reference']}, ".Days::label($oldest['days']).".";
        }

        return [
            'attention' => $attention,
            'open_note' => $this->openNote($f),
            'backlog_count' => $backlog->count(),
            'backlog_amount' => (float) $backlog->sum('amount'),
            'buckets' => $buckets,
            'backlog' => $backlog,
            'paid_count' => $paidClaims->count(),
            'paid_amount' => (float) $paidClaims->sum('total_amount'),
            'paid_by_month' => $this->paidByMonth($paidClaims),
            'paid_by_department' => $byDepartment,
            'reconciliation' => $paidClaims->map(fn (Claim $c) => [
                'payment_reference' => $c->paymentReference(),
                'paid_on' => $c->paid_at?->timezone(ClaimDay::TIMEZONE)->format('j M Y'),
                'lecturer' => $c->lecturer->name,
                'amount' => (float) $c->total_amount,
            ])->values(),
        ];
    }

    // Scoping

    /**
     * The user's claims, never drafts. The department filter is added on
     * top of the role scope, so it can only narrow it.
     */
    protected function base(User $user, ?ReportFilters $f): Builder
    {
        $query = Claim::query()
            ->join('users', 'users.id', '=', 'claims.lecturer_id')
            ->where('claims.status', '!=', ClaimStatus::Draft->value);

        match ($user->role) {
            UserRole::Lecturer => $query->where('claims.lecturer_id', $user->id)->visibleToLecturer(),
            UserRole::Hod => $query->where('users.department_code', $user->department_code),
            UserRole::Dean => $query->whereIn('users.department_code', $this->schoolCodes($user) ?: ['']),
            UserRole::Finance => $query,
            default => abort(403),
        };

        // Only a department the user may see counts, so an outside code is ignored, not an empty report.
        if ($f?->department !== null && $this->departmentChoices($user)->has($f->department)) {
            $query->where('users.department_code', $f->department);
        }

        return $query;
    }

    /** @return Collection<int, array<string, mixed>> */
    protected function groups(User $user): Collection
    {
        return $this->semesterGroups ??= $this->semesters->withClaims($this->base($user, null));
    }

    /**
     * The base scope with the semester and month applied. $open is for
     * sections about unpaid claims, which a "Month paid" filter must not
     * empty.
     */
    protected function scope(User $user, ReportFilters $f, bool $open = false): Builder
    {
        $query = $this->base($user, $f);

        if ($f->semester !== null && ($group = $this->groups($user)->firstWhere('id', $f->semester))) {
            $query->whereIn('claims.id', $group['claim_ids']);
        }

        if ($f->month !== null && ! ($open && $f->paidBasis())) {
            if ($f->paidBasis()) {
                $query->where('claims.status', ClaimStatus::Paid->value)
                    ->where('claims.paid_at', '>=', $f->monthStartUtc())
                    ->where('claims.paid_at', '<', $f->monthEndUtc());
            } else {
                $next = Carbon::parse($f->monthFirstDay())->addMonth()->toDateString();

                $query->whereExists(fn ($sub) => $sub->selectRaw('1')->from('claim_sessions as s')
                    ->whereColumn('s.claim_id', 'claims.id')
                    ->where('s.confirmed', true)
                    ->where('s.session_date', '>=', $f->monthFirstDay())
                    ->where('s.session_date', '<', $next));
            }
        }

        return $query;
    }

    // Helpers

    /** @return array<int, string> */
    protected function schoolCodes(User $dean): array
    {
        return $dean->school_code === null ? [] : Department::where('school_code', $dean->school_code)->pluck('code')->all();
    }

    /** @return Collection<string, string> code => "Full name (CODE)" */
    protected function departmentChoices(User $user): Collection
    {
        if (! $this->hasDepartmentFilter($user)) {
            return collect();
        }

        $query = Department::query()->orderBy('name');

        if ($user->role === UserRole::Dean) {
            $query->where('school_code', $user->school_code ?? '');
        }

        return $query->get()->mapWithKeys(fn (Department $d) => [$d->code => $this->departmentLabel($d->code)]);
    }

    protected function departmentLabel(?string $code): string
    {
        if ($code === null || $code === '') {
            return 'No department';
        }

        $name = Department::where('code', $code)->value('name');

        return $name ? "{$name} ({$code})" : $code;
    }

    /**
     * Claims, hours and amount per department.
     *
     * @return Collection<int, array{department: string, claims: int, hours: float, amount: float}>
     */
    protected function departmentRows(Builder $claims): Collection
    {
        return $claims->toBase()
            ->selectRaw('users.department_code as dept, count(*) as total, sum(claims.total_hours) as hours, sum('.self::COUNTED_AMOUNT.') as amount')
            ->groupBy('users.department_code')
            ->get()
            ->map(fn ($row) => [
                'department' => $this->departmentLabel($row->dept),
                'claims' => (int) $row->total,
                'hours' => (float) $row->hours,
                'amount' => (float) $row->amount,
            ])
            ->sortBy('department', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** @return Collection<string, int> status value => claims */
    protected function statusCounts(Builder $claims): Collection
    {
        return $claims->toBase()
            ->selectRaw('claims.status as status, count(*) as total')
            ->groupBy('claims.status')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->status => (int) $row->total]);
    }

    /**
     * Counts in pipeline order, only for statuses that occur.
     *
     * @param  Collection<string, int>  $counts
     * @return Collection<int, array{status: string, claims: int}>
     */
    protected function statusRows(Collection $counts): Collection
    {
        return collect(ClaimStatus::cases())
            ->filter(fn (ClaimStatus $s) => $counts->get($s->value, 0) > 0)
            ->map(fn (ClaimStatus $s) => ['status' => $s->label(), 'claims' => $counts->get($s->value)])
            ->values();
    }

    /** Per-status rows without the rejected one, for sums that leave rejected claims out. */
    protected function countedRows(Collection $rows): Collection
    {
        return $rows->reject(fn ($row) => $row->status === ClaimStatus::Rejected->value);
    }

    protected function orderedStatuses(Collection $rows): Collection
    {
        $order = collect(ClaimStatus::cases())->map->value->flip();

        return $rows->sortBy(fn ($row) => $order[$row->status] ?? 99);
    }

    /**
     * Average days from submission to payment over paid claims, or null.
     *
     * @param  Collection<int, Claim>  $paid
     */
    protected function averageDaysToPaid(Collection $paid): ?float
    {
        $days = $this->daysToPaid($paid);

        return $days->isEmpty() ? null : round((float) $days->avg(), 1);
    }

    /** How many claims averageDaysToPaid() is based on. */
    protected function averageDaysToPaidCount(Collection $paid): int
    {
        return $this->daysToPaid($paid)->count();
    }

    /**
     * Days from submission to payment for each paid claim that has both
     * dates. A payment dated before its submission is bad data and is left out.
     *
     * @param  Collection<int, Claim>  $paid
     * @return Collection<int, float>
     */
    protected function daysToPaid(Collection $paid): Collection
    {
        return $paid->filter(fn (Claim $c) => $c->paid_at && $c->submitted_at)
            ->map(fn (Claim $c) => ($c->paid_at->getTimestamp() - $c->submitted_at->getTimestamp()) / 86400)
            ->filter(fn (float $days) => $days >= 0)
            ->values();
    }

    /**
     * Paid claims by the Blantyre month they were paid in, oldest first.
     *
     * @param  Collection<int, Claim>  $paid
     * @return Collection<int, array{month: string, count: int, amount: float}>
     */
    protected function paidByMonth(Collection $paid): Collection
    {
        return $paid->filter(fn (Claim $c) => $c->paid_at)
            ->groupBy(fn (Claim $c) => $c->paid_at->copy()->timezone(ClaimDay::TIMEZONE)->format('Y-m'))
            ->sortKeys()
            ->map(fn (Collection $g, string $month) => [
                'month' => Carbon::parse($month.'-01')->format('F Y'),
                'count' => $g->count(),
                'amount' => (float) $g->sum('total_amount'),
            ])->values();
    }

    /**
     * Hours by duty type over the confirmed rows of the given claims.
     * Teaching, ODeL, invigilation and other duties are their stored row
     * hours; marking is each claim's scripts over its own frozen
     * scripts-per-hour, rounded once per claim (a legacy claim keeps its
     * stored marking hours).
     *
     * @return array<string, float> teaching, marking, invigilation, odel, other
     */
    protected function hoursByType(Builder $claims): array
    {
        $rows = fn () => DB::table('claim_sessions as s')
            ->join('claims as c', 'c.id', '=', 's.claim_id')
            ->whereIn('c.id', (clone $claims)->select('claims.id'))
            ->where('s.confirmed', true);

        $type = "CASE
            WHEN s.is_odel = 1 THEN 'odel'
            WHEN s.source = 'timetable' THEN 'teaching'
            WHEN s.activity_type = 'invigilation' THEN 'invigilation'
            WHEN s.activity_type = 'marking' THEN 'marking'
            ELSE 'other' END";

        $hours = ['teaching' => 0.0, 'marking' => 0.0, 'invigilation' => 0.0, 'odel' => 0.0, 'other' => 0.0];

        $rows()
            ->where(fn ($q) => $q->where('s.activity_type', '!=', 'marking')->orWhereNull('c.scripts_per_hour_snapshot')->orWhere('s.is_odel', 1))
            ->selectRaw("{$type} as type, sum(s.hours) as hours")
            ->groupBy(DB::raw($type))
            ->get()
            ->each(function ($row) use (&$hours) {
                $hours[$row->type] += (float) $row->hours;
            });

        // Script-paid marking: scripts summed per claim, the rule applied to each total.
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
     * Average days a claim spent at each stage: submission to the HOD's
     * approval, then to the Dean's, then to payment. A claim counts toward
     * a stage only if it has both ends of it; null when none do.
     *
     * @return array{days: array<string, float|null>, claims: array<string, int>}
     */
    protected function stageAverages(Builder $claims): array
    {
        $rows = (clone $claims)->get(['claims.id', 'claims.submitted_at', 'claims.paid_at']);

        $decided = ClaimApproval::query()
            ->whereIn('claim_id', (clone $claims)->select('claims.id'))
            ->where('decision', ApprovalDecision::Approved->value)
            ->whereNotNull('decided_at')
            ->get(['claim_id', 'stage', 'decided_at'])
            ->groupBy('claim_id')
            ->map(fn (Collection $g) => $g->groupBy(fn ($a) => $a->stage->value)->map(fn (Collection $s) => $s->max('decided_at')));

        $average = function (callable $pair) use ($rows, $decided) {
            $days = $rows->map(function ($claim) use ($pair, $decided) {
                [$from, $to] = $pair($claim, $decided->get($claim->id, collect()));

                $taken = $from && $to ? ($to->getTimestamp() - $from->getTimestamp()) / 86400 : null;

                return $taken !== null && $taken >= 0 ? $taken : null;
            })->filter(fn ($d) => $d !== null);

            return ['days' => $days->isEmpty() ? null : round((float) $days->avg(), 1), 'claims' => $days->count()];
        };

        $stages = [
            'HOD' => $average(fn ($c, $d) => [$c->submitted_at, $d->get('hod')]),
            'Dean' => $average(fn ($c, $d) => [$d->get('hod'), $d->get('dean')]),
            'Finance' => $average(fn ($c, $d) => [$d->get('dean'), $c->paid_at]),
        ];

        return [
            'days' => array_map(fn (array $stage) => $stage['days'], $stages),
            'claims' => array_map(fn (array $stage) => $stage['claims'], $stages),
        ];
    }

    protected function waitedPhrase(int $count): string
    {
        return $count === 1 ? 'has waited' : 'have waited';
    }

    /**
     * Whether the open-claim sections (waiting lists, backlog) ignore the
     * month: they do when "Filter by" is month paid, since unpaid claims
     * have no payment month.
     */
    protected function openNote(ReportFilters $f): bool
    {
        return $f->month !== null && $f->paidBasis();
    }

    protected function approvedAtSql(ApprovalStage $stage): string
    {
        return "(select max(a.decided_at) from claim_approvals a where a.claim_id = claims.id and a.stage = '{$stage->value}' and a.decision = 'approved')";
    }

    protected function daysSince(mixed $moment): int
    {
        if ($moment === null) {
            return 0;
        }

        return max(0, (int) floor((now()->getTimestamp() - Carbon::parse($moment)->getTimestamp()) / 86400));
    }

    /** @return array<string, string> */
    protected function filterSummary(User $user, ReportFilters $f): array
    {
        $semester = $f->semester !== null ? $this->groups($user)->firstWhere('id', $f->semester) : null;

        $summary = [
            'Semester' => $semester['label'] ?? 'All semesters',
            'Month' => $f->month ? Carbon::parse($f->month.'-01')->format('F Y') : 'All months',
            'Filter by' => $f->paidBasis() ? 'Month paid' : 'Month claimed for',
        ];

        if ($this->hasDepartmentFilter($user)) {
            $summary['Department'] = $f->department !== null && $this->departmentChoices($user)->has($f->department)
                ? $this->departmentLabel($f->department)
                : 'All departments';
        }

        return $summary;
    }

    protected function scopeLabel(User $user): string
    {
        return match ($user->role) {
            UserRole::Lecturer => 'Own claims: '.$user->name,
            UserRole::Hod => 'Department: '.$this->departmentLabel($user->department_code),
            UserRole::Dean => 'School: '.$this->schoolLabel($user),
            default => 'All schools and departments',
        };
    }

    protected function schoolLabel(User $dean): string
    {
        $school = $dean->school_code ? School::where('code', $dean->school_code)->first() : null;

        return $school ? "{$school->name} ({$school->code})" : (string) ($dean->school_code ?? 'No school');
    }
}
