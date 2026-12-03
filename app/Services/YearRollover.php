<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\ClassSubject;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Format;

/**
 * The end of a school year (W8): the classes move one grade up into the next
 * year, with their students.
 *
 * Every class below the highest grade becomes the same section of the next
 * grade (X-3 → XI-3), in that grade's shift, with its stream and its homeroom
 * teacher, and the next grade's subjects from the curriculum; a subject the
 * class keeps keeps its teacher. Its active students are enrolled in it. The
 * highest grade's students finish school: nothing is created for them, and
 * their accounts can be closed. The new tenth grades, the rooms, the
 * timetable and the electives are set up for the new year by the
 * administrator, who makes the year current when it is ready. Until then the
 * old year goes on as it was; afterwards it stays as it was (read-only).
 */
final class YearRollover
{
    /**
     * What moving $from's classes into $to would do, without doing it. A plan
     * with problems cannot be carried out.
     *
     * @return array{classes: list<array{from: array, grade: int, section: int, shift: int, students: int}>,
     *               graduates: list<array>, highest: int, lowest: int, problems: list<string>}
     */
    public static function plan(array $from, array $to): array
    {
        $problems = [];
        if ((int) $from['id'] === (int) $to['id'] || $to['starts_on'] <= $from['starts_on']) {
            $problems[] = 'Klasat kalojnë vetëm në një vit shkollor që vjen pas vitit ' . $from['name'] . '.';
        }
        if (SchoolClass::countForYear((int) $to['id']) > 0) {
            $problems[] = 'Viti ' . $to['name'] . ' ka tashmë klasa: kalimi bëhet vetëm një herë, në një vit pa klasa.';
        }

        $shifts = GradeLevel::shifts();                    // [10 => 2, 11 => 1, 12 => 1]
        $highest = $shifts === [] ? 0 : max(array_keys($shifts));
        $lowest = $shifts === [] ? 0 : min(array_keys($shifts));
        $classes = [];
        $graduates = [];

        foreach (SchoolClass::overview((int) $from['id']) as $class) {
            $level = (int) $class['grade_level'];
            $students = array_values(array_filter(
                SchoolClass::students((int) $class['id']),
                static fn (array $student): bool => $student['status'] === 'active',
            ));

            if ($level >= $highest) {
                array_push($graduates, ...$students);
                continue;
            }

            $classes[] = [
                'from'     => $class,
                'grade'    => $level + 1,
                'section'  => (int) $class['section'],
                'shift'    => $shifts[$level + 1] ?? (int) $class['shift'],
                'students' => count($students),
            ];
        }

        if ($classes === [] && $graduates === []) {
            $problems[] = 'Viti ' . $from['name'] . ' nuk ka klasa për të kaluar.';
        }

        return ['classes' => $classes, 'graduates' => $graduates, 'highest' => $highest, 'lowest' => $lowest, 'problems' => $problems];
    }

    /**
     * Carries the plan out, in one transaction, and logs it.
     *
     * @return array{classes: int, students: int, teachers: int, closed: int}
     */
    public static function run(array $from, array $to, bool $closeGraduates, int $adminId): array
    {
        $plan = self::plan($from, $to);
        if ($plan['problems'] !== []) {
            throw new \RuntimeException('The year cannot be rolled over: ' . implode(' ', $plan['problems']));
        }

        return Database::transaction(static function () use ($plan, $from, $to, $closeGraduates, $adminId): array {
            $done = ['classes' => 0, 'students' => 0, 'teachers' => 0, 'closed' => 0];

            foreach ($plan['classes'] as $move) {
                $old = $move['from'];
                $homeroom = $old['homeroom_teacher_id'] !== null && (User::findById((int) $old['homeroom_teacher_id'])['status'] ?? '') === 'active'
                    ? (int) $old['homeroom_teacher_id'] : null;

                $id = SchoolClass::create([
                    'academic_year_id'    => (int) $to['id'],
                    'grade_level'         => $move['grade'],
                    'section'             => $move['section'],
                    'shift'               => $move['shift'],
                    'stream'              => $old['stream'],
                    'homeroom_teacher_id' => $homeroom,
                    'home_room_id'        => null,      // rooms are set for the new year
                ]);
                ClassSubject::addFromCurriculum((int) $to['id'], null, $id);
                $done['classes']++;

                // A subject the class keeps keeps its teacher (if still active)
                $teachers = [];
                foreach (ClassSubject::forClass((int) $old['id']) as $row) {
                    if ($row['teacher_id'] !== null && $row['teacher_status'] === 'active') {
                        $teachers[(int) $row['subject_id']] = (int) $row['teacher_id'];
                    }
                }
                foreach (ClassSubject::forClass($id) as $row) {
                    if (isset($teachers[(int) $row['subject_id']])) {
                        ClassSubject::setTeacher((int) $row['id'], $teachers[(int) $row['subject_id']]);
                        $done['teachers']++;
                    }
                }

                foreach (SchoolClass::students((int) $old['id']) as $student) {
                    if ($student['status'] === 'active') {
                        Enrollment::enroll((int) $student['id'], $id);
                        $done['students']++;
                    }
                }
            }

            if ($closeGraduates) {
                foreach ($plan['graduates'] as $student) {
                    User::setStatus((int) $student['id'], 'inactive');
                    $done['closed']++;
                }
            }

            ActivityLog::record($adminId, 'year.rollover', mb_substr(
                'Kaloi klasat e vitit ' . $from['name'] . ' në ' . $to['name'] . ': ' . $done['classes'] . ' klasa, '
                . $done['students'] . ' nxënës' . ($done['closed'] > 0 ? '; mbylli llogaritë e ' . $done['closed'] . ' maturantëve' : '') . '.',
                0, 255
            ), 'academic_year', (int) $to['id']);

            return $done;
        });
    }

    /** "X-3 → XI-3" */
    public static function label(array $move): string
    {
        return Format::classLabel((int) $move['from']['grade_level'], (int) $move['from']['section'])
            . ' → ' . Format::classLabel($move['grade'], $move['section']);
    }
}
