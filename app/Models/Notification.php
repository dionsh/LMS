<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Personal notifications (lajmërimet, the bell). `url` is always an internal path.
 */
final class Notification extends Model
{
    /**
     * Notify every student of a class. A student who still has an unread
     * notification of the same type is not notified again, so saving a
     * timetable several times in a row does not pile them up.
     *
     * @return int how many students were notified
     */
    public static function notifyClass(int $classId, string $type, string $title, ?string $body, ?string $url): int
    {
        return self::execute(
            "INSERT INTO notifications (user_id, type, title, body, url)
             SELECT en.student_id, :type1, :title, :body, :url
               FROM enrollments en
               JOIN users u ON u.id = en.student_id AND u.status = 'active'
              WHERE en.class_id = :class
                AND NOT EXISTS (SELECT 1 FROM notifications n
                                 WHERE n.user_id = en.student_id AND n.type = :type2 AND n.read_at IS NULL)",
            ['type1' => $type, 'title' => $title, 'body' => $body, 'url' => $url, 'class' => $classId, 'type2' => $type]
        );
    }

    /**
     * Notify every student of a class about one thing (e.g. a published
     * assignment, by its URL). A student who has not yet read a notification
     * about the same thing is not notified twice.
     *
     * @return int how many students were notified
     */
    public static function notifyClassAbout(int $classId, string $type, string $title, ?string $body, string $url): int
    {
        return self::execute(
            "INSERT INTO notifications (user_id, type, title, body, url)
             SELECT en.student_id, :type1, :title, :body, :url1
               FROM enrollments en
               JOIN users u ON u.id = en.student_id AND u.status = 'active'
              WHERE en.class_id = :class
                AND NOT EXISTS (SELECT 1 FROM notifications n
                                 WHERE n.user_id = en.student_id AND n.type = :type2 AND n.url = :url2 AND n.read_at IS NULL)",
            ['type1' => $type, 'title' => $title, 'body' => $body, 'url1' => $url, 'class' => $classId, 'type2' => $type, 'url2' => $url]
        );
    }

    /**
     * Notify one person about one thing. While they still have an unread
     * notification of the same type about it, that one is brought up to date
     * instead (e.g. a mark changed twice in a row is one notification).
     */
    public static function notifyUser(int $userId, string $type, string $title, ?string $body, string $url): void
    {
        $unread = self::fetchValue(
            'SELECT id FROM notifications WHERE user_id = ? AND type = ? AND url = ? AND read_at IS NULL LIMIT 1',
            [$userId, $type, $url]
        );

        if ($unread !== null) {
            self::execute('UPDATE notifications SET title = ?, body = ?, created_at = NOW() WHERE id = ?', [$title, $body, (int) $unread]);
            return;
        }

        self::run(
            'INSERT INTO notifications (user_id, type, title, body, url) VALUES (?, ?, ?, ?, ?)',
            [$userId, $type, $title, $body, $url]
        );
    }

    /**
     * Remove a user's unread notification that still says exactly this (e.g.
     * about a mark taken back before it was read). Read ones stay: they were
     * seen. Returns how many went.
     */
    public static function deleteUnreadWith(int $userId, string $type, string $url, string $body): int
    {
        return self::execute(
            'DELETE FROM notifications WHERE user_id = ? AND type = ? AND url = ? AND body = ? AND read_at IS NULL',
            [$userId, $type, $url, $body]
        );
    }

    /** Remove every notification about something that can no longer be opened (an assignment taken back or deleted). */
    public static function deleteAbout(string $type, string $url): int
    {
        return self::execute('DELETE FROM notifications WHERE type = ? AND url = ?', [$type, $url]);
    }

    /** Mark a user's unread notifications of one type as read (e.g. on opening the timetable). */
    public static function markTypeRead(int $userId, string $type): void
    {
        self::execute(
            'UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND type = ? AND read_at IS NULL',
            [$userId, $type]
        );
    }

    /** The user's unread notifications of one type, newest first. */
    public static function unreadOfType(int $userId, string $type): array
    {
        return self::fetchAll(
            'SELECT id, title, body, url, created_at FROM notifications
              WHERE user_id = ? AND type = ? AND read_at IS NULL ORDER BY created_at DESC',
            [$userId, $type]
        );
    }

    /** How many notifications the user has not read (the number on the bell). */
    public static function unreadCount(int $userId): int
    {
        return (int) self::fetchValue('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$userId]);
    }

    /** A page of the user's notifications, the newest (or the latest brought up to date) first. */
    public static function forUser(int $userId, int $limit, int $offset): array
    {
        return self::fetchAll(
            'SELECT id, type, title, body, url, read_at, created_at FROM notifications
              WHERE user_id = :user
              ORDER BY created_at DESC, id DESC
              LIMIT :limit OFFSET :offset',
            ['user' => $userId, 'limit' => $limit, 'offset' => $offset]
        );
    }

    public static function countForUser(int $userId): int
    {
        return (int) self::fetchValue('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$userId]);
    }

    public static function find(int $id): ?array
    {
        return self::fetchOne('SELECT id, user_id, type, title, body, url, read_at, created_at FROM notifications WHERE id = ?', [$id]);
    }

    /** Mark one as read (once: the first time it was opened is kept). */
    public static function markRead(int $id): void
    {
        self::execute('UPDATE notifications SET read_at = NOW() WHERE id = ? AND read_at IS NULL', [$id]);
    }

    /** Mark all of a user's notifications as read; returns how many were unread. */
    public static function markAllRead(int $userId): int
    {
        return self::execute('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [$userId]);
    }
}
