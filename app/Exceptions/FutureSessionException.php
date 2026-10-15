<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A timetable session dated after today was ticked or submitted. Teaching
 * that has not happened yet cannot be claimed.
 */
class FutureSessionException extends RuntimeException {}
