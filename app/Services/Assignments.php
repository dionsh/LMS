<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\ActivityLog;
use App\Models\Assignment;
use App\Models\AssignmentFile;
use App\Models\Notification;
use App\Support\Format;
use LogicException;
use Throwable;

/**
 * What a teacher does with an assignment: create it (as a draft or published
 * at once), edit it and its files, publish it, take it back to a draft, delete it.
 *
 * - Every change is one transaction. Uploaded files are moved into storage
 *   first and removed again if the transaction fails; files taken off an
 *   assignment are deleted from disk only after it has committed.
 * - Publishing notifies the class's students (the bell, T14) and is logged.
 * - Work that students have handed in or that has marks is never thrown
 *   away: such an assignment cannot go back to a draft or be deleted.
 */
final class Assignments
{
    private const AREA = 'assignments';
    private const NOTIFICATION = 'assignment.published';

    /**
     * @param array      $data  AssignmentForm::data()
     * @param list<array> $files accepted uploads (FileStorage::check())
     * @return array{id: int, notified: int} the new assignment, and how many students were notified
     */
    public static function create(array $data, array $files, bool $publish, int $teacherId): array
    {
        $stored = self::storeAll($files);

        try {
            return Database::transaction(static function () use ($data, $stored, $publish, $teacherId): array {
                $id = Assignment::create($data, $teacherId);

                foreach ($stored as $file) {
                    AssignmentFile::create($id, $file);
                }

                $notified = $publish
                    ? self::publishNow(Assignment::find($id) ?? throw new LogicException('Assignment vanished.'), $teacherId)
                    : 0;

                return ['id' => $id, 'notified' => $notified];
            });
        } catch (Throwable $e) {
            self::unlinkAll($stored);
            throw $e;
        }
    }

    /**
     * Save the form, take off the files ticked for removal, add the new ones,
     * and publish a draft when asked to.
     *
     * @param list<int> $removeFileIds ids of this assignment's files to remove (others are ignored)
     * @return int students notified (when it was published now)
     */
    public static function update(array $assignment, array $data, array $files, array $removeFileIds, bool $publish, int $teacherId): int
    {
        $id = (int) $assignment['id'];
        $stored = self::storeAll($files);
        $removed = [];

        try {
            $notified = Database::transaction(static function () use ($id, $assignment, $data, $stored, $removeFileIds, $publish, $teacherId, &$removed): int {
                Assignment::update($id, $data);

                foreach (AssignmentFile::forAssignment($id) as $file) {
                    if (in_array((int) $file['id'], $removeFileIds, true)) {
                        AssignmentFile::delete((int) $file['id']);
                        $removed[] = $file['stored_name'];
                    }
                }

                foreach ($stored as $file) {
                    AssignmentFile::create($id, $file);
                }

                return $publish && $assignment['status'] === 'draft'
                    ? self::publishNow(Assignment::find($id) ?? throw new LogicException('Assignment vanished.'), $teacherId)
                    : 0;
            });
        } catch (Throwable $e) {
            self::unlinkAll($stored);
            throw $e;
        }

        foreach ($removed as $storedName) {
            FileStorage::delete(self::AREA, $storedName);
        }

        return $notified;
    }

    /** @return int how many students were notified */
    public static function publish(array $assignment, int $userId): int
    {
        return Database::transaction(static fn (): int => self::publishNow($assignment, $userId));
    }

    /** Back to a draft: students no longer see it, and their notifications about it go. */
    public static function unpublish(array $assignment, int $userId): void
    {
        self::assertNothingHandedIn($assignment);

        Database::transaction(static function () use ($assignment, $userId): void {
            Assignment::unpublish((int) $assignment['id']);
            Notification::deleteAbout(self::NOTIFICATION, self::studentUrl((int) $assignment['id']));
            ActivityLog::record($userId, 'assignment.unpublished', 'E ktheu në skicë detyrën “' . $assignment['title'] . '” (' . self::where($assignment) . ').', 'assignment', (int) $assignment['id']);
        });
    }

    public static function delete(array $assignment, int $userId): void
    {
        self::assertNothingHandedIn($assignment);
        $files = AssignmentFile::forAssignment((int) $assignment['id']);

        Database::transaction(static function () use ($assignment, $userId): void {
            Notification::deleteAbout(self::NOTIFICATION, self::studentUrl((int) $assignment['id']));
            Assignment::delete((int) $assignment['id']);
            ActivityLog::record($userId, 'assignment.deleted', 'Fshiu detyrën “' . $assignment['title'] . '” (' . self::where($assignment) . ').', 'assignment', (int) $assignment['id']);
        });

        foreach ($files as $file) {
            FileStorage::delete(self::AREA, $file['stored_name']);
        }
    }

    /** Where students open it: '/nxenesi/detyrat/12' (notifications keep app paths). */
    public static function studentUrl(int $id): string
    {
        return '/nxenesi/detyrat/' . $id;
    }

    /** "XII-1 · Matematikë" */
    public static function where(array $assignment): string
    {
        return Format::classLabel((int) $assignment['grade_level'], (int) $assignment['section']) . ' · ' . $assignment['subject_name'];
    }

    /** Publish inside an open transaction; returns how many students were notified. */
    private static function publishNow(array $assignment, int $userId): int
    {
        Assignment::publish((int) $assignment['id']);

        $notified = Notification::notifyClassAbout(
            (int) $assignment['class_id'],
            self::NOTIFICATION,
            mb_substr('Detyrë e re: ' . $assignment['title'], 0, 200),
            mb_substr($assignment['subject_name'] . ' · afati ' . Format::date($assignment['due_at'], 'deadline'), 0, 500),
            self::studentUrl((int) $assignment['id'])
        );

        ActivityLog::record($userId, 'assignment.published', 'Publikoi detyrën “' . $assignment['title'] . '” (' . self::where($assignment) . ').', 'assignment', (int) $assignment['id']);

        return $notified;
    }

    private static function assertNothingHandedIn(array $assignment): void
    {
        if ((int) $assignment['submissions'] > 0 || (int) $assignment['grades'] > 0) {
            throw new LogicException('An assignment with submissions or marks is kept.');
        }
    }

    /** @return list<array> rows for AssignmentFile::create() */
    private static function storeAll(array $files): array
    {
        $stored = [];

        try {
            foreach ($files as $file) {
                $stored[] = FileStorage::store($file, self::AREA);
            }
        } catch (Throwable $e) {
            self::unlinkAll($stored);
            throw $e;
        }

        return $stored;
    }

    private static function unlinkAll(array $stored): void
    {
        foreach ($stored as $file) {
            FileStorage::delete(self::AREA, $file['stored_name']);
        }
    }
}
