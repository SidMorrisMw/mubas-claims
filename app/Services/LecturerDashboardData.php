<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Everything the lecturer dashboard view needs, pre-resolved so the
 * controller and Blade stay free of query/aggregation logic.
 */
final readonly class LecturerDashboardData
{
    public function __construct(
        public User $user,
        public bool $notLinked,
        public bool $noLocalRecord,
        public bool $refreshFailed,
        public Collection $sessions,
        public Collection $sessionsByDay,
        public float $weeklyHours,
        public LengthAwarePaginator $claims,
        public float $pendingClaimValue,
        public float $paidThisYearTotal,
        public int $paidThisYearCount,
        public ?string $departmentName,
        public ?string $schoolName,
        public ?string $qualificationLabel,
        public ?string $ratePerHour,
        public Collection $modulesAssigned,
        public ?Carbon $lastFetchedAt,
    ) {}
}
