<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\Department;
use App\Models\User;

/**
 * Who can open (and, via the same check inside ClaimDecisionService,
 * decide) a given claim — checked here, not just via each queue's query
 * scope, so opening a claim directly by URL (guessing an id) is refused
 * the same as it would never have appeared in a list. A query scope alone
 * only protects what gets listed, not what a direct route hit can reach.
 *
 * Each role's rule is genuinely different, not a parameterised variant of
 * the same query: HOD is department-scoped, Dean is school-scoped (via
 * the lecturer's department), Finance sees everything.
 */
class ClaimPolicy
{
    public function review(User $user, Claim $claim): bool
    {
        $claim->loadMissing('lecturer');

        return match ($user->role) {
            UserRole::Hod => $user->department_code !== null
                && $user->department_code === $claim->lecturer->department_code,
            UserRole::Dean => $this->deanCanReview($user, $claim),
            UserRole::Finance => true,
            default => false,
        };
    }

    protected function deanCanReview(User $dean, Claim $claim): bool
    {
        if ($dean->school_code === null || $claim->lecturer->department_code === null) {
            return false;
        }

        $department = Department::where('code', $claim->lecturer->department_code)->first();

        return $department !== null && $department->school_code === $dean->school_code;
    }
}
