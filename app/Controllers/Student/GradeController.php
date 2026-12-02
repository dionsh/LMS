<?php

declare(strict_types=1);

namespace App\Controllers\Student;

use App\Controllers\PortalController;
use App\Core\Auth;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Models\TermGrade;
use App\Services\GradeBook;
use App\Support\Clock;

/**
 * /nxenesi/notat — the student's marks this year (ARCHITECTURE §9.3): per
 * subject, a term's marks as chips (each says what it was for), the weighted
 * average, the term grade once the teacher has decided it, and the overall
 * average of the term.
 */
final class GradeController extends PortalController
{
    /** GET /nxenesi/notat?gjysmevjetori=1|2 (the current term by default) */
    public function index(): Response
    {
        $studentId = (int) Auth::id();
        $year = AcademicYear::current();
        $class = $year !== null ? SchoolClass::forStudent($studentId, (int) $year['id']) : null;
        $terms = $year !== null ? Term::forYear((int) $year['id']) : [];
        $term = $this->term($terms, $year);

        $marks = $term !== null ? GradeBook::byClassSubject(Grade::forStudentTerm($studentId, (int) $term['id'])) : [];
        $termGrades = $term !== null ? TermGrade::forStudentTerm($studentId, (int) $term['id']) : [];

        // The class's subjects, then any subject of a class the student has left that holds marks of theirs
        $subjects = $class !== null ? ClassSubject::forClass((int) $class['id']) : [];
        $known = array_fill_keys(array_map('intval', array_column($subjects, 'id')), true);
        foreach (array_diff(array_keys($marks + $termGrades), array_keys($known)) as $csId) {
            $former = ClassSubject::find((int) $csId);
            if ($former !== null) {
                $subjects[] = $former + ['former' => true];
            }
        }

        $rows = [];
        foreach ($subjects as $subject) {
            $id = (int) $subject['id'];
            $own = $marks[$id] ?? [];
            $rows[] = [
                'subject'    => $subject,
                'marks'      => $own,
                'average'    => GradeBook::average($own),
                'term_grade' => $termGrades[$id] ?? null,
                'former'     => $subject['former'] ?? false,
            ];
        }

        return $this->page('student/grades', [
            'title'   => 'Notat',
            'class'   => $class,
            'year'    => $year,
            'terms'   => $terms,
            'term'    => $term,
            'rows'    => $rows,
            'overall' => GradeBook::overall(array_column($rows, 'term_grade'), array_column($rows, 'average')),
        ], 'grades');
    }

    /** ?gjysmevjetori=N when the year has it, else the term of today (the first one before the year starts). */
    private function term(array $terms, ?array $year): ?array
    {
        $order = $this->request->param('gjysmevjetori');

        foreach ($terms as $term) {
            if ($order !== '' && (string) $term['sort_order'] === $order) {
                return $term;
            }
        }

        return $year !== null ? Term::forDate((int) $year['id'], Clock::now()->format('Y-m-d')) : null;
    }
}
