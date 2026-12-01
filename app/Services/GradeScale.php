<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use App\Support\Labels;

/**
 * The Kosovo 1–5 scale and how points suggest a mark.
 *
 * `grade_thresholds` (settings, "50,65,80,90" by default) is the lowest
 * percentage for a 2, 3, 4 and 5. The suggestion is only that: the teacher
 * always chooses the mark.
 */
final class GradeScale
{
    private const DEFAULT_THRESHOLDS = [50, 65, 80, 90];

    /** @return array{0: float, 1: float, 2: float, 3: float} lowest % for 2, 3, 4, 5 */
    public static function thresholds(): array
    {
        $parts = array_map('trim', explode(',', Setting::get('grade_thresholds', '50,65,80,90')));
        $values = array_map('floatval', $parts);

        // Four numbers, rising, between 0 and 100 — anything else falls back to the default
        $valid = count($values) === 4
            && $values === array_values(array_unique($values))
            && $values[0] >= 0 && $values[3] <= 100
            && $values[0] < $values[1] && $values[1] < $values[2] && $values[2] < $values[3];

        return $valid ? $values : array_map('floatval', self::DEFAULT_THRESHOLDS);
    }

    /** The mark the points suggest: 17 of 20 (85 %) → 4 with the default thresholds. */
    public static function suggest(float $points, float $max): int
    {
        if ($max <= 0) {
            return 1;
        }

        $percent = $points / $max * 100;
        $mark = 1;
        foreach (self::thresholds() as $index => $minimum) {
            if ($percent >= $minimum) {
                $mark = $index + 2;
            }
        }

        return $mark;
    }

    /** "4 · Shumë mirë" */
    public static function label(int $grade): string
    {
        return $grade . ' · ' . Labels::grade($grade);
    }
}
