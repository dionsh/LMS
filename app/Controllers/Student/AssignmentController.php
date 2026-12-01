<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentFile;
use App\Models\SchoolClass;
use App\Models\Submission;
use App\Policies\AssignmentPolicy;
use App\Support\AssignmentState;
use App\Support\Clock;

/**
 * /nxenesi/detyrat — the homework and projects of the student's class: what
 * is still to do (soonest deadline first), what has been handed in, and what
 * was missed; and one assignment's page. Only published assignments of the
 * student's own class this year (anything else is a 404).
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

    /** GET /nxenesi/detyrat/{id} */
    public function show(int $id): Response
    {
        $assignment = Assignment::find($id);
        AssignmentPolicy::authorize(AssignmentPolicy::views($this->user(), $assignment));

        $submission = Submission::findFor($id, (int) Auth::id());
        $now = Clock::now();

        return $this->page('student/assignment', [
            'title'      => $assignment['title'],
            'assignment' => $assignment,
            'files'      => AssignmentFile::forAssignment($id),
            'submission' => $submission,
            'state'      => AssignmentState::forStudent($assignment['due_at'], $submission['status'] ?? null, $submission['submitted_at'] ?? null, $now),
            'now'        => $now,
        ], 'assignments');
    }
}
