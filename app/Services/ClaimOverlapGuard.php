<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * A lecturer cannot hold two non-rejected claims whose date ranges overlap.
 * Claims are ranges, not months, so "same calendar month" isn't enough —
 * Sept 1–30 and Sept 15–Oct 15 must both be caught.
 */
class ClaimOverlapGuard
{
    public function overlaps(User $lecturer, CarbonInterface $start, CarbonInterface $end, ?Claim $excluding = null): bool
    {
        return $this->findOverlapping($lecturer, $start, $end, $excluding) !== null;
    }

    /**
     * Same rule as overlaps(), but returns the actual conflicting claim —
     * for callers (like a blocked resubmission) that need to name it
     * rather than just refuse.
     */
    public function findOverlapping(User $lecturer, CarbonInterface $start, CarbonInterface $end, ?Claim $excluding = null): ?Claim
    {
        return Claim::query()
            ->where('lecturer_id', $lecturer->id)
            ->where('status', '!=', ClaimStatus::Rejected)
            ->when($excluding, fn ($query) => $query->where('id', '!=', $excluding->id))
            ->where('period_start', '<=', $end)
            ->where('period_end', '>=', $start)
            ->first();
    }
}
