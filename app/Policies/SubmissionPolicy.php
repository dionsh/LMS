<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Who may open a submission (and its files): the student who handed it in,
 * the teacher who teaches the assignment's class-subject now, and an
 * administrator (oversight). Anyone else gets 404.
 */
final class SubmissionPolicy extends Policy
{
    /** @param array|null $submission Submission::find() */
    public static function views(array $user, ?array $submission): bool
    {
        if ($submission === null) {
            return false;
        }

        return match ($user['role']) {
            'admin'   => true,
            'teacher' => self::reviews($user, $submission),
            'student' => (int) $submission['student_id'] === (int) $user['id'],
            default   => false,
        };
    }

    /** The teacher of the assignment's class-subject — the one who reviews it. */
    public static function reviews(array $user, ?array $submission): bool
    {
        return $submission !== null
            && $user['role'] === 'teacher'
            && $submission['teacher_id'] !== null
            && (int) $submission['teacher_id'] === (int) $user['id']
            && self::isCurrentYear($submission);
    }
}
