<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * A student's work on an assignment (`submissions`): one row per student and
 * assignment; handing it in again updates it. The mark itself lives in `grades`.
 */
final class Submission extends Model
{
    /** The student's submission for an assignment, or null when nothing was handed in. */
    public static function findFor(int $assignmentId, int $studentId): ?array
    {
        return self::fetchOne(
            'SELECT id, assignment_id, student_id, body, status, submitted_at, feedback, reviewed_by, reviewed_at
               FROM submissions WHERE assignment_id = ? AND student_id = ?',
            [$assignmentId, $studentId]
        );
    }
}
