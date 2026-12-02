<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\SchoolClass;
use App\Support\Clock;
use App\Support\Paginator;

/**
 * /nxenesi/njoftimet — the announcements for the student (W7): those for
 * everyone, for the students and for their class this year, while they show.
 * Pinned ones first, then the newest.
 */
final class AnnouncementController extends PortalController
{
    private const PER_PAGE = 15;

    /** GET /nxenesi/njoftimet?faqja= */
    public function index(): Response
    {
        $now = Clock::now();
        $year = AcademicYear::current();
        $class = $year !== null ? SchoolClass::forStudent((int) Auth::id(), (int) $year['id']) : null;
        $classId = $class !== null ? (int) $class['id'] : null;
        $moment = $now->format('Y-m-d H:i:s');

        $paginator = Paginator::fromRequest($this->request, Announcement::countForStudent($classId, $moment), self::PER_PAGE);

        return $this->page('student/announcements', [
            'title'         => 'Njoftimet',
            'announcements' => Announcement::forStudent($classId, $moment, $paginator->perPage, $paginator->offset()),
            'paginator'     => $paginator,
            'class'         => $class,
            'now'           => $now,
        ], 'announcements');
    }
}
