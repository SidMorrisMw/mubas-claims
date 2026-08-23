<?php

namespace App\Services;

use App\Enums\TimelineStageState;
use App\Models\ClaimApproval;
use Illuminate\Support\Carbon;

/**
 * One node in the lecturer-facing journey timeline — either the
 * "Submitted" event or one of the three approval stages.
 */
final readonly class ClaimTimelineStage
{
    public function __construct(
        public string $label,
        public TimelineStageState $state,
        public ?ClaimApproval $approval = null,
        public ?Carbon $timestamp = null,
        public ?string $subtitle = null,
        public ?string $helperText = null,
    ) {}
}
