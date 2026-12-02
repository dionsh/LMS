<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Announcements (njoftimet, W7): posts inside the portal for everyone, the
 * students, the teachers or one class. They show from `published_at` until
 * `expires_at` (when set); pinned ones stay on top. "Now" is always passed in,
 * so the development clock (?tani=) works here too.
 */
final class Announcement extends Model
{
    /** Who an announcement is for (announcements.audience). */
    public const AUDIENCES = ['everyone', 'students', 'teachers', 'class'];

    private const COLUMNS = 'a.id, a.author_id, a.title, a.body, a.audience, a.class_id, a.is_pinned,
                    a.published_at, a.expires_at, a.created_at, a.updated_at,
                    u.first_name AS author_first_name, u.last_name AS author_last_name, u.role AS author_role,
                    tp.title AS author_title,
                    c.grade_level, c.section, c.academic_year_id';

    private const JOINS = 'LEFT JOIN users u ON u.id = a.author_id
               LEFT JOIN teacher_profiles tp ON tp.user_id = a.author_id
               LEFT JOIN classes c ON c.id = a.class_id';

    /** Pinned first, then the newest. */
    private const ORDER = 'a.is_pinned DESC, a.published_at DESC, a.id DESC';

    public static function find(int $id): ?array
    {
        return self::fetchOne('SELECT ' . self::COLUMNS . ' FROM announcements a ' . self::JOINS . ' WHERE a.id = ?', [$id]);
    }

    /** @param array{title: string, body: string, audience: string, class_id: ?int, is_pinned: bool, published_at: string, expires_at: ?string} $data */
    public static function create(array $data, int $authorId): int
    {
        return self::insert(
            'INSERT INTO announcements (author_id, title, body, audience, class_id, is_pinned, published_at, expires_at)
             VALUES (:author, :title, :body, :audience, :class, :pinned, :published, :expires)',
            [
                'author' => $authorId, 'title' => $data['title'], 'body' => $data['body'], 'audience' => $data['audience'],
                'class' => $data['class_id'], 'pinned' => $data['is_pinned'] ? 1 : 0,
                'published' => $data['published_at'], 'expires' => $data['expires_at'],
            ]
        );
    }

    /** Everything but the author and the moment it was published. */
    public static function update(int $id, array $data): void
    {
        self::execute(
            'UPDATE announcements SET title = :title, body = :body, audience = :audience, class_id = :class,
                                      is_pinned = :pinned, expires_at = :expires
              WHERE id = :id',
            [
                'title' => $data['title'], 'body' => $data['body'], 'audience' => $data['audience'], 'class' => $data['class_id'],
                'pinned' => $data['is_pinned'] ? 1 : 0, 'expires' => $data['expires_at'], 'id' => $id,
            ]
        );
    }

    public static function delete(int $id): void
    {
        self::execute('DELETE FROM announcements WHERE id = ?', [$id]);
    }

    /** Shown now: published, and its last day not over. Binds :now1 and :now2. */
    private const SHOWING = 'a.published_at <= :now1 AND (a.expires_at IS NULL OR a.expires_at > :now2)';

    /** For a student: for everyone, for the students, and for their class. Binds :class. */
    private const FOR_STUDENT = "(a.audience IN ('everyone', 'students') OR (a.audience = 'class' AND a.class_id = :class))";

    /** For a teacher: for everyone, for the teachers, and for the classes they teach or lead (by anyone). */
    private const FOR_TEACHER = "(a.audience IN ('everyone', 'teachers') OR (a.audience = 'class' AND a.class_id IN (%s)))";

