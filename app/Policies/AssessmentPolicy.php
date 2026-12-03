<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Who may manage a test, exam or oral answer (an assessment) and its
 * results: the teacher who teaches its class-subject now. Anyone else gets 404.
 * Students see their class's assessments through their own lists only.
 */
final class AssessmentPolicy extends Policy
{
    /** @param array|null $assessment Assessment::find() */
    public static function manages(array $user, ?array $assessment): bool
    {
        return $assessment !== null
            && $user['role'] === 'teacher'
            && $assessment['teacher_id'] !== null
            && (int) $assessment['teacher_id'] === (int) $user['id']
            && self::isCurrentYear($assessment);
    }
}
