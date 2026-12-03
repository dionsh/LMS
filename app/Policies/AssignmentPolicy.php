<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Who may open an assignment (and its files):
 * - the teacher who teaches its class-subject now manages it, drafts included;
 * - a student sees it once it is published, if it is for their class this year;
 * - an administrator may look at any of them (oversight).
 * Anyone else gets 404 (Policy::authorize), so nobody learns it exists.
 */
final class AssignmentPolicy extends Policy
{
    /** @param array|null $assignment Assignment::find() */
    public static function manages(array $user, ?array $assignment): bool
    {
        return $assignment !== null
            && $user['role'] === 'teacher'
            && $assignment['teacher_id'] !== null
            && (int) $assignment['teacher_id'] === (int) $user['id']
            && self::isCurrentYear($assignment);
    }

    /** @param array|null $assignment Assignment::find() */
    public static function views(array $user, ?array $assignment): bool
    {
        if ($assignment === null) {
            return false;
        }

        return match ($user['role']) {
            'admin'   => true,
            'teacher' => self::manages($user, $assignment),
            'student' => $assignment['status'] === 'published' && self::isStudentsClass($user, (int) $assignment['class_id']),
            default   => false,
        };
    }
}
