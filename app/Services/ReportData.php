<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Everything a report page and its PDF show. Both render this one object,
 * so the figures cannot differ.
 */
final class ReportData
{
    /**
     * @param  array<string, string>  $filterSummary  label => value, as printed in the header
     * @param  array<string, mixed>  $body  the role's own sections
     */
    public function __construct(
        public readonly string $role,
        public readonly string $title,
        public readonly string $scope,
        public readonly array $filterSummary,
        public readonly array $body,
        public readonly Carbon $generatedAt,
        public readonly string $filterSentence = '',
        public readonly bool $paidBasis = false,
        public readonly bool $monthChosen = false,
    ) {}
}
