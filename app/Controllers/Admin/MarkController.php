<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\ClassSubject;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Models\TermGrade;
use App\Policies\GradePolicy;
use App\Services\CorrectionForm;
use App\Services\Marks;
use App\Support\Paginator;

/**
 * /admin/notat — the marks and term grades of the current school year
 * (ARCHITECTURE §9.3): find them by student, class, subject and term, and
 * correct one. A correction needs a reason; it is recorded as the
 * administrator's (updated_by / decided_by), written to the activity log with
 * the old and the new mark, and the student is notified.
 */
final class MarkController extends AdminController
{
    /** GET /admin/notat?lista=gjysmevjetori&q=&klasa=&lenda=&gjysmevjetori=&faqja= */
    public function index(): Response
    {
        $yearId = $this->yearId();
        $filters = ['q' => mb_substr($this->request->param('q'), 0, 100)];

        $classId = $this->request->param('klasa');
        $class = ctype_digit($classId) ? SchoolClass::findInYear((int) $classId, $yearId) : null;
        $subjects = $class !== null ? ClassSubject::forClass((int) $class['id']) : [];
        $subjectId = $this->request->param('lenda');
        $subject = ctype_digit($subjectId) ? (array_column($subjects, null, 'id')[(int) $subjectId] ?? null) : null;
        $terms = Term::forYear($yearId);
        $termOrder = $this->request->param('gjysmevjetori');
        $term = array_column($terms, null, 'sort_order')[$termOrder] ?? null;

        if ($class !== null) {
            $filters['class_id'] = (int) $class['id'];
        }
        if ($subject !== null) {
            $filters['class_subject_id'] = (int) $subject['id'];
        }
        if ($term !== null) {
            $filters['term_id'] = (int) $term['id'];
        }

        $termList = $this->request->param('lista') === 'gjysmevjetori';
        $total = $termList ? TermGrade::countSearch($yearId, $filters) : Grade::countSearch($yearId, $filters);
        $paginator = Paginator::fromRequest($this->request, $total);
        $rows = $termList
            ? TermGrade::search($yearId, $filters, $paginator->perPage, $paginator->offset())
            : Grade::search($yearId, $filters, $paginator->perPage, $paginator->offset());

        return $this->page('admin/marks', [
            'title'     => 'Notat',
            'termList'  => $termList,
            'rows'      => $rows,
            'paginator' => $paginator,
            'filters'   => $filters,
            'query'     => array_filter([
                'lista'         => $termList ? 'gjysmevjetori' : null,
                'q'             => $filters['q'],
                'klasa'         => $class['id'] ?? null,
                'lenda'         => $subject['id'] ?? null,
                'gjysmevjetori' => $term['sort_order'] ?? null,
            ]),
            'class'     => $class,
            'classes'   => $this->classOptions(),
            'subjects'  => $subjects,
            'subject'   => $subject,
            'terms'     => $terms,
            'term'      => $term,
        ], 'grades');
    }

    /** GET /admin/notat/{id} — a mark, its history and the correction form */
    public function edit(int $id): Response
    {
        $grade = $this->findMark($id);

        return $this->form('mark', $grade, CorrectionForm::current((int) $grade['grade']), []);
    }

    /** POST /admin/notat/{id} */
    public function correct(int $id): Response
    {
        $grade = $this->findMark($id);
        $values = CorrectionForm::read($this->request);
        $errors = CorrectionForm::validate($values, (int) $grade['grade']);

        if ($errors !== []) {
            return $this->form('mark', $grade, $values, $errors, 422);
        }

        Marks::correct($grade, (int) $values['grade'], $values['reason'], (int) Auth::id());
        Session::flash('success', 'Nota u korrigjua nga ' . $grade['grade'] . ' në ' . $values['grade'] . '. '
            . $grade['student_first_name'] . ' ' . $grade['student_last_name'] . ' u njoftua.');

        return redirect('/admin/notat/' . $id);
    }

    /** GET /admin/notat/gjysmevjetori/{id} — a term grade, its history and the correction form */
    public function editTermGrade(int $id): Response
    {
        $termGrade = $this->findTermGrade($id);

        return $this->form('term', $termGrade, CorrectionForm::current((int) $termGrade['grade']), []);
    }

    /** POST /admin/notat/gjysmevjetori/{id} */
    public function correctTermGrade(int $id): Response
    {
        $termGrade = $this->findTermGrade($id);
        $values = CorrectionForm::read($this->request);
        $errors = CorrectionForm::validate($values, (int) $termGrade['grade']);

        if ($errors !== []) {
            return $this->form('term', $termGrade, $values, $errors, 422);
        }

        Marks::correctTermGrade($termGrade, (int) $values['grade'], $values['reason'], (int) Auth::id());
        Session::flash('success', 'Nota e gjysmëvjetorit u korrigjua nga ' . $termGrade['grade'] . ' në ' . $values['grade'] . '. '
            . $termGrade['student_first_name'] . ' ' . $termGrade['student_last_name'] . ' u njoftua.');

        return redirect('/admin/notat/gjysmevjetori/' . $id);
    }

    private function findMark(int $id): array
    {
        $grade = Grade::find($id);
        GradePolicy::authorize(GradePolicy::corrects($this->user(), $grade));

        return $grade;
    }

    private function findTermGrade(int $id): array
    {
        $termGrade = TermGrade::find($id);
        GradePolicy::authorize(GradePolicy::corrects($this->user(), $termGrade));

        return $termGrade;
    }

    /** @param 'mark'|'term' $kind */
    private function form(string $kind, array $record, array $values, array $errors, int $status = 200): Response
    {
        return $this->page('admin/mark-correct', [
            'title'   => $kind === 'term' ? 'Korrigjo notën e gjysmëvjetorit' : 'Korrigjo notën',
            'kind'    => $kind,
            'record'  => $record,
            'values'  => $values,
            'errors'  => $errors,
            'history' => ActivityLog::forSubject($kind === 'term' ? 'term_grade' : 'grade', (int) $record['id']),
        ], 'grades', $status);
    }
}
