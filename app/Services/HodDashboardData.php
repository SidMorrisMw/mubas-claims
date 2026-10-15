<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * Everything the HOD dashboard analytics show, for the HOD's own
 * department only. Amounts and hours are the stored claim totals.
 */
final readonly class HodDashboardData
{
    public function __construct(
        /** @var Collection<int, array{id: int, label: string, claims: int}> semesters that have claims */
        public Collection $semesters,
        /** @var array{id: int, label: string}|null */
        public ?array $selectedSemester,
        /** @var array<string, int> keyed submitted, hod_approved, dean_approved, paid, rejected */
        public array $statusCounts,
        /** @var Collection<int, array{label: string, amount: float}> last six months, oldest first */
        public Collection $monthlyPaid,
        public float $maxMonthlyPaid,
        public ?float $averageDaysToPaid,
        /** @var Collection<int, array{name: string, count: int, oldest_days: int}> */
        public Collection $waitingByLecturer,
    ) {}
}
