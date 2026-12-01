<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Submission;
use App\Models\SubmissionFile;
use DateTimeImmutable;
use DateTimeInterface;
use Throwable;

/**
 * Handing work in (ARCHITECTURE §9.2):
 * - the first time, while the deadline is ahead — or after it when the
 *   teacher accepts late work, and then it is marked "Me vonesë";
 * - changing it, until the deadline, while the teacher has not reviewed it;
 * - again at any time once the teacher has returned it for revision;
 * - never once it has been reviewed.
 * Text and/or up to five files; every change is one transaction, and files
 * follow the same rules as the teacher's materials (FileStorage).
 */
final class Submissions
{
    public const TEXT_MAX = 20000;
    private const AREA = 'submissions';

    /** null when the student may hand in (or change) their work now; otherwise why not, in words. */
    public static function blockedReason(array $assignment, ?array $submission, DateTimeInterface $now): ?string
    {
        $passed = new DateTimeImmutable($assignment['due_at']) < $now;

        if ($submission === null) {
            return $passed && (int) $assignment['allow_late'] !== 1
                ? 'Afati ka kaluar dhe kjo detyrë nuk pranon dorëzime me vonesë.'
                : null;
        }

        return match ($submission['status']) {
            'returned' => null,
            'reviewed' => 'Detyra është vlerësuar, prandaj dorëzimi nuk ndryshon më.',
            default    => $passed ? 'Afati ka kaluar, prandaj dorëzimi nuk mund të ndryshohet më.' : null,
        };
    }

    /** Was work handed in at $at late for this assignment? */
    public static function isLate(array $assignment, DateTimeInterface $at): bool
    {
        return $at > new DateTimeImmutable($assignment['due_at']);
    }

    /**
     * Hand in, or hand in again: the text, the files kept and the new files.
     * The moment comes from the caller (Clock::now()), so it matches the deadline check.
     *
     * @param list<array> $files         accepted uploads (FileStorage::check())
     * @param list<int>   $removeFileIds files of this submission to remove (others are ignored)
     */
    public static function handIn(array $assignment, int $studentId, ?string $body, array $files, array $removeFileIds, DateTimeInterface $at): int
    {
        $stored = self::storeAll($files);
        $removed = [];

        try {
            $id = Database::transaction(static function () use ($assignment, $studentId, $body, $stored, $removeFileIds, $at, &$removed): int {
                $id = Submission::handIn((int) $assignment['id'], $studentId, $body, $at);

                foreach (SubmissionFile::forSubmission($id) as $file) {
                    if (in_array((int) $file['id'], $removeFileIds, true)) {
                        SubmissionFile::delete((int) $file['id']);
                        $removed[] = $file['stored_name'];
                    }
                }

                foreach ($stored as $file) {
                    SubmissionFile::create($id, $file);
                }

                return $id;
            });
        } catch (Throwable $e) {
            foreach ($stored as $file) {
                FileStorage::delete(self::AREA, $file['stored_name']);
            }
            throw $e;
        }

        foreach ($removed as $storedName) {
            FileStorage::delete(self::AREA, $storedName);
        }

        return $id;
    }

    /** @return list<array> rows for SubmissionFile::create() */
    private static function storeAll(array $files): array
    {
        $stored = [];

        try {
            foreach ($files as $file) {
                $stored[] = FileStorage::store($file, self::AREA);
            }
        } catch (Throwable $e) {
            foreach ($stored as $file) {
                FileStorage::delete(self::AREA, $file['stored_name']);
            }
            throw $e;
        }

        return $stored;
    }
}
