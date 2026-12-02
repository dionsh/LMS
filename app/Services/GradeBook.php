<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Format;

/**
 * Sums over marks (ARCHITECTURE §7.3, decision 5): the subject average for a
 * term is the weighted mean Σ mark × weight / Σ weight, the weights coming
 * from each mark's category (grade_types.weight, 1.00 until the school decides
 * otherwise). The average informs the term grade; the teacher decides it.
 */
final class GradeBook
{
    /** @param iterable<array{grade: int|string, weight: float|string}> $marks */
    public static function average(iterable $marks): ?float
    {
        $sum = 0.0;
        $weights = 0.0;

        foreach ($marks as $mark) {
            $weight = (float) $mark['weight'];
            $sum += (int) $mark['grade'] * $weight;
            $weights += $weight;
        }

        return $weights > 0 ? $sum / $weights : null;
    }

    /** The plain mean of whole marks (e.g. a student's term grades across subjects), or null. */
    public static function mean(array $grades): ?float
    {
        return $grades === [] ? null : array_sum($grades) / count($grades);
    }

    /** The mark an average points to (4,50 → 5, 4,49 → 4); only a suggestion, the teacher decides. */
    public static function suggest(?float $average): ?int
    {
        return $average === null ? null : max(1, min(5, (int) floor($average + 0.5)));
    }

    /**
     * What a mark was for, in a few words, for a chip's title and for screen
     * readers: "Test · Testi i kapitullit 3 · 12 tetor".
     */
    public static function describe(array $mark): string
    {
        return Marks::what($mark['type_name'], self::title($mark)) . ' · ' . Format::date($mark['graded_on'], 'day_month');
    }

    /** The mark's own title: the assignment's, the assessment's, or the one typed with it. */
    public static function title(array $mark): ?string
    {
        return $mark['assignment_title'] ?? $mark['assessment_title'] ?? $mark['title'] ?? null;
    }

    /** Where the teacher opens a mark: the student's work, the test's results, or the mark itself. */
    public static function teacherUrl(array $mark): string
    {
        return match (true) {
            $mark['assignment_id'] !== null && $mark['submission_id'] !== null => '/mesimdhenesi/dorezimet/' . $mark['submission_id'],
            $mark['assignment_id'] !== null => '/mesimdhenesi/detyrat/' . $mark['assignment_id'],
            $mark['assessment_id'] !== null => '/mesimdhenesi/vleresimet/' . $mark['assessment_id'],
            default                         => '/mesimdhenesi/notat/' . $mark['id'],
        };
    }

    /** @return array<int, list<array>> student id => their marks, in the order given */
    public static function byStudent(array $marks): array
    {
        return self::groupBy($marks, 'student_id');
    }

    /** @return array<int, list<array>> class-subject id => its marks, in the order given (a student's Notat) */
    public static function byClassSubject(array $marks): array
    {
        return self::groupBy($marks, 'class_subject_id');
    }

    /** @return array<int, list<array>> */
    private static function groupBy(array $marks, string $column): array
    {
        $by = [];
        foreach ($marks as $mark) {
            $by[(int) $mark[$column]][] = $mark;
        }

        return $by;
    }

    /**
     * The grade book of a class-subject in one term: a row per student with
     * their marks, the weighted average, the mark it suggests and the term
     * grade decided so far.
     *
     * @param list<array>       $students   the class's students, then any who have left it with marks here
     * @param list<array>       $marks      Grade::forClassSubjectTerm()
     * @param array<int, array> $termGrades TermGrade::forClassSubjectTerm()
     * @param array<int, true>  $current    ids of the students in the class now
     * @return list<array{student: array, marks: list<array>, average: ?float, suggested: ?int, term_grade: ?array, in_class: bool}>
     */
    public static function rows(array $students, array $marks, array $termGrades, array $current): array
    {
        $byStudent = self::byStudent($marks);
        $rows = [];

        foreach ($students as $student) {
            $id = (int) $student['id'];
            $own = $byStudent[$id] ?? [];
            $average = self::average($own);
            $rows[] = [
                'student'    => $student,
                'marks'      => $own,
                'average'    => $average,
                'suggested'  => self::suggest($average),
                'term_grade' => $termGrades[$id] ?? null,
                'in_class'   => isset($current[$id]),
            ];
        }

        return $rows;
    }

    /**
     * The overall average of a student's term: the mean of the term grades
     * decided so far, or — while none is — the mean of the subject averages.
     *
     * @param list<?int>   $termGrades decided term grades (null where not yet)
     * @param list<?float> $averages   subject averages (null where no marks)
     * @return array{value: ?float, basis: 'term'|'averages'|null, counted: int}
     */
    public static function overall(array $termGrades, array $averages): array
    {
        $decided = array_values(array_filter($termGrades, static fn (?int $g): bool => $g !== null));
        if ($decided !== []) {
            return ['value' => self::mean($decided), 'basis' => 'term', 'counted' => count($decided)];
        }

        $known = array_values(array_filter($averages, static fn (?float $a): bool => $a !== null));

        return $known === []
            ? ['value' => null, 'basis' => null, 'counted' => 0]
            : ['value' => self::mean($known), 'basis' => 'averages', 'counted' => count($known)];
    }
}
