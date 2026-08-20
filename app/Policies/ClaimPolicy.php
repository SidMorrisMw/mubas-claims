<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\User;

/**
 * A HOD reviews claims from their own department only. Checked here, not
 * just via the queue's query scope, so opening a claim directly by URL
 * (guessing an id) is refused the same as it would never have appeared in
 * the list — a query scope alone only protects what gets listed, not what
 * a direct route hit can reach.
 */
class ClaimPolicy
{
    public function review(User $user, Claim $claim): bool
    {
        if ($user->role !== UserRole::Hod) {
            return false;
        }

        $claim->loadMissing('lecturer');

        return $user->department_code !== null
            && $user->department_code === $claim->lecturer->department_code;
    }
}
