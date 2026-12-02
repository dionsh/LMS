<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Tests, exams, oral answers, in-class projects (`assessments`): marked work
 * that is not handed in through the platform. The teacher schedules it and
 * types the results in afterwards; they become marks in `grades`.
 */
final class Assessment extends Model
{
    private const DETAIL = 'SELECT x.id, x.class_subject_id, x.term_id, x.grade_type_id, x.created_by, x.title, x.description,
                    x.scheduled_on, x.max_points, x.created_at, x.updated_at,
                    gt.code AS type_code, gt.name AS type_name, t.name AS term_name, t.sort_order AS term_order,
                    cs.class_id, cs.subject_id, cs.teacher_id, c.academic_year_id, c.grade_level, c.section,
                    s.name AS subject_name,
                    (SELECT COUNT(*) FROM grades g WHERE g.assessment_id = x.id) AS results,
                    (SELECT AVG(g.grade) FROM grades g WHERE g.assessment_id = x.id) AS average,
                    (SELECT MAX(g.points) FROM grades g WHERE g.assessment_id = x.id) AS highest_points,
                    (SELECT COUNT(*) FROM enrollments en WHERE en.class_id = cs.class_id) AS students
               FROM assessments x
               JOIN class_subjects cs ON cs.id = x.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id
               JOIN grade_types gt ON gt.id = x.grade_type_id
               JOIN terms t ON t.id = x.term_id';

    public static function find(int $id): ?array
    {
        return self::fetchOne(self::DETAIL . ' WHERE x.id = ?', [$id]);
    }

    /**
     * A teacher's assessments this year (the class-subjects they teach now):
     * the ones still to come first (soonest first), then those that are past
     * (most recent first). Limited to one class-subject when given.
     */
    public static function forTeacher(int $teacherId, int $academicYearId, ?int $classSubjectId, string $today): array
    {
        $sql = self::DETAIL . ' WHERE cs.teacher_id = :teacher AND c.academic_year_id = :year';
        $params = ['teacher' => $teacherId, 'year' => $academicYearId, 't1' => $today, 't2' => $today];

        if ($classSubjectId !== null) {
            $sql .= ' AND x.class_subject_id = :cs';
            $params['cs'] = $classSubjectId;
        }

        return self::fetchAll(
            $sql . ' ORDER BY (x.scheduled_on >= :t1) DESC,
                              IF(x.scheduled_on >= :t2, x.scheduled_on, NULL) ASC,
                              x.scheduled_on DESC, x.id DESC',
            $params
        );
    }

    /** What every short list of assessments shows: what, when, where, and the points. */
    private const BRIEF = 'SELECT x.id, x.title, x.scheduled_on, x.max_points, gt.name AS type_name,
                    c.grade_level, c.section, s.name AS subject_name
               FROM assessments x
               JOIN class_subjects cs ON cs.id = x.class_subject_id
               JOIN classes c ON c.id = cs.class_id
               JOIN subjects s ON s.id = cs.subject_id
               JOIN grade_types gt ON gt.id = x.grade_type_id';

    /** The teacher's assessments from today on, the soonest first (the dashboard). */
    public static function upcomingForTeacher(int $teacherId, int $academicYearId, string $today, int $limit): array
    {
        return self::fetchAll(
            self::BRIEF . ' WHERE cs.teacher_id = :teacher AND c.academic_year_id = :year AND x.scheduled_on >= :today
              ORDER BY x.scheduled_on, x.id
              LIMIT :limit',
            ['teacher' => $teacherId, 'year' => $academicYearId, 'today' => $today, 'limit' => $limit]
        );
    }

    /**
     * The teacher's assessments that have been held (before today) and still
     * have no result at all, in a class that has students: the oldest first.
     */
    public static function awaitingResults(int $teacherId, int $academicYearId, string $today): array
    {
        return self::fetchAll(
            self::BRIEF . ' WHERE cs.teacher_id = :teacher AND c.academic_year_id = :year AND x.scheduled_on < :today
                AND NOT EXISTS (SELECT 1 FROM grades g WHERE g.assessment_id = x.id)
                AND EXISTS (SELECT 1 FROM enrollments en WHERE en.class_id = cs.class_id)
              ORDER BY x.scheduled_on, x.id',
            ['teacher' => $teacherId, 'year' => $academicYearId, 'today' => $today]
        );
    }

    /**
     * A class's assessments, with one student's mark: still to come (from
     * $from on, soonest first), or already held (before $from, latest first).
     */
    public static function forStudent(int $studentId, int $classId, string $from, bool $upcoming): array
    {
        return self::fetchAll(
            'SELECT x.id, x.title, x.description, x.scheduled_on, x.max_points, x.class_subject_id,
                    gt.name AS type_name, s.name AS subject_name, g.grade, g.points
               FROM assessments x
               JOIN class_subjects cs ON cs.id = x.class_subject_id
               JOIN subjects s ON s.id = cs.subject_id
               JOIN grade_types gt ON gt.id = x.grade_type_id
               LEFT JOIN grades g ON g.assessment_id = x.id AND g.student_id = :student
              WHERE cs.class_id = :class AND x.scheduled_on ' . ($upcoming ? '>=' : '<') . ' :from
              ORDER BY x.scheduled_on ' . ($upcoming ? 'ASC' : 'DESC') . ', x.id',
            ['student' => $studentId, 'class' => $classId, 'from' => $from]
        );
    }

    /**
     * @param array{class_subject_id: int, term_id: int, grade_type_id: int, title: string, description: ?string,
     *              scheduled_on: string, max_points: ?string} $data
     */
    public static function create(array $data, int $createdBy): int
    {
        return self::insert(
            'INSERT INTO assessments (class_subject_id, term_id, grade_type_id, created_by, title, description, scheduled_on, max_points)
             VALUES (:cs, :term, :type, :by, :title, :description, :date, :points)',
            self::columns($data) + ['by' => $createdBy]
        );
    }

    /** @param array $data as for create() */
    public static function update(int $id, array $data): void
    {
        self::execute(
            'UPDATE assessments SET class_subject_id = :cs, term_id = :term, grade_type_id = :type, title = :title,
                                    description = :description, scheduled_on = :date, max_points = :points
              WHERE id = :id',
            self::columns($data) + ['id' => $id]
        );
    }

    /** The students who have a result in it, by surname (to show those who have since left the class). */
    public static function studentsWithResults(int $id): array
    {
        return self::fetchAll(
            'SELECT u.id, u.first_name, u.last_name, u.status
               FROM grades g JOIN users u ON u.id = g.student_id
              WHERE g.assessment_id = ?
              ORDER BY u.last_name, u.first_name, u.id',
            [$id]
        );
    }

    /** Only while it has no results (marks refer to it: ON DELETE RESTRICT). */
    public static function delete(int $id): void
    {
        self::execute('DELETE FROM assessments WHERE id = ?', [$id]);
    }

    /** The assessment with this title in the class-subject, if any (the demo loader runs twice). */
    public static function idIn(int $classSubjectId, string $title): ?int
    {
        $id = self::fetchValue('SELECT id FROM assessments WHERE class_subject_id = ? AND title = ?', [$classSubjectId, $title]);

        return $id !== null ? (int) $id : null;
    }

    private static function columns(array $data): array
    {
        return [
            'cs'          => $data['class_subject_id'],
            'term'        => $data['term_id'],
            'type'        => $data['grade_type_id'],
            'title'       => $data['title'],
            'description' => $data['description'],
            'date'        => $data['scheduled_on'],
            'points'      => $data['max_points'],
        ];
    }
}
