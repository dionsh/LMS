<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use DateTimeInterface;

/**
 * Homework and projects handed in through the platform (`assignments`).
 *
 * An assignment belongs to a class-subject ("Matematikë in XII-1"). Whoever
 * teaches that class-subject now manages it, so a teacher who takes a class
 * over mid-year inherits its assignments. The class's students see it once
 * it is published.
 */
final class Assignment extends Model
{
    /** The teacher list's filters (?gjendja=), each a fixed SQL condition. */
    private const STATE_CONDITIONS = [
        'active' => "a.status = 'published' AND a.due_at >= :now_state",
        'draft'  => "a.status = 'draft'",
        'past'   => "a.status = 'published' AND a.due_at < :now_state",
    ];

    /** One assignment with its class, subject, teacher and counts — or null. */
    public static function find(int $id): ?array
    {
        return self::fetchOne(
            'SELECT a.id, a.class_subject_id, a.grade_type_id, a.created_by, a.title, a.description, a.instructions,
                    a.due_at, a.max_points, a.allow_late, a.status, a.published_at, a.created_at, a.updated_at,
                    gt.code AS type_code, gt.name AS type_name,
                    cs.class_id, cs.subject_id, cs.teacher_id,
                    c.academic_year_id, c.grade_level, c.section, c.shift,
                    s.name AS subject_name,
                    u.first_name AS teacher_first_name, u.last_name AS teacher_last_name, tp.title AS teacher_title,
                    (SELECT COUNT(*) FROM assignment_files f WHERE f.assignment_id = a.id) AS files,
                    (SELECT COUNT(*) FROM submissions sb WHERE sb.assignment_id = a.id) AS submissions,
                    (SELECT COUNT(*) FROM grades g WHERE g.assignment_id = a.id) AS grades,
                    (SELECT COUNT(*) FROM enrollments en WHERE en.class_id = cs.class_id) AS students
               FROM assignments a
               JOIN class_subjects cs ON cs.id = a.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id
               JOIN grade_types gt ON gt.id = a.grade_type_id
               LEFT JOIN users u ON u.id = cs.teacher_id
               LEFT JOIN teacher_profiles tp ON tp.user_id = u.id
              WHERE a.id = ?',
            [$id]
        );
    }

    /**
     * A teacher's assignments in a year, for the class-subjects they teach now:
     * open ones first (soonest deadline first), then drafts, then those whose
     * deadline has passed (most recent first).
     *
     * @param array{class_subject_id?: ?int, state?: ?string} $filters
     */
    public static function forTeacher(int $teacherId, int $academicYearId, array $filters, DateTimeInterface $now, int $limit, int $offset): array
    {
        [$where, $params] = self::teacherConditions($teacherId, $academicYearId, $filters, $now);

        return self::fetchAll(
            "SELECT a.id, a.title, a.due_at, a.status, a.published_at, a.allow_late, a.class_subject_id,
                    c.grade_level, c.section, s.name AS subject_name, gt.name AS type_name,
                    (SELECT COUNT(*) FROM assignment_files f WHERE f.assignment_id = a.id) AS files,
                    (SELECT COUNT(*) FROM submissions sb WHERE sb.assignment_id = a.id) AS submissions,
                    (SELECT COUNT(*) FROM enrollments en WHERE en.class_id = c.id) AS students
               FROM assignments a
               JOIN class_subjects cs ON cs.id = a.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id
               JOIN grade_types gt ON gt.id = a.grade_type_id
              WHERE {$where}
              ORDER BY CASE WHEN a.status = 'draft' THEN 1 WHEN a.due_at >= :now_o1 THEN 0 ELSE 2 END,
                       CASE WHEN a.status = 'published' AND a.due_at < :now_o2 THEN NULL ELSE a.due_at END,
                       a.due_at DESC, a.id DESC
              LIMIT :limit OFFSET :offset",
            $params + ['now_o1' => $now, 'now_o2' => $now, 'limit' => $limit, 'offset' => $offset]
        );
    }

