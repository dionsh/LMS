<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Materials a teacher attaches to an assignment (`assignment_files`). The file
 * itself is in storage/uploads/assignments/ under `stored_name` (FileStorage).
 */
final class AssignmentFile extends Model
{
    /** An assignment's files in the order they were added. */
    public static function forAssignment(int $assignmentId): array
    {
        return self::fetchAll(
            'SELECT id, assignment_id, original_name, stored_name, mime_type, size_bytes, uploaded_at
               FROM assignment_files WHERE assignment_id = ? ORDER BY id',
            [$assignmentId]
        );
    }

    public static function find(int $id): ?array
    {
        return self::fetchOne(
            'SELECT id, assignment_id, original_name, stored_name, mime_type, size_bytes, uploaded_at
               FROM assignment_files WHERE id = ?',
            [$id]
        );
    }

    /** @param array{original_name: string, stored_name: string, mime_type: string, size_bytes: int} $file */
    public static function create(int $assignmentId, array $file): int
    {
        return self::insert(
            'INSERT INTO assignment_files (assignment_id, original_name, stored_name, mime_type, size_bytes)
             VALUES (?, ?, ?, ?, ?)',
            [$assignmentId, $file['original_name'], $file['stored_name'], $file['mime_type'], $file['size_bytes']]
        );
    }

    public static function delete(int $id): void
    {
        self::execute('DELETE FROM assignment_files WHERE id = ?', [$id]);
    }
}
