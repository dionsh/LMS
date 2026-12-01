<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Validator;
use App\Support\Format;

/**
 * Reads and checks the teacher's review of a submission:
 *   veprimi=vlereso  a mark 1–5 (suggested from the points when only points are given), optional comment;
 *   veprimi=kthe     back for revision, with a comment saying what to improve.
 */
final class ReviewForm
{
    public const FEEDBACK_MAX = 5000;

    public static function read(Request $request): array
    {
        return [
            'action'   => $request->string('veprimi') === 'kthe' ? 'kthe' : 'vlereso',
            'grade'    => $request->string('grade'),
            'points'   => $request->string('points'),
            'feedback' => $request->string('feedback'),
        ];
    }

    /** What the form shows before anything is sent: the current mark, points and comment. */
    public static function current(?array $grade, ?string $feedback): array
    {
        return [
            'action'   => 'vlereso',
            'grade'    => $grade !== null ? (string) $grade['grade'] : '',
            'points'   => $grade !== null && $grade['points'] !== null ? AssignmentForm::pointsText((string) $grade['points']) : '',
            'feedback' => (string) $feedback,
        ];
    }

    /**
     * @param string|null $maxPoints the assignment's points scale ("20.00"), or null when it has none
     * @return array<string, string> errors by field
     */
    public static function validate(array $values, ?string $maxPoints): array
    {
        $v = new Validator($values);
        $v->maxLength('feedback', self::FEEDBACK_MAX, 'Komenti mund të ketë deri në ' . Format::number(self::FEEDBACK_MAX) . ' karaktere.');

        if ($values['action'] === 'kthe') {
            $v->required('feedback', 'Shkruani çfarë duhet përmirësuar, që nxënësi ta dijë.');
            return $v->errors();
        }

        // Points only count when the assignment has a points scale; wrong points are named on their own
        $pointsInvalid = $maxPoints !== null && $values['points'] !== '' && self::points($values['points'], $maxPoints) === null;
        if ($pointsInvalid) {
            $v->rule('points', false, 'Shkruani pikët nga 0 deri në ' . AssignmentForm::pointsText($maxPoints) . ', p.sh. 17 ose 17,5.');
        }

        if (self::grade($values, $maxPoints) === null && !$pointsInvalid) {
            $v->rule('grade', false, $values['grade'] === '' ? 'Zgjidhni notën (1–5).' : 'Nota duhet të jetë nga 1 deri në 5.');
        }

        return $v->errors();
    }

    /** The mark to give: the one chosen, else the one the points suggest; null when there is neither. */
    public static function grade(array $values, ?string $maxPoints): ?int
    {
        if (in_array($values['grade'], ['1', '2', '3', '4', '5'], true)) {
            return (int) $values['grade'];
        }

        $points = self::points($values['points'], $maxPoints);

        return $values['grade'] === '' && $points !== null ? GradeScale::suggest((float) $points, (float) $maxPoints) : null;
    }

    /** "17,5" → "17.50" when the assignment has a points scale and it is 0 … max; else null. */
    public static function points(string $value, ?string $maxPoints): ?string
    {
        $value = str_replace(',', '.', trim($value));

        if ($maxPoints === null || preg_match('/^\d{1,4}(\.\d{1,2})?$/', $value) !== 1 || (float) $value > (float) $maxPoints) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }
}
