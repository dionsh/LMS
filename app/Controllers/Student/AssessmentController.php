<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\SchoolClass;
use App\Support\Clock;

/**
 * /nxenesi/vleresimet — the tests, exams and oral answers of the student's
 * class: the ones still to come (soonest first) and the ones already held,
 * with the student's own mark once the teacher has entered it.
 */
final class AssessmentController extends PortalController
{
    /** GET /nxenesi/vleresimet */
    public function index(): Response
    {
        $year = AcademicYear::current();
        $studentId = (int) Auth::id();
        $class = $year !== null ? SchoolClass::forStudent($studentId, (int) $year['id']) : null;
        $now = Clock::now();
        $today = $now->format('Y-m-d');

        return $this->page('student/assessments', [
            'title'    => 'Vlerësimet',
            'class'    => $class,
            'upcoming' => $class !== null ? Assessment::forStudent($studentId, (int) $class['id'], $today, true) : [],
            'past'     => $class !== null ? Assessment::forStudent($studentId, (int) $class['id'], $today, false) : [],
            'now'      => $now,
        ], 'assessments');
    }
}
