<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\ActivityLog;
use App\Models\Grade;
use App\Models\Notification;
use App\Models\TermGrade;
use App\Support\Format;
use App\Support\Labels;

/**
 * Marks outside the homework loop: those a teacher enters by hand in the
 * grade book (an oral answer, work in class …), the student's notification
 * about a new or changed mark, and the administrator's corrections — each one
 * recorded with who made it and logged with the reason.
 */
final class Marks
{
    /** Where a student reads a subject's marks: "/nxenesi/notat#lenda-12". */
    public static function studentUrl(int $classSubjectId): string
    {
        return '/nxenesi/notat#lenda-' . $classSubjectId;
    }

    /**
     * "Notë e re në Matematikë" — "Test · Testi i kapitullit 3: 4 · Shumë mirë".
     * While the student has not read the last one about the subject, it is
     * brought up to date instead of repeated (Notification::notifyUser).
     */
    public static function notify(int $studentId, int $classSubjectId, string $subjectName, string $what, int $grade, string $title = 'Notë e re'): void
    {
        Notification::notifyUser(
            $studentId,
            'grade.created',
            mb_substr($title . ' në ' . $subjectName, 0, 200),
            self::body($what, $grade),
            self::studentUrl($classSubjectId)
        );
    }

    /**
     * A mark was taken back (deleted, or its row in a test emptied): the
     * notification about it goes too, while the student has not read it and
     * it still speaks of this mark — nobody should be told of a mark that is
     * not there. A newer mark's notification is left alone.
     */
    public static function withdraw(int $studentId, int $classSubjectId, string $what, int $grade): void
    {
        Notification::deleteUnreadWith($studentId, 'grade.created', self::studentUrl($classSubjectId), self::body($what, $grade));
    }

    /** "Test · Testi i kapitullit 3: 4 · Shumë mirë" */
    private static function body(string $what, int $grade): string
    {
        return mb_substr($what . ': ' . GradeScale::label($grade), 0, 500);
    }

    /** "Përgjigje me gojë · Ekuacionet" — a mark's category and, when it has one, its own title. */
    public static function what(string $typeName, ?string $title): string
    {
        return $title !== null && $title !== '' && $title !== $typeName ? $typeName . ' · ' . $title : $typeName;
    }

    /**
     * A mark entered by hand; the student is notified.
     *
     * @param array $classSubject ClassSubject::find()
     * @param array $data         ManualMarkForm::data()
     */
    public static function addManual(array $classSubject, array $data, string $typeName, int $teacherId): int
    {
        return Database::transaction(static function () use ($classSubject, $data, $typeName, $teacherId): int {
            $id = Grade::addManual((int) $classSubject['id'], $data['student_id'], $data['term_id'], $data['grade_type_id'], $data['grade'],
                $data['title'], $data['comment'], $data['graded_on'], $teacherId);
            self::notify($data['student_id'], (int) $classSubject['id'], $classSubject['subject_name'], self::what($typeName, $data['title']), $data['grade']);

            return $id;
        });
    }

    /**
     * Change a mark entered by hand; the student is notified when the mark itself changed.
     *
     * @param array $grade Grade::find()
     * @param array $data  ManualMarkForm::data()
     */
    public static function updateManual(array $grade, array $data, string $typeName, int $teacherId): void
    {
        Database::transaction(static function () use ($grade, $data, $typeName, $teacherId): void {
            Grade::updateManual((int) $grade['id'], $data['term_id'], $data['grade_type_id'], $data['grade'], $data['title'], $data['comment'], $data['graded_on'], $teacherId);

            if ($data['grade'] !== (int) $grade['grade']) {
                self::notify((int) $grade['student_id'], (int) $grade['class_subject_id'], $grade['subject_name'],
                    self::what($typeName, $data['title']), $data['grade'], 'Nota u ndryshua');
            }
        });
    }

    /** Delete a mark entered by hand, with the student's unread notification about it (withdraw()). */
    public static function deleteManual(array $grade): void
    {
        Database::transaction(static function () use ($grade): void {
            Grade::deleteManual((int) $grade['id']);
            self::withdraw((int) $grade['student_id'], (int) $grade['class_subject_id'],
                self::what($grade['type_name'], $grade['title']), (int) $grade['grade']);
        });
    }

    /**
     * An administrator corrects a mark: the new value, who changed it
     * (updated_by), a line in the activity log with the reason, and a
     * notification for the student.
     *
     * @param array $grade Grade::find()
     */
    public static function correct(array $grade, int $newGrade, string $reason, int $adminId): void
    {
        Database::transaction(static function () use ($grade, $newGrade, $reason, $adminId): void {
            Grade::correct((int) $grade['id'], $newGrade, $adminId);
            ActivityLog::record($adminId, 'grade.corrected',
                'Korrigjoi notën e ' . self::student($grade) . ' (' . Format::classSubject($grade) . '): '
                . $grade['grade'] . ' → ' . $newGrade . '. Arsyeja: ' . $reason,
                'grade', (int) $grade['id']);
            self::notify((int) $grade['student_id'], (int) $grade['class_subject_id'], $grade['subject_name'],
                GradeBook::describe($grade), $newGrade, 'Nota u korrigjua');
        });
    }

    /**
     * An administrator corrects a term grade, logged with the reason; the
     * student is notified.
     *
     * @param array $termGrade TermGrade::find()
     */
    public static function correctTermGrade(array $termGrade, int $newGrade, string $reason, int $adminId): void
    {
        Database::transaction(static function () use ($termGrade, $newGrade, $reason, $adminId): void {
            TermGrade::correct((int) $termGrade['id'], $newGrade, $adminId);
            ActivityLog::record($adminId, 'term_grade.corrected',
                'Korrigjoi notën e ' . Labels::termOf((int) $termGrade['term_order']) . ' të ' . self::student($termGrade)
                . ' (' . Format::classSubject($termGrade) . '): ' . $termGrade['grade'] . ' → ' . $newGrade . '. Arsyeja: ' . $reason,
                'term_grade', (int) $termGrade['id']);
            self::notify((int) $termGrade['student_id'], (int) $termGrade['class_subject_id'], $termGrade['subject_name'],
                'Nota e ' . Labels::termOf((int) $termGrade['term_order']), $newGrade, 'Nota u korrigjua');
        });
    }

    private static function student(array $row): string
    {
        return $row['student_first_name'] . ' ' . $row['student_last_name'];
    }
}
