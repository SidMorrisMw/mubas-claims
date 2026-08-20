<?php

namespace App\Services;

use App\Models\Claim;
use Carbon\CarbonInterface;

/**
 * Produces CLM-{YYYY}-{MM}-{sequence} candidates. Stateless and
 * count-based, not a guarantee of uniqueness on its own — under real
 * concurrency two callers can compute the same candidate from the same
 * count. ClaimSubmissionService is what makes generation collision-safe:
 * it retries with an incrementing $offset against the unique index on
 * claims.reference until a save actually succeeds.
 */
class ClaimReferenceGenerator
{
    public function generate(CarbonInterface $at, int $offset = 0): string
    {
        $prefix = 'CLM-'.$at->format('Y').'-'.$at->format('m').'-';

        $sequence = Claim::query()->where('reference', 'like', $prefix.'%')->count() + 1 + $offset;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
