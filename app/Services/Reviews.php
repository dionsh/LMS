<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Grade;
use App\Models\Notification;
use App\Models\Submission;
use App\Models\Term;
use RuntimeException;

/**
 * The teacher's answer to a submission (W3, step 4):
 * - review it: the comment, the mark (and points) and "E vlerësuar"; the mark
 *   goes into `grades` under the term of the assignment's deadline;
 * - or return it for revision with a comment; the student may hand it in again.
 * Either way the student is notified (one unread notification per kind,
 * brought up to date when the teacher changes their mind).
 */
final class Reviews
{
    /**
     * @param array       $submission Submission::find()
     * @param array       $assignment Assignment::find() of that submission
     * @param string|null $points     "17.50", or null
     */
    public static function review(array $submission, array $assignment, int $grade, ?string $points, ?string $feedback, int $teacherId): void
    {
        $term = Term::forDate((int) $assignment['academic_year_id'], substr((string) $assignment['due_at'], 0, 10))
            ?? throw new RuntimeException('The school year has no terms, so a mark cannot be filed.');

        Database::transaction(static function () use ($submission, $assignment, $grade, $points, $feedback, $teacherId, $term): void {
            Submission::markReviewed((int) $submission['id'], $feedback, $teacherId);
            Grade::saveForAssignment($assignment, (int) $submission['student_id'], (int) $term['id'], $grade, $points, $teacherId);
            Notification::notifyUser(
                (int) $submission['student_id'],
                'submission.reviewed',
                mb_substr('U vlerësua: ' . $assignment['title'], 0, 200),
                $assignment['subject_name'] . ' · nota ' . GradeScale::label($grade),
                Assignments::studentUrl((int) $assignment['id'])
            );
        });
    }

    public static function returnForRevision(array $submission, array $assignment, string $feedback, int $teacherId): void
    {
        Database::transaction(static function () use ($submission, $assignment, $feedback, $teacherId): void {
            Submission::markReturned((int) $submission['id'], $feedback, $teacherId);
            Notification::notifyUser(
                (int) $submission['student_id'],
                'submission.returned',
                mb_substr('Kthyer për përmirësim: ' . $assignment['title'], 0, 200),
                $assignment['subject_name'] . ' · shikoni komentin e mësimdhënësit',
                Assignments::studentUrl((int) $assignment['id'])
            );
        });
    }
}
