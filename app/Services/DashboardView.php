<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\ContactMessage;
use App\Models\Grade;
use App\Models\GradeLevel;
use App\Models\LessonPeriod;
use App\Models\Post;
use App\Models\SchoolClass;
use App\Models\TeacherProfile;
use App\Models\Term;
use App\Models\TermGrade;
use App\Models\User;
use App\Support\AssignmentState;
use DateTimeImmutable;

/**
 * What each role's dashboard (Paneli, ARCHITECTURE §11.7) shows. Every module
 * answers one question from live data and lists only a few items, its full
 * page one click away. "Now" is passed in, so ?tani= works here too.
 */
final class DashboardView
{
    /** Items in a list module (homework, tests, marks, assignments). */
    public const ITEMS = 4;

    /** What waits for the teacher's marking: the most actionable list, so a little longer. */
    public const REVIEW_ITEMS = 6;

    public const ANNOUNCEMENTS = 3;

    /** Entries of the activity log on the administrator's dashboard. */
    public const ACTIVITY = 8;

    /** New contact messages on the administrator's dashboard. */
    public const MESSAGES = 3;

    /**
     * The student's day (the lesson now, today's lessons), the homework still
     * to do, the tests ahead, the latest marks with the term's average, and
     * the announcements for them. Without a class only the announcements for
     * everyone and for the students remain.
     */
    public static function forStudent(int $studentId, ?array $year, DateTimeImmutable $now): array
    {
        $class = $year !== null ? SchoolClass::forStudent($studentId, (int) $year['id']) : null;
        $classId = $class !== null ? (int) $class['id'] : null;
        $moment = $now->format('Y-m-d H:i:s');

        $data = [
            'class'             => $class,
            'view'              => null,
            'todo'              => [],
            'todoCount'         => 0,
            'lateOpen'          => 0,
            'tests'             => [],
            'testCount'         => 0,
            'marks'             => [],
            'term'              => null,
            'overall'           => GradeBook::overall([], []),
            'announcements'     => Announcement::forStudent($classId, $moment, self::ANNOUNCEMENTS),
            'announcementCount' => Announcement::countForStudent($classId, $moment),
            // One line of the school's news, under the announcements
            'schoolNews'        => Post::published(null, 1)[0] ?? null,
        ];

        if ($class === null) {
            return $data;
        }

        $yearId = (int) $year['id'];
        $groups = AssignmentState::groupForStudent(Assignment::forStudent($studentId, $classId), $now);
        $tests = Assessment::forStudent($studentId, $classId, $now->format('Y-m-d'), true);
        $term = Term::forDate($yearId, $now->format('Y-m-d'));

        return [
            'view'      => TimetableView::forClass($class, $now),
            'todo'      => array_slice($groups['todo'], 0, self::ITEMS),
            'todoCount' => count($groups['todo']),
            // The deadline has passed, but late work is still accepted: worth a line under the list
            'lateOpen'  => count(array_filter($groups['missed'], static fn (array $a): bool => (int) $a['allow_late'] === 1)),
            'tests'     => array_slice($tests, 0, self::ITEMS),
            'testCount' => count($tests),
            'marks'     => Grade::recentForStudent($studentId, $yearId, self::ITEMS),
            'term'      => $term,
            'overall'   => $term !== null ? self::overall($studentId, (int) $term['id']) : $data['overall'],
        ] + $data;
    }

    /**
     * The teacher's day, what waits for their marking (work handed in, tests
     * held without results), the assignments of the moment with how many
     * students handed them in, the tests ahead, and the announcements for them.
     */
    public static function forTeacher(int $teacherId, ?array $year, DateTimeImmutable $now): array
    {
        $yearId = (int) ($year['id'] ?? 0);
        $today = $now->format('Y-m-d');
        $moment = $now->format('Y-m-d H:i:s');

        // Work handed in and tests without results, in one list: whatever has waited longest first
        $review = [];
        foreach (Assignment::awaitingReview($teacherId, $yearId) as $assignment) {
            $review[] = ['kind' => 'assignment', 'since' => (string) $assignment['since'], 'item' => $assignment];
        }
        foreach (Assessment::awaitingResults($teacherId, $yearId, $today) as $assessment) {
            $review[] = ['kind' => 'assessment', 'since' => (string) $assessment['scheduled_on'], 'item' => $assessment];
        }
        usort($review, static fn (array $a, array $b): int => strcmp($a['since'], $b['since']));

        // The assignments of the moment: the open ones (soonest deadline first), then the latest past ones
        $recent = Assignment::forTeacher($teacherId, $yearId, ['state' => 'active'], $now, self::ITEMS, 0);
        if (count($recent) < self::ITEMS) {
            $recent = array_merge($recent, Assignment::forTeacher($teacherId, $yearId, ['state' => 'past'], $now, self::ITEMS - count($recent), 0));
        }

        return [
            'teacherTitle'      => TeacherProfile::title($teacherId),
            'teaching'          => $year !== null ? count(ClassSubject::forTeacher($teacherId, $yearId)) : 0,
            'view'              => TimetableView::forTeacher($teacherId, $yearId, $now),
            'review'            => array_slice($review, 0, self::REVIEW_ITEMS),
            'reviewCount'       => count($review),
            'recent'            => $recent,
            'counts'            => Assignment::teacherCounts($teacherId, $yearId, null, $now),
            'tests'             => Assessment::upcomingForTeacher($teacherId, $yearId, $today, self::ITEMS),
            'announcements'     => Announcement::forTeacher($teacherId, $yearId, $moment, self::ANNOUNCEMENTS),
            'announcementCount' => Announcement::countForTeacher($teacherId, $yearId, $moment),
        ];
    }

