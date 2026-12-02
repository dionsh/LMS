<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Validator;
use App\Models\Term;
use App\Support\Format;
use App\Support\Input;

/**
 * Reads and checks a mark the teacher enters by hand in the grade book: an
 * oral answer, work in class, homework checked in the notebook … It is given
 * on a day of the school year that has already come (never ahead), and that
 * day decides its term.
 */
final class ManualMarkForm
{
    public const TITLE_MAX = 200;
    public const COMMENT_MAX = 1000;

    public static function read(Request $request): array
    {
        return [
            'student_id'    => $request->string('student_id'),
            'grade'         => $request->string('grade'),
            'grade_type_id' => $request->string('grade_type_id'),
            'graded_on'     => $request->string('graded_on'),
            'title'         => $request->string('title'),
            'comment'       => $request->string('comment'),
        ];
    }

    /** A new mark: an oral answer, today. */
    public static function blank(?int $studentId, array $gradeTypes, string $today): array
    {
        $oral = array_values(array_filter($gradeTypes, static fn (array $t): bool => $t['code'] === 'oral'))[0] ?? $gradeTypes[0] ?? null;

        return [
            'student_id'    => $studentId !== null ? (string) $studentId : '',
            'grade'         => '',
            'grade_type_id' => $oral !== null ? (string) $oral['id'] : '',
            'graded_on'     => $today,
            'title'         => '',
            'comment'       => '',
        ];
    }

    public static function fromGrade(array $grade): array
    {
        return [
            'student_id'    => (string) $grade['student_id'],
            'grade'         => (string) $grade['grade'],
            'grade_type_id' => (string) $grade['grade_type_id'],
            'graded_on'     => (string) $grade['graded_on'],
            'title'         => (string) $grade['title'],
            'comment'       => (string) $grade['comment'],
        ];
    }

    /**
     * @param list<int>   $studentIds the class's students (null when the student is fixed, e.g. editing a mark)
     * @param list<array> $gradeTypes GradeType::all()
     * @param array       $year       the class's school year
     * @param string      $today      Y-m-d
     * @return array<string, string>
     */
    public static function validate(array $values, ?array $studentIds, array $gradeTypes, array $year, string $today): array
    {
        $v = new Validator($values);

        if ($studentIds !== null) {
            $v->rule('student_id', ctype_digit($values['student_id']) && in_array((int) $values['student_id'], $studentIds, true),
                'Zgjidhni nxënësin nga lista.');
        }

        $v->rule('grade', in_array($values['grade'], ['1', '2', '3', '4', '5'], true), 'Zgjidhni notën (1–5).')
          ->rule('grade_type_id', in_array($values['grade_type_id'], array_map(static fn (array $t): string => (string) $t['id'], $gradeTypes), true),
                 'Zgjidhni llojin e notës.')
          ->maxLength('title', self::TITLE_MAX, 'Përshkrimi mund të ketë deri në ' . self::TITLE_MAX . ' karaktere.')
          ->maxLength('comment', self::COMMENT_MAX, 'Komenti mund të ketë deri në ' . Format::number(self::COMMENT_MAX) . ' karaktere.');

        $date = Input::date($values['graded_on']);
        $v->required('graded_on', 'Zgjidhni datën.')
          ->rule('graded_on', $values['graded_on'] === '' || $date !== null, 'Shkruani datën si dd.mm.vvvv, p.sh. 15.12.2026.')
          ->rule('graded_on', $date === null || ($date >= $year['starts_on'] && $date <= $year['ends_on']),
                 'Data duhet të jetë brenda vitit shkollor ' . $year['name'] . '.')
          ->rule('graded_on', $date === null || $date <= $today, 'Nota nuk mund të jepet për një ditë që nuk ka ardhur ende.')
          ->rule('graded_on', $date === null || Term::forDate((int) $year['id'], $date) !== null,
                 'Viti shkollor nuk ka ende gjysmëvjetorë. Drejtojuni administratës.');

        return $v->errors();
    }

    /** Typed values for Marks::addManual()/updateManual(); the term is the one the date falls in. */
    public static function data(array $values, int $academicYearId): array
    {
        $date = (string) Input::date($values['graded_on']);

        return [
            'student_id'    => (int) $values['student_id'],
            'grade'         => (int) $values['grade'],
            'grade_type_id' => (int) $values['grade_type_id'],
            'term_id'       => (int) (Term::forDate($academicYearId, $date)['id'] ?? 0),
            'graded_on'     => $date,
            'title'         => $values['title'] !== '' ? $values['title'] : null,
            'comment'       => $values['comment'] !== '' ? $values['comment'] : null,
        ];
    }
}
