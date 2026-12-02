<?php

declare(strict_types=1);

namespace App\Controllers\Teacher;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\ClassSubject;
use App\Models\Grade;
use App\Models\GradeType;
use App\Models\SchoolClass;
use App\Policies\AssessmentPolicy;
use App\Services\AssessmentForm;
use App\Services\AssessmentResults;
use App\Services\Assessments;
use App\Services\GradeScale;
use App\Support\Clock;
use App\Support\Format;

/**
 * /mesimdhenesi/vleresimet — tests, exams, oral answers … (W4): the list,
 * scheduling one, its page with the results grid, editing and deleting it.
 * Only the assessments of class-subjects the teacher teaches now (else 404).
 */
final class AssessmentController extends PortalController
{
    /** GET /mesimdhenesi/vleresimet?lenda= */
    public function index(): Response
    {
        $teaching = $this->teaching();
        $lenda = $this->request->param('lenda');
        $csId = ctype_digit($lenda) && isset($teaching[(int) $lenda]) ? (int) $lenda : null;
        $today = Clock::now()->format('Y-m-d');

        $upcoming = $past = [];
        foreach (Assessment::forTeacher((int) Auth::id(), $this->yearId(), $csId, $today) as $item) {
            if (Assessments::isHeld($item, $today) && $item['scheduled_on'] !== $today) {
                $past[] = $item;
            } else {
                $upcoming[] = $item;
            }
        }

        return $this->page('teacher/assessments', [
            'title'        => 'Vlerësimet',
            'teaching'     => $teaching,
            'classSubject' => $csId !== null ? $teaching[$csId] : null,
            'upcoming'     => $upcoming,
            'past'         => $past,
            'today'        => $today,
        ], 'assessments');
    }

    /** GET /mesimdhenesi/vleresimet/krijo?lenda={class-subject} */
    public function create(): Response
    {
        $teaching = $this->teaching();
        $lenda = $this->request->param('lenda');
        $preselect = ctype_digit($lenda) && isset($teaching[(int) $lenda])
            ? (int) $lenda
            : (count($teaching) === 1 ? (int) array_key_first($teaching) : null);

        return $this->form(null, AssessmentForm::blank($preselect, GradeType::forAssessments()), []);
    }

    /** POST /mesimdhenesi/vleresimet/krijo */
    public function store(): Response
    {
        $year = AcademicYear::current();
        $values = AssessmentForm::read($this->request);
        $errors = $year === null
            ? ['class_subject_id' => 'Nuk ka vit shkollor aktual.']
            : AssessmentForm::validate($values, $this->teaching(), GradeType::forAssessments(), null, $year, Clock::now()->format('Y-m-d'));

        if ($errors !== []) {
            return $this->form(null, $values, $errors, 422);
        }

        $id = Assessments::create(AssessmentForm::data($values, (int) $year['id']), (int) Auth::id());
        $assessment = Assessment::find($id);
        Session::flash('success', Assessments::isHeld($assessment, Clock::now()->format('Y-m-d'))
            ? 'Vlerësimi u ruajt. Tani mund të shënoni rezultatet.'
            : 'Vlerësimi u caktua. Nxënësit e klasës e shohin te Vlerësimet.');

        return redirect('/mesimdhenesi/vleresimet/' . $id);
    }

    /** GET /mesimdhenesi/vleresimet/{id} — the assessment and the results of every student in one grid */
    public function show(int $id): Response
    {
        $assessment = $this->findManaged($id);

        return $this->detail($assessment, null, [], 200);
    }

    /** GET /mesimdhenesi/vleresimet/{id}/ndrysho */
    public function edit(int $id): Response
    {
        $assessment = $this->findManaged($id);

        return $this->form($assessment, AssessmentForm::fromAssessment($assessment), []);
    }

    /** POST /mesimdhenesi/vleresimet/{id}/ndrysho */
    public function update(int $id): Response
    {
        $assessment = $this->findManaged($id);
        $year = AcademicYear::current();
        $values = AssessmentForm::read($this->request);
        $errors = $year === null
            ? ['scheduled_on' => 'Nuk ka vit shkollor aktual.']
            : AssessmentForm::validate($values, $this->teaching(), GradeType::forAssessments(), $assessment, $year, Clock::now()->format('Y-m-d'));

        if ($errors !== []) {
            return $this->form($assessment, $values, $errors, 422);
        }

        Assessments::update($assessment, AssessmentForm::data($values, (int) $year['id'], $assessment));
        Session::flash('success', 'Ndryshimet u ruajtën.');

        return redirect('/mesimdhenesi/vleresimet/' . $id);
    }

