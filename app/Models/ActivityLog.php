<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Request;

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
