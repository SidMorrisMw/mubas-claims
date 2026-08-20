<?php

namespace App\Services;

use App\Models\Claim;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Everything the HOD detail view needs to verify a submitted claim.
 * Deliberately carries no bank fields at all — the HOD verifies teaching,
 * not payment routing, so there is no field here to accidentally render.
 */
final readonly class HodClaimReviewData
{
    public function __construct(
        public Claim $claim,
        public User $lecturer,
        public string $departmentName,
        public Collection $moduleSummaries,
        public Collection $allTimetableSessions,
        public Collection $duties,
        public Collection $classSummaries,
        public ?string $ratePerHour,
        public ?string $qualificationLabel,
        public float $totalHours,
        public float $totalAmount,
        public float $scheduledHours,
        public float $teachingHours,
        public float $dutyHours,
    ) {}
}
