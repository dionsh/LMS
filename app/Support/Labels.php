<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Albanian labels for fixed values, kept in one place so the same concept
 * is always spelled the same way (see docs/ARCHITECTURE.md §12).
 */
final class Labels
{
    /** ISO-8601 day number (1 = Monday) → name. Lowercase, as written mid-sentence. */
    public const DAYS = [
        1 => 'e hënë',
        2 => 'e martë',
        3 => 'e mërkurë',
        4 => 'e enjte',
        5 => 'e premte',
        6 => 'e shtunë',
        7 => 'e diel',
    ];

    /** "On Monday" etc., as used in a sentence: "Nuk keni orë të hënën." */
    public const DAYS_ON = [
        1 => 'të hënën',
        2 => 'të martën',
        3 => 'të mërkurën',
        4 => 'të enjten',
        5 => 'të premten',
        6 => 'të shtunën',
        7 => 'të dielën',
    ];

    /** Short day names for tight spaces (day tabs on phones). */
    public const DAYS_SHORT = [
        1 => 'Hën',
        2 => 'Mar',
        3 => 'Mër',
        4 => 'Enj',
        5 => 'Pre',
        6 => 'Sht',
        7 => 'Die',
    ];

    public const MONTHS = [
        1  => 'janar',
        2  => 'shkurt',
        3  => 'mars',
        4  => 'prill',
        5  => 'maj',
        6  => 'qershor',
        7  => 'korrik',
        8  => 'gusht',
        9  => 'shtator',
        10 => 'tetor',
        11 => 'nëntor',
        12 => 'dhjetor',
    ];

    /** The Kosovo 1–5 scale. */
    public const GRADES = [
        5 => 'Shkëlqyeshëm',
        4 => 'Shumë mirë',
        3 => 'Mirë',
        2 => 'Mjaftueshëm',
        1 => 'Pamjaftueshëm',
    ];

    public const ROLES = [
        'admin'   => 'Administrator',
        'teacher' => 'Mësimdhënës',
        'student' => 'Nxënës',
    ];

    public const USER_STATUSES = [
        'active'   => 'Aktiv',
        'inactive' => 'Joaktiv',
    ];

    public const SHIFTS = [
        1 => 'Paradite',
        2 => 'Pasdite',
    ];

    /** The shift after "i/e/të", as in "ndërrimi i paradites". */
    public const SHIFTS_OF = [
        1 => 'paradites',
        2 => 'pasdites',
    ];

    /** A term by its order: "Gjysmëvjetori i parë" (YearForm names them the same way). */
    public const TERM_ORDINALS = [1 => "parë", 2 => "dytë", 3 => "tretë", 4 => "katërt"];

    /** School days shown in timetables (ISO numbers). */
    public const SCHOOL_DAYS = [1, 2, 3, 4, 5];

    /** Notifications by type: what they are about, and their icon. */
    public const NOTIFICATIONS = [
        'assignment.published' => ['Detyrë e re', 'clipboard'],
        'submission.reviewed'  => ['Detyrë e vlerësuar', 'check-circle'],
        'submission.returned'  => ['Kthyer për përmirësim', 'pencil'],
        'grade.created'        => ['Notat', 'chart'],
        'schedule.changed'     => ['Orari', 'calendar'],
    ];

    /** Who an announcement is for, as its badge says it ("Për klasën XII-1" is made by audience()). */
    public const AUDIENCES = [
        'everyone' => 'Për të gjithë',
        'students' => 'Për nxënësit',
        'teachers' => 'Për mësimdhënësit',
        'class'    => 'Për një klasë',
    ];

    /** Error pages: status => [heading, explanation]. */
    public const HTTP_ERRORS = [
        403 => ['Nuk keni qasje', 'Kjo faqe nuk është e hapur për llogarinë tuaj. Nëse mendoni se është gabim, kontaktoni administratën e shkollës.'],
        404 => ['Faqja nuk u gjet', 'Faqja që kërkuat nuk ekziston ose është zhvendosur.'],
        405 => ['Veprimi nuk lejohet', 'Kjo faqe nuk e pranon këtë lloj kërkese.'],
        413 => ['Skedari është shumë i madh', 'Të dhënat që dërguat e tejkalojnë madhësinë e lejuar. Ju lutemi provoni me skedarë më të vegjël.'],
        419 => ['Sesioni ka skaduar', 'Për sigurinë tuaj, ky formular nuk është më i vlefshëm. Ju lutemi rifreskoni faqen dhe provoni përsëri.'],
        429 => ['Shumë përpjekje', 'Keni bërë shumë përpjekje brenda një kohe të shkurtër. Ju lutemi prisni pak dhe provoni përsëri.'],
        500 => ['Diçka shkoi keq', 'Ndodhi një gabim i papritur. Ju lutemi provoni përsëri më vonë.'],
        503 => ['Platforma është përkohësisht jashtë funksionit', 'Po punojmë për ta rikthyer sa më shpejt. Ju lutemi provoni përsëri më vonë.'],
    ];

