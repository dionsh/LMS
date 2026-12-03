<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Response;
use App\Models\AcademicYear;
use App\Services\SchoolStatistics;
use App\Support\Clock;

/**
 * /admin/statistikat — the current school year in figures: who has started
 * using the portal, how homework is handed in and marked, how the marks are
 * spread, and the same for every class.
 */
final class StatisticsController extends AdminController
{
    /** GET /admin/statistikat */
    public function index(): Response
    {
        $year = AcademicYear::current();

        return $this->page('admin/statistics', [
            'title' => 'Statistikat',
            'year'  => $year,
            'stats' => SchoolStatistics::forYear($year, Clock::now()),
        ], 'statistics');
    }
}