    /**
     * How many of a teacher's assignments are in each state (for the filter
     * tabs); limited to one class-subject when given.
     *
     * @return array{all: int, active: int, draft: int, past: int}
     */
    public static function teacherCounts(int $teacherId, int $academicYearId, ?int $classSubjectId, DateTimeInterface $now): array
    {
        [$where, $params] = self::teacherConditions($teacherId, $academicYearId, ['class_subject_id' => $classSubjectId], $now);

        $row = self::fetchOne(
            "SELECT COUNT(*) AS all_count,
                    COALESCE(SUM(a.status = 'published' AND a.due_at >= :now_a), 0) AS active,
                    COALESCE(SUM(a.status = 'draft'), 0) AS draft,
                    COALESCE(SUM(a.status = 'published' AND a.due_at < :now_p), 0) AS past
               FROM assignments a
               JOIN class_subjects cs ON cs.id = a.class_subject_id
               JOIN classes c ON c.id = cs.class_id
              WHERE {$where}",
            $params + ['now_a' => $now, 'now_p' => $now]
        );

        return [
            'all'    => (int) ($row['all_count'] ?? 0),
            'active' => (int) ($row['active'] ?? 0),
            'draft'  => (int) ($row['draft'] ?? 0),
            'past'   => (int) ($row['past'] ?? 0),
        ];
    }

    /** Every assignment of a class-subject, drafts included (the teacher's class page), latest deadline first. */
    public static function forClassSubject(int $classSubjectId): array
    {
        return self::fetchAll(
            'SELECT a.id, a.title, a.due_at, a.status, a.published_at,
                    (SELECT COUNT(*) FROM assignment_files f WHERE f.assignment_id = a.id) AS files,
                    (SELECT COUNT(*) FROM submissions sb WHERE sb.assignment_id = a.id) AS submissions
               FROM assignments a
              WHERE a.class_subject_id = ?
              ORDER BY a.due_at DESC, a.id DESC',
            [$classSubjectId]
        );
    }

    /**
     * The published assignments of a student's class — or of one of its
     * subjects — with the student's own submission, earliest deadline first.
     */
    public static function forStudent(int $studentId, int $classId, ?int $classSubjectId = null): array
    {
        $sql = "SELECT a.id, a.title, a.due_at, a.allow_late, a.max_points, a.published_at, a.class_subject_id,
                       s.name AS subject_name, gt.name AS type_name,
                       (SELECT COUNT(*) FROM assignment_files f WHERE f.assignment_id = a.id) AS files,
                       sb.id AS submission_id, sb.status AS submission_status, sb.submitted_at, g.grade
                  FROM assignments a
                  JOIN class_subjects cs ON cs.id = a.class_subject_id
                  JOIN subjects s ON s.id = cs.subject_id
                  JOIN grade_types gt ON gt.id = a.grade_type_id
                  LEFT JOIN submissions sb ON sb.assignment_id = a.id AND sb.student_id = :student
                  LEFT JOIN grades g ON g.assignment_id = a.id AND g.student_id = :student2
                 WHERE cs.class_id = :class AND a.status = 'published'";
        $params = ['student' => $studentId, 'class' => $classId, 'student2' => $studentId];

        if ($classSubjectId !== null) {
            $sql .= ' AND a.class_subject_id = :cs';
            $params['cs'] = $classSubjectId;
        }

        return self::fetchAll($sql . ' ORDER BY a.due_at, a.id', $params);
    }

    /**
     * The teacher's assignments with work waiting for their review — handed in,
     * or handed in again after it was returned — one row per assignment, the
     * one waiting longest first: how many wait, how many of those came in
     * late, and since when (the teacher's dashboard).
     */
    public static function awaitingReview(int $teacherId, int $academicYearId): array
    {
        return self::fetchAll(
            "SELECT a.id, a.title, a.due_at, c.grade_level, c.section, s.name AS subject_name,
                    COUNT(*) AS waiting, COALESCE(SUM(sb.submitted_at > a.due_at), 0) AS late, MIN(sb.submitted_at) AS since
               FROM submissions sb
               JOIN assignments a ON a.id = sb.assignment_id
               JOIN class_subjects cs ON cs.id = a.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id
              WHERE cs.teacher_id = :teacher AND c.academic_year_id = :year
                AND a.status = 'published' AND sb.status = 'submitted'
              GROUP BY a.id, a.title, a.due_at, c.grade_level, c.section, s.name
              ORDER BY since, a.id",
            ['teacher' => $teacherId, 'year' => $academicYearId]
        );
    }