    /** The icon of an activity-log entry, by the area its action belongs to ("schedule.updated" → calendar). */
    public const ACTIVITY_ICONS = [
        'user'          => 'user',
        'auth'          => 'lock',
        'year'          => 'calendar',
        'curriculum'    => 'book',
        'subject'       => 'book',
        'room'          => 'door',
        'class'         => 'layers',
        'schedule'      => 'calendar',
        'bells'         => 'clock',
        'duty'          => 'shield',
        'assignment'    => 'clipboard',
        'grade'         => 'chart',
        'term_grade'    => 'chart',
        'term_grades'   => 'chart',
        'announcement'  => 'megaphone',
        'post'          => 'newspaper',
        'post_category' => 'newspaper',
        'contact'       => 'message',
        'faq'           => 'info',
        'link'          => 'external',
        'settings'      => 'settings',
        'grade_types'   => 'settings',
    ];

    /** Actions whose area says less than the action itself: a grade level belongs to the structure, not to marks. */
    private const ACTIVITY_ICONS_BY_ACTION = [
        'grade.created' => 'grid',
        'grade.deleted' => 'grid',
    ];

    /**
     * The areas the activity log is filtered by (?fusha=): label, and the
     * actions it holds — a prefix ending in "." or one exact action.
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    public const ACTIVITY_AREAS = [
        'llogarite'  => ['Llogaritë dhe fjalëkalimet', ['user.', 'auth.']],
        'struktura'  => ['Struktura e shkollës', ['year.', 'curriculum.', 'subject.', 'room.', 'class.', 'grade.created', 'grade.deleted']],
        'orari'      => ['Orari dhe kujdestaria', ['schedule.', 'bells.', 'duty.']],
        'detyrat'    => ['Detyrat', ['assignment.']],
        'notat'      => ['Notat', ['grade.corrected', 'term_grade.', 'term_grades.']],
        'komunikimi' => ['Njoftimet, lajmet dhe mesazhet', ['announcement.', 'post.', 'post_category.', 'contact.']],
        'faqja'      => ['Faqja e shkollës dhe cilësimet', ['settings.', 'grade_types.', 'faq.', 'link.']],
    ];

    public static function activityIcon(string $action): string
    {
        return self::ACTIVITY_ICONS_BY_ACTION[$action] ?? self::ACTIVITY_ICONS[strstr($action, '.', true) ?: $action] ?? 'activity';
    }

    /** @return array{0: string, 1: string} [label, icon] of a notification type; unknown ones get the bell */
    public static function notification(string $type): array
    {
        return self::NOTIFICATIONS[$type] ?? ['Lajmërim', 'bell'];
    }

    /** "Për të gjithë" · "Për nxënësit" · "Për mësimdhënësit" · "Për klasën XII-1" */
    public static function audience(string $audience, ?int $gradeLevel = null, ?int $section = null): string
    {
        if ($audience === 'class' && $gradeLevel !== null && $section !== null) {
            return 'Për klasën ' . Format::classLabel($gradeLevel, $section);
        }

        return self::AUDIENCES[$audience] ?? '';
    }

    /** @return array{0: string, 1: string} */
    public static function httpError(int $status): array
    {
        return self::HTTP_ERRORS[$status] ?? self::HTTP_ERRORS[500];
    }

    public static function day(int $isoDay): string
    {
        return self::DAYS[$isoDay] ?? '';
    }

    public static function month(int $month): string
    {
        return self::MONTHS[$month] ?? '';
    }

    public static function grade(int $grade): string
    {
        return self::GRADES[$grade] ?? '';
    }

    public static function role(string $role): string
    {
        return self::ROLES[$role] ?? $role;
    }

    /** "Paradite" / "Pasdite"; lowercase for use mid-sentence. */
    public static function shift(int $shift, bool $lowercase = false): string
    {
        $label = self::SHIFTS[$shift] ?? '';

        return $lowercase ? mb_strtolower($label) : $label;
    }

    /** "Gjysmëvjetori i parë" (a term by its order). */
    public static function term(int $order): string
    {
        return "Gjysmëvjetori i " . (self::TERM_ORDINALS[$order] ?? (string) $order);
    }

    /** "gjysmëvjetorit të parë", as in "Nota e gjysmëvjetorit të parë". */
    public static function termOf(int $order): string
    {
        return "gjysmëvjetorit të " . (self::TERM_ORDINALS[$order] ?? (string) $order);
    }
}
