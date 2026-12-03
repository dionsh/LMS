<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\LessonPeriod;
use App\Models\ScheduleEntry;
use App\Models\SchoolClass;
use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\Labels;
use DateTimeImmutable;

/**
 * The system message that goes with each question (T25): the moment, who is
 * asking, and the data the question needs — the timetable of every class it
 * names ("XII-2", "xii/2", "12-2"), and for a signed-in reader their own: a
 * student's class, homework still to do and tests ahead; a teacher's week.
 *
 * The conversation keeps every earlier message (append-only), so what it was
 * given once is not sent again: a class's week only the first time it is
 * named, a reader's own data only with the first question. Each later
 * question then costs little more than the question itself.
 *
 * What a person may see is decided here, in code, never by the model: the
 * names of teachers and of the principal are added only for a signed-in
 * reader, so a visitor's question can never bring them out.
 */
final class Context
{
    /** New classes whose weeks one question can add. */
    private const CLASSES = 3;

    /** Homework and tests listed for a student. */
    private const ITEMS = 6;

    /**
     * @param array|null $user  the signed-in reader (Auth::user()), or null for a visitor
     * @param list<int>  $given the classes whose weeks the conversation already has
     * @param bool       $first the conversation's first question: the reader's own data comes with it
     * @return array{0: string, 1: list<int>} the message, and the classes the conversation now has
     */
    public static function message(string $question, ?array $user, DateTimeImmutable $now, array $given = [], bool $first = true): array
    {
        $year = AcademicYear::current();
        $signedIn = $user !== null;
        $lines = ['Konteksti i kësaj pyetjeje (nga portali, jo nga personi):'];
        $lines[] = '- Tani: ' . Format::date($now, 'long') . ', ora ' . $now->format('H:i') . '.';

        $ownClass = null;
        if (!$signedIn) {
            $lines[] = '- Pyet një vizitor që nuk ka hyrë në portal: pa emra mësimdhënësish ose të drejtorit.';
        } else {
            $name = trim($user['first_name'] . ' ' . $user['last_name']);
            $role = (string) $user['role'];
            if ($role === 'student' && $year !== null) {
                $ownClass = SchoolClass::forStudent((int) $user['id'], (int) $year['id']);
            }
            $lines[] = '- Pyet ' . match ($role) {
                'student' => 'nxënësi/ja ' . $name . ($ownClass !== null
                    ? ', në klasën ' . Format::classLabel((int) $ownClass['grade_level'], (int) $ownClass['section']) . ' (' . Labels::shift((int) $ownClass['shift'], true) . ')'
                    : ', ende pa klasë këtë vit'),
                'teacher' => 'mësimdhënësi/ja ' . $name,
                default   => 'administratori/ja ' . $name,
            } . ', që ka hyrë në portal.';
            $principal = trim(setting('principal_name'));
            if ($principal !== '') {
                $lines[] = '- Drejtori i shkollës: ' . $principal . '.';
            }
        }

        if ($year === null) {
            $lines[] = '- Viti shkollor ende nuk është caktuar, ndaj nuk ka orar.';

            return [implode("\n", $lines), $given];
        }
        $yearId = (int) $year['id'];

        // The weeks: the student's own class with the first question, then the classes this question names
        $classes = [];
        if ($first && $ownClass !== null && !in_array((int) $ownClass['id'], $given, true)) {
            $classes[(int) $ownClass['id']] = $ownClass;
        }
        foreach (self::namedClasses([$question]) as [$grade, $section]) {
            $label = Format::classLabel($grade, $section);
            $class = SchoolClass::findBySection($yearId, $grade, $section);
            if ($class === null) {
                $lines[] = '- Klasa ' . $label . ' nuk ekziston në vitin shkollor ' . $year['name'] . '.';
            } elseif (in_array((int) $class['id'], $given, true)) {
                $lines[] = '- Orari i klasës ' . $label . ' është më lart në këtë bisedë.';
            } elseif (count($classes) < self::CLASSES + ($first && $ownClass !== null ? 1 : 0)) {
                $classes[(int) $class['id']] ??= $class;
            }
        }
        foreach ($classes as $class) {
            $lines[] = self::classWeek($class, $signedIn);
        }

        if ($first && $signedIn && $user['role'] === 'teacher') {
            $lines[] = self::teacherWeek((int) $user['id'], $yearId);
        }
        if ($first && $ownClass !== null) {
            $lines = array_merge($lines, self::studentWork((int) $user['id'], (int) $ownClass['id'], $now));
        }

        return [implode("\n", $lines), array_values(array_unique([...$given, ...array_keys($classes)]))];
    }

