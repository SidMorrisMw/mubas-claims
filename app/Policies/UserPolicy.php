<?php

namespace App\Policies;

use App\Models\ClaimApproval;
use App\Models\User;

/**
 * A signature image is presentation, shown alongside a decision — so
 * whoever can legitimately see that decision can see the signature that
 * goes with it, and no one else. It sits behind an authorised route
 * rather than a public URL specifically so this is enforced, not just
 * obscured behind an unguessable filename.
 */
class UserPolicy
{
    public function viewSignature(User $viewer, User $owner): bool
    {
        if ($viewer->id === $owner->id) {
            return true;
        }

        // Anyone viewing a claim this person has decided on — currently
        // that's a lecturer looking at their own claim's approval history.
        return ClaimApproval::query()
            ->where('approver_id', $owner->id)
            ->whereNotNull('decision')
            ->whereHas('claim', fn ($query) => $query->where('lecturer_id', $viewer->id))
            ->exists();
    }
}
