<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when no hourly rate applies to a qualification on a given date.
 * Rate resolution must never silently fall back to zero — this exception
 * is how it fails loudly instead.
 */
class NoApplicableRateException extends RuntimeException {}
