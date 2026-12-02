<?php

declare(strict_types=1);

namespace App\Controllers\Teacher;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Services\DashboardView;
use App\Support\Clock;

final class DashboardController extends PortalController
{
    /** GET /mesimdhenesi — the day, what waits for marking, assignments of the moment, tests ahead, announcements */
    public function index(): Response
    {
        $now = Clock::now();

        return $this->page('teacher/dashboard', [
            'title' => 'Paneli',
            'now'   => $now,
        ] + DashboardView::forTeacher((int) Auth::id(), AcademicYear::current(), $now), 'dashboard');
    }
}
