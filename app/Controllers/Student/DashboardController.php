<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Services\DashboardView;
use App\Support\Clock;

final class DashboardController extends PortalController
{
    /** GET /nxenesi — the day, homework still to do, tests ahead, the latest marks, announcements */
    public function index(): Response
    {
        $now = Clock::now();

        return $this->page('student/dashboard', [
            'title' => 'Paneli',
            'now'   => $now,
        ] + DashboardView::forStudent((int) Auth::id(), AcademicYear::current(), $now), 'dashboard');
    }
}
