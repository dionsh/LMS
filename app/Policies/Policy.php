<?php

declare(strict_types=1);

namespace App\Policies;

use App\Core\HttpException;
use App\Models\AcademicYear;
use App\Models\SchoolClass;

/**
 * Base for ownership checks — the second layer of authorization.
 *
 * The role guard on a route group decides WHO may open an area (e.g. only
 * teachers under /mesimdhenesi). A policy decides WHICH records they may touch:
 * a teacher only their own class-subjects, a student only their own work.
 *
 *   final class ClassSubjectPolicy extends Policy
 *   {
 *       public static function teaches(array $teacher, array $classSubject): bool { … }
 *   }
 *   ClassSubjectPolicy::authorize(ClassSubjectPolicy::teaches($user, $cs));
 *
 * A failed check answers 404, not 403: people must not learn that someone
 * else's assignment, grade or file exists.
 */
abstract class Policy
{
    /** @var array<int, ?int> student id => their class this year (looked up once per request) */
    private static array $studentClasses = [];

    public static function authorize(bool $allowed): void
    {
        if (!$allowed) {
            throw new HttpException(404);
        }
    }

    /**
     * Does the record (with its academic_year_id) belong to the current school
     * year? A past year stays as it was (W8): whoever taught a class then
     * changes nothing of it now, and its marks are no longer corrected.
     */
    protected static function isCurrentYear(array $record): bool
    {
        $year = AcademicYear::current();

        return $year !== null && (int) ($record['academic_year_id'] ?? 0) === (int) $year['id'];
    }

    /** Is the class the student's own class in the current school year? */
    protected static function isStudentsClass(array $student, int $classId): bool
    {
        $studentId = (int) $student['id'];

        if (!array_key_exists($studentId, self::$studentClasses)) {
            $year = AcademicYear::current();
            $class = $year !== null ? SchoolClass::forStudent($studentId, (int) $year['id']) : null;
            self::$studentClasses[$studentId] = $class !== null ? (int) $class['id'] : null;
        }

        return self::$studentClasses[$studentId] === $classId;
    }
}