    /**
     * The classes a conversation names, the newest mention first: "XII-2",
     * "xii/2", "XII 2", "12-2", "12/2". Arabic numbers need a dash or a slash,
     * so a time such as "10.15" is not read as a class.
     *
     * @param list<string> $questions
     * @return list<array{0: int, 1: int}> [grade, section]
     */
    public static function namedClasses(array $questions): array
    {
        $found = [];
        foreach (array_reverse($questions) as $question) {
            $mentions = [];
            preg_match_all('/(?<![\p{L}\d])(?:(XII|XI|X)\s*[-\/.]?\s*(\d{1,2})|(1[0-2])\s*[-\/]\s*(\d{1,2}))(?!\d)/iu', $question, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $roman = strtoupper($match[1] ?? '');
                $grade = $roman !== '' ? ['X' => 10, 'XI' => 11, 'XII' => 12][$roman] : (int) $match[3];
                $section = (int) ($roman !== '' ? $match[2] : $match[4]);
                if ($section >= 1 && $section <= 30) {
                    $mentions[] = [$grade, $section];
                }
            }
            foreach (array_reverse($mentions) as $mention) {
                if (!in_array($mention, $found, true)) {
                    $found[] = $mention;
                }
            }
        }

        return $found;
    }

    /** One class's week: a line a day, each lesson with its period, time and subject (and teacher when signed in). */
    private static function classWeek(array $class, bool $withTeachers): string
    {
        $label = Format::classLabel((int) $class['grade_level'], (int) $class['section']);
        $periods = LessonPeriod::forShift((int) $class['shift']);
        $byDay = [];
        foreach (ScheduleEntry::forClass((int) $class['id']) as $lesson) {
            $period = (int) $lesson['period'];
            $time = isset($periods[$period]) ? ' ' . $periods[$period]['starts_at'] . '–' . $periods[$period]['ends_at'] : '';
            $teacher = $withTeachers && $lesson['teacher_last_name'] !== null
                ? ', ' . Format::personName($lesson['teacher_title'], (string) $lesson['teacher_first_name'], (string) $lesson['teacher_last_name'])
                : '';
            $byDay[(int) $lesson['day']][] = 'ora ' . $period . $time . ' ' . $lesson['subject_name'] . $teacher;
        }

        if ($byDay === []) {
            return '- Klasa ' . $label . ' ende nuk ka orar në portal.';
        }

        $lines = ['- Orari i klasës ' . $label . ' (' . Labels::shift((int) $class['shift'], true) . '):'];
        foreach (Labels::SCHOOL_DAYS as $day) {
            $lines[] = '  ' . Labels::day($day) . ': ' . (isset($byDay[$day]) ? implode('; ', $byDay[$day]) : 'pa orë');
        }

        return implode("\n", $lines);
    }

    /** A teacher's own week across both shifts. */
    private static function teacherWeek(int $teacherId, int $yearId): string
    {
        $byDay = [];
        foreach (ScheduleEntry::forTeacher($teacherId, $yearId) as $lesson) {
            $byDay[(int) $lesson['day']][] = ($lesson['starts_at'] !== null ? $lesson['starts_at'] . '–' . $lesson['ends_at'] . ' ' : '')
                . Format::classLabel((int) $lesson['grade_level'], (int) $lesson['section']) . ' ' . $lesson['subject_name'];
        }

        if ($byDay === []) {
            return '- Orari i mësimdhënësit: nuk ka orë këtë vit.';
        }

        $lines = ['- Orari i mësimdhënësit që pyet:'];
        foreach (Labels::SCHOOL_DAYS as $day) {
            $lines[] = '  ' . Labels::day($day) . ': ' . (isset($byDay[$day]) ? implode('; ', $byDay[$day]) : 'pa orë');
        }

        return implode("\n", $lines);
    }

    /** @return list<string> the student's homework still to do and tests ahead */
    private static function studentWork(int $studentId, int $classId, DateTimeImmutable $now): array
    {
        $todo = AssignmentState::groupForStudent(Assignment::forStudent($studentId, $classId), $now)['todo'];
        $tests = Assessment::forStudent($studentId, $classId, $now->format('Y-m-d'), true);

        $lines = [];
        $lines[] = '- Detyrat që ky nxënës ende duhet t’i dorëzojë: ' . ($todo === [] ? 'asnjë.' : implode('; ', array_map(
            static fn (array $a): string => $a['subject_name'] . ': “' . $a['title'] . '”, afati ' . Format::date($a['due_at'], 'deadline'),
            array_slice($todo, 0, self::ITEMS)
        )) . (count($todo) > self::ITEMS ? '; dhe ' . (count($todo) - self::ITEMS) . ' të tjera te Detyrat.' : '.'));
        $lines[] = '- Testet e ardhshme të klasës: ' . ($tests === [] ? 'asnjë.' : implode('; ', array_map(
            static fn (array $t): string => $t['subject_name'] . ': “' . $t['title'] . '”, ' . Format::date($t['scheduled_on'], 'day'),
            array_slice($tests, 0, self::ITEMS)
        )) . '.');

        return $lines;
    }
}
