<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Who may change a mark in the grade book: the teacher who teaches its
 * class-subject now (a teacher who takes a class over inherits its marks).
 * Anyone else gets 404. Administrators correct marks through their own pages,
 * where every correction is logged.
 */
final class GradePolicy extends Policy
{
    /** An administrator may correct any mark or term grade of the current year (a past year stays as it was). */
    public static function corrects(array $user, ?array $gradeOrTermGrade): bool
    {
        return $gradeOrTermGrade !== null && $user['role'] === 'admin' && self::isCurrentYear($gradeOrTermGrade);
    }

    /** @param array|null $grade Grade::find() */
    public static function manages(array $user, ?array $grade): bool
    {
        return $grade !== null
            && $user['role'] === 'teacher'
            && $grade['teacher_id'] !== null
            && (int) $grade['teacher_id'] === (int) $user['id']
            && self::isCurrentYear($grade);
    }

    /** A mark entered by hand (no assignment or assessment behind it): only those are edited on their own. */
    public static function isManual(array $grade): bool
    {
        return $grade['assignment_id'] === null && $grade['assessment_id'] === null;
    }
}
