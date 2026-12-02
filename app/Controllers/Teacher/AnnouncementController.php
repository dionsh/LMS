<?php

declare(strict_types=1);

namespace App\Controllers\Teacher;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Policies\AnnouncementPolicy;
use App\Services\AnnouncementForm;
use App\Services\Announcements;
use App\Support\Clock;
use App\Support\Format;
use App\Support\Paginator;

/**
 * /mesimdhenesi/njoftimet — announcements (W7). "Për ju": those for everyone,
 * for the teachers and for the classes the teacher teaches or leads, while
 * they show. "Të shkruara nga ju": their own, every state. A teacher writes
 * to one class they teach or lead this year, and changes or deletes only
 * their own announcements (anyone else's is a 404).
 */
final class AnnouncementController extends PortalController
{
    private const PER_PAGE = 15;

    /** @var array<int, array>|null */
    private ?array $classes = null;

    /** GET /mesimdhenesi/njoftimet?lista=tuajat&faqja= */
    public function index(): Response
    {
        $teacherId = (int) Auth::id();
        $now = Clock::now();
        $own = $this->request->param('lista') === 'tuajat';

        if ($own) {
            $paginator = Paginator::fromRequest($this->request, Announcement::countByAuthor($teacherId), self::PER_PAGE);
            $announcements = Announcement::byAuthor($teacherId, $paginator->perPage, $paginator->offset());
        } else {
            $moment = $now->format('Y-m-d H:i:s');
            $paginator = Paginator::fromRequest($this->request, Announcement::countForTeacher($teacherId, $this->yearId(), $moment), self::PER_PAGE);
            $announcements = Announcement::forTeacher($teacherId, $this->yearId(), $moment, $paginator->perPage, $paginator->offset());
        }

        return $this->page('teacher/announcements', [
            'title'         => 'Njoftimet',
            'own'           => $own,
            'announcements' => $announcements,
            'paginator'     => $paginator,
            'ownCount'      => $own ? $paginator->total : Announcement::countByAuthor($teacherId),
            'hasClasses'    => $this->classes() !== [],
            'teacherId'     => $teacherId,
            'now'           => $now,
        ], 'announcements');
    }

    /** GET /mesimdhenesi/njoftimet/krijo?klasa={id} (a class page leads here with its class chosen) */
    public function create(): Response
    {
        $classes = $this->classes();
        $klasa = $this->request->param('klasa');
        $preselect = ctype_digit($klasa) && isset($classes[(int) $klasa])
            ? (int) $klasa
            : (count($classes) === 1 ? (int) array_key_first($classes) : null);

        return $this->form(null, AnnouncementForm::blank('class', $preselect), []);
    }

    /** POST /mesimdhenesi/njoftimet/krijo */
    public function store(): Response
    {
        $values = ['audience' => 'class'] + AnnouncementForm::read($this->request);
        $errors = AnnouncementForm::validate($values, ['class'], $this->classes(), null, Clock::now()->format('Y-m-d'));

        if ($errors !== []) {
            return $this->form(null, $values, $errors, 422);
        }

        $announcement = Announcements::create(AnnouncementForm::data($values), (int) Auth::id(), Clock::now());
        Session::flash('success', 'Njoftimi u publikua ' . Announcements::forWhom($announcement) . '. Nxënësit e klasës e shohin te Njoftimet.');

        return $this->toOwnList();
    }

    /** GET /mesimdhenesi/njoftimet/{id}/ndrysho */
    public function edit(int $id): Response
    {
        $announcement = $this->findOwn($id);

        return $this->form($announcement, AnnouncementForm::fromAnnouncement($announcement), []);
    }

    /** POST /mesimdhenesi/njoftimet/{id}/ndrysho */
    public function update(int $id): Response
    {
        $announcement = $this->findOwn($id);
        $values = ['audience' => 'class'] + AnnouncementForm::read($this->request);
        $errors = AnnouncementForm::validate($values, ['class'], $this->classes(), $announcement, Clock::now()->format('Y-m-d'));

        if ($errors !== []) {
            return $this->form($announcement, $values, $errors, 422);
        }

        $changed = Announcements::update($announcement, AnnouncementForm::data($values), (int) Auth::id());
        Session::flash('success', $changed ? 'Ndryshimet u ruajtën.' : 'Nuk kishte asgjë për të ndryshuar.');

        return $this->toOwnList();
    }

    /** POST /mesimdhenesi/njoftimet/{id}/fshij */
    public function destroy(int $id): Response
    {
        $announcement = $this->findOwn($id);
        Announcements::delete($announcement, (int) Auth::id());
        Session::flash('success', 'Njoftimi “' . $announcement['title'] . '” u fshi.');

        return $this->toOwnList();
    }

    private function findOwn(int $id): array
    {
        $announcement = Announcement::find($id);
        AnnouncementPolicy::authorize(AnnouncementPolicy::manages($this->user(), $announcement));

        return $announcement;
    }

    /** @return array<int, array> the classes the teacher teaches or leads this year, keyed by id */
    private function classes(): array
    {
        return $this->classes ??= array_column(Announcement::classesForTeacher((int) Auth::id(), $this->yearId()), null, 'id');
    }

    private function yearId(): int
    {
        return (int) (AcademicYear::current()['id'] ?? 0);
    }

    private function toOwnList(): Response
    {
        return redirect('/mesimdhenesi/njoftimet?lista=tuajat');
    }

    private function form(?array $announcement, array $values, array $errors, int $status = 200): Response
    {
        $groups = [];
        foreach ($this->classes() as $class) {
            $groups[Format::grade((int) $class['grade_level'])][] = [
                'id'    => (int) $class['id'],
                'label' => Format::classLabel((int) $class['grade_level'], (int) $class['section']),
            ];
        }

        // Their announcement for a class they no longer teach keeps that class as an option
        if ($announcement !== null && $announcement['class_id'] !== null && !isset($this->classes()[(int) $announcement['class_id']])) {
            $groups['Më parë'][] = [
                'id'    => (int) $announcement['class_id'],
                'label' => Format::classLabel((int) $announcement['grade_level'], (int) $announcement['section']),
            ];
        }

        return $this->page('announcements/form', [
            'title'        => $announcement !== null ? 'Ndrysho njoftimin' : 'Njoftim i ri',
            'announcement' => $announcement,
            'values'       => $values,
            'errors'       => $errors,
            'base'         => '/mesimdhenesi/njoftimet',
            'createPath'   => '/mesimdhenesi/njoftimet/krijo',
            'audiences'    => ['class'],
            'classes'      => $groups,
        ], 'announcements', $status);
    }
}
