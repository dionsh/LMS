<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class TeacherProfile extends Model
{
    /**
     * Create or update a teacher's profile.
     * $showOnWebsite controls whether the teacher appears on the public staff page;
     * $timetableNumber is their number on the school's printed timetable (null = none).
     */
    public static function save(
        int $userId,
        ?string $title,
        bool $showOnWebsite,
        ?string $specialization = null,
        ?string $bio = null,
        ?int $timetableNumber = null,
        int $weeklyNorm = 20,
    ): void {
        self::run(
            'INSERT INTO teacher_profiles (user_id, title, specialization, bio, show_on_website, timetable_number, weekly_norm)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE title = VALUES(title), specialization = VALUES(specialization),
                                     bio = VALUES(bio), show_on_website = VALUES(show_on_website),
                                     timetable_number = VALUES(timetable_number), weekly_norm = VALUES(weekly_norm)',
            [$userId, $title, $specialization, $bio, $showOnWebsite, $timetableNumber, $weeklyNorm]
        );
    }

    /**
     * The staff shown on the public site: active teachers whose profile says
     * so, by surname, each with the subjects they teach and the class they
     * lead this year. Nothing private: no username, e-mail or phone.
     */
    public static function forWebsite(int $academicYearId): array
    {
        return self::fetchAll(
            "SELECT u.id, u.first_name, u.last_name, tp.title, tp.specialization, tp.bio,
                    (SELECT GROUP_CONCAT(s.name ORDER BY s.sort_order, s.name SEPARATOR '|')
                       FROM teacher_subjects ts JOIN subjects s ON s.id = ts.subject_id
                      WHERE ts.teacher_id = u.id AND s.is_active = 1) AS subjects,
                    hc.grade_level AS homeroom_grade, hc.section AS homeroom_section
               FROM teacher_profiles tp
               JOIN users u ON u.id = tp.user_id
               LEFT JOIN classes hc ON hc.homeroom_teacher_id = u.id AND hc.academic_year_id = :year
              WHERE tp.show_on_website = 1 AND u.role = 'teacher' AND u.status = 'active'
              ORDER BY u.last_name, u.first_name, u.id",
            ['year' => $academicYearId]
        );
    }

    /** How many teachers the public site shows. */
    public static function countOnWebsite(): int
    {
        return (int) self::fetchValue(
            "SELECT COUNT(*) FROM teacher_profiles tp JOIN users u ON u.id = tp.user_id
              WHERE tp.show_on_website = 1 AND u.role = 'teacher' AND u.status = 'active'"
        );
    }

    /** The teacher's title ("Prof."), or null when they have none. */
    public static function title(int $userId): ?string
    {
        $title = self::fetchValue('SELECT title FROM teacher_profiles WHERE user_id = ?', [$userId]);

        return is_string($title) && trim($title) !== '' ? trim($title) : null;
    }

    /** The teacher (user id) with this number on the printed timetable, or null. */
    public static function teacherByNumber(int $number): ?int
    {
        $id = self::fetchValue('SELECT user_id FROM teacher_profiles WHERE timetable_number = ?', [$number]);

        return $id === null ? null : (int) $id;
    }

    /**
     * Every teacher with a number on the printed timetable, keyed by that number:
     * id, name, title, status and weekly norm.
     */
    public static function byNumber(): array
    {
        $teachers = [];
        foreach (self::fetchAll(
            "SELECT tp.timetable_number, u.id, u.first_name, u.last_name, u.status, tp.title, tp.weekly_norm
               FROM teacher_profiles tp
               JOIN users u ON u.id = tp.user_id AND u.role = 'teacher'
              WHERE tp.timetable_number IS NOT NULL"
        ) as $row) {
            $teachers[(int) $row['timetable_number']] = $row;
        }

        return $teachers;
    }

    /** Give a teacher their timetable number, unless they already have one or another teacher has it. */
    public static function setNumberIfMissing(int $userId, int $number): void
    {
        self::execute(
            'UPDATE teacher_profiles SET timetable_number = ?
              WHERE user_id = ? AND timetable_number IS NULL
                AND NOT EXISTS (SELECT 1 FROM (SELECT user_id FROM teacher_profiles WHERE timetable_number = ?) taken)',
            [$number, $userId, $number]
        );
    }

    /** Is this timetable number already another teacher's? */
    public static function numberTaken(int $number, ?int $exceptUserId = null): bool
    {
        return self::fetchValue(
            'SELECT 1 FROM teacher_profiles WHERE timetable_number = ? AND user_id <> ?',
            [$number, $exceptUserId ?? 0]
        ) !== null;
    }
}
