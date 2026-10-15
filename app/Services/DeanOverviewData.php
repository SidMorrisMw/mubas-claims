<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * Everything the Dean's school summary shows, for the Dean's own school
 * only. Amounts and hours are stored claim totals.
 */
final readonly class DeanOverviewData
{
    public function __construct(
        /** @var Collection<int, array{id: int, label: string, claims: int}> semesters that have claims */
        public Collection $semesters,
        /** @var array{id: int, label: string}|null */
        public ?array $selectedSemester,
        /** @var Collection<int, array<string, mixed>> one row per department with claims in the semester */
        public Collection $departments,
        /** @var array{claims: int, hours: float, amount: float} */
        public array $totals,
        /** @var Collection<int, array{name: string, amount: float}> */
        public Collection $committed,
        public float $committedTotal,
        /** @var Collection<int, array{reference: string, lecturer: string, department: string, days: int, overdue: bool}> */
        public Collection $ageing,
        /** @var array<string, float> teaching, marking, invigilation, odel, other */
        public array $hoursByType,
        /** @var Collection<int, array{label: string, amount: float}> */
        public Collection $monthlyPaid,
        public float $maxMonthlyPaid,
    ) {}
}