    /**
     * The school in four numbers, how far its setup has come (each step with
     * the page where it is done), the latest entries of the activity log, and
     * the latest news written for the public site.
     */
    public static function forAdmin(?array $year): array
    {
        $yearId = (int) ($year['id'] ?? 0);
        $users = User::countActiveByRole();
        $classes = $year !== null ? SchoolClass::countForYear($yearId) : 0;
        $withHomeroom = $year !== null ? SchoolClass::countWithHomeroom($yearId) : 0;
        $periods = count(LessonPeriod::forShift(1)) + count(LessonPeriod::forShift(2));
        $grades = GradeLevel::overview($yearId);
        $gradesReady = count(array_filter($grades, static fn (array $g): bool => (int) $g['subjects'] > 0 && (int) $g['missing_hours'] === 0));
        [$subjects, $assigned] = ClassSubject::assignmentCounts($yearId);
        $scheduled = count(array_filter(
            SchoolClass::overview($yearId),
            static fn (array $c): bool => (int) $c['lessons'] > 0 && (int) $c['lessons'] === (int) $c['planned_hours'],
        ));

        return [
            'year'               => $year,
            'users'              => $users,
            'classes'            => $classes,
            'neverSigned'        => User::countNeverSignedIn(),
            'withoutCredentials' => User::countWithoutCredentials(),
            'setup'              => [
                ['Viti shkollor', $year !== null ? $year['name'] : 'Mungon', $year !== null, '/admin/vitet-shkollore'],
                ['Orët e mësimit', $periods . ' orë në dy ndërrime', $periods > 0, '/admin/orari/oret'],
                ['Plani mësimor', $gradesReady . ' nga ' . count($grades) . ' klasa me lëndë dhe orë', $grades !== [] && $gradesReady === count($grades), '/admin/plani-mesimor'],
                ['Mësimdhënësit', $users['teacher'] . ' mësimdhënës', $users['teacher'] > 0, '/admin/mesimdhenesit'],
                ['Klasat', $classes . ' klasa', $classes > 0, '/admin/klasat'],
                ['Kujdestarët e klasave', $withHomeroom . ' nga ' . $classes . ' klasa', $classes > 0 && $withHomeroom === $classes, '/admin/klasat'],
                ['Lëndët me mësimdhënës', $assigned . ' nga ' . $subjects . ' lëndë në klasa', $subjects > 0 && $assigned === $subjects, '/admin/klasat'],
                ['Orari i klasave', $scheduled . ' nga ' . $classes . ' klasa me orar të plotë', $classes > 0 && $scheduled === $classes, '/admin/orari'],
                ['Nxënësit', $users['student'] . ' nxënës', $users['student'] > 0, '/admin/nxenesit'],
            ],
            'activity'           => ActivityLog::recent(self::ACTIVITY),
            'posts'              => Post::latest(self::ITEMS),
            'messages'           => ContactMessage::latestUnread(self::MESSAGES),
            'unreadMessages'     => ContactMessage::countUnread(),
        ];
    }

    /**
     * The overall average of the student's term, worked out as on their Notat
     * page: from the term grades decided so far, or else from the subjects' averages.
     */
    private static function overall(int $studentId, int $termId): array
    {
        $marks = GradeBook::byClassSubject(Grade::forStudentTerm($studentId, $termId));

        return GradeBook::overall(
            array_values(TermGrade::forStudentTerm($studentId, $termId)),
            array_values(array_map(GradeBook::average(...), $marks)),
        );
    }
}
