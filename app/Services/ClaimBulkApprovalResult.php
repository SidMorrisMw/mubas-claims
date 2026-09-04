<?php

namespace App\Services;

use App\Models\Claim;
use Illuminate\Support\Collection;

/**
 * @property-read Collection<int, array{claim_id: int, reference: ?string, reason: string}> $failed
 */
final readonly class ClaimBulkApprovalResult
{
    /**
     * @param  Collection<int, Claim>  $succeeded
     * @param  Collection<int, array{claim_id: int, reference: ?string, reason: string}>  $failed
     */
    public function __construct(
        public Collection $succeeded,
        public Collection $failed,
    ) {}

    public function hasFailures(): bool
    {
        return $this->failed->isNotEmpty();
    }
}
