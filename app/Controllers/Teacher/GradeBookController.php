<?php

declare(strict_types=1);

namespace App\Controllers\Teacher;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\Grade;
use App\Models\GradeType;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Models\TermGrade;
use App\Models\User;
use App\Policies\ClassSubjectPolicy;
use App\Services\GradeBook;
use App\Services\ManualMarkForm;
use App\Services\Marks;
use App\Services\TermGrades;
use App\Support\Clock;
use App\Support\Format;
use App\Support\Labels;

/**
 * The grade book of a class-subject (Ditari i notave, W5): every student's
 * marks in a term, the weighted average and the term grade the teacher decides;
 * marks entered by hand; and one student's marks in the subject.
 * Only for the teacher who teaches the class-subject now (else 404).
 */
final class GradeBookController extends PortalController
{
    /** GET /mesimdhenesi/klasat/{id}/ditari?gjysmevjetori=1|2 */
    public function show(int $id): Response
    {
        $classSubject = $this->findTaught($id);
        $term = $this->term($classSubject);

        return $this->book($classSubject, $term, null, [], null, []);
    }

    /** POST /mesimdhenesi/klasat/{id}/ditari/nota — a mark entered by hand (an oral answer, work in class …) */
    public function storeMark(int $id): Response
    {
        $classSubject = $this->findTaught($id);
        $year = $this->year($classSubject);
        $values = ManualMarkForm::read($this->request);
        $students = SchoolClass::students((int) $classSubject['class_id']);
        $gradeTypes = GradeType::all();
        $errors = ManualMarkForm::validate($values, array_map('intval', array_column($students, 'id')), $gradeTypes, $year, $this->today());
        $back = $this->request->string('kthehu') === 'nxenesi' && ctype_digit($values['student_id'])
            ? '/mesimdhenesi/klasat/' . $id . '/nxenesit/' . $values['student_id']
            : null;

        if ($errors !== []) {
            if ($back !== null && in_array((int) $values['student_id'], array_map('intval', array_column($students, 'id')), true)) {
                return $this->studentPage($classSubject, (int) $values['student_id'], $values, $errors, 422);
            }
            $term = $this->term($classSubject, $values['graded_on']);

            return $this->book($classSubject, $term, null, [], $values, $errors, 422);
        }

        $data = ManualMarkForm::data($values, (int) $year['id']);
        $type = array_column($gradeTypes, 'name', 'id')[$data['grade_type_id']];
        Marks::addManual($classSubject, $data, $type, (int) Auth::id());

        $student = array_column($students, null, 'id')[$data['student_id']];
        $termOrder = (int) (Term::forDate((int) $year['id'], $data['graded_on'])['sort_order'] ?? 1);
        Session::flash('success', $student['first_name'] . ' ' . $student['last_name'] . ' mori notën ' . $data['grade'] . ' · ' . Labels::grade($data['grade'])
            . ' (' . mb_strtolower($type) . '). U njoftua.');

        return redirect($back ?? '/mesimdhenesi/klasat/' . $id . '/ditari?gjysmevjetori=' . $termOrder);
    }

    /** POST /mesimdhenesi/klasat/{id}/ditari/gjysmevjetori — the term grades: gjysmevjetori=N, term_grade[student]=1..5 or "" */
    public function saveTermGrades(int $id): Response
    {
        $classSubject = $this->findTaught($id);
        $term = $this->term($classSubject, null, $this->request->string('gjysmevjetori'));
        $studentIds = array_map('intval', array_column(SchoolClass::students((int) $classSubject['class_id']), 'id'));
        $posted = $this->request->keyed('term_grade');
        [$rows, $errors] = TermGrades::read($posted, $studentIds);

        if ($errors !== []) {
            return $this->book($classSubject, $term, $posted, $errors, null, [], 422);
        }

        $done = TermGrades::save($classSubject, $term, $rows, (int) Auth::id());
        $changed = $done['saved'] + $done['cleared'];
        Session::flash('success', $changed === 0
            ? 'Notat e ' . Labels::termOf((int) $term['sort_order']) . ' nuk kishin ndryshime.'
            : 'Notat e ' . Labels::termOf((int) $term['sort_order']) . ' u ruajtën (' . $changed . ' nxënës).');

        return redirect('/mesimdhenesi/klasat/' . $id . '/ditari?gjysmevjetori=' . $term['sort_order']);
    }

    /** GET /mesimdhenesi/klasat/{id}/nxenesit/{studentId} — one student's marks in the subject */
    public function student(int $id, int $studentId): Response
    {
        $classSubject = $this->findTaught($id);

        return $this->studentPage($classSubject, $studentId, null, [], 200);
    }

    private function findTaught(int $id): array
    {
        $classSubject = ClassSubject::find($id);
        ClassSubjectPolicy::authorize(ClassSubjectPolicy::teaches($this->user(), $classSubject));

        return $classSubject;
    }

