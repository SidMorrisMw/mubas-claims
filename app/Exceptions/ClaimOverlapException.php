<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when starting a draft, or resubmitting one, would overlap an
 * existing non-rejected claim for the same lecturer — mirrors
 * ClaimOverlapGuard's rule at the point a claim is actually committed, not
 * just at the moment it was first started. $conflictingClaimId, when
 * known, lets the caller name the specific claim that's in the way rather
 * than just refusing.
 */
class ClaimOverlapException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $conflictingClaimId = null)
    {
        parent::__construct($message);
    }
}
