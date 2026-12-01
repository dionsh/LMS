<?php

declare(strict_types=1);

namespace App\Controllers\Teacher;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\ScheduleEntry;
use App\Models\SchoolClass;
use App\Policies\ClassSubjectPolicy;
use App\Support\Clock;

/**
 * /mesimdhenesi/klasat — the subjects a teacher teaches in each class this
 * year, and one class-subject's page (its homework, lessons in the week and students).
 */
final class ClassController extends PortalController
{
    /** GET /mesimdhenesi/klasat */
    public function index(): Response
    {
        $yearId = (int) (AcademicYear::current()['id'] ?? 0);
        $teacherId = (int) Auth::id();

        return $this->page('teacher/classes', [
            'title'    => 'Klasat',
            'teaching' => ClassSubject::forTeacher($teacherId, $yearId),
            'homeroom' => SchoolClass::homeroomOf($teacherId, $yearId),
        ], 'classes');
    }

    /** GET /mesimdhenesi/klasat/{id} — only for the teacher who teaches it (404 otherwise) */
    public function show(int $id): Response
    {
        $classSubject = ClassSubject::find($id);
        ClassSubjectPolicy::authorize(ClassSubjectPolicy::teaches($this->user(), $classSubject));

        $class = SchoolClass::find((int) $classSubject['class_id']);

        return $this->page('teacher/class', [
            'title'        => $classSubject['subject_name'],
            'classSubject' => $classSubject,
            'class'        => $class,
            'lessons'      => ScheduleEntry::forClassSubject($id),
            'students'     => SchoolClass::students((int) $class['id']),
            'assignments'  => Assignment::forClassSubject($id),
            'now'          => Clock::now(),
        ], 'classes');
    }
}
