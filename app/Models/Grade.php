<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Marks (`grades`), 1–5. A mark comes from an assignment, from an assessment
 * (T13), or is entered by hand (T13) — never from two sources at once.
 */
final class Grade extends Model
{
    /** The mark a student has for an assignment, or null. */
    public static function forAssignment(int $assignmentId, int $studentId): ?array
    {
        return self::fetchOne(
            'SELECT id, grade, points, term_id, graded_on, graded_by, updated_by, updated_at
               FROM grades WHERE assignment_id = ? AND student_id = ?',
            [$assignmentId, $studentId]
        );
    }

    /**
     * Give a student their mark for an assignment, or change it. There is one
     * per student and assignment (unique key); the first date it was given is
     * kept, and the teacher who changed it last is recorded.
     *
     * @param array  $assignment Assignment::find() (class-subject and category come from it)
     * @param string|null $points DECIMAL(6,2) as text, e.g. "17.50"
     */
    public static function saveForAssignment(array $assignment, int $studentId, int $termId, int $grade, ?string $points, int $teacherId): void
    {
        self::run(
            'INSERT INTO grades (student_id, class_subject_id, term_id, grade_type_id, assignment_id, grade, points, graded_on, graded_by, updated_by)
             VALUES (:student, :cs, :term1, :type, :assignment, :grade1, :points1, CURDATE(), :by1, :by2)
             ON DUPLICATE KEY UPDATE term_id = :term2, grade = :grade2, points = :points2, updated_by = :by3',
            [
                'student' => $studentId, 'cs' => (int) $assignment['class_subject_id'], 'term1' => $termId,
                'type' => (int) $assignment['grade_type_id'], 'assignment' => (int) $assignment['id'],
                'grade1' => $grade, 'points1' => $points, 'by1' => $teacherId, 'by2' => $teacherId,
                'term2' => $termId, 'grade2' => $grade, 'points2' => $points, 'by3' => $teacherId,
            ]
        );
    }
}
