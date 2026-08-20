<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a lecturer tries to submit a claim without complete bank
 * details on file — submission must never proceed to a destination
 * account that doesn't exist yet.
 */
class BankDetailsMissingException extends RuntimeException {}
