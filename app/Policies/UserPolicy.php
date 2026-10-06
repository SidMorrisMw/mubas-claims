<?php

namespace App\Policies;

use App\Models\User;

/**
 * A signature image is presentation, shown alongside a decision, so it
 * sits behind an authorised route rather than a public URL. The only
 * person who can view it is the approver themselves, whether that's
 * confirming their own pending decision or looking back at one they
 * already made. A lecturer previously saw the signature of whoever
 * decided their own claim, that grant was removed deliberately: the
 * approval still shows who decided it and when, just without the
 * signature image, see Task 1 discussion.
 */
class UserPolicy
{
    public function viewSignature(User $viewer, User $owner): bool
    {
        return $viewer->id === $owner->id;
    }
}
