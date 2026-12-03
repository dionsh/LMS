<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use DateTimeInterface;

/**
 * A student's work on an assignment (`submissions`): one row per student and
 * assignment; handing it in again updates it. The mark itself lives in `grades`.
 *
 * status: submitted (waiting for the teacher) · returned (sent back for
 * revision) · reviewed. It is late when submitted_at is after the deadline.
 */
final class Submission extends Model
{
    /** The student's submission for an assignment, or null when nothing was handed in. */
    public static function findFor(int $assignmentId, int $studentId): ?array
    {
        return self::fetchOne(
            'SELECT id, assignment_id, student_id, body, status, submitted_at, feedback, reviewed_by, reviewed_at
               FROM submissions WHERE assignment_id = ? AND student_id = ?',
            [$assignmentId, $studentId]
        );
    }

    /** One submission with its student and its assignment's class, subject and teacher — or null. */
    public static function find(int $id): ?array
    {
        return self::fetchOne(
            'SELECT sb.id, sb.assignment_id, sb.student_id, sb.body, sb.status, sb.submitted_at, sb.feedback,
                    sb.reviewed_by, sb.reviewed_at, sb.updated_at,
                    st.first_name AS student_first_name, st.last_name AS student_last_name,
                    a.title, a.due_at, a.allow_late, a.max_points, a.status AS assignment_status, a.class_subject_id,
                    cs.class_id, cs.teacher_id, c.academic_year_id, c.grade_level, c.section, s.name AS subject_name
               FROM submissions sb
               JOIN users st ON st.id = sb.student_id
               JOIN assignments a ON a.id = sb.assignment_id
               JOIN class_subjects cs ON cs.id = a.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id
              WHERE sb.id = ?',
            [$id]
        );
    }

    /**
     * Everyone an assignment concerns, in one table: the students of its class
     * (whether or not they handed anything in) and anyone else who did, by
     * surname, each with their submission (null columns when there is none).
     */
    public static function roster(int $assignmentId, int $classId): array
    {
        return self::fetchAll(
            'SELECT u.id AS student_id, u.first_name, u.last_name, u.status AS account_status,
                    sb.id AS submission_id, sb.status, sb.submitted_at, sb.reviewed_at, g.grade,
                    (SELECT COUNT(*) FROM submission_files f WHERE f.submission_id = sb.id) AS files,
                    EXISTS (SELECT 1 FROM enrollments en WHERE en.student_id = u.id AND en.class_id = :class2) AS in_class
               FROM users u
               LEFT JOIN submissions sb ON sb.assignment_id = :a1 AND sb.student_id = u.id
               LEFT JOIN grades g ON g.assignment_id = :a3 AND g.student_id = u.id
              WHERE u.id IN (SELECT student_id FROM enrollments WHERE class_id = :class1)
                 OR u.id IN (SELECT student_id FROM submissions WHERE assignment_id = :a2)
              ORDER BY u.last_name, u.first_name, u.id',
            ['a1' => $assignmentId, 'class1' => $classId, 'a2' => $assignmentId, 'class2' => $classId, 'a3' => $assignmentId]
        );
    }

    /** The submissions of an assignment, by surname — to step from one to the next while reviewing. */
    public static function idsForAssignment(int $assignmentId): array
    {
        return array_map('intval', array_column(self::fetchAll(
            'SELECT sb.id FROM submissions sb JOIN users u ON u.id = sb.student_id
              WHERE sb.assignment_id = ? ORDER BY u.last_name, u.first_name, u.id',
            [$assignmentId]
        ), 'id'));
    }

    /**
     * Hand in at $at: the first time it creates the submission; again (a change
     * before the deadline, or after it was returned) it replaces the text and
     * waits for the teacher once more. One statement, so a double click cannot
     * create two. Returns the submission's id.
     */
    public static function handIn(int $assignmentId, int $studentId, ?string $body, DateTimeInterface $at): int
    {
        self::run(
            "INSERT INTO submissions (assignment_id, student_id, body, status, submitted_at)
             VALUES (:a, :s, :body1, 'submitted', :at1)
             ON DUPLICATE KEY UPDATE body = :body2, status = 'submitted', submitted_at = :at2",
            ['a' => $assignmentId, 's' => $studentId, 'body1' => $body, 'at1' => $at, 'body2' => $body, 'at2' => $at]
        );

        return (int) self::fetchValue('SELECT id FROM submissions WHERE assignment_id = ? AND student_id = ?', [$assignmentId, $studentId]);
    }

    /** The teacher has reviewed it (the mark itself is in `grades`). */
    public static function markReviewed(int $id, ?string $feedback, int $teacherId): void
    {
        self::execute(
            "UPDATE submissions SET status = 'reviewed', feedback = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?",
            [$feedback, $teacherId, $id]
        );
    }

    /** Sent back for revision: the student may hand it in again, whatever the deadline. */
    public static function markReturned(int $id, string $feedback, int $teacherId): void
    {
        self::execute(
            "UPDATE submissions SET status = 'returned', feedback = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?",
            [$feedback, $teacherId, $id]
        );
    }
}
