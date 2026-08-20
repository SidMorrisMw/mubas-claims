<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a unique claim reference couldn't be generated after
 * repeated collisions — exhausting ClaimSubmissionService's retry budget
 * points at something structurally wrong (e.g. the unique index missing),
 * not an ordinary race, so this is left to bubble up rather than retried
 * indefinitely.
 */
class ClaimReferenceGenerationException extends RuntimeException {}
