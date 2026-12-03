<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * The teacher's concluding mark for a subject in a term (`term_grades`,
 * nota e gjysmëvjetorit). The weighted average informs it; the teacher decides.
 */
final class TermGrade extends Model
{
    /** @return array<int, array> student id => term grade, for one class-subject and term */
    public static function forClassSubjectTerm(int $classSubjectId, int $termId): array
    {
        $rows = self::fetchAll(
            'SELECT id, student_id, grade, comment, decided_by, decided_at, updated_at
               FROM term_grades WHERE class_subject_id = ? AND term_id = ?',
            [$classSubjectId, $termId]
        );

        return array_column($rows, null, 'student_id');
    }

    /** @return array<int, int> class-subject id => term grade, for one student and term */
    public static function forStudentTerm(int $studentId, int $termId): array
    {
        $rows = self::fetchAll(
            'SELECT class_subject_id, grade FROM term_grades WHERE student_id = ? AND term_id = ?',
            [$studentId, $termId]
        );

        return array_map('intval', array_column($rows, 'grade', 'class_subject_id'));
    }

    /** @return array<int, array> term id => the student's term grade in one class-subject */
    public static function forStudentInClassSubject(int $studentId, int $classSubjectId): array
    {
        $rows = self::fetchAll(
            'SELECT id, term_id, grade, decided_by, decided_at, updated_at
               FROM term_grades WHERE student_id = ? AND class_subject_id = ?',
            [$studentId, $classSubjectId]
        );

        return array_column($rows, null, 'term_id');
    }

    /** One term grade with the student, class, subject, term and who decided it — or null. */
    public static function find(int $id): ?array
    {
        return self::fetchOne(
            'SELECT tg.id, tg.student_id, tg.class_subject_id, tg.term_id, tg.grade, tg.decided_by, tg.decided_at, tg.updated_at,
                    st.first_name AS student_first_name, st.last_name AS student_last_name,
                    cs.class_id, cs.teacher_id, c.academic_year_id, c.grade_level, c.section, s.name AS subject_name,
                    t.name AS term_name, t.sort_order AS term_order,
                    db.first_name AS decided_by_first_name, db.last_name AS decided_by_last_name, db.role AS decided_by_role
               FROM term_grades tg
               JOIN users st ON st.id = tg.student_id
               JOIN class_subjects cs ON cs.id = tg.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id
               JOIN terms t ON t.id = tg.term_id
               LEFT JOIN users db ON db.id = tg.decided_by
              WHERE tg.id = ?',
            [$id]
        );
    }

    /** Decide (or change) a student's term grade. */
    public static function save(int $studentId, int $classSubjectId, int $termId, int $grade, int $decidedBy): void
    {
        self::run(
            'INSERT INTO term_grades (student_id, class_subject_id, term_id, grade, decided_by)
             VALUES (:student, :cs, :term, :grade1, :by1)
             ON DUPLICATE KEY UPDATE grade = :grade2, decided_by = :by2',
            ['student' => $studentId, 'cs' => $classSubjectId, 'term' => $termId,
             'grade1' => $grade, 'by1' => $decidedBy, 'grade2' => $grade, 'by2' => $decidedBy]
        );
    }

    /** Take a decided term grade back (the field was emptied). */
    public static function clear(int $studentId, int $classSubjectId, int $termId): int
    {
        return self::execute(
            'DELETE FROM term_grades WHERE student_id = ? AND class_subject_id = ? AND term_id = ?',
            [$studentId, $classSubjectId, $termId]
        );
    }

    /** An administrator's correction (recorded as the last one to decide it; the caller logs why). */
    public static function correct(int $id, int $grade, int $by): void
    {
        self::execute('UPDATE term_grades SET grade = ?, decided_by = ? WHERE id = ?', [$grade, $by, $id]);
    }

    /**
     * The school's term grades for the administrator, the most recently
     * decided first. Filters as for Grade::search().
     */
    public static function search(int $academicYearId, array $filters, int $limit, int $offset): array
    {
        [$where, $params] = Grade::searchConditions($academicYearId, $filters, 'tg');

        return self::fetchAll(
            'SELECT tg.id, tg.grade, tg.decided_at, tg.updated_at, tg.decided_by, tg.class_subject_id,
                    t.name AS term_name, t.sort_order AS term_order,
                    st.id AS student_id, st.first_name AS student_first_name, st.last_name AS student_last_name,
                    c.grade_level, c.section, s.name AS subject_name,
                    db.first_name AS decided_by_first_name, db.last_name AS decided_by_last_name, db.role AS decided_by_role
               FROM term_grades tg ' . self::SEARCH_JOINS . '
               LEFT JOIN users db ON db.id = tg.decided_by
              WHERE ' . $where . '
              ORDER BY COALESCE(tg.updated_at, tg.decided_at) DESC, tg.id DESC
              LIMIT :limit OFFSET :offset',
            $params + ['limit' => $limit, 'offset' => $offset]
        );
    }

    /**
     * How many term grades each term of a year has (Statistikat).
     *
     * @return array<int, int> by term id
     */
    public static function countByTerm(int $academicYearId): array
    {
        $rows = self::fetchAll(
            'SELECT tg.term_id, COUNT(*) AS total FROM term_grades tg JOIN terms t ON t.id = tg.term_id
              WHERE t.academic_year_id = ? GROUP BY tg.term_id',
            [$academicYearId]
        );

        return array_map('intval', array_column($rows, 'total', 'term_id'));
    }

    public static function countSearch(int $academicYearId, array $filters): int
    {
        [$where, $params] = Grade::searchConditions($academicYearId, $filters, 'tg');

        return (int) self::fetchValue('SELECT COUNT(*) FROM term_grades tg ' . self::SEARCH_JOINS . ' WHERE ' . $where, $params);
    }

    private const SEARCH_JOINS = 'JOIN terms t ON t.id = tg.term_id
               JOIN users st ON st.id = tg.student_id
               JOIN class_subjects cs ON cs.id = tg.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id';
}
