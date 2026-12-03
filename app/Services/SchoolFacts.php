<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Curriculum;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\LessonPeriod;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Support\Format;
use App\Support\Labels;

/**
 * What the public site says about the school, from the data the school keeps
 * (ARCHITECTURE §14): its numbers, its two shifts and their hours, its
 * programmes per grade, the city it is in. The one exception is a figure the
 * administrator sets in Faqja e shkollës ("900+"), shown as it is.
 */
final class SchoolFacts
{
    /**
     * "Shkolla në numra": the students and teachers of this year, its classes
     * and subjects. A figure set in Faqja e shkollës wins; otherwise the number
     * is counted, and a number there is not yet is left out.
     *
     * @return list<array{0: string, 1: string}> [label, figure as shown]
     */
    public static function numbers(?array $year): array
    {
        $yearId = (int) ($year['id'] ?? 0);
        $counts = [
            'figure_students' => ['Nxënës', static fn (): int => $year !== null ? Enrollment::countActive($yearId) : 0],
            'figure_teachers' => ['Mësimdhënës', static fn (): int => TeacherProfile::countOnWebsite()],
            'figure_classes'  => ['Klasa', static fn (): int => $year !== null ? SchoolClass::countForYear($yearId) : 0],
            'figure_subjects' => ['Lëndë', static fn (): int => $year !== null ? Subject::countTaught($yearId) : 0],
        ];

        $numbers = [];
        foreach ($counts as $key => [$label, $count]) {
            $figure = trim(setting($key));
            if ($figure === '') {
                $counted = $count();
                $figure = $counted > 0 ? sq_number($counted) : '';
            }
            if ($figure !== '') {
                $numbers[] = [$label, $figure];
            }
        }

        return $numbers;
    }

    /**
     * The shifts of this year: when lessons start and end, and which grades
     * (with how many classes) study in each.
     *
     * @return list<array{shift: int, label: string, from: string, to: string, grades: list<array{label: string, classes: int}>, classes: int, lessons: int}>
     */
    public static function shifts(?array $year): array
    {
        if ($year === null) {
            return [];
        }

        $shifts = [];
        foreach (SchoolClass::countByShiftAndGrade((int) $year['id']) as $shift => $grades) {
            $periods = LessonPeriod::forShift($shift);
            if ($periods === []) {
                continue;
            }

            $last = end($periods);
            $shifts[] = [
                'shift'   => $shift,
                'label'   => Labels::shift($shift),
                'from'    => Format::time((string) $periods[array_key_first($periods)]['starts_at']),
                'to'      => Format::time((string) $last['ends_at']),
                'grades'  => array_map(static fn (int $level, int $classes): array => ['label' => Format::grade($level), 'classes' => $classes],
                                       array_keys($grades), array_values($grades)),
                'classes' => array_sum($grades),
                'lessons' => count($periods),
            ];
        }

        return $shifts;
    }

    /**
     * Each grade the school teaches, with its classes this year, its shift,
     * its curriculum (subjects and lessons a week) and the electives its
     * classes take in place of a subject.
     *
     * @return list<array{level: int, label: string, classes: int, shift: ?string, hours: int, subjects: list<array>, electives: list<array>}>
     */
    public static function programmes(?array $year): array
    {
        $yearId = (int) ($year['id'] ?? 0);
        $curriculum = Curriculum::allGrades();
        $electives = $year !== null ? Subject::electivesInUse($yearId) : [];
        // The shifts a grade's classes are really in this year (XI is in both)
        $shiftsOf = [];
        foreach ($year !== null ? SchoolClass::countByShiftAndGrade($yearId) : [] as $shift => $grades) {
            foreach (array_keys($grades) as $level) {
                $shiftsOf[$level][] = Labels::shift($shift, true);
            }
        }
        $programmes = [];

        foreach (GradeLevel::overview($yearId) as $grade) {
            $level = (int) $grade['level'];
            $subjects = array_values(array_filter($curriculum[$level] ?? [], static fn (array $s): bool => (int) $s['is_active'] === 1));
            $programmes[] = [
                'level'     => $level,
                'label'     => Format::grade($level),
                'classes'   => (int) $grade['classes'],
                'shift'     => isset($shiftsOf[$level]) ? implode(' dhe ', $shiftsOf[$level]) : null,
                'hours'     => array_sum(array_map(static fn (array $s): int => (int) $s['weekly_hours'], $subjects)),
                'subjects'  => $subjects,
                'electives' => $electives[$level] ?? [],
            ];
        }

        return $programmes;
    }

    /** "70000 Ferizaj" → "Ferizaj": the city without its postal code ('' when unknown). */
    public static function city(): string
    {
        return trim((string) preg_replace('/^\d+\s*/', '', setting('school_city')));
    }
}