    /** What a student reads now (their class this year, or none): pinned first, then the newest. */
    public static function forStudent(?int $classId, string $now, int $limit, int $offset = 0): array
    {
        return self::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM announcements a ' . self::JOINS . '
              WHERE ' . self::FOR_STUDENT . ' AND ' . self::SHOWING . '
              ORDER BY ' . self::ORDER . '
              LIMIT :limit OFFSET :offset',
            ['class' => $classId ?? 0, 'now1' => $now, 'now2' => $now, 'limit' => $limit, 'offset' => $offset]
        );
    }

    public static function countForStudent(?int $classId, string $now): int
    {
        return (int) self::fetchValue(
            'SELECT COUNT(*) FROM announcements a WHERE ' . self::FOR_STUDENT . ' AND ' . self::SHOWING,
            ['class' => $classId ?? 0, 'now1' => $now, 'now2' => $now]
        );
    }

    /**
     * What a teacher reads now: for everyone, for the teachers, and for the
     * classes they teach or lead this year. Their own are among them.
     */
    public static function forTeacher(int $teacherId, int $academicYearId, string $now, int $limit, int $offset = 0): array
    {
        return self::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM announcements a ' . self::JOINS . '
              WHERE ' . sprintf(self::FOR_TEACHER, self::TEACHER_CLASSES) . ' AND ' . self::SHOWING . '
              ORDER BY ' . self::ORDER . '
              LIMIT :limit OFFSET :offset',
            self::teacherParams($teacherId, $academicYearId) + ['now1' => $now, 'now2' => $now, 'limit' => $limit, 'offset' => $offset]
        );
    }

    public static function countForTeacher(int $teacherId, int $academicYearId, string $now): int
    {
        return (int) self::fetchValue(
            'SELECT COUNT(*) FROM announcements a WHERE ' . sprintf(self::FOR_TEACHER, self::TEACHER_CLASSES) . ' AND ' . self::SHOWING,
            self::teacherParams($teacherId, $academicYearId) + ['now1' => $now, 'now2' => $now]
        );
    }

    /** @return array<string, int> the parameters of TEACHER_CLASSES */
    private static function teacherParams(int $teacherId, int $academicYearId): array
    {
        return ['teacher1' => $teacherId, 'year1' => $academicYearId, 'teacher2' => $teacherId, 'year2' => $academicYearId];
    }

    /** The classes a teacher may write to: those they teach or lead in the year. */
    private const TEACHER_CLASSES = 'SELECT cs.class_id FROM class_subjects cs JOIN classes cc ON cc.id = cs.class_id
                                      WHERE cs.teacher_id = :teacher1 AND cc.academic_year_id = :year1
                                     UNION
                                     SELECT hc.id FROM classes hc WHERE hc.homeroom_teacher_id = :teacher2 AND hc.academic_year_id = :year2';

    /**
     * The classes a teacher may write to this year, as options: id,
     * grade_level, section, ordered like the school lists them.
     */
    public static function classesForTeacher(int $teacherId, int $academicYearId): array
    {
        return self::fetchAll(
            'SELECT c.id, c.grade_level, c.section, c.homeroom_teacher_id = :teacher0 AS is_homeroom
               FROM classes c
              WHERE c.id IN (' . self::TEACHER_CLASSES . ')
              ORDER BY c.grade_level, c.section',
            ['teacher0' => $teacherId] + self::teacherParams($teacherId, $academicYearId)
        );
    }

    /** A teacher's own announcements, every state, newest first. */
    public static function byAuthor(int $authorId, int $limit, int $offset): array
    {
        return self::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM announcements a ' . self::JOINS . '
              WHERE a.author_id = :author
              ORDER BY a.published_at DESC, a.id DESC
              LIMIT :limit OFFSET :offset',
            ['author' => $authorId, 'limit' => $limit, 'offset' => $offset]
        );
    }

    public static function countByAuthor(int $authorId): int
    {
        return (int) self::fetchValue('SELECT COUNT(*) FROM announcements WHERE author_id = ?', [$authorId]);
    }

    /** The author's announcement with this title, if any (keeps the demo data from being added twice). */
    public static function idByTitle(int $authorId, string $title): ?int
    {
        $id = self::fetchValue('SELECT id FROM announcements WHERE author_id = ? AND title = ? LIMIT 1', [$authorId, $title]);

        return $id !== null && $id !== false ? (int) $id : null;
    }

    /**
     * Every announcement, for the administrator: filters q (title or text),
     * audience (one of AUDIENCES), class_id, state ('active' | 'expired').
     */
    public static function search(array $filters, string $now, int $limit, int $offset): array
    {
        [$where, $params] = self::searchConditions($filters, $now);

        return self::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM announcements a ' . self::JOINS . '
              WHERE ' . $where . '
              ORDER BY ' . self::ORDER . '
              LIMIT :limit OFFSET :offset',
            $params + ['limit' => $limit, 'offset' => $offset]
        );
    }

    public static function countSearch(array $filters, string $now): int
    {
        [$where, $params] = self::searchConditions($filters, $now);

        return (int) self::fetchValue('SELECT COUNT(*) FROM announcements a WHERE ' . $where, $params);
    }

    /**
     * Only fixed SQL fragments are joined; every value is a bound parameter.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private static function searchConditions(array $filters, string $now): array
    {
        $where = ['1 = 1'];
        $params = [];

        if (isset($filters['audience']) && in_array($filters['audience'], self::AUDIENCES, true)) {
            $where[] = 'a.audience = :audience';
            $params['audience'] = $filters['audience'];
        }
        if (isset($filters['class_id'])) {
            $where[] = 'a.class_id = :class_id';
            $params['class_id'] = (int) $filters['class_id'];
        }
        if (($filters['state'] ?? null) === 'active') {
            $where[] = '(a.expires_at IS NULL OR a.expires_at > :now)';
            $params['now'] = $now;
        } elseif (($filters['state'] ?? null) === 'expired') {
            $where[] = 'a.expires_at IS NOT NULL AND a.expires_at <= :now';
            $params['now'] = $now;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where[] = '(a.title LIKE :q1 OR a.body LIKE :q2)';
            $params += ['q1' => $like, 'q2' => $like];
        }

        return [implode(' AND ', $where), $params];
    }
}
