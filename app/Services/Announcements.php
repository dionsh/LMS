<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Support\Format;
use App\Support\Labels;
use DateTimeInterface;
use LogicException;

/**
 * Saving announcements (W7). One is published the moment it is saved and
 * keeps that moment when it is changed later. Every new one, change and
 * deletion is written to the activity log with who did it and for whom the
 * announcement is; saving one unchanged changes and logs nothing.
 */
final class Announcements
{
    /**
     * @param array $data AnnouncementForm::data()
     * @return array the new announcement (Announcement::find())
     */
    public static function create(array $data, int $authorId, DateTimeInterface $now): array
    {
        return Database::transaction(static function () use ($data, $authorId, $now): array {
            $id = Announcement::create($data + ['published_at' => $now->format('Y-m-d H:i:s')], $authorId);
            $announcement = Announcement::find($id) ?? throw new LogicException('Announcement vanished.');

            ActivityLog::record($authorId, 'announcement.created',
                'Publikoi njoftimin “' . $announcement['title'] . '” (' . self::forWhom($announcement) . ').', 'announcement', $id);

            return $announcement;
        });
    }

    /**
     * @param array $data AnnouncementForm::data()
     * @return bool false when nothing was different
     */
    public static function update(array $announcement, array $data, int $userId): bool
    {
        if (!self::differs($announcement, $data)) {
            return false;
        }

        Database::transaction(static function () use ($announcement, $data, $userId): void {
            $id = (int) $announcement['id'];
            Announcement::update($id, $data);
            $updated = Announcement::find($id) ?? throw new LogicException('Announcement vanished.');

            ActivityLog::record($userId, 'announcement.updated',
                'Ndryshoi njoftimin “' . $updated['title'] . '” (' . self::forWhom($updated) . ').', 'announcement', $id);
        });

        return true;
    }

    public static function delete(array $announcement, int $userId): void
    {
        Database::transaction(static function () use ($announcement, $userId): void {
            Announcement::delete((int) $announcement['id']);

            ActivityLog::record($userId, 'announcement.deleted',
                'Fshiu njoftimin “' . $announcement['title'] . '” (' . self::forWhom($announcement) . ').', 'announcement', (int) $announcement['id']);
        });
    }

    /** "për të gjithë", "për klasën XII-1" — in the middle of a sentence. */
    public static function forWhom(array $announcement): string
    {
        return lcfirst(Labels::audience(
            (string) $announcement['audience'],
            $announcement['grade_level'] !== null ? (int) $announcement['grade_level'] : null,
            $announcement['section'] !== null ? (int) $announcement['section'] : null,
        ));
    }

    /**
     * Who signs it for its readers: a teacher by name ("Prof. Enver Bajrami"),
     * the administrators as "Administrata e shkollës"; null when the author's
     * account is gone.
     */
    public static function author(array $announcement): ?string
    {
        return match ($announcement['author_role']) {
            'teacher' => Format::personName($announcement['author_title'], (string) $announcement['author_first_name'], (string) $announcement['author_last_name']),
            'admin'   => 'Administrata e shkollës',
            default   => null,
        };
    }

    /** Whether it has expired by $now (Y-m-d H:i:s): its last day is over. */
    public static function hasExpired(array $announcement, string $now): bool
    {
        return $announcement['expires_at'] !== null && (string) $announcement['expires_at'] <= $now;
    }

    private static function differs(array $announcement, array $data): bool
    {
        $classId = $announcement['class_id'] !== null ? (int) $announcement['class_id'] : null;

        return $data['title'] !== (string) $announcement['title']
            || $data['body'] !== (string) $announcement['body']
            || $data['audience'] !== (string) $announcement['audience']
            || $data['class_id'] !== $classId
            || $data['is_pinned'] !== ((int) $announcement['is_pinned'] === 1)
            || $data['expires_at'] !== ($announcement['expires_at'] !== null ? (string) $announcement['expires_at'] : null);
    }
}
