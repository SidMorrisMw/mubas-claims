<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when starting a new draft would overlap an existing non-rejected
 * claim for the same lecturer — mirrors ClaimOverlapGuard's rule at the
 * point a draft is actually created, not just at final submission.
 */
class ClaimOverlapException extends RuntimeException {}
