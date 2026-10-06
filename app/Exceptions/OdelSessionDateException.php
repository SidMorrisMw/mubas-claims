<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown at submission when an ODeL session is dated outside the claim
 * period, in the future, or has no date at all. The builder page enforces
 * the same rule for instant feedback, this is the check a crafted request
 * can't skip.
 */
class OdelSessionDateException extends RuntimeException {}
