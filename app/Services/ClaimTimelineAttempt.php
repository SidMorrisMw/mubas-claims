<?php

namespace App\Services;

use App\Models\ClaimApproval;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A closed, earlier pass through the approval chain — every decided
 * approval row from that attempt, in order, ending in the rejection that
 * closed it out.
 */
final readonly class ClaimTimelineAttempt
{
    /**
     * @param  Collection<int, ClaimApproval>  $approvals
     */
    public function __construct(
        public ?Carbon $submittedAt,
        public Collection $approvals,
    ) {}
}
