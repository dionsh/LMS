<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\ScheduleEntry;
use App\Models\SchoolClass;
use App\Policies\ClassSubjectPolicy;
use App\Support\AssignmentState;
use App\Support\Clock;

/**
 * /nxenesi/lendet — the student's subjects this year, who teaches each one,
 * and on which days; and one subject's page (its teacher, its lessons in the
 * week and its homework; marks come with the grade book).
 */
final class SubjectController extends PortalController
{
    /** GET /nxenesi/lendet */
    public function index(): Response
    {
        $year = AcademicYear::current();
        $class = $year !== null ? SchoolClass::forStudent((int) Auth::id(), (int) $year['id']) : null;

        $days = [];
        if ($class !== null) {
            foreach (ScheduleEntry::forClass((int) $class['id']) as $entry) {
                $days[(int) $entry['class_subject_id']][(int) $entry['day']] = true;
            }
        }

        return $this->page('student/subjects', [
            'title'    => 'Lëndët',
            'class'    => $class,
            'subjects' => $class !== null ? ClassSubject::forClass((int) $class['id']) : [],
            'days'     => $days,
        ], 'subjects');
    }

    /** GET /nxenesi/lendet/{id} — a subject of the student's own class this year (404 otherwise) */
    public function show(int $id): Response
    {
        $classSubject = ClassSubject::find($id);
        ClassSubjectPolicy::authorize(ClassSubjectPolicy::studies($this->user(), $classSubject));

        $now = Clock::now();

        return $this->page('student/subject', [
            'title'        => $classSubject['subject_name'],
            'classSubject' => $classSubject,
            'class'        => SchoolClass::find((int) $classSubject['class_id']),
            'lessons'      => ScheduleEntry::forClassSubject($id),
            'groups'       => AssignmentState::groupForStudent(Assignment::forStudent((int) Auth::id(), (int) $classSubject['class_id'], $id), $now),
            'now'          => $now,
        ], 'subjects');
    }
}
