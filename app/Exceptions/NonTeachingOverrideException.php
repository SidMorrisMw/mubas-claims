<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a timetable session in a non-teaching period is claimed
 * without a reason (or with one that is too long). The message is written
 * for the lecturer.
 */
class NonTeachingOverrideException extends RuntimeException {}
