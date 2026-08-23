<?php

namespace App\Services;

use Illuminate\Support\Collection;

final readonly class ClaimTimelineData
{
    /**
     * @param  ClaimTimelineStage[]  $stages
     * @param  Collection<int, ClaimTimelineAttempt>  $previousAttempts
     */
    public function __construct(
        public array $stages,
        public Collection $previousAttempts,
    ) {}
}
