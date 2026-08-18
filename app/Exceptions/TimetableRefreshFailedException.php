<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when every class-timetable request for a lecturer failed — a total
 * outage, not "this lecturer genuinely has zero sessions." Callers should
 * catch this, keep showing whatever is cached, and surface a soft notice.
 */
class TimetableRefreshFailedException extends RuntimeException {}
