<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Response;
use App\Models\Assignment;
use App\Models\AssignmentFile;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Policies\AssignmentPolicy;
use App\Policies\SubmissionPolicy;
use App\Support\AssignmentState;
use App\Support\Clock;
use App\Support\Paginator;

/**
 * /admin/detyrat — oversight of the homework of the whole school (read-only):
 * every assignment of the year, found by class, subject, state and a word;
 * one assignment with its class's table; what one student handed in. The
 * teachers manage their assignments; the administrator only looks (and may
 * download materials and work handed in, as the policies allow).
 */
final class AssignmentController extends AdminController
{
    /** ?gjendja= → Assignment::searchForAdmin() state */
    public const STATES = ['aktive' => 'active', 'skicat' => 'draft', 'te-kaluara' => 'past'];

    /** GET /admin/detyrat?q=&klasa=&lenda=&gjendja=&faqja= */
    public function index(): Response
    {
        $now = Clock::now();
        $filters = ['q' => mb_substr($this->request->param('q'), 0, 100)];

        $classId = $this->request->param('klasa');
        $class = ctype_digit($classId) ? SchoolClass::findInYear((int) $classId, $this->yearId()) : null;
        if ($class !== null) {
            $filters['class_id'] = (int) $class['id'];
        }

        $subjectId = $this->request->param('lenda');
        $subjects = array_column(Subject::options(), null, 'id');
        $subject = ctype_digit($subjectId) ? ($subjects[(int) $subjectId] ?? null) : null;
        if ($subject !== null) {
            $filters['subject_id'] = (int) $subject['id'];
        }

        $state = self::STATES[$this->request->param('gjendja')] ?? null;
        if ($state !== null) {
            $filters['state'] = $state;
        }

        $paginator = Paginator::fromRequest($this->request, Assignment::countForAdmin($this->yearId(), $filters, $now), 20);

        return $this->page('admin/assignments', [
            'title'       => 'Detyrat',
            'assignments' => Assignment::searchForAdmin($this->yearId(), $filters, $now, $paginator->perPage, $paginator->offset()),
            'paginator'   => $paginator,
            'filters'     => $filters,
            'class'       => $class,
            'classes'     => $this->classOptions(),
            'subject'     => $subject,
            'subjects'    => $subjects,
            'state'       => $state !== null ? array_search($state, self::STATES, true) : '',
            'query'       => array_filter([
                'q'       => $filters['q'],
                'klasa'   => $class['id'] ?? null,
                'lenda'   => $subject['id'] ?? null,
                'gjendja' => $state !== null ? array_search($state, self::STATES, true) : null,
            ]),
            'now'         => $now,
        ], 'assignments');
    }

    /** GET /admin/detyrat/{id} — read-only, with the class's table */
    public function show(int $id): Response
    {
        $assignment = Assignment::find($id);
        AssignmentPolicy::authorize(AssignmentPolicy::views($this->user(), $assignment));
        $now = Clock::now();

        $roster = [];
        foreach (Submission::roster($id, (int) $assignment['class_id']) as $row) {
            $row['state'] = AssignmentState::forStudent($assignment['due_at'], $row['status'], $row['submitted_at'], $now);
            $roster[] = $row;
        }

        return $this->page('admin/assignment', [
            'title'      => $assignment['title'],
            'assignment' => $assignment,
            'files'      => AssignmentFile::forAssignment($id),
            'roster'     => $roster,
            'now'        => $now,
        ], 'assignments');
    }

    /** GET /admin/dorezimet/{id} — what one student handed in, and the review (read-only) */
    public function submission(int $id): Response
    {
        $submission = Submission::find($id);
        SubmissionPolicy::authorize(SubmissionPolicy::views($this->user(), $submission));

        return $this->page('admin/submission', [
            'title'      => $submission['title'],
            'submission' => $submission,
            'files'      => SubmissionFile::forSubmission($id),
            'grade'      => Grade::forAssignment((int) $submission['assignment_id'], (int) $submission['student_id']),
        ], 'assignments');
    }
}
