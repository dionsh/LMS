<?php

declare(strict_types=1);

namespace App\Controllers\Teacher;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Models\Assignment;
use App\Models\Grade;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Policies\SubmissionPolicy;
use App\Services\GradeScale;
use App\Services\ReviewForm;
use App\Services\Reviews;
use App\Support\AssignmentState;
use App\Support\Clock;

/**
 * /mesimdhenesi/dorezimet/{id} — what one student handed in, for the teacher
 * of the assignment's class-subject (anyone else: 404), with links to the
 * previous and next student's work; and the teacher's answer to it: a mark
 * with a comment, or back for revision.
 */
final class SubmissionController extends PortalController
{
    /** GET /mesimdhenesi/dorezimet/{id} */
    public function show(int $id): Response
    {
        $submission = $this->findReviewed($id);
        $grade = Grade::forAssignment((int) $submission['assignment_id'], (int) $submission['student_id']);

        return $this->detail($submission, ReviewForm::current($grade, $submission['feedback']), []);
    }

    /** POST /mesimdhenesi/dorezimet/{id}/vlereso — veprimi=vlereso (mark it) or kthe (back for revision) */
    public function review(int $id): Response
    {
        $submission = $this->findReviewed($id);
        $assignment = Assignment::find((int) $submission['assignment_id']);
        $values = ReviewForm::read($this->request);
        $maxPoints = $assignment['max_points'] !== null ? (string) $assignment['max_points'] : null;
        $errors = ReviewForm::validate($values, $maxPoints);

        if ($errors !== []) {
            return $this->detail($submission, $values, $errors, 422);
        }

        $student = $submission['student_first_name'] . ' ' . $submission['student_last_name'];
        $feedback = $values['feedback'] !== '' ? $values['feedback'] : null;

        if ($values['action'] === 'kthe') {
            Reviews::returnForRevision($submission, $assignment, (string) $feedback, (int) Auth::id());
            Session::flash('success', 'Detyra iu kthye për përmirësim nxënësit ' . $student . '. U njoftua.');
        } else {
            $grade = (int) ReviewForm::grade($values, $maxPoints);
            Reviews::review($submission, $assignment, $grade, ReviewForm::points($values['points'], $maxPoints), $feedback, (int) Auth::id());
            Session::flash('success', $student . ' mori notën ' . GradeScale::label($grade) . '. U njoftua.');
        }

        return redirect('/mesimdhenesi/dorezimet/' . $id);
    }

    private function findReviewed(int $id): array
    {
        $submission = Submission::find($id);
        SubmissionPolicy::authorize(SubmissionPolicy::reviews($this->user(), $submission));

        return $submission;
    }

    private function detail(array $submission, array $values, array $errors, int $status = 200): Response
    {
        $now = Clock::now();
        $ids = Submission::idsForAssignment((int) $submission['assignment_id']);
        $at = (int) array_search((int) $submission['id'], $ids, true);

        return $this->page('teacher/submission', [
            'title'      => $submission['student_first_name'] . ' ' . $submission['student_last_name'],
            'submission' => $submission,
            'files'      => SubmissionFile::forSubmission((int) $submission['id']),
            'grade'      => Grade::forAssignment((int) $submission['assignment_id'], (int) $submission['student_id']),
            'state'      => AssignmentState::forStudent($submission['due_at'], $submission['status'], $submission['submitted_at'], $now),
            'values'     => $values,
            'errors'     => $errors,
            'thresholds' => GradeScale::thresholds(),
            'previous'   => $ids[$at - 1] ?? null,
            'next'       => $ids[$at + 1] ?? null,
            'position'   => [$at + 1, count($ids)],
            'now'        => $now,
        ], 'assignments', $status);
    }
}
