<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when something tries to change a claim's snapshots or sessions
 * after it has moved past draft/rejected. Enforced by ClaimObserver and
 * ClaimSessionObserver — not just left to convention.
 */
class ClaimNotEditableException extends RuntimeException {}
