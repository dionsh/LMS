<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Marks (`grades`), 1–5. A mark comes from an assignment (handed in through
 * the platform), from an assessment (a test, exam, oral answer … whose results
 * the teacher types in), or is entered by hand in the grade book — never from
 * two sources at once. Every mark is filed under a term, as a category whose
 * weight counts in the subject average.
 */
final class Grade extends Model
{
    /** What every list of marks needs: the mark, what it was for, its category, weight and term. */
    private const MARK_COLUMNS = 'g.id, g.student_id, g.class_subject_id, g.term_id, g.grade_type_id, g.grade, g.points, g.title, g.comment,
                    g.graded_on, g.assignment_id, g.assessment_id, g.graded_by, g.updated_by, g.created_at, g.updated_at,
                    gt.code AS type_code, gt.name AS type_name, gt.weight, t.name AS term_name, t.sort_order AS term_order,
                    a.title AS assignment_title, x.title AS assessment_title,
                    COALESCE(a.max_points, x.max_points) AS max_points,
                    (SELECT sb.id FROM submissions sb WHERE sb.assignment_id = g.assignment_id AND sb.student_id = g.student_id) AS submission_id';

    private const MARK_JOINS = 'JOIN grade_types gt ON gt.id = g.grade_type_id
               JOIN terms t ON t.id = g.term_id
               LEFT JOIN assignments a ON a.id = g.assignment_id
               LEFT JOIN assessments x ON x.id = g.assessment_id';

    /** Every mark of a class-subject in a term (the grade book), oldest first. */
    public static function forClassSubjectTerm(int $classSubjectId, int $termId): array
    {
        return self::fetchAll(
            'SELECT ' . self::MARK_COLUMNS . '
               FROM grades g ' . self::MARK_JOINS . '
              WHERE g.class_subject_id = ? AND g.term_id = ?
              ORDER BY g.graded_on, g.id',
            [$classSubjectId, $termId]
        );
    }

    /** A student's marks in a term, in every subject (their Notat page), oldest first. */
    public static function forStudentTerm(int $studentId, int $termId): array
    {
        return self::fetchAll(
            'SELECT ' . self::MARK_COLUMNS . '
               FROM grades g ' . self::MARK_JOINS . '
              WHERE g.student_id = ? AND g.term_id = ?
              ORDER BY g.graded_on, g.id',
            [$studentId, $termId]
        );
    }

    /** A student's marks in one class-subject, every term, in the order they were given. */
    public static function forStudentInClassSubject(int $studentId, int $classSubjectId): array
    {
        return self::fetchAll(
            'SELECT ' . self::MARK_COLUMNS . '
               FROM grades g ' . self::MARK_JOINS . '
              WHERE g.student_id = ? AND g.class_subject_id = ?
              ORDER BY t.sort_order, g.graded_on, g.id',
            [$studentId, $classSubjectId]
        );
    }

    /**
     * A student's latest marks this school year, in every subject: the most
     * recently given or changed first (as the notifications announced them),
     * each with its subject and class.
     */
    public static function recentForStudent(int $studentId, int $academicYearId, int $limit): array
    {
        return self::fetchAll(
            'SELECT ' . self::MARK_COLUMNS . ', s.name AS subject_name, cs.class_id
               FROM grades g ' . self::MARK_JOINS . '
               JOIN class_subjects cs ON cs.id = g.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id
              WHERE g.student_id = :student AND c.academic_year_id = :year
              ORDER BY COALESCE(g.updated_at, g.created_at) DESC, g.id DESC
              LIMIT :limit',
            ['student' => $studentId, 'year' => $academicYearId, 'limit' => $limit]
        );
    }

    /** Does the student have any mark in the class-subject (e.g. one who has since left the class)? */
    public static function studentHasAny(int $studentId, int $classSubjectId): bool
    {
        return (bool) self::fetchValue(
            'SELECT EXISTS (SELECT 1 FROM grades WHERE student_id = ? AND class_subject_id = ?)',
            [$studentId, $classSubjectId]
        );
    }

