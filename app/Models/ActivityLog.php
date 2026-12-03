<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Request;
use App\Support\Labels;

/**
 * "Who did what" — shown on the admin dashboard and kept as an audit trail
 * (account changes, password changes, grade corrections, deletions …).
 * Sign-ins are not logged here; they are in login_attempts.
 */
final class ActivityLog extends Model
{
    public static function record(
        ?int $userId,
        string $action,
        string $description,
        ?string $subjectType = null,
        ?int $subjectId = null,
    ): void {
        self::run(
            'INSERT INTO activity_log (user_id, action, subject_type, subject_id, description, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $action, $subjectType, $subjectId, mb_substr($description, 0, 255), Request::current()?->ip()]
        );
    }

    /** The latest entries, newest first, with who made them (the administrator's dashboard). */
    public static function recent(int $limit): array
    {
        return self::fetchAll(
            'SELECT l.id, l.action, l.subject_type, l.subject_id, l.description, l.created_at,
                    u.first_name AS user_first_name, u.last_name AS user_last_name, u.role AS user_role
               FROM activity_log l
               LEFT JOIN users u ON u.id = l.user_id
              ORDER BY l.created_at DESC, l.id DESC
              LIMIT :limit',
            ['limit' => $limit]
        );
    }

    /**
     * The whole log, newest first: filters q (a word in what was done or in
     * the name of who did it) and area (a key of Labels::ACTIVITY_AREAS).
     */
    public static function search(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::conditions($filters);

        return self::fetchAll(
            'SELECT l.id, l.action, l.subject_type, l.subject_id, l.description, l.ip_address, l.created_at,
                    u.first_name AS user_first_name, u.last_name AS user_last_name, u.role AS user_role
               FROM activity_log l
               LEFT JOIN users u ON u.id = l.user_id
              WHERE ' . $where . '
              ORDER BY l.created_at DESC, l.id DESC
              LIMIT :limit OFFSET :offset',
            $params + ['limit' => $limit, 'offset' => $offset]
        );
    }

    public static function countSearch(array $filters): int
    {
        [$where, $params] = self::conditions($filters);

        return (int) self::fetchValue('SELECT COUNT(*) FROM activity_log l LEFT JOIN users u ON u.id = l.user_id WHERE ' . $where, $params);
    }

    /**
     * Only fixed SQL fragments are joined; every value is a bound parameter.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private static function conditions(array $filters): array
    {
        $where = ['1 = 1'];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where[] = "(l.description LIKE :q1 OR CONCAT(u.first_name, ' ', u.last_name) LIKE :q2)";
            $params += ['q1' => $like, 'q2' => $like];
        }

        $area = Labels::ACTIVITY_AREAS[$filters['area'] ?? ''] ?? null;
        if ($area !== null) {
            $parts = [];
            foreach ($area[1] as $i => $action) {
                $parts[] = str_ends_with($action, '.') ? 'l.action LIKE :a' . $i : 'l.action = :a' . $i;
                $params['a' . $i] = str_ends_with($action, '.') ? addcslashes($action, '\\%_') . '%' : $action;
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }

        return [implode(' AND ', $where), $params];
    }

    /** What was done to one record (e.g. the corrections of a mark), newest first, with who did it. */
    public static function forSubject(string $subjectType, int $subjectId, int $limit = 20): array
    {
        return self::fetchAll(
            'SELECT l.id, l.action, l.description, l.created_at,
                    u.first_name AS user_first_name, u.last_name AS user_last_name
               FROM activity_log l
               LEFT JOIN users u ON u.id = l.user_id
              WHERE l.subject_type = :type AND l.subject_id = :id
              ORDER BY l.created_at DESC, l.id DESC
              LIMIT :limit',
            ['type' => $subjectType, 'id' => $subjectId, 'limit' => $limit]
        );
    }
}
