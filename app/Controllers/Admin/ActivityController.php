<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Response;
use App\Models\ActivityLog;
use App\Support\Clock;
use App\Support\Labels;
use App\Support\Paginator;

/**
 * /admin/aktiviteti — the whole activity log: who did what and when, newest
 * first, found by area (accounts, the timetable, marks …), by a word in what
 * was done or in the name of who did it.
 */
final class ActivityController extends AdminController
{
    /** GET /admin/aktiviteti?fusha=&q=&faqja= */
    public function index(): Response
    {
        $area = $this->request->param('fusha');
        $filters = [
            'q'    => mb_substr($this->request->param('q'), 0, 100),
            'area' => isset(Labels::ACTIVITY_AREAS[$area]) ? $area : null,
        ];
        $paginator = Paginator::fromRequest($this->request, ActivityLog::countSearch($filters), 30);

        return $this->page('admin/activity', [
            'title'     => 'Aktiviteti',
            'entries'   => ActivityLog::search($filters, $paginator->perPage, $paginator->offset()),
            'paginator' => $paginator,
            'filters'   => $filters,
            'query'     => array_filter(['q' => $filters['q'], 'fusha' => $filters['area']]),
            'now'       => Clock::now(),
        ], 'activity');
    }
}
