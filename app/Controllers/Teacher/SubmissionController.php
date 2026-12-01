<?php

declare(strict_types=1);

namespace App\Controllers\Teacher;

use App\Controllers\PortalController;
use App\Core\Response;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Policies\SubmissionPolicy;
use App\Support\AssignmentState;
use App\Support\Clock;

/**
 * /mesimdhenesi/dorezimet/{id} — what one student handed in, for the teacher
 * of the assignment's class-subject (anyone else: 404), with links to the
 * previous and next student's work.
 */
final class SubmissionController extends PortalController
{
    /** GET /mesimdhenesi/dorezimet/{id} */
    public function show(int $id): Response
    {
        $submission = Submission::find($id);
        SubmissionPolicy::authorize(SubmissionPolicy::reviews($this->user(), $submission));

        $now = Clock::now();
        $ids = Submission::idsForAssignment((int) $submission['assignment_id']);
        $at = (int) array_search($id, $ids, true);

        return $this->page('teacher/submission', [
            'title'      => $submission['student_first_name'] . ' ' . $submission['student_last_name'],
            'submission' => $submission,
            'files'      => SubmissionFile::forSubmission($id),
            'state'      => AssignmentState::forStudent($submission['due_at'], $submission['status'], $submission['submitted_at'], $now),
            'previous'   => $ids[$at - 1] ?? null,
            'next'       => $ids[$at + 1] ?? null,
            'position'   => [$at + 1, count($ids)],
            'now'        => $now,
        ], 'assignments');
    }
}
