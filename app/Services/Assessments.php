<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Assessment;
use App\Models\Grade;

/**
 * Tests, exams, oral answers … (W4): scheduled by the teacher, held in class,
 * their results typed in afterwards. Results follow the assessment: when its
 * date or category changes, its marks move to the right term and weight.
 */
final class Assessments
{
    /** @param array $data AssessmentForm::data() */
    public static function create(array $data, int $teacherId): int
    {
        return Assessment::create($data, $teacherId);
    }

    /**
     * @param array $assessment Assessment::find()
     * @param array $data       AssessmentForm::data()
     */
    public static function update(array $assessment, array $data): void
    {
        Database::transaction(static function () use ($assessment, $data): void {
            Assessment::update((int) $assessment['id'], $data);

            if ((int) $assessment['results'] > 0) {
                Grade::syncAssessment((int) $assessment['id'], (int) $data['term_id'], (int) $data['grade_type_id'], (string) $data['scheduled_on']);
            }
        });
    }

    /** Only while it has no results; returns whether it was deleted. */
    public static function delete(array $assessment): bool
    {
        if ((int) $assessment['results'] > 0) {
            return false;
        }

        Assessment::delete((int) $assessment['id']);

        return true;
    }

    /** Results are entered from the assessment's date on (it has been held). */
    public static function isHeld(array $assessment, string $today): bool
    {
        return $assessment['scheduled_on'] === null || (string) $assessment['scheduled_on'] <= $today;
    }

    /** "Sot", "Nesër", "Pas 3 ditësh" (up to two weeks ahead), else ''. */
    public static function soon(string $date, string $today): string
    {
        $days = (int) (new \DateTimeImmutable($today))->diff(new \DateTimeImmutable($date))->format('%r%a');

        return match (true) {
            $days === 0              => 'Sot',
            $days === 1              => 'Nesër',
            $days > 1 && $days <= 13 => 'Pas ' . $days . ' ditësh',
            default                  => '',
        };
    }
}
