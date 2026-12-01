<?php

declare(strict_types=1);

namespace App\Controllers\Teacher;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentFile;
use App\Models\ClassSubject;
use App\Models\GradeType;
use App\Models\Submission;
use App\Policies\AssignmentPolicy;
use App\Services\AssignmentForm;
use App\Services\Assignments;
use App\Services\FileStorage;
use App\Support\AssignmentState;
use App\Support\Clock;
use App\Support\Format;
use App\Support\Paginator;
use DateTimeImmutable;

/**
 * /mesimdhenesi/detyrat — the teacher's homework and projects: the list,
 * creating one (as a draft or published at once), its page, editing it and
 * its files, publishing it, taking it back to a draft, deleting it.
 * Only the assignments of class-subjects the teacher teaches (else 404).
 */
final class AssignmentController extends PortalController
{
    /** ?gjendja= → state (Assignment::forTeacher) */
    private const STATES = ['aktive' => 'active', 'skicat' => 'draft', 'te-kaluara' => 'past'];

    /** GET /mesimdhenesi/detyrat?lenda=&gjendja= */
    public function index(): Response
    {
        $teacherId = (int) Auth::id();
        $teaching = $this->teaching();
        $now = Clock::now();

        $lenda = (string) $this->request->query('lenda', '');
        $csId = ctype_digit($lenda) && isset($teaching[(int) $lenda]) ? (int) $lenda : null;
        $gjendja = (string) $this->request->query('gjendja', '');
        $state = self::STATES[$gjendja] ?? null;

        $counts = Assignment::teacherCounts($teacherId, $this->yearId(), $csId, $now);
        $paginator = Paginator::fromRequest($this->request, $state === null ? $counts['all'] : $counts[$state], 20);

        return $this->page('teacher/assignments', [
            'title'        => 'Detyrat',
            'assignments'  => Assignment::forTeacher($teacherId, $this->yearId(), ['class_subject_id' => $csId, 'state' => $state],
                                                     $now, $paginator->perPage, $paginator->offset()),
            'teaching'     => $teaching,
            'classSubject' => $csId !== null ? $teaching[$csId] : null,
            'state'        => $state !== null ? $gjendja : '',
            'counts'       => $counts,
            'paginator'    => $paginator,
            'query'        => array_filter(['lenda' => $csId, 'gjendja' => $state !== null ? $gjendja : null]),
            'now'          => $now,
        ], 'assignments');
    }

    /** GET /mesimdhenesi/detyrat/krijo?lenda={class-subject} */
    public function create(): Response
    {
        $teaching = $this->teaching();
        $lenda = (string) $this->request->query('lenda', '');
        $preselect = ctype_digit($lenda) && isset($teaching[(int) $lenda])
            ? (int) $lenda
            : (count($teaching) === 1 ? (int) array_key_first($teaching) : null);

        return $this->form(null, AssignmentForm::blank($preselect, GradeType::forAssignments()), []);
    }

    /** POST /mesimdhenesi/detyrat/krijo — veprimi=publiko publishes at once, anything else saves a draft */
    public function store(): Response
    {
        $publish = $this->request->string('veprimi') === 'publiko';
        $values = AssignmentForm::read($this->request);
        $errors = AssignmentForm::validate($values, $this->teaching(), GradeType::forAssignments(), null, $publish, Clock::now(), AcademicYear::current());
        [$files, $fileErrors] = $this->uploads(0);

        if ($fileErrors !== []) {
            $errors['files'] = implode(' ', $fileErrors);
        }
        if ($errors !== []) {
            return $this->form(null, $values, $errors, 422);
        }

        $created = Assignments::create(AssignmentForm::data($values), $files, $publish, (int) Auth::id());
        Session::flash('success', $publish
            ? 'Detyra u publikua. ' . $this->notifiedText($created['notified'])
            : 'Detyra u ruajt si skicë. Nxënësit nuk e shohin derisa ta publikoni.');

        return redirect('/mesimdhenesi/detyrat/' . $created['id']);
    }

    /** GET /mesimdhenesi/detyrat/{id} — the assignment and every student of the class in one table */
    public function show(int $id): Response
    {
        $assignment = $this->findManaged($id);
        $now = Clock::now();

        $roster = [];
        foreach (Submission::roster($id, (int) $assignment['class_id']) as $row) {
            $row['state'] = AssignmentState::forStudent($assignment['due_at'], $row['status'], $row['submitted_at'], $now);
            $roster[] = $row;
        }

        return $this->page('teacher/assignment', [
            'title'      => $assignment['title'],
            'assignment' => $assignment,
            'files'      => AssignmentFile::forAssignment($id),
            'roster'     => $roster,
            'tally'      => array_count_values(array_column($roster, 'state')),
            'now'        => $now,
        ], 'assignments');
    }

    /** GET /mesimdhenesi/detyrat/{id}/ndrysho */
    public function edit(int $id): Response
    {
        $assignment = $this->findManaged($id);

        return $this->form($assignment, AssignmentForm::fromAssignment($assignment), []);
    }

    /** POST /mesimdhenesi/detyrat/{id}/ndrysho — remove_files[] takes files off, files[] adds new ones */
    public function update(int $id): Response
    {
        $assignment = $this->findManaged($id);
        $publish = $this->request->string('veprimi') === 'publiko' && $assignment['status'] === 'draft';
        $values = AssignmentForm::read($this->request);
        $errors = AssignmentForm::validate($values, $this->teaching(), GradeType::forAssignments(), $assignment, $publish, Clock::now(), AcademicYear::current());

        $existing = array_map('intval', array_column(AssignmentFile::forAssignment($id), 'id'));
        $remove = array_values(array_intersect($this->request->ids('remove_files'), $existing));
        [$files, $fileErrors] = $this->uploads(count($existing) - count($remove));

        if ($fileErrors !== []) {
            $errors['files'] = implode(' ', $fileErrors);
        }
        if ($errors !== []) {
            return $this->form($assignment, $values, $errors, 422, $remove);
        }

        $notified = Assignments::update($assignment, AssignmentForm::data($values, $assignment), $files, $remove, $publish, (int) Auth::id());
        Session::flash('success', $publish
            ? 'Detyra u publikua. ' . $this->notifiedText($notified)
            : 'Ndryshimet u ruajtën.');

        return redirect('/mesimdhenesi/detyrat/' . $id);
    }

