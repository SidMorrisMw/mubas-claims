<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a claim isn't in a state a decision can be made against —
 * not currently awaiting this stage's decision, or its pending approval
 * row is missing. A claim that changed status but left no explainable
 * approval record is exactly what the decision transaction must never
 * allow, so this is the guard that stops it before anything is written.
 */
class ClaimDecisionNotAllowedException extends RuntimeException {}
