<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\ActivityLog;
use App\Models\TermGrade;
use App\Support\Format;
use App\Support\Labels;

/**
 * Closing a term (W5): the teacher decides each student's term grade in the
 * grade book, informed by the weighted average. Emptying a student's field
 * takes a decided grade back. One line in the activity log per save.
 */
final class TermGrades
{
    /**
     * Check the column. Only the class's students count; anything else posted is ignored.
     *
     * @param array<int, string> $posted     student id => "" or "1".."5"
     * @param list<int>          $studentIds the class's students
     * @return array{0: array<int, ?int>, 1: array<int, string>} [student id => grade or null, errors per student]
     */
    public static function read(array $posted, array $studentIds): array
    {
        $rows = [];
        $errors = [];

        foreach ($studentIds as $studentId) {
            $value = $posted[$studentId] ?? null;
            if ($value === null) {
                continue;   // not in the form (e.g. a student added since the page was opened): leave as it is
            }
            if ($value !== '' && !in_array($value, ['1', '2', '3', '4', '5'], true)) {
                $errors[$studentId] = 'Nota shkon nga 1 deri në 5.';
                continue;
            }
            $rows[$studentId] = $value === '' ? null : (int) $value;
        }

        return [$rows, $errors];
    }

    /**
     * Save the column in one transaction: new and changed grades are saved,
     * emptied ones taken back, unchanged ones left alone.
     *
     * @param array                $classSubject ClassSubject::find()
     * @param array                $term         Term row (id, sort_order)
     * @param array<int, ?int>     $rows         from read()
     * @return array{saved: int, cleared: int}
     */
    public static function save(array $classSubject, array $term, array $rows, int $teacherId): array
    {
        return Database::transaction(static function () use ($classSubject, $term, $rows, $teacherId): array {
            $csId = (int) $classSubject['id'];
            $termId = (int) $term['id'];
            $before = TermGrade::forClassSubjectTerm($csId, $termId);
            $saved = $cleared = 0;

            foreach ($rows as $studentId => $grade) {
                $previous = isset($before[$studentId]) ? (int) $before[$studentId]['grade'] : null;
                if ($grade === $previous) {
                    continue;
                }
                if ($grade === null) {
                    $cleared += TermGrade::clear($studentId, $csId, $termId);
                } else {
                    TermGrade::save($studentId, $csId, $termId, $grade, $teacherId);
                    $saved++;
                }
            }

            if ($saved + $cleared > 0) {
                ActivityLog::record($teacherId, 'term_grades.updated',
                    'Ndryshoi notat e ' . Labels::termOf((int) $term['sort_order']) . ' në ' . Format::classSubject($classSubject)
                    . ' (' . ($saved + $cleared) . ' nxënës).',
                    'class_subject', $csId);
            }

            return ['saved' => $saved, 'cleared' => $cleared];
        });
    }
}
