<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a unique approval reference couldn't be generated after
 * repeated collisions, same reasoning as ClaimReferenceGenerationException:
 * exhausting the retry budget points at something structurally wrong, not
 * an ordinary race, so this is left to bubble up rather than retried
 * indefinitely.
 */
class ApprovalReferenceGenerationException extends RuntimeException {}