    /** POST /mesimdhenesi/detyrat/{id}/publiko */
    public function publish(int $id): Response
    {
        $assignment = $this->findManaged($id);

        if ($assignment['status'] === 'published') {
            Session::flash('info', 'Detyra është tashmë e publikuar.');
            return redirect('/mesimdhenesi/detyrat/' . $id);
        }

        if (new DateTimeImmutable($assignment['due_at']) <= Clock::now()) {
            Session::flash('error', 'Afati i kësaj detyre ka kaluar. Caktoni një afat të ri dhe pastaj publikojeni.');
            return redirect('/mesimdhenesi/detyrat/' . $id . '/ndrysho');
        }

        $notified = Assignments::publish($assignment, (int) Auth::id());
        Session::flash('success', 'Detyra u publikua. ' . $this->notifiedText($notified));

        return redirect('/mesimdhenesi/detyrat/' . $id);
    }

    /** POST /mesimdhenesi/detyrat/{id}/skice — back to a draft, while nothing has been handed in */
    public function unpublish(int $id): Response
    {
        $assignment = $this->findManaged($id);

        if ($assignment['status'] !== 'published') {
            return redirect('/mesimdhenesi/detyrat/' . $id);
        }
        if ($this->handedIn($assignment)) {
            Session::flash('error', 'Detyra ka dorëzime ose nota, prandaj nuk mund të kthehet në skicë.');
            return redirect('/mesimdhenesi/detyrat/' . $id);
        }

        Assignments::unpublish($assignment, (int) Auth::id());
        Session::flash('success', 'Detyra u kthye në skicë. Nxënësit nuk e shohin më.');

        return redirect('/mesimdhenesi/detyrat/' . $id);
    }

    /** POST /mesimdhenesi/detyrat/{id}/fshij — only while nothing has been handed in */
    public function destroy(int $id): Response
    {
        $assignment = $this->findManaged($id);

        if ($this->handedIn($assignment)) {
            Session::flash('error', 'Detyra ka dorëzime ose nota, prandaj nuk mund të fshihet.');
            return redirect('/mesimdhenesi/detyrat/' . $id);
        }

        Assignments::delete($assignment, (int) Auth::id());
        Session::flash('success', 'Detyra “' . $assignment['title'] . '” u fshi.');

        return redirect('/mesimdhenesi/detyrat');
    }

    private function findManaged(int $id): array
    {
        $assignment = Assignment::find($id);
        AssignmentPolicy::authorize(AssignmentPolicy::manages($this->user(), $assignment));

        return $assignment;
    }

    /** @return array<int, array> the class-subjects the teacher teaches this year, keyed by id */
    private function teaching(): array
    {
        return array_column(ClassSubject::forTeacher((int) Auth::id(), $this->yearId()), null, 'id');
    }

    private function yearId(): int
    {
        return (int) (AcademicYear::current()['id'] ?? 0);
    }

    private function handedIn(array $assignment): bool
    {
        return (int) $assignment['submissions'] > 0 || (int) $assignment['grades'] > 0;
    }

    /**
     * The files chosen in the form, checked; with the files it already has, an
     * assignment keeps at most FileStorage::MAX_FILES.
     *
     * @return array{0: list<array>, 1: list<string>}
     */
    private function uploads(int $kept): array
    {
        [$files, $errors] = FileStorage::check(FileStorage::uploads($this->request->file('files')));

        if ($kept + count($files) > FileStorage::MAX_FILES) {
            $errors[] = 'Një detyrë mund të ketë deri në ' . FileStorage::MAX_FILES . ' skedarë' . ($kept > 0 ? '; hiqni disa para se të shtoni të tjerë.' : '.');
        }

        return [$files, $errors];
    }

    private function notifiedText(int $students): string
    {
        return match (true) {
            $students === 0 => 'Klasa nuk ka ende nxënës të regjistruar.',
            $students === 1 => '1 nxënës u njoftua.',
            default         => Format::number($students) . ' nxënës u njoftuan.',
        };
    }

    /**
     * The add/edit form. After a failed save, files chosen in the browser are
     * not kept (for safety nothing is stored until the form is valid), so the
     * form asks for them again.
     *
     * @param list<int> $removing files ticked for removal before the error
     */
    private function form(?array $assignment, array $values, array $errors, int $status = 200, array $removing = []): Response
    {
        $hadFiles = FileStorage::uploads($this->request->file('files')) !== [];

        return $this->page('teacher/assignment-form', [
            'title'      => $assignment !== null ? 'Ndrysho detyrën' : 'Detyrë e re',
            'assignment' => $assignment,
            'values'     => $values,
            'errors'     => $errors,
            'teaching'   => $this->teaching(),
            'gradeTypes' => GradeType::forAssignments(),
            'files'      => $assignment !== null ? AssignmentFile::forAssignment((int) $assignment['id']) : [],
            'removing'   => $removing,
            'filesLost'  => $status === 422 && $hadFiles,
            'maxMb'      => FileStorage::maxMegabytes(),
        ], 'assignments', $status);
    }
}
