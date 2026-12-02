<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\PortalController;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Services\DashboardView;
use App\Support\Clock;

final class DashboardController extends PortalController
{
    /** GET /admin — live numbers, shortcuts, the latest activity and the school's setup checklist */
    public function index(): Response
    {
        return $this->page('admin/dashboard', [
            'title' => 'Paneli',
            'now'   => Clock::now(),
        ] + DashboardView::forAdmin(AcademicYear::current()), 'dashboard');
    }
}
