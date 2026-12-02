<?php

declare(strict_types=1);

namespace App\Controllers\Teacher;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Models\AcademicYear;
use App\Models\Grade;
use App\Models\GradeType;
use App\Models\Term;
use App\Policies\GradePolicy;
use App\Services\GradeBook;
use App\Services\ManualMarkForm;
use App\Services\Marks;
use App\Support\Clock;

/**
 * /mesimdhenesi/notat/{id} — a mark the teacher entered by hand: change it or
 * delete it. A mark from homework or a test is changed where it was given (the
 * student's work, the test's results), so its page leads there.
 * Only for the teacher who teaches the class-subject now (else 404).
 */
final class MarkController extends PortalController
{
    /** GET /mesimdhenesi/notat/{id} */
    public function edit(int $id): Response
    {
        $grade = $this->findManaged($id);

        if (!GradePolicy::isManual($grade)) {
            return redirect(GradeBook::teacherUrl($grade));
        }

        return $this->form($grade, ManualMarkForm::fromGrade($grade), []);
    }

    /** POST /mesimdhenesi/notat/{id} */
    public function update(int $id): Response
    {
        $grade = $this->findManual($id);
        $year = AcademicYear::find((int) $grade['academic_year_id']) ?? [];
        $values = ['student_id' => (string) $grade['student_id']] + ManualMarkForm::read($this->request);
        $gradeTypes = GradeType::all();
        $errors = ManualMarkForm::validate($values, null, $gradeTypes, $year, Clock::now()->format('Y-m-d'));

        if ($errors !== []) {
            return $this->form($grade, $values, $errors, 422);
        }

        $data = ManualMarkForm::data($values, (int) $year['id']);
        Marks::updateManual($grade, $data, array_column($gradeTypes, 'name', 'id')[$data['grade_type_id']], (int) Auth::id());
        Session::flash('success', 'Nota u ndryshua.');

        $term = Term::forDate((int) $year['id'], $data['graded_on']);

        return redirect($this->bookUrl($grade, (int) ($term['sort_order'] ?? $grade['term_order'])));
    }

    /** POST /mesimdhenesi/notat/{id}/fshij */
    public function destroy(int $id): Response
    {
        $grade = $this->findManual($id);
        Marks::deleteManual($grade);
        Session::flash('success', 'Nota ' . $grade['grade'] . ' e ' . $grade['student_first_name'] . ' ' . $grade['student_last_name'] . ' u fshi.');

        return redirect($this->bookUrl($grade, (int) $grade['term_order']));
    }

    private function findManaged(int $id): array
    {
        $grade = Grade::find($id);
        GradePolicy::authorize(GradePolicy::manages($this->user(), $grade));

        return $grade;
    }

    /** Only a mark entered by hand is changed here; any other is a 404 for these actions. */
    private function findManual(int $id): array
    {
        $grade = $this->findManaged($id);
        GradePolicy::authorize(GradePolicy::isManual($grade));

        return $grade;
    }

    /** Back to the grade book, at the term the mark is in. */
    private function bookUrl(array $grade, int $termOrder): string
    {
        return '/mesimdhenesi/klasat/' . $grade['class_subject_id'] . '/ditari?gjysmevjetori=' . $termOrder;
    }

    private function form(array $grade, array $values, array $errors, int $status = 200): Response
    {
        return $this->page('teacher/mark-form', [
            'title'      => 'Ndrysho notën',
            'grade'      => $grade,
            'values'     => $values,
            'errors'     => $errors,
            'gradeTypes' => GradeType::all(),
            'today'      => Clock::now()->format('Y-m-d'),
        ], 'classes', $status);
    }
}
