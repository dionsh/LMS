<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Grade;
use App\Support\Format;
use App\Support\Input;

/**
 * The results of a test, exam or oral answer, entered in one grid (W4, step 2).
 *
 * Per student: a mark 1–5, or points that suggest it (as when reviewing
 * homework), or nothing. Emptying a row takes that student's result off,
 * with the notification about it if still unread (Marks::withdraw).
 * Students whose mark is new or changed are notified (Marks::notify: "grade.created",
 * linking to their Notat, one unread notification per subject).
 */
final class AssessmentResults
{
    /**
     * Check the grid. Returns the marks to save (student id => [grade, points])
     * and one message per student whose row is wrong.
     *
     * @param list<int>             $studentIds the class's students (rows outside it are ignored)
     * @param array<int, string>    $grades     student id => "1".."5" or ""
     * @param array<int, string>    $points     student id => "17,5" or ""
     * @return array{0: array<int, array{grade: ?int, points: ?string}>, 1: array<int, string>}
     */
    public static function read(array $assessment, array $studentIds, array $grades, array $points): array
    {
        $max = $assessment['max_points'] !== null ? (float) $assessment['max_points'] : null;
        $rows = [];
        $errors = [];

        foreach ($studentIds as $studentId) {
            if (!array_key_exists($studentId, $grades) && !array_key_exists($studentId, $points)) {
                continue;   // not in the form (e.g. enrolled since the page was opened): leave as it is
            }

            $gradeText = $grades[$studentId] ?? '';
            $pointsText = $max !== null ? ($points[$studentId] ?? '') : '';
            $pointsValue = $pointsText !== '' && $max !== null ? Input::decimal($pointsText, 0, $max) : null;

            if ($pointsText !== '' && $pointsValue === null) {
                $errors[$studentId] = 'Pikët shkojnë nga 0 deri në ' . Format::points($max) . '.';
                continue;
            }
            if ($gradeText !== '' && !in_array($gradeText, ['1', '2', '3', '4', '5'], true)) {
                $errors[$studentId] = 'Nota shkon nga 1 deri në 5.';
                continue;
            }

            $grade = $gradeText !== '' ? (int) $gradeText : ($pointsValue !== null ? GradeScale::suggest((float) $pointsValue, (float) $max) : null);
            $rows[$studentId] = ['grade' => $grade, 'points' => $pointsValue];
        }

        return [$rows, $errors];
    }

    /**
     * Save the grid in one transaction.
     *
     * @param array<int, array{grade: ?int, points: ?string}> $rows from read()
     * @return array{saved: int, removed: int, notified: int}
     */
    public static function save(array $assessment, array $rows, int $teacherId): array
    {
        return Database::transaction(static function () use ($assessment, $rows, $teacherId): array {
            $before = Grade::forAssessment((int) $assessment['id']);
            $saved = $removed = $notified = 0;

            foreach ($rows as $studentId => ['grade' => $grade, 'points' => $points]) {
                $previous = $before[$studentId] ?? null;

                if ($grade === null) {
                    if ($previous !== null) {
                        $removed += Grade::deleteForAssessment((int) $assessment['id'], $studentId);
                        Marks::withdraw($studentId, (int) $assessment['class_subject_id'],
                            Marks::what($assessment['type_name'], $assessment['title']), (int) $previous['grade']);
                    }
                    continue;
                }

                $unchanged = $previous !== null && (int) $previous['grade'] === $grade
                    && ($previous['points'] === null ? $points === null : $points !== null && (float) $previous['points'] === (float) $points);
                if ($unchanged) {
                    continue;
                }

                Grade::saveForAssessment($assessment, $studentId, $grade, $points, $teacherId);
                $saved++;

                // Only the mark itself is news: corrected points alone are saved quietly
                if ($previous === null || (int) $previous['grade'] !== $grade) {
                    self::notify($studentId, $assessment, $grade, $previous !== null);
                    $notified++;
                }
            }

            return ['saved' => $saved, 'removed' => $removed, 'notified' => $notified];
        });
    }

    /** "Notë e re në Matematikë" — "Test · Testi i kapitullit 3: 4 · Shumë mirë" (or "Nota u ndryshua …"). */
    private static function notify(int $studentId, array $assessment, int $grade, bool $changed): void
    {
        Marks::notify($studentId, (int) $assessment['class_subject_id'], $assessment['subject_name'],
            Marks::what($assessment['type_name'], $assessment['title']), $grade, $changed ? 'Nota u ndryshua' : 'Notë e re');
    }
}
