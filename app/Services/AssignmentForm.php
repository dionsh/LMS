<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Validator;
use App\Support\Format;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Reads and checks the teacher's assignment form (new or edited).
 *
 * The deadline is a date and a time (23:59 unless changed). A new deadline,
 * a changed one, or one that is about to be published must still be ahead,
 * and no later than the end of the school year. Files are checked separately
 * by FileStorage.
 */
final class AssignmentForm
{
    public const TEXT_MAX = 10000;
    public const POINTS_MAX = 1000;

    public static function read(Request $request): array
    {
        return [
            'class_subject_id' => $request->string('class_subject_id'),
            'grade_type_id'    => $request->string('grade_type_id'),
            'title'            => $request->string('title'),
            'description'      => $request->string('description'),
            'instructions'     => $request->string('instructions'),
            'due_date'         => $request->string('due_date'),
            'due_time'         => $request->string('due_time'),
            'max_points'       => $request->string('max_points'),
            'allow_late'       => $request->string('allow_late') === '1' ? '1' : '',
        ];
    }

    /** A new assignment: homework, due at 23:59, late work accepted (and marked as late). */
    public static function blank(?int $classSubjectId, array $gradeTypes): array
    {
        $homework = array_values(array_filter($gradeTypes, static fn (array $t): bool => $t['code'] === 'homework'))[0] ?? $gradeTypes[0] ?? null;

        return [
            'class_subject_id' => $classSubjectId !== null ? (string) $classSubjectId : '',
            'grade_type_id'    => $homework !== null ? (string) $homework['id'] : '',
            'title'            => '',
            'description'      => '',
            'instructions'     => '',
            'due_date'         => '',
            'due_time'         => '23:59',
            'max_points'       => '',
            'allow_late'       => '1',
        ];
    }

    public static function fromAssignment(array $assignment): array
    {
        $due = new DateTimeImmutable($assignment['due_at']);

        return [
            'class_subject_id' => (string) $assignment['class_subject_id'],
            'grade_type_id'    => (string) $assignment['grade_type_id'],
            'title'            => (string) $assignment['title'],
            'description'      => (string) $assignment['description'],
            'instructions'     => (string) $assignment['instructions'],
            'due_date'         => $due->format('Y-m-d'),
            'due_time'         => $due->format('H:i'),
            'max_points'       => $assignment['max_points'] !== null ? self::pointsText((string) $assignment['max_points']) : '',
            'allow_late'       => (int) $assignment['allow_late'] === 1 ? '1' : '',
        ];
    }

