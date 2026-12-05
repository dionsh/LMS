<?php

declare(strict_types=1);

namespace App\Services\Assistant;

/**
 * The model's answer checked against what it was given (T28), as in
 * EnergyFlow: every time ("08:50"), percentage and number it writes must be
 * in the knowledge, the portal's data or the person's own words. Otherwise
 * Assistant asks it once to write the answer again with only those, and
 * logs it when it still does not.
 *
 * Small whole numbers (up to 31: periods, days, marks, counts) and years are
 * not checked; a number with decimals (an average such as 4,25) always is.
 */
final class Grounding
{
    /**
     * @param string $facts everything the model was given, as text
     * @return list<string> what the answer states that the facts do not hold, as written
     */
    public static function unmatched(string $answer, string $facts): array
    {
        $knownTimes = self::times($facts);
        // The minutes of "08:50" are not the number 50
        $knownNumbers = array_fill_keys(array_map(self::key(...), array_column(self::numbers(self::withoutTimes($facts)), 1)), true);

        $unmatched = [];
        foreach (array_keys(self::times($answer)) as $time) {
            if (!isset($knownTimes[$time])) {
                $unmatched[] = $time;
            }
        }

        foreach (self::numbers(self::withoutTimes($answer)) as [$raw, $value, $percent]) {
            $whole = floor($value) === $value;
            if (!$percent && $whole && ($value <= 31 || ($value >= 1990 && $value <= 2100))) {
                continue;
            }
            if (!isset($knownNumbers[self::key($value)])) {
                $unmatched[] = $raw . ($percent ? '%' : '');
            }
        }

        return array_values(array_unique($unmatched));
    }

    private static function withoutTimes(string $text): string
    {
        return preg_replace('/(?<!\d)\d{1,2}:\d{2}(?!\d)/', ' ', $text) ?? $text;
    }

    /** @return array<string, true> times as HH:MM ("8:50" counts as "08:50") */
    private static function times(string $text): array
    {
        preg_match_all('/(?<!\d)(\d{1,2}):(\d{2})(?!\d)/', $text, $matches, PREG_SET_ORDER);
        $times = [];
        foreach ($matches as $match) {
            $times[sprintf('%02d:%s', (int) $match[1], $match[2])] = true;
        }

        return $times;
    }

    /**
     * Numbers as written: "4,25", "48.35", "1 234", "40%" or "40 për qind".
     *
     * @return list<array{0: string, 1: float, 2: bool}> [as written, value, a percentage]
     */
    private static function numbers(string $text): array
    {
        preg_match_all('/(?<![\d.,])(\d{1,3}(?:[ \x{00A0}\x{202F}]\d{3})+|\d+)(?:[.,](\d+))?(?![\d])(\s*(?:%|për\s?qind|perqind))?/u', $text, $matches, PREG_SET_ORDER);
        $numbers = [];
        foreach ($matches as $match) {
            $whole = preg_replace('/[ \x{00A0}\x{202F}]/u', '', $match[1]) ?? $match[1];
            $value = (float) ($whole . (($match[2] ?? '') !== '' ? '.' . $match[2] : ''));
            $numbers[] = [trim($match[1] . (($match[2] ?? '') !== '' ? ',' . $match[2] : '')), $value, trim($match[3] ?? '') !== ''];
        }

        return $numbers;
    }

    /** 4.5 and 4,50 are the same number. */
    private static function key(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
