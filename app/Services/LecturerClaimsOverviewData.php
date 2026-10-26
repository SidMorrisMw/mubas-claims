<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * What the lecturer dashboard needs to act on: the claims returned to
 * this lecturer, from their own claims only.
 */
final readonly class LecturerClaimsOverviewData
{
    public function __construct(
        /** @var Collection<int, array{period: string, reference: ?string, reason: ?string, by: string, fix_url: string}> */
        public Collection $rejected,
    ) {}
}
