<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Files a student hands in (`submission_files`). The file itself is in
 * storage/uploads/submissions/ under `stored_name` (FileStorage).
 */
final class SubmissionFile extends Model
{
    /** A submission's files in the order they were added. */
    public static function forSubmission(int $submissionId): array
    {
        return self::fetchAll(
            'SELECT id, submission_id, original_name, stored_name, mime_type, size_bytes, uploaded_at
               FROM submission_files WHERE submission_id = ? ORDER BY id',
            [$submissionId]
        );
    }

    public static function find(int $id): ?array
    {
        return self::fetchOne(
            'SELECT id, submission_id, original_name, stored_name, mime_type, size_bytes, uploaded_at
               FROM submission_files WHERE id = ?',
            [$id]
        );
    }

    /** @param array{original_name: string, stored_name: string, mime_type: string, size_bytes: int} $file */
    public static function create(int $submissionId, array $file): int
    {
        return self::insert(
            'INSERT INTO submission_files (submission_id, original_name, stored_name, mime_type, size_bytes)
             VALUES (?, ?, ?, ?, ?)',
            [$submissionId, $file['original_name'], $file['stored_name'], $file['mime_type'], $file['size_bytes']]
        );
    }

    public static function delete(int $id): void
    {
        self::execute('DELETE FROM submission_files WHERE id = ?', [$id]);
    }
}
