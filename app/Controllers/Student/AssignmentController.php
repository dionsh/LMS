<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentFile;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Policies\AssignmentPolicy;
use App\Services\FileStorage;
use App\Services\Submissions;
use App\Support\AssignmentState;
use App\Support\Clock;
use App\Support\Format;

/**
 * /nxenesi/detyrat — the homework and projects of the student's class: what
 * is still to do (soonest deadline first), what has been handed in, and what
 * was missed; one assignment's page; and handing work in. Only published
 * assignments of the student's own class this year (anything else is a 404).
 */
final class AssignmentController extends PortalController
{
    /** GET /nxenesi/detyrat */
    public function index(): Response
    {
        $year = AcademicYear::current();
        $class = $year !== null ? SchoolClass::forStudent((int) Auth::id(), (int) $year['id']) : null;
        $now = Clock::now();

        return $this->page('student/assignments', [
            'title'  => 'Detyrat',
            'class'  => $class,
            'groups' => $class !== null ? AssignmentState::groupForStudent(Assignment::forStudent((int) Auth::id(), (int) $class['id']), $now) : null,
            'now'    => $now,
        ], 'assignments');
    }

    /** GET /nxenesi/detyrat/{id} (?ndrysho=1 opens the form to change what was handed in) */
    public function show(int $id): Response
    {
        $assignment = $this->findVisible($id);

        return $this->detail($assignment, Submission::findFor($id, (int) Auth::id()), [], $this->request->param('ndrysho') === '1');
    }

    /** POST /nxenesi/detyrat/{id}/dorezo — hand in (or again): text and/or files */
    public function submit(int $id): Response
    {
        $assignment = $this->findVisible($id);
        $studentId = (int) Auth::id();
        $submission = Submission::findFor($id, $studentId);
        $now = Clock::now();

        $blocked = Submissions::blockedReason($assignment, $submission, $now);
        if ($blocked !== null) {
            Session::flash('error', $blocked);
            return redirect('/nxenesi/detyrat/' . $id);
        }

        $body = $this->request->string('body');
        $existing = $submission !== null ? array_map('intval', array_column(SubmissionFile::forSubmission((int) $submission['id']), 'id')) : [];
        $remove = array_values(array_intersect($this->request->ids('remove_files'), $existing));
        [$files, $fileErrors] = FileStorage::check(FileStorage::uploads($this->request->file('files')));
        $kept = count($existing) - count($remove);

        if ($kept + count($files) > FileStorage::MAX_FILES) {
            $fileErrors[] = 'Një dorëzim mund të ketë deri në ' . FileStorage::MAX_FILES . ' skedarë.';
        }

        $v = new Validator(['body' => $body]);
        $v->maxLength('body', Submissions::TEXT_MAX, 'Përgjigja mund të ketë deri në ' . Format::number(Submissions::TEXT_MAX) . ' karaktere.')
          ->rule('body', $body !== '' || $kept + count($files) > 0 || $fileErrors !== [], 'Shkruani përgjigjen ose bashkëngjitni të paktën një skedar.');
        if ($fileErrors !== []) {
            $v->rule('files', false, implode(' ', $fileErrors));
        }

        if ($v->fails()) {
            return $this->detail($assignment, $submission, $v->errors(), true, ['body' => $body, 'remove' => $remove], 422);
        }

        Submissions::handIn($assignment, $studentId, $body !== '' ? $body : null, $files, $remove, $now);
        Session::flash('success', match (true) {
            Submissions::isLate($assignment, $now) => 'Detyra u dorëzua me vonesë.',
            $submission === null                   => 'Detyra u dorëzua.',
            default                                => 'Dorëzimi u përditësua.',
        });

        return redirect('/nxenesi/detyrat/' . $id);
    }

    private function findVisible(int $id): array
    {
        $assignment = Assignment::find($id);
        AssignmentPolicy::authorize(AssignmentPolicy::views($this->user(), $assignment));

        return $assignment;
    }

    /**
     * The assignment's page with the student's own submission.
     *
     * @param bool  $editing the form to change it is open (asked for, or the last try had errors)
     * @param array $posted  what was sent when the form had errors: body, remove (file ids)
     */
    private function detail(array $assignment, ?array $submission, array $errors, bool $editing, array $posted = [], int $status = 200): Response
    {
        $now = Clock::now();
        $blocked = Submissions::blockedReason($assignment, $submission, $now);
        $state = AssignmentState::forStudent($assignment['due_at'], $submission['status'] ?? null, $submission['submitted_at'] ?? null, $now);

        return $this->page('student/assignment', [
            'title'      => $assignment['title'],
            'assignment' => $assignment,
            'files'      => AssignmentFile::forAssignment((int) $assignment['id']),
            'submission' => $submission,
            'grade'      => Grade::forAssignment((int) $assignment['id'], (int) Auth::id()),
            'handedIn'   => $submission !== null ? SubmissionFile::forSubmission((int) $submission['id']) : [],
            'state'      => $state,
            'blocked'    => $blocked,
            // The form shows when work can be handed in and there is none yet, it was returned, or a change was asked for
            'showForm'   => $blocked === null && ($submission === null || $submission['status'] === 'returned' || $editing),
            'errors'     => $errors,
            'posted'     => $posted,
            'filesLost'  => $status === 422 && FileStorage::uploads($this->request->file('files')) !== [],
            'now'        => $now,
        ], 'assignments', $status);
    }
}