    private function year(array $classSubject): array
    {
        return AcademicYear::find((int) $classSubject['academic_year_id']) ?? AcademicYear::current() ?? [];
    }

    private function today(): string
    {
        return Clock::now()->format('Y-m-d');
    }

    /**
     * The term to show: ?gjysmevjetori=N (or the posted one), else the term of
     * $date, else the term of today (the first one before the year starts).
     */
    private function term(array $classSubject, ?string $date = null, ?string $order = null): array
    {
        $terms = Term::forYear((int) $classSubject['academic_year_id']);
        $order ??= $this->request->param('gjysmevjetori');

        foreach ($terms as $term) {
            if ($order !== '' && (string) $term['sort_order'] === $order) {
                return $term;
            }
        }

        $date = $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : $this->today();

        return Term::forDate((int) $classSubject['academic_year_id'], $date) ?? $terms[0] ?? ['id' => 0, 'sort_order' => 1, 'name' => Labels::term(1)];
    }

    /**
     * The grade book page.
     *
     * @param array<int, string>|null $typedTerm   term grades as typed (after an error)
     * @param array<int, string>      $termErrors  one message per student
     * @param array|null              $markValues  the manual-mark form as typed (after an error)
     */
    private function book(array $classSubject, array $term, ?array $typedTerm, array $termErrors, ?array $markValues, array $markErrors, int $status = 200): Response
    {
        $csId = (int) $classSubject['id'];
        $classId = (int) $classSubject['class_id'];
        $students = SchoolClass::students($classId);
        $current = array_fill_keys(array_map('intval', array_column($students, 'id')), true);
        $marks = Grade::forClassSubjectTerm($csId, (int) $term['id']);
        $termGrades = TermGrade::forClassSubjectTerm($csId, (int) $term['id']);

        // Students who have left the class keep their marks here (read-only)
        $formerIds = array_diff(array_unique(array_merge(array_map('intval', array_column($marks, 'student_id')), array_keys($termGrades))), array_keys($current));
        $former = $formerIds === [] ? [] : User::namesByIds(array_values($formerIds));

        $gradeTypes = GradeType::all();

        return $this->page('teacher/gradebook', [
            'title'        => 'Ditari i notave',
            'classSubject' => $classSubject,
            'class'        => SchoolClass::find($classId),
            'terms'        => Term::forYear((int) $classSubject['academic_year_id']),
            'term'         => $term,
            'rows'         => GradeBook::rows(array_merge($students, $former), $marks, $termGrades, $current),
            'students'     => $students,
            'typedTerm'    => $typedTerm,
            'termErrors'   => $termErrors,
            'gradeTypes'   => $gradeTypes,
            'markValues'   => $markValues ?? ManualMarkForm::blank(null, $gradeTypes, $this->today()),
            'markErrors'   => $markErrors,
            'today'        => $this->today(),
            'assessments'  => count(Assessment::forTeacher((int) Auth::id(), (int) $classSubject['academic_year_id'], $csId, $this->today())),
        ], 'classes', $status);
    }

    private function studentPage(array $classSubject, int $studentId, ?array $markValues, array $markErrors, int $status): Response
    {
        $csId = (int) $classSubject['id'];
        $classId = (int) $classSubject['class_id'];
        $inClass = array_column(SchoolClass::students($classId), null, 'id')[$studentId] ?? null;

        // A student of the class, or one who has left it but has marks here; anyone else: 404
        ClassSubjectPolicy::authorize($inClass !== null || Grade::studentHasAny($studentId, $csId));
        $student = $inClass ?? User::namesByIds([$studentId])[0] ?? null;
        ClassSubjectPolicy::authorize($student !== null);

        $terms = Term::forYear((int) $classSubject['academic_year_id']);
        $marks = Grade::forStudentInClassSubject($studentId, $csId);
        $byTerm = [];
        foreach ($marks as $mark) {
            $byTerm[(int) $mark['term_id']][] = $mark;
        }
        $gradeTypes = GradeType::all();

        return $this->page('teacher/student', [
            'title'        => $student['first_name'] . ' ' . $student['last_name'],
            'classSubject' => $classSubject,
            'student'      => $student,
            'inClass'      => $inClass !== null,
            'terms'        => $terms,
            'byTerm'       => $byTerm,
            'termGrades'   => TermGrade::forStudentInClassSubject($studentId, $csId),
            'homework'     => Assignment::forStudent($studentId, $classId, $csId),
            'gradeTypes'   => $gradeTypes,
            'markValues'   => $markValues ?? ManualMarkForm::blank($studentId, $gradeTypes, $this->today()),
            'markErrors'   => $markErrors,
            'today'        => $this->today(),
            'now'          => Clock::now(),
            'label'        => Format::classSubject($classSubject),
        ], 'classes', $status);
    }
}
