<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Who may change or delete an announcement: the administrator any of them,
 * a teacher only their own. Anyone else gets 404. Reading needs no check of
 * its own: each role's list holds only what is meant for them.
 */
final class AnnouncementPolicy extends Policy
{
    /** @param array|null $announcement Announcement::find() */
    public static function manages(array $user, ?array $announcement): bool
    {
        if ($announcement === null) {
            return false;
        }

        return $user['role'] === 'admin'
            || ($user['role'] === 'teacher'
                && $announcement['author_id'] !== null
                && (int) $announcement['author_id'] === (int) $user['id']);
    }
}
