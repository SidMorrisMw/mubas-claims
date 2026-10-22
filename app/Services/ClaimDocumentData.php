<?php

namespace App\Services;

use App\Models\Claim;
use App\Models\ClaimApproval;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Everything the claim form PDF needs, pre-resolved so the Blade template
 * stays free of queries, disk reads, and date arithmetic. summary carries
 * the same snapshot-sourced totals/rate/bank/qualification/duties/course
 * breakdown the lecturer's own summary page already builds — reused
 * as-is, since a claim eligible for this document is never editable and
 * that builder already guarantees frozen-snapshot values in that state.
 */
final readonly class ClaimDocumentData
{
    /**
     * @param  Collection<int, array{start: Carbon, end: Carbon, days: Collection<int, array{date: Carbon, hours: float}>}>  $weeks  only weeks with entries, only days with a session
     */
    public function __construct(
        public Claim $claim,
        public ClaimSummaryData $summary,
        public ?string $departmentName,
        public Collection $weeks,
        public ?ClaimApproval $hodApproval,
        public ?ClaimApproval $deanApproval,
        public ?ClaimApproval $financeApproval,
        public ?string $hodSignatureDataUri,
        public ?string $deanSignatureDataUri,
        public ?string $financeSignatureDataUri,
        public ?string $lecturerSignatureDataUri,
        public ?string $crestDataUri,
        public ?string $stampText,
        public ?string $qrDataUri,
        /** comfortable, normal or compact: how tightly the form is set for its row count. */
        public string $density,
        /** Whole-semester claims: one standard form section per month (each a ClaimDocumentData). Null otherwise. */
        public ?Collection $sections = null,
        /** Set on a month section: the month it covers. */
        public ?string $sectionLabel = null,
    ) {}
}