    /**
     * How many marks of each value a school year has (Statistikat).
     *
     * @return array<int, int> [5 => …, 4 => …, 3 => …, 2 => …, 1 => …]
     */
    public static function distribution(int $academicYearId): array
    {
        $counts = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $rows = self::fetchAll(
            'SELECT g.grade, COUNT(*) AS total FROM grades g JOIN terms t ON t.id = g.term_id
              WHERE t.academic_year_id = ? GROUP BY g.grade',
            [$academicYearId]
        );

        foreach ($rows as $row) {
            $counts[(int) $row['grade']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * The year's marks per term: how many, and their plain average.
     *
     * @return array<int, array{marks: int, average: float}> by term id
     */
    public static function byTerm(int $academicYearId): array
    {
        $terms = [];
        $rows = self::fetchAll(
            'SELECT g.term_id, COUNT(*) AS marks, AVG(g.grade) AS average FROM grades g JOIN terms t ON t.id = g.term_id
              WHERE t.academic_year_id = ? GROUP BY g.term_id',
            [$academicYearId]
        );

        foreach ($rows as $row) {
            $terms[(int) $row['term_id']] = ['marks' => (int) $row['marks'], 'average' => (float) $row['average']];
        }

        return $terms;
    }

    /** One mark with the student, the class, the subject and its teacher — or null. */
    public static function find(int $id): ?array
    {
        return self::fetchOne(
            'SELECT ' . self::MARK_COLUMNS . ',
                    st.first_name AS student_first_name, st.last_name AS student_last_name,
                    cs.class_id, cs.teacher_id, c.academic_year_id, c.grade_level, c.section, s.name AS subject_name,
                    gb.first_name AS graded_by_first_name, gb.last_name AS graded_by_last_name,
                    ub.first_name AS updated_by_first_name, ub.last_name AS updated_by_last_name, ub.role AS updated_by_role
               FROM grades g ' . self::MARK_JOINS . '
               JOIN users st ON st.id = g.student_id
               JOIN class_subjects cs ON cs.id = g.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id
               LEFT JOIN users gb ON gb.id = g.graded_by
               LEFT JOIN users ub ON ub.id = g.updated_by
              WHERE g.id = ?',
            [$id]
        );
    }

    /** @return array<int, array> student id => their result in an assessment */
    public static function forAssessment(int $assessmentId): array
    {
        $rows = self::fetchAll('SELECT id, student_id, grade, points FROM grades WHERE assessment_id = ?', [$assessmentId]);

        return array_column($rows, null, 'student_id');
    }

    /**
     * Enter or change a student's result in an assessment (one per student and
     * assessment). The mark takes the assessment's date, term and category.
     */
    public static function saveForAssessment(array $assessment, int $studentId, int $grade, ?string $points, int $teacherId): void
    {
        self::run(
            'INSERT INTO grades (student_id, class_subject_id, term_id, grade_type_id, assessment_id, grade, points, graded_on, graded_by, updated_by)
             VALUES (:student, :cs, :term1, :type1, :assessment, :grade1, :points1, :on1, :by1, :by2)
             ON DUPLICATE KEY UPDATE grade = :grade2, points = :points2, term_id = :term2, grade_type_id = :type2,
                                     graded_on = :on2, updated_by = :by3',
            [
                'student' => $studentId, 'cs' => (int) $assessment['class_subject_id'], 'term1' => (int) $assessment['term_id'],
                'type1' => (int) $assessment['grade_type_id'], 'assessment' => (int) $assessment['id'],
                'grade1' => $grade, 'points1' => $points, 'on1' => (string) $assessment['scheduled_on'], 'by1' => $teacherId, 'by2' => $teacherId,
                'grade2' => $grade, 'points2' => $points, 'term2' => (int) $assessment['term_id'], 'type2' => (int) $assessment['grade_type_id'],
                'on2' => (string) $assessment['scheduled_on'], 'by3' => $teacherId,
            ]
        );
    }

    /** Take a result off (the student's row was emptied). */
    public static function deleteForAssessment(int $assessmentId, int $studentId): int
    {
        return self::execute('DELETE FROM grades WHERE assessment_id = ? AND student_id = ?', [$assessmentId, $studentId]);
    }

    /**
     * After an assessment's date or category changed: its results follow, so
     * they stay in the right term and count with the right weight.
     */
    public static function syncAssessment(int $assessmentId, int $termId, int $gradeTypeId, string $date): int
    {
        return self::execute(
            'UPDATE grades SET term_id = ?, grade_type_id = ?, graded_on = ? WHERE assessment_id = ?',
            [$termId, $gradeTypeId, $date, $assessmentId]
        );
    }

    /**
     * A mark entered by hand in the grade book (an oral answer, work in class …):
     * no assignment or assessment behind it, its own title.
     */
    public static function addManual(int $classSubjectId, int $studentId, int $termId, int $gradeTypeId, int $grade, ?string $title, ?string $comment, string $gradedOn, int $teacherId): int
    {
        return self::insert(
            'INSERT INTO grades (student_id, class_subject_id, term_id, grade_type_id, grade, title, comment, graded_on, graded_by, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$studentId, $classSubjectId, $termId, $gradeTypeId, $grade, $title, $comment, $gradedOn, $teacherId, $teacherId]
        );
    }

    /** A mark entered by hand with this title for the student in the class-subject (the demo loader runs twice). */
    public static function manualIdIn(int $classSubjectId, int $studentId, string $title): ?int
    {
        $id = self::fetchValue(
            'SELECT id FROM grades
              WHERE class_subject_id = ? AND student_id = ? AND title = ? AND assignment_id IS NULL AND assessment_id IS NULL',
            [$classSubjectId, $studentId, $title]
        );

        return $id !== null ? (int) $id : null;
    }

    /** Change a mark entered by hand (never one that comes from an assignment or an assessment). */
    public static function updateManual(int $id, int $termId, int $gradeTypeId, int $grade, ?string $title, ?string $comment, string $gradedOn, int $by): void
    {
        self::execute(
            'UPDATE grades SET term_id = ?, grade_type_id = ?, grade = ?, title = ?, comment = ?, graded_on = ?, updated_by = ?
              WHERE id = ? AND assignment_id IS NULL AND assessment_id IS NULL',
            [$termId, $gradeTypeId, $grade, $title, $comment, $gradedOn, $by, $id]
        );
    }

    /** Delete a mark entered by hand. */
    public static function deleteManual(int $id): int
    {
        return self::execute('DELETE FROM grades WHERE id = ? AND assignment_id IS NULL AND assessment_id IS NULL', [$id]);
    }

    /** An administrator's correction of any mark (who changed it is kept; the caller logs why). */
    public static function correct(int $id, int $grade, int $by): void
    {
        self::execute('UPDATE grades SET grade = ?, updated_by = ? WHERE id = ?', [$grade, $by, $id]);
    }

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

    /**
     * The school's marks for the administrator (oversight and corrections),
     * the most recently given or changed first.
     *
     * @param array{class_id?: int, class_subject_id?: int, term_id?: int, q?: string} $filters
     */
    public static function search(int $academicYearId, array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::searchConditions($academicYearId, $filters);

        return self::fetchAll(
            'SELECT g.id, g.grade, g.points, g.title, g.graded_on, g.created_at, g.updated_at, g.graded_by, g.updated_by,
                    g.assignment_id, g.assessment_id, g.class_subject_id,
                    gt.name AS type_name, t.name AS term_name, t.sort_order AS term_order,
                    a.title AS assignment_title, x.title AS assessment_title, COALESCE(a.max_points, x.max_points) AS max_points,
                    st.id AS student_id, st.first_name AS student_first_name, st.last_name AS student_last_name,
                    c.grade_level, c.section, s.name AS subject_name,
                    gb.first_name AS graded_by_first_name, gb.last_name AS graded_by_last_name,
                    ub.first_name AS updated_by_first_name, ub.last_name AS updated_by_last_name, ub.role AS updated_by_role
               FROM grades g ' . self::SEARCH_JOINS . '
               LEFT JOIN assignments a ON a.id = g.assignment_id
               LEFT JOIN assessments x ON x.id = g.assessment_id
               LEFT JOIN users gb ON gb.id = g.graded_by
               LEFT JOIN users ub ON ub.id = g.updated_by
              WHERE ' . $where . '
              ORDER BY COALESCE(g.updated_at, g.created_at) DESC, g.id DESC
              LIMIT :limit OFFSET :offset',
            $params + ['limit' => $limit, 'offset' => $offset]
        );
    }

    public static function countSearch(int $academicYearId, array $filters): int
    {
        [$where, $params] = self::searchConditions($academicYearId, $filters);

        return (int) self::fetchValue('SELECT COUNT(*) FROM grades g ' . self::SEARCH_JOINS . ' WHERE ' . $where, $params);
    }

    private const SEARCH_JOINS = 'JOIN grade_types gt ON gt.id = g.grade_type_id
               JOIN terms t ON t.id = g.term_id
               JOIN users st ON st.id = g.student_id
               JOIN class_subjects cs ON cs.id = g.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id';

    /**
     * WHERE clause for search()/countSearch() — shared with TermGrade's list.
     * Only fixed SQL fragments are concatenated; every value is a bound parameter.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public static function searchConditions(int $academicYearId, array $filters, string $alias = 'g'): array
    {
        if (!in_array($alias, ['g', 'tg'], true)) {
            throw new \InvalidArgumentException('Unknown table alias: ' . $alias);
        }

        $where = ['c.academic_year_id = :year'];
        $params = ['year' => $academicYearId];

        if (isset($filters['class_id'])) {
            $where[] = 'cs.class_id = :class_id';
            $params['class_id'] = (int) $filters['class_id'];
        }
        if (isset($filters['class_subject_id'])) {
            $where[] = $alias . '.class_subject_id = :cs_id';
            $params['cs_id'] = (int) $filters['class_subject_id'];
        }
        if (isset($filters['term_id'])) {
            $where[] = $alias . '.term_id = :term_id';
            $params['term_id'] = (int) $filters['term_id'];
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where[] = "(CONCAT(st.first_name, ' ', st.last_name) LIKE :q1 OR CONCAT(st.last_name, ' ', st.first_name) LIKE :q2)";
            $params += ['q1' => $like, 'q2' => $like];
        }

        return [implode(' AND ', $where), $params];
    }
}
