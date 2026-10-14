<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A dated duty falls outside its claim's period or in the future.
 */
class DutyDateException extends RuntimeException {}
