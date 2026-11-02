<?php

namespace App\Services;

/**
 * "1 day", "2 days", "0.4 days": a day count as printed in reports.
 */
final class Days
{
    public static function label(int|float $value): string
    {
        $text = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') ?: '0';

        return $text.($text === '1' ? ' day' : ' days');
    }
}
