<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * What the Finance summary shows: across every department, from stored
 * claim totals only.
 */
final readonly class FinanceOverviewData
{
    public function __construct(
        public int $awaitingCount,
        public float $awaitingAmount,
        /** @var array{label: string, count: int, amount: float} */
        public array $paidThisMonth,
        /** @var array{label: string, count: int, amount: float} */
        public array $paidLastMonth,
        /** @var Collection<int, array{name: string, awaiting_count: int, awaiting_amount: float, paid_count: int, paid_amount: float}> */
        public Collection $departments,
    ) {}
}
