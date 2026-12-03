<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\ActivityLog;
use App\Models\GradeType;
use App\Models\Setting;
use App\Support\Format;

/**
 * How the platform works (Cilësimet): the percentages at which points suggest
 * a 2, 3, 4 and 5, the largest file that can be uploaded, and how much each
 * category of mark weighs in a subject's average. Each change is logged with
 * the old and the new value.
 */
final class PlatformSettings
{
    /** Weights are between these, with up to two decimals. */
    public const WEIGHT_MIN = 0.25;
    public const WEIGHT_MAX = 5.0;

    /**
     * @return array{thresholds: list<string>, upload_max_mb: string, weights: array<int, string>}
     */
    public static function current(): array
    {
        $weights = [];
        foreach (GradeType::all() as $type) {
            $weights[(int) $type['id']] = Format::points((string) $type['weight']);
        }

        return [
            'thresholds'    => array_map(static fn (float $t): string => Format::points($t), GradeScale::thresholds()),
            'upload_max_mb' => (string) FileStorage::maxMegabytes(),
            'weights'       => $weights,
        ];
    }

    public static function read(Request $request): array
    {
        $thresholds = [];
        foreach ([2, 3, 4, 5] as $grade) {
            $thresholds[] = $request->string('threshold_' . $grade);
        }

        $weights = [];
        foreach (GradeType::all() as $type) {
            $weights[(int) $type['id']] = $request->string('weight_' . $type['id']);
        }

        return ['thresholds' => $thresholds, 'upload_max_mb' => $request->string('upload_max_mb'), 'weights' => $weights];
    }

    /** @return array<string, string> errors by field: thresholds, upload_max_mb, weight_{id} */
    public static function validate(array $values): array
    {
        $errors = [];

        $numbers = array_map(static fn (string $t): ?int => ctype_digit($t) ? (int) $t : null, $values['thresholds']);
        if (in_array(null, $numbers, true) || min($numbers) < 1 || max($numbers) > 100) {
            $errors['thresholds'] = 'Shkruani katër përqindje të plota nga 1 deri në 100.';
        } elseif (!($numbers[0] < $numbers[1] && $numbers[1] < $numbers[2] && $numbers[2] < $numbers[3])) {
            $errors['thresholds'] = 'Përqindjet duhet të rriten: nota 3 kërkon më shumë se nota 2, e kështu me radhë.';
        }

        $max = self::uploadCeiling();
        if (!ctype_digit($values['upload_max_mb']) || (int) $values['upload_max_mb'] < 1 || (int) $values['upload_max_mb'] > $max) {
            $errors['upload_max_mb'] = 'Shkruani një numër nga 1 deri në ' . $max . ' (MB).';
        }

        foreach ($values['weights'] as $id => $weight) {
            $number = self::weight($weight);
            if ($number === null || $number < self::WEIGHT_MIN || $number > self::WEIGHT_MAX) {
                $errors['weight_' . $id] = 'Pesha është një numër nga 0,25 deri në 5, p.sh. 1 ose 1,5.';
            }
        }

        return $errors;
    }

    /**
     * Stores what changed and logs it, the old and the new value side by side.
     *
     * @return bool whether anything changed
     */
    public static function save(array $values, int $adminId): bool
    {
        $current = self::current();
        $thresholds = implode(',', array_map('intval', $values['thresholds']));
        $notes = [];

        if ($thresholds !== implode(',', array_map('intval', $current['thresholds']))) {
            $notes['settings'][] = 'kufijtë e notave ' . implode('/', $current['thresholds']) . ' → ' . str_replace(',', '/', $thresholds);
        }
        if ((int) $values['upload_max_mb'] !== (int) $current['upload_max_mb']) {
            $notes['settings'][] = 'skedari më i madh ' . $current['upload_max_mb'] . ' → ' . (int) $values['upload_max_mb'] . ' MB';
        }

        $weights = [];
        foreach (GradeType::all() as $type) {
            $id = (int) $type['id'];
            $new = self::weight($values['weights'][$id] ?? '') ?? (float) $type['weight'];
            if (abs($new - (float) $type['weight']) > 0.001) {
                $weights[$id] = $new;
                $notes['weights'][] = $type['name'] . ' ' . Format::points((string) $type['weight']) . ' → ' . Format::points($new);
            }
        }

        if ($notes === []) {
            return false;
        }

        Database::transaction(static function () use ($notes, $thresholds, $values, $weights, $adminId): void {
            if (isset($notes['settings'])) {
                Setting::set('grade_thresholds', $thresholds);
                Setting::set('upload_max_mb', (string) (int) $values['upload_max_mb']);
                ActivityLog::record($adminId, 'settings.updated', mb_substr('Ndryshoi cilësimet: ' . implode('; ', $notes['settings']) . '.', 0, 255), 'settings', null);
            }
            foreach ($weights as $id => $weight) {
                GradeType::setWeight($id, $weight);
            }
            if (isset($notes['weights'])) {
                ActivityLog::record($adminId, 'grade_types.updated', mb_substr('Ndryshoi peshat e notave: ' . implode('; ', $notes['weights']) . '.', 0, 255), 'grade_types', null);
            }
        });

        return true;
    }

    /** The largest upload this server takes at all (upload_max_filesize, post_max_size), at most 50 MB. */
    public static function uploadCeiling(): int
    {
        $bytes = min(self::iniBytes((string) ini_get('upload_max_filesize')), self::iniBytes((string) ini_get('post_max_size')));

        return max(1, min(50, intdiv($bytes, 1024 * 1024)));
    }

    /** "1,5" or "1.50" → 1.5; null when it is not such a number. */
    private static function weight(string $value): ?float
    {
        $value = str_replace(',', '.', trim($value));

        return preg_match('/^\d{1,2}(\.\d{1,2})?$/', $value) === 1 ? (float) $value : null;
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g'     => $number * 1024 * 1024 * 1024,
            'm'     => $number * 1024 * 1024,
            'k'     => $number * 1024,
            default => $number > 0 ? $number : PHP_INT_MAX,
        };
    }
}
