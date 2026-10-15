<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * "Today" for claims: the calendar date in Blantyre, as a midnight in the
 * app's own timezone so it compares cleanly with claim and session dates.
 * Teaching up to and including this date can be claimed; later dates never.
 */
final class ClaimDay
{
    public const TIMEZONE = 'Africa/Blantyre';

    public static function today(): Carbon
    {
        return Carbon::parse(Carbon::now(self::TIMEZONE)->toDateString());
    }
}