    /**
     * Every assignment of a school year, for the administrator's oversight, in
     * the order of a teacher's list: open ones first (soonest deadline first),
     * then drafts, then those whose deadline has passed (most recent first).
     *
     * @param array{q?: string, class_id?: int, subject_id?: int, state?: string} $filters
     */
    public static function searchForAdmin(int $academicYearId, array $filters, DateTimeInterface $now, int $limit, int $offset): array
    {
        [$where, $params] = self::adminConditions($academicYearId, $filters, $now);

        return self::fetchAll(
            "SELECT a.id, a.title, a.due_at, a.status, a.published_at, a.class_subject_id,
                    c.grade_level, c.section, s.name AS subject_name, gt.name AS type_name,
                    u.first_name AS teacher_first_name, u.last_name AS teacher_last_name, tp.title AS teacher_title,
                    (SELECT COUNT(*) FROM submissions sb WHERE sb.assignment_id = a.id) AS submissions,
                    (SELECT COUNT(*) FROM enrollments en WHERE en.class_id = c.id) AS students
               FROM assignments a
               JOIN class_subjects cs ON cs.id = a.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id
               JOIN grade_types gt ON gt.id = a.grade_type_id
               LEFT JOIN users u ON u.id = cs.teacher_id
               LEFT JOIN teacher_profiles tp ON tp.user_id = u.id
              WHERE {$where}
              ORDER BY CASE WHEN a.status = 'draft' THEN 1 WHEN a.due_at >= :now_o1 THEN 0 ELSE 2 END,
                       CASE WHEN a.status = 'published' AND a.due_at < :now_o2 THEN NULL ELSE a.due_at END,
                       a.due_at DESC, a.id DESC
              LIMIT :limit OFFSET :offset",
            $params + ['now_o1' => $now, 'now_o2' => $now, 'limit' => $limit, 'offset' => $offset]
        );
    }

    /** @param array $filters as for searchForAdmin() */
    public static function countForAdmin(int $academicYearId, array $filters, DateTimeInterface $now): int
    {
        [$where, $params] = self::adminConditions($academicYearId, $filters, $now);

        return (int) self::fetchValue(
            "SELECT COUNT(*)
               FROM assignments a
               JOIN class_subjects cs ON cs.id = a.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               LEFT JOIN users u ON u.id = cs.teacher_id
              WHERE {$where}",
            $params
        );
    }

    /**
     * The year's homework in figures (Statistikat). "Expected" counts one
     * hand-in per active student of the class for every published assignment
     * whose deadline has passed, and "handed_in_due" how many of those came;
     * the rest covers every hand-in of the year by its state and lateness.
     *
     * @return array{published: int, drafts: int, due: int, expected: int, handed_in_due: int,
     *               handed_in: int, late: int, reviewed: int, waiting: int, returned: int}
     */
    public static function statistics(int $academicYearId, DateTimeInterface $now): array
    {
        $assignments = self::fetchOne(
            "SELECT COALESCE(SUM(x.status = 'published'), 0) AS published,
                    COALESCE(SUM(x.status = 'draft'), 0) AS drafts,
                    COALESCE(SUM(x.is_due), 0) AS due,
                    COALESCE(SUM(CASE WHEN x.is_due = 1 THEN x.students END), 0) AS expected,
                    COALESCE(SUM(CASE WHEN x.is_due = 1 THEN x.handed_in END), 0) AS handed_in_due
               FROM (SELECT a.status, (a.status = 'published' AND a.due_at < :now) AS is_due,
                            (SELECT COUNT(*) FROM enrollments en JOIN users u ON u.id = en.student_id
                              WHERE en.class_id = cs.class_id AND u.status = 'active') AS students,
                            (SELECT COUNT(*) FROM submissions sb
                               JOIN enrollments en ON en.student_id = sb.student_id AND en.class_id = cs.class_id
                               JOIN users u ON u.id = sb.student_id AND u.status = 'active'
                              WHERE sb.assignment_id = a.id) AS handed_in
                       FROM assignments a
                       JOIN class_subjects cs ON cs.id = a.class_subject_id
                       JOIN classes c ON c.id = cs.class_id
                      WHERE c.academic_year_id = :year) x",
            ['now' => $now, 'year' => $academicYearId]
        ) ?? [];

        $submissions = self::fetchOne(
            "SELECT COUNT(*) AS handed_in,
                    COALESCE(SUM(sb.submitted_at > a.due_at), 0) AS late,
                    COALESCE(SUM(sb.status = 'reviewed'), 0) AS reviewed,
                    COALESCE(SUM(sb.status = 'submitted'), 0) AS waiting,
                    COALESCE(SUM(sb.status = 'returned'), 0) AS returned
               FROM submissions sb
               JOIN assignments a ON a.id = sb.assignment_id
               JOIN class_subjects cs ON cs.id = a.class_subject_id
               JOIN classes c ON c.id = cs.class_id
              WHERE c.academic_year_id = ? AND a.status = 'published'",
            [$academicYearId]
        ) ?? [];

        return array_map('intval', $assignments + $submissions);
    }

