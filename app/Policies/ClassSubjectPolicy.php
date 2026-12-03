<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Who may open a class-subject ("Matematikë in XII-1"): the teacher who
 * teaches it, and the students of that class this year. Anyone else gets 404
 * (Policy::authorize), so the page does not even reveal that it exists.
 */
final class ClassSubjectPolicy extends Policy
{
    /** @param array|null $classSubject ClassSubject::find() */
    public static function teaches(array $user, ?array $classSubject): bool
    {
        return $classSubject !== null
            && $user['role'] === 'teacher'
            && $classSubject['teacher_id'] !== null
            && (int) $classSubject['teacher_id'] === (int) $user['id']
            && self::isCurrentYear($classSubject);
    }

    /** @param array|null $classSubject ClassSubject::find() */
    public static function studies(array $user, ?array $classSubject): bool
    {
        return $classSubject !== null
            && $user['role'] === 'student'
            && self::isStudentsClass($user, (int) $classSubject['class_id']);
    }
}
