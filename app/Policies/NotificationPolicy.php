<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * A notification is personal: only the person it was written for may open
 * it or mark it as read. Anyone else gets 404.
 */
final class NotificationPolicy extends Policy
{
    /** @param array|null $notification Notification::find() */
    public static function owns(array $user, ?array $notification): bool
    {
        return $notification !== null && (int) $notification['user_id'] === (int) $user['id'];
    }
}