    /**
     * @param array{class_subject_id: int, grade_type_id: int, title: string, description: string, instructions: ?string,
     *              due_at: string, max_points: ?string, allow_late: bool} $data
     */
    public static function create(array $data, int $createdBy): int
    {
        return self::insert(
            "INSERT INTO assignments (class_subject_id, grade_type_id, created_by, title, description, instructions,
                                      due_at, max_points, allow_late, status)
             VALUES (:cs, :type, :by, :title, :description, :instructions, :due, :points, :late, 'draft')",
            self::columns($data) + ['by' => $createdBy]
        );
    }

    /** @param array $data as for create() */
    public static function update(int $id, array $data): void
    {
        self::execute(
            'UPDATE assignments SET class_subject_id = :cs, grade_type_id = :type, title = :title, description = :description,
                                    instructions = :instructions, due_at = :due, max_points = :points, allow_late = :late
              WHERE id = :id',
            self::columns($data) + ['id' => $id]
        );
    }

    /** From draft to published: students see it from now on (or from $at, for sample data). */
    public static function publish(int $id, ?DateTimeInterface $at = null): void
    {
        self::execute(
            "UPDATE assignments SET status = 'published', published_at = COALESCE(?, NOW()) WHERE id = ? AND status = 'draft'",
            [$at, $id]
        );
    }

    /** The class-subject's assignment with this title, if it has one (sample data is matched by title). */
    public static function idIn(int $classSubjectId, string $title): ?int
    {
        $id = self::fetchValue('SELECT id FROM assignments WHERE class_subject_id = ? AND title = ?', [$classSubjectId, $title]);

        return $id !== null ? (int) $id : null;
    }

    /** Back to draft: students no longer see it. */
    public static function unpublish(int $id): void
    {
        self::execute("UPDATE assignments SET status = 'draft', published_at = NULL WHERE id = ?", [$id]);
    }

    /** Its files' rows go with it (the files on disk are removed by the caller). */
    public static function delete(int $id): void
    {
        self::execute('DELETE FROM assignments WHERE id = ?', [$id]);
    }

    private static function columns(array $data): array
    {
        return [
            'cs'           => $data['class_subject_id'],
            'type'         => $data['grade_type_id'],
            'title'        => $data['title'],
            'description'  => $data['description'],
            'instructions' => $data['instructions'],
            'due'          => $data['due_at'],
            'points'       => $data['max_points'],
            'late'         => $data['allow_late'],
        ];
    }

    /**
     * The oversight's filters: a word in the title or the teacher's name, a
     * class, a subject and a state. Only fixed SQL fragments are joined.
     *
     * @return array{0: string, 1: array<string, mixed>} WHERE clause and its parameters
     */
    private static function adminConditions(int $academicYearId, array $filters, DateTimeInterface $now): array
    {
        $where = 'c.academic_year_id = :year';
        $params = ['year' => $academicYearId];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where .= " AND (a.title LIKE :q1 OR CONCAT(u.first_name, ' ', u.last_name) LIKE :q2)";
            $params += ['q1' => $like, 'q2' => $like];
        }

        if (isset($filters['class_id'])) {
            $where .= ' AND cs.class_id = :class';
            $params['class'] = (int) $filters['class_id'];
        }

        if (isset($filters['subject_id'])) {
            $where .= ' AND cs.subject_id = :subject';
            $params['subject'] = (int) $filters['subject_id'];
        }

        $condition = self::STATE_CONDITIONS[$filters['state'] ?? ''] ?? null;
        if ($condition !== null) {
            $where .= ' AND ' . $condition;
            if (str_contains($condition, ':now_state')) {
                $params['now_state'] = $now;
            }
        }

        return [$where, $params];
    }

    /** @return array{0: string, 1: array<string, mixed>} WHERE clause and its parameters */
    private static function teacherConditions(int $teacherId, int $academicYearId, array $filters, DateTimeInterface $now): array
    {
        $where = 'cs.teacher_id = :teacher AND c.academic_year_id = :year';
        $params = ['teacher' => $teacherId, 'year' => $academicYearId];

        if (($filters['class_subject_id'] ?? null) !== null) {
            $where .= ' AND a.class_subject_id = :cs';
            $params['cs'] = (int) $filters['class_subject_id'];
        }

        $condition = self::STATE_CONDITIONS[$filters['state'] ?? ''] ?? null;
        if ($condition !== null) {
            $where .= ' AND ' . $condition;
            if (str_contains($condition, ':now_state')) {
                $params['now_state'] = $now;
            }
        }

        return [$where, $params];
    }
}
