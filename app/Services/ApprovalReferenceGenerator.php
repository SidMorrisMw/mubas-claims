<?php

namespace App\Services;

use App\Models\ClaimApproval;
use Carbon\CarbonInterface;

/**
 * Produces APR-{YYYY}-{MM}-{sequence} candidates, same shape and same
 * stateless, count-based approach as ClaimReferenceGenerator. Not a
 * uniqueness guarantee on its own, ClaimDecisionService retries with an
 * incrementing $offset against the unique index on claim_approvals.reference
 * until a save actually succeeds.
 */
class ApprovalReferenceGenerator
{
    public function generate(CarbonInterface $at, int $offset = 0): string
    {
        $prefix = 'APR-'.$at->format('Y').'-'.$at->format('m').'-';

        $sequence = ClaimApproval::query()->where('reference', 'like', $prefix.'%')->count() + 1 + $offset;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
