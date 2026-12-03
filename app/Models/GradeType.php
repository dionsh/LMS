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

    /**
     * The categories a mark given in class can be: a test, an exam, a project,
     * an oral answer, work in class … — everything but homework, which comes
     * through assignments.
     *
     * @return list<array{id: int, code: string, name: string, weight: string}>
     */
    public static function forAssessments(): array
    {
        return self::fetchAll("SELECT id, code, name, weight FROM grade_types WHERE code <> 'homework' ORDER BY sort_order");
    }

    /**
     * Every category, for a mark entered by hand in the grade book: an oral
     * answer, work in class, homework checked in the notebook …
     *
     * @return list<array{id: int, code: string, name: string, weight: string}>
     */
    public static function all(): array
    {
        return self::fetchAll('SELECT id, code, name, weight FROM grade_types ORDER BY sort_order');
    }

    /** How much the category weighs in a subject's average (0.25–5.00). */
    public static function setWeight(int $id, float $weight): void
    {
        self::execute('UPDATE grade_types SET weight = ? WHERE id = ?', [number_format($weight, 2, '.', ''), $id]);
    }
}
