<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * The one place marking hours are worked out. Called with a claim's TOTAL
 * scripts, never per entry, so the half-up rounding happens once.
 */
final class MarkingHours
{
    public static function forScripts(int $scripts, int $scriptsPerHour): int
    {
        if ($scriptsPerHour < 1) {
            throw new InvalidArgumentException('Scripts per hour must be at least 1.');
        }

        if ($scripts <= 0) {
            return 0;
        }

        return intdiv(2 * $scripts + $scriptsPerHour, 2 * $scriptsPerHour);
    }
}