    /**
     * @param array<int, array> $classSubjects the teacher's class-subjects this year, keyed by id
     * @param list<array>       $gradeTypes    GradeType::forAssignments()
     * @param array|null        $assignment    the assignment being edited (Assignment::find()), null for a new one
     * @param bool              $publishing    the form was sent with "Publiko"
     * @param array|null        $year          the current school year (its end limits the deadline)
     * @return array<string, string> errors by field
     */
    public static function validate(array $values, array $classSubjects, array $gradeTypes, ?array $assignment, bool $publishing, DateTimeInterface $now, ?array $year): array
    {
        $v = new Validator($values);
        $published = $assignment !== null && $assignment['status'] === 'published';

        // A published assignment stays with its class; a draft (or a new one) can move.
        if (!$published) {
            $v->rule('class_subject_id', ctype_digit($values['class_subject_id']) && isset($classSubjects[(int) $values['class_subject_id']]),
                'Zgjidhni klasën dhe lëndën nga lista.');
        }

        $typeIds = array_map(static fn (array $t): string => (string) $t['id'], $gradeTypes);
        $v->rule('grade_type_id', in_array($values['grade_type_id'], $typeIds, true), 'Zgjidhni llojin e detyrës.');

        $v->required('title', 'Shkruani titullin e detyrës.')
          ->maxLength('title', 200, 'Titulli mund të ketë deri në 200 karaktere.')
          ->required('description', 'Shkruani përshkrimin: çfarë duhet të bëjnë nxënësit.')
          ->maxLength('description', self::TEXT_MAX, 'Përshkrimi mund të ketë deri në ' . Format::number(self::TEXT_MAX) . ' karaktere.')
          ->maxLength('instructions', self::TEXT_MAX, 'Udhëzimet mund të kenë deri në ' . Format::number(self::TEXT_MAX) . ' karaktere.');

        $date = self::date($values['due_date']);
        $time = self::time($values['due_time']);
        $v->required('due_date', 'Zgjidhni datën e afatit.')
          ->rule('due_date', $values['due_date'] === '' || $date !== null, 'Shkruani datën si dd.mm.vvvv, p.sh. 15.12.2026.')
          ->required('due_time', 'Shkruani orën e afatit, p.sh. 23:59.')
          ->rule('due_time', $values['due_time'] === '' || $time !== null, 'Shkruani orën si 23:59.');

        if ($date !== null && $time !== null) {
            $due = new DateTimeImmutable($date . ' ' . $time . ':00');
            $changed = $assignment === null || $due->format('Y-m-d H:i:s') !== (new DateTimeImmutable($assignment['due_at']))->format('Y-m-d H:i:s');

            if (($changed || ($publishing && !$published)) && $due <= $now) {
                $v->rule('due_date', false, 'Afati duhet të jetë pas këtij momenti.');
            }
            if ($year !== null && $due > new DateTimeImmutable($year['ends_on'] . ' 23:59:59')) {
                $v->rule('due_date', false, 'Afati duhet të jetë brenda vitit shkollor ' . $year['name'] . ' (deri më ' . Format::date($year['ends_on']) . ').');
            }
        }

        $points = self::points($values['max_points']);
        $v->rule('max_points', $values['max_points'] === '' || $points !== null,
            'Shkruani pikët si numër, p.sh. 20 ose 12,5 (deri në ' . Format::number(self::POINTS_MAX) . ').');

        return $v->errors();
    }

    /**
     * Typed values for Assignment::create()/update().
     *
     * @param array|null $assignment when editing a published assignment its class-subject is kept
     */
    public static function data(array $values, ?array $assignment = null): array
    {
        $keepClass = $assignment !== null && $assignment['status'] === 'published';

        return [
            'class_subject_id' => $keepClass ? (int) $assignment['class_subject_id'] : (int) $values['class_subject_id'],
            'grade_type_id'    => (int) $values['grade_type_id'],
            'title'            => $values['title'],
            'description'      => $values['description'],
            'instructions'     => $values['instructions'] !== '' ? $values['instructions'] : null,
            'due_at'           => self::date($values['due_date']) . ' ' . self::time($values['due_time']) . ':00',
            'max_points'       => self::points($values['max_points']),
            'allow_late'       => $values['allow_late'] === '1',
        ];
    }

    /** "2026-12-15" (what <input type="date"> sends) or "15.12.2026" → "2026-12-15"; null when it is not a real date. */
    private static function date(string $value): ?string
    {
        foreach (['!Y-m-d', '!d.m.Y', '!j.n.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false && $date->format(substr($format, 1)) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** "23:59", "9:30" or "23.59" → "HH:MM" (24-hour); null when it is not a time of day. */
    private static function time(string $value): ?string
    {
        if (preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', $value, $m) !== 1) {
            return null;
        }

        return str_pad($m[1], 2, '0', STR_PAD_LEFT) . ':' . $m[2];
    }

    /** "12,5" or "12.5" → "12.50" (DECIMAL 6,2); null unless it is a number above 0 and up to 1000, with at most two decimals. */
    private static function points(string $value): ?string
    {
        $value = str_replace(',', '.', trim($value));

        if (preg_match('/^\d{1,4}(\.\d{1,2})?$/', $value) !== 1) {
            return null;
        }

        $number = (float) $value;

        return $number > 0 && $number <= self::POINTS_MAX ? number_format($number, 2, '.', '') : null;
    }

    /** "12.50" → "12,5"; "20.00" → "20" (as the teacher would type it). */
    public static function pointsText(string $value): string
    {
        $text = rtrim(rtrim(number_format((float) $value, 2, ',', ''), '0'), ',');

        return $text === '' ? '0' : $text;
    }
}
