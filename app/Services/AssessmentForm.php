<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Validator;
use App\Models\Term;
use App\Support\Format;
use App\Support\Input;

/**
 * Reads and checks the teacher's form for a test, exam, oral answer … (an
 * assessment). Its date decides the term its marks count in, so the date must
 * fall inside the school year. It may be in the past (a test already held, to
 * enter its results now) or ahead (a test announced to the class); once it has
 * results, it can no longer move into the future.
 */
final class AssessmentForm
{
    public const TITLE_MAX = 200;
    public const DESCRIPTION_MAX = 2000;
    public const POINTS_MAX = 1000;

    public static function read(Request $request): array
    {
        return [
            'class_subject_id' => $request->string('class_subject_id'),
            'grade_type_id'    => $request->string('grade_type_id'),
            'title'            => $request->string('title'),
            'description'      => $request->string('description'),
            'scheduled_on'     => $request->string('scheduled_on'),
            'max_points'       => $request->string('max_points'),
        ];
    }

    /** A new one: a test, on no date yet. */
    public static function blank(?int $classSubjectId, array $gradeTypes): array
    {
        $test = array_values(array_filter($gradeTypes, static fn (array $t): bool => $t['code'] === 'test'))[0] ?? $gradeTypes[0] ?? null;

        return [
            'class_subject_id' => $classSubjectId !== null ? (string) $classSubjectId : '',
            'grade_type_id'    => $test !== null ? (string) $test['id'] : '',
            'title'            => '',
            'description'      => '',
            'scheduled_on'     => '',
            'max_points'       => '',
        ];
    }

    public static function fromAssessment(array $assessment): array
    {
        return [
            'class_subject_id' => (string) $assessment['class_subject_id'],
            'grade_type_id'    => (string) $assessment['grade_type_id'],
            'title'            => (string) $assessment['title'],
            'description'      => (string) $assessment['description'],
            'scheduled_on'     => (string) $assessment['scheduled_on'],
            'max_points'       => $assessment['max_points'] !== null ? Format::points((string) $assessment['max_points']) : '',
        ];
    }

    /**
     * @param array<int, array> $classSubjects the teacher's class-subjects this year, keyed by id
     * @param list<array>       $gradeTypes    the categories an assessment can be
     * @param array|null        $assessment    the one being edited; its class stays once it has results
     * @param array             $year          the current school year
     * @param string            $today         Y-m-d
     * @return array<string, string>
     */
    public static function validate(array $values, array $classSubjects, array $gradeTypes, ?array $assessment, array $year, string $today): array
    {
        $v = new Validator($values);
        $locked = self::hasResults($assessment);

        if (!$locked) {
            $v->rule('class_subject_id', ctype_digit($values['class_subject_id']) && isset($classSubjects[(int) $values['class_subject_id']]),
                'Zgjidhni klasën dhe lëndën nga lista.');
        }

        $v->rule('grade_type_id', in_array($values['grade_type_id'], array_map(static fn (array $t): string => (string) $t['id'], $gradeTypes), true),
            'Zgjidhni llojin e vlerësimit.');
        $v->required('title', 'Shkruani titullin, p.sh. “Testi i kapitullit 3”.')
          ->maxLength('title', self::TITLE_MAX, 'Titulli mund të ketë deri në ' . self::TITLE_MAX . ' karaktere.')
          ->maxLength('description', self::DESCRIPTION_MAX, 'Përshkrimi mund të ketë deri në ' . Format::number(self::DESCRIPTION_MAX) . ' karaktere.');

        $date = Input::date($values['scheduled_on']);
        $v->required('scheduled_on', 'Zgjidhni datën e vlerësimit.')
          ->rule('scheduled_on', $values['scheduled_on'] === '' || $date !== null, 'Shkruani datën si dd.mm.vvvv, p.sh. 15.12.2026.')
          ->rule('scheduled_on', $date === null || ($date >= $year['starts_on'] && $date <= $year['ends_on']),
                 'Data duhet të jetë brenda vitit shkollor ' . $year['name'] . ' (' . Format::date($year['starts_on'], 'short') . ' – ' . Format::date($year['ends_on'], 'short') . ').')
          ->rule('scheduled_on', $date === null || !$locked || $date <= $today,
                 'Vlerësimi ka rezultate, prandaj data e tij nuk mund të jetë në të ardhmen.')
          ->rule('scheduled_on', $date === null || Term::forDate((int) $year['id'], $date) !== null,
                 'Viti shkollor nuk ka ende gjysmëvjetorë. Drejtojuni administratës.');

        $points = self::points($values['max_points']);
        $v->rule('max_points', $values['max_points'] === '' || $points !== null,
            'Shkruani pikët si numër, p.sh. 30 ose 12,5 (deri në ' . Format::number(self::POINTS_MAX) . ').');

        // Results already entered with points must still fit the scale
        $highest = $assessment['highest_points'] ?? null;
        if ($locked && $highest !== null) {
            $v->rule('max_points', $values['max_points'] !== '',
                'Rezultatet janë shënuar me pikë, prandaj pikët nuk mund të hiqen.');
            $v->rule('max_points', $points === null || (float) $points >= (float) $highest,
                'Një rezultat ka ' . Format::points((string) $highest) . ' pikë, prandaj pikët nuk mund të jenë më pak se kaq.');
        }

        return $v->errors();
    }

    /**
     * Typed values for Assessment::create()/update(); the term is the one its date falls in.
     *
     * @param array|null $assessment when editing one that has results, its class-subject is kept
     */
    public static function data(array $values, int $academicYearId, ?array $assessment = null): array
    {
        $date = (string) Input::date($values['scheduled_on']);

        return [
            'class_subject_id' => self::hasResults($assessment) ? (int) $assessment['class_subject_id'] : (int) $values['class_subject_id'],
            'term_id'          => (int) (Term::forDate($academicYearId, $date)['id'] ?? 0),
            'grade_type_id'    => (int) $values['grade_type_id'],
            'title'            => $values['title'],
            'description'      => $values['description'] !== '' ? $values['description'] : null,
            'scheduled_on'     => $date,
            'max_points'       => self::points($values['max_points']),
        ];
    }

    public static function hasResults(?array $assessment): bool
    {
        return $assessment !== null && (int) $assessment['results'] > 0;
    }

    /** "30" → "30.00"; null unless above 0 and up to POINTS_MAX. */
    private static function points(string $value): ?string
    {
        return Input::decimal($value, 0, self::POINTS_MAX, minIncluded: false);
    }
}
