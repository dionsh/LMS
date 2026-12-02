<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Validator;

/**
 * Reads and checks an administrator's correction of a mark or a term grade:
 * the new mark and why it is corrected. The reason goes into the activity
 * log with the old and the new value, so it is kept short enough to fit there.
 */
final class CorrectionForm
{
    public const REASON_MAX = 150;

    public static function read(Request $request): array
    {
        return [
            'grade'  => $request->string('grade'),
            'reason' => $request->string('reason'),
        ];
    }

    /** The form before anything is sent: the mark as it is. */
    public static function current(int $grade): array
    {
        return ['grade' => (string) $grade, 'reason' => ''];
    }

    /** @return array<string, string> */
    public static function validate(array $values, int $currentGrade): array
    {
        $valid = in_array($values['grade'], ['1', '2', '3', '4', '5'], true);

        return (new Validator($values))
            ->rule('grade', $valid, 'Zgjidhni notën (1–5).')
            ->rule('grade', !$valid || (int) $values['grade'] !== $currentGrade, 'Kjo është nota e tanishme. Zgjidhni notën e saktë.')
            ->required('reason', 'Shkruani arsyen e korrigjimit. Ajo ruhet në regjistrin e aktivitetit.')
            ->maxLength('reason', self::REASON_MAX, 'Arsyeja mund të ketë deri në ' . self::REASON_MAX . ' karaktere.')
            ->errors();
    }
}
