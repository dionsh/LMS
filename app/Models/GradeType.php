<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Categories a mark counts as (`grade_types`: Detyrë shtëpie, Test, Provim …),
 * each with a weight for the subject average.
 */
final class GradeType extends Model
{
    /**
     * The categories an assignment handed in through the platform can be:
     * homework or a project (tests, exams and oral answers are assessments).
     *
     * @return list<array{id: int, code: string, name: string}>
     */
    public static function forAssignments(): array
    {
        return self::fetchAll(
            "SELECT id, code, name FROM grade_types WHERE code IN ('homework', 'project') ORDER BY sort_order"
        );
    }
}
