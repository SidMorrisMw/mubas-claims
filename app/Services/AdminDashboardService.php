<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Enums\Qualification;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\User;

/**
 * Read-only counts and setup checks for the admin landing page. Every
 * role and status is filled in with 0 so an empty database renders cleanly.
 */
class AdminDashboardService
{
    public function __construct(protected NonTeachingPeriods $periods) {}

    /**
     * @return array{
     *     users: array<string, int>,
     *     pendingInvites: int,
     *     claims: array<string, int>,
     *     health: list<array{label: string, ok: bool, detail: string, route: string}>,
     * }
     */
    public function build(): array
    {
        $roles = [UserRole::Lecturer, UserRole::Hod, UserRole::Dean, UserRole::Finance];

        $userCounts = User::query()
            ->whereIn('role', array_map(fn (UserRole $r) => $r->value, $roles))
            ->selectRaw('role, count(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $claimCounts = Claim::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'users' => collect($roles)
                ->mapWithKeys(fn (UserRole $r) => [$r->label() => (int) ($userCounts[$r->value] ?? 0)])
                ->all(),
            'pendingInvites' => User::query()
                ->where('role', UserRole::Lecturer->value)
                ->whereNotNull('invited_at')
                ->whereNull('invite_accepted_at')
                ->count(),
            'claims' => collect(ClaimStatus::cases())
                ->mapWithKeys(fn (ClaimStatus $s) => [$s->label() => (int) ($claimCounts[$s->value] ?? 0)])
                ->all(),
            'health' => [
                $this->semesterCheck(),
                $this->ratesCheck(),
                $this->nonTeachingCheck(),
            ],
        ];
    }

    /**
     * "Current" is the semester the timetable API marks active, the same
     * definition TimetableFreshnessPolicy uses.
     *
     * @return array{label: string, ok: bool, detail: string, route: string}
     */
    protected function semesterCheck(): array
    {
        $active = Semester::where('status', 'active')->orderByDesc('start_date')->get();

        return [
            'label' => 'Current semester',
            'ok' => $active->isNotEmpty(),
            'detail' => $active->isNotEmpty() ? $active->map->fullLabel()->unique()->implode(', ') : 'None active',
            'route' => 'admin.semesters.index',
        ];
    }

    /**
     * Uses HourlyRate::resolveFor(), the same lookup claim submission
     * uses, for every qualification that has at least one lecturer.
     *
     * @return array{label: string, ok: bool, detail: string, route: string}
     */
    protected function ratesCheck(): array
    {
        $inUse = User::query()
            ->where('role', UserRole::Lecturer->value)
            ->whereNotNull('qualification')
            ->distinct()
            ->pluck('qualification')
            ->map(fn ($q) => $q instanceof Qualification ? $q : Qualification::tryFrom((string) $q))
            ->filter();

        $missing = $inUse
            ->filter(fn (Qualification $q) => HourlyRate::resolveFor($q, now()) === null)
            ->map(fn (Qualification $q) => $q->label());

        return [
            'label' => 'Hourly rates',
            'ok' => $missing->isEmpty(),
            'detail' => match (true) {
                $missing->isNotEmpty() => 'Missing: '.$missing->implode(', '),
                $inUse->isEmpty() => 'No lecturers yet',
                default => 'Set for every qualification in use',
            },
            'route' => 'admin.rates.index',
        ];
    }

    /**
     * @return array{label: string, ok: bool, detail: string, route: string}
     */
    protected function nonTeachingCheck(): array
    {
        $next = $this->periods->nextUpcoming(now());

        return [
            'label' => 'Next non-teaching day',
            'ok' => $next !== null,
            'detail' => match (true) {
                $next === null => 'None set',
                $next->isSingleDay() => $next->name.', '.$next->start_date->format('d M Y'),
                default => $next->name.', '.$next->start_date->format('d M').' to '.$next->end_date->format('d M Y'),
            },
            'route' => 'admin.periods.index',
        ];
    }
}
