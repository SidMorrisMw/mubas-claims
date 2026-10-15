<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * The "my claims" summary on the lecturer dashboard: this lecturer's own
 * claims only, from stored claim totals.
 */
final readonly class LecturerClaimsOverviewData
{
    public function __construct(
        /** @var array{id: int, label: string}|null */
        public ?array $semester,
        public float $paidThisSemester,
        public int $paidThisSemesterCount,
        public float $waitingAmount,
        public int $waitingCount,
        public int $rejectedCount,
        public int $draftCount,
        /** @var array{amount: float, paid_on: string, reference: ?string}|null */
        public ?array $lastPayment,
        /** @var Collection<int, array{label: string, amount: float}> */
        public Collection $monthlyPaid,
        public float $maxMonthlyPaid,
        /** @var array<string, int> draft, with_hod, with_dean, with_finance, paid, rejected */
        public array $statusCounts,
        /** @var Collection<int, array{period: string, reference: ?string, reason: ?string, by: string, fix_url: string}> */
        public Collection $rejected,
        /** The single draft's own page, when there is exactly one. */
        public ?string $draftUrl = null,
    ) {}
}