    /** POST /mesimdhenesi/vleresimet/{id}/fshij — only while it has no results */
    public function destroy(int $id): Response
    {
        $assessment = $this->findManaged($id);

        if (!Assessments::delete($assessment)) {
            Session::flash('error', 'Vlerësimi ka rezultate, prandaj nuk mund të fshihet. Hiqini rezultatet së pari, nëse është gabim.');
            return redirect('/mesimdhenesi/vleresimet/' . $id);
        }

        Session::flash('success', 'Vlerësimi “' . $assessment['title'] . '” u fshi.');

        return redirect('/mesimdhenesi/vleresimet');
    }

    /** POST /mesimdhenesi/vleresimet/{id}/rezultatet — the whole grid at once: grade[student]=1..5, points[student]= */
    public function results(int $id): Response
    {
        $assessment = $this->findManaged($id);
        $today = Clock::now()->format('Y-m-d');

        if (!Assessments::isHeld($assessment, $today)) {
            Session::flash('error', 'Rezultatet shënohen nga dita e vlerësimit, ' . sq_date($assessment['scheduled_on'], 'long') . '.');
            return redirect('/mesimdhenesi/vleresimet/' . $id);
        }

        $studentIds = array_map('intval', array_column(SchoolClass::students((int) $assessment['class_id']), 'id'));
        $grades = $this->request->keyed('grade');
        $points = $this->request->keyed('points');
        [$rows, $errors] = AssessmentResults::read($assessment, $studentIds, $grades, $points);

        if ($errors !== []) {
            return $this->detail($assessment, ['grade' => $grades, 'points' => $points], $errors, 422);
        }

        $done = AssessmentResults::save($assessment, $rows, (int) Auth::id());
        Session::flash('success', $this->resultsText($done));

        return redirect('/mesimdhenesi/vleresimet/' . $id);
    }

    private function findManaged(int $id): array
    {
        $assessment = Assessment::find($id);
        AssessmentPolicy::authorize(AssessmentPolicy::manages($this->user(), $assessment));

        return $assessment;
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

    /** @param array{saved: int, removed: int, notified: int} $done */
    private function resultsText(array $done): string
    {
        if ($done['saved'] === 0 && $done['removed'] === 0) {
            return 'Rezultatet janë ruajtur. Nuk kishte asgjë të re.';
        }

        $parts = [];
        if ($done['saved'] > 0) {
            $parts[] = $done['saved'] === 1 ? 'U ruajt 1 rezultat.' : 'U ruajtën ' . Format::number($done['saved']) . ' rezultate.';
        }
        if ($done['removed'] > 0) {
            $parts[] = $done['removed'] === 1 ? '1 rezultat u hoq.' : Format::number($done['removed']) . ' rezultate u hoqën.';
        }
        if ($done['notified'] > 0) {
            $parts[] = $done['notified'] === 1 ? '1 nxënës u njoftua.' : Format::number($done['notified']) . ' nxënës u njoftuan.';
        }

        return implode(' ', $parts);
    }

    /**
     * The assessment's page with its results grid.
     *
     * @param array|null $typed  what the teacher typed (after an error), else the saved results
     * @param array<int, string> $errors one message per student
     */
    private function detail(array $assessment, ?array $typed, array $errors, int $status): Response
    {
        $classId = (int) $assessment['class_id'];
        $results = Grade::forAssessment((int) $assessment['id']);
        $students = SchoolClass::students($classId);
        $current = array_flip(array_map('intval', array_column($students, 'id')));

        // Anyone with a result who has since left the class stays visible (read-only)
        $former = array_values(array_filter(
            Assessment::studentsWithResults((int) $assessment['id']),
            static fn (array $s): bool => !isset($current[(int) $s['id']])
        ));

        $today = Clock::now()->format('Y-m-d');

        return $this->page('teacher/assessment', [
            'title'      => $assessment['title'],
            'assessment' => $assessment,
            'students'   => $students,
            'former'     => $former,
            'results'    => $results,
            'typed'      => $typed,
            'errors'     => $errors,
            'held'       => Assessments::isHeld($assessment, $today),
            'today'      => $today,
            'thresholds' => GradeScale::thresholds(),
        ], 'assessments', $status);
    }

    private function form(?array $assessment, array $values, array $errors, int $status = 200): Response
    {
        return $this->page('teacher/assessment-form', [
            'title'      => $assessment !== null ? 'Ndrysho vlerësimin' : 'Vlerësim i ri',
            'assessment' => $assessment,
            'values'     => $values,
            'errors'     => $errors,
            'teaching'   => $this->teaching(),
            'gradeTypes' => GradeType::forAssessments(),
            'year'       => AcademicYear::current(),
        ], 'assessments', $status);
    }
}
