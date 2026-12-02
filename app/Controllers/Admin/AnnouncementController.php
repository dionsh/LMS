<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Models\Announcement;
use App\Models\SchoolClass;
use App\Policies\AnnouncementPolicy;
use App\Services\AnnouncementForm;
use App\Services\Announcements;
use App\Support\Clock;
use App\Support\Format;
use App\Support\Labels;
use App\Support\Paginator;

/**
 * /admin/njoftimet — every announcement (W7), the teachers' too: find them by
 * text, audience, class and state; write one for everyone, the students, the
 * teachers or a class of this year; change or delete any of them. Every
 * change is in the activity log.
 */
final class AnnouncementController extends AdminController
{
    /** ?per= in the address → announcements.audience */
    public const AUDIENCE_PARAMS = [
        'te-gjithe'     => 'everyone',
        'nxenesit'      => 'students',
        'mesimdhenesit' => 'teachers',
        'nje-klase'     => 'class',
    ];

    /** ?gjendja= → Announcement::search() state */
    public const STATE_PARAMS = ['aktive' => 'active', 'skaduara' => 'expired'];

    /** GET /admin/njoftimet?q=&per=&klasa=&gjendja=&faqja= */
    public function index(): Response
    {
        $now = Clock::now()->format('Y-m-d H:i:s');
        $filters = ['q' => mb_substr($this->request->param('q'), 0, 100)];

        $per = $this->request->param('per');
        $per = isset(self::AUDIENCE_PARAMS[$per]) ? $per : null;
        if ($per !== null) {
            $filters['audience'] = self::AUDIENCE_PARAMS[$per];
        }

        $classId = $this->request->param('klasa');
        $class = ctype_digit($classId) ? SchoolClass::findInYear((int) $classId, $this->yearId()) : null;
        if ($class !== null) {
            $filters['class_id'] = (int) $class['id'];
        }

        $state = $this->request->param('gjendja');
        $state = isset(self::STATE_PARAMS[$state]) ? $state : null;
        if ($state !== null) {
            $filters['state'] = self::STATE_PARAMS[$state];
        }

        $paginator = Paginator::fromRequest($this->request, Announcement::countSearch($filters, $now));

        return $this->page('admin/announcements', [
            'title'         => 'Njoftimet',
            'announcements' => Announcement::search($filters, $now, $paginator->perPage, $paginator->offset()),
            'paginator'     => $paginator,
            'filters'       => $filters,
            'query'         => array_filter([
                'q'       => $filters['q'],
                'per'     => $per,
                'klasa'   => $class['id'] ?? null,
                'gjendja' => $state,
            ]),
            'per'             => $per,
            'state'           => $state,
            'audienceOptions' => array_map(static fn (string $audience): string => Labels::AUDIENCES[$audience], self::AUDIENCE_PARAMS),
            'stateOptions'    => ['aktive' => 'Që shfaqen', 'skaduara' => 'Të skaduara'],
            'class'           => $class,
            'classes'         => $this->classOptions(),
            'now'             => $now,
        ], 'announcements');
    }

    /** GET /admin/njoftimet/shto */
    public function create(): Response
    {
        return $this->form(null, AnnouncementForm::blank('everyone'), []);
    }

    /** POST /admin/njoftimet/shto */
    public function store(): Response
    {
        $values = AnnouncementForm::read($this->request);
        $errors = AnnouncementForm::validate($values, Announcement::AUDIENCES, $this->classesById(), null, Clock::now()->format('Y-m-d'));

        if ($errors !== []) {
            return $this->form(null, $values, $errors, 422);
        }

        $announcement = Announcements::create(AnnouncementForm::data($values), (int) Auth::id(), Clock::now());
        Session::flash('success', 'Njoftimi u publikua ' . Announcements::forWhom($announcement) . '.');

        return redirect('/admin/njoftimet');
    }

    /** GET /admin/njoftimet/{id}/ndrysho */
    public function edit(int $id): Response
    {
        $announcement = $this->findManaged($id);

        return $this->form($announcement, AnnouncementForm::fromAnnouncement($announcement), []);
    }

    /** POST /admin/njoftimet/{id}/ndrysho */
    public function update(int $id): Response
    {
        $announcement = $this->findManaged($id);
        $values = AnnouncementForm::read($this->request);
        $errors = AnnouncementForm::validate($values, Announcement::AUDIENCES, $this->classesById(), $announcement, Clock::now()->format('Y-m-d'));

        if ($errors !== []) {
            return $this->form($announcement, $values, $errors, 422);
        }

        $changed = Announcements::update($announcement, AnnouncementForm::data($values), (int) Auth::id());
        Session::flash('success', $changed ? 'Ndryshimet u ruajtën.' : 'Nuk kishte asgjë për të ndryshuar.');

        return redirect('/admin/njoftimet');
    }

    /** POST /admin/njoftimet/{id}/fshij */
    public function destroy(int $id): Response
    {
        $announcement = $this->findManaged($id);
        Announcements::delete($announcement, (int) Auth::id());
        Session::flash('success', 'Njoftimi “' . $announcement['title'] . '” u fshi.');

        return redirect('/admin/njoftimet');
    }

    private function findManaged(int $id): array
    {
        $announcement = Announcement::find($id);
        AnnouncementPolicy::authorize(AnnouncementPolicy::manages($this->user(), $announcement));

        return $announcement;
    }

    /** @return array<int, array> this year's classes, keyed by id */
    private function classesById(): array
    {
        return array_column(SchoolClass::optionsForYear($this->yearId()), null, 'id');
    }

    private function form(?array $announcement, array $values, array $errors, int $status = 200): Response
    {
        $classes = $this->classOptions();

        // An announcement for a class of an earlier year keeps its class as an option
        if ($announcement !== null && $announcement['class_id'] !== null && !isset($this->classesById()[(int) $announcement['class_id']])) {
            $classes['Më parë'][] = [
                'id'    => (int) $announcement['class_id'],
                'label' => Format::classLabel((int) $announcement['grade_level'], (int) $announcement['section']),
            ];
        }

        return $this->page('announcements/form', [
            'title'        => $announcement !== null ? 'Ndrysho njoftimin' : 'Njoftim i ri',
            'announcement' => $announcement,
            'values'       => $values,
            'errors'       => $errors,
            'base'         => '/admin/njoftimet',
            'createPath'   => '/admin/njoftimet/shto',
            'audiences'    => Announcement::AUDIENCES,
            'classes'      => $classes,
        ], 'announcements', $status);
    }
}
