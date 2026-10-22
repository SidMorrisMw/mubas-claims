<?php

namespace App\Services;

use App\Models\Claim;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Everything a reviewer (HOD, Dean, or Finance) needs to verify a claim.
 * Deliberately carries no bank fields — no reviewer verifies payment
 * routing through this shared model, so there's no field here to
 * accidentally render on the wrong role's page. Finance's detail view,
 * the one place bank details legitimately belong, reads them straight off
 * $claim->*_snapshot instead — see ClaimReviewData::$claim.
 */
final readonly class ClaimReviewData
{
    public function __construct(
        public Claim $claim,
        public User $lecturer,
        public string $departmentName,
        public Collection $moduleSummaries,
        public Collection $allTimetableSessions,
        public Collection $duties,
        public Collection $odelSessions,
        public Collection $classSummaries,
        public ?string $ratePerHour,
        public ?string $qualificationLabel,
        public float $totalHours,
        public float $totalAmount,
        public ?float $scheduledHours,
        public float $teachingHours,
        public float $dutyHours,
        public float $odelHours,
        public Collection $decidedApprovals,
        /** Claimed timetable sessions that carry a stored non-teaching override. */
        public Collection $overriddenSessions = new Collection,
        /** Derived marking hours, 0 for a legacy claim or one with no marking. */
        public float $markingHours = 0.0,
        public int $markingScripts = 0,
        public ?int $scriptsPerHour = null,
        /** Marking rows paid from scripts (empty for a legacy claim), shown as one block. */
        public Collection $markingDuties = new Collection,
        public float $invigilationHours = 0.0,
        /** Whole-semester claims only: the claim month by month, each with a subtotal. Null for a monthly claim. */
        public ?Collection $months = null,
    ) {}
}
