<?php

namespace App\Support;

/**
 * Show scores without needless decimals: 85.00 → "85", 72.50 → "72.5" (FR-16, FR-22).
 */
class Score
{
    public static function format(float|int|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '–';
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    /** "85 / 100" */
    public static function outOf(float|int|string|null $value, float|int|string $max): string
    {
        return self::format($value).' / '.self::format($max);
    }
}
