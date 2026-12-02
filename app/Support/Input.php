<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;

/**
 * Reading values the way people type them in Kosovo: dates as 15.12.2026
 * (or what a date picker sends, 2026-12-15), times as 23:59 or 23.59, and
 * decimal numbers with a comma (12,5). Each returns null when the value is
 * not what it should be, so forms can name the field.
 */
final class Input
{
    /** "2026-12-15", "15.12.2026" or "5.12.2026" → "2026-12-15"; null when it is not a real date (31.02. is not). */
    public static function date(string $value): ?string
    {
        $value = trim($value);

        foreach (['!Y-m-d', '!d.m.Y', '!j.n.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false && $date->format(substr($format, 1)) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** "23:59", "9:30" or "23.59" → "HH:MM" (24-hour); null when it is not a time of day. */
    public static function time(string $value): ?string
    {
        if (preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', trim($value), $m) !== 1) {
            return null;
        }

        return str_pad($m[1], 2, '0', STR_PAD_LEFT) . ':' . $m[2];
    }

    /**
     * A number with at most two decimals, written with a comma or a point:
     * "12,5" → "12.50" (for a DECIMAL column). Null when it is not one, or it is
     * outside $min … $max — $min itself counts only when $minIncluded.
     */
    public static function decimal(string $value, float $min, float $max, bool $minIncluded = true): ?string
    {
        $value = str_replace(',', '.', trim($value));

        if (preg_match('/^\d{1,4}(\.\d{1,2})?$/', $value) !== 1) {
            return null;
        }

        $number = (float) $value;
        $aboveMin = $minIncluded ? $number >= $min : $number > $min;

        return $aboveMin && $number <= $max ? number_format($number, 2, '.', '') : null;
    }
}
