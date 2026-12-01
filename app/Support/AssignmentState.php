<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Where an assignment stands, in the words of ARCHITECTURE §9.2.
 *
 * For a student it depends on their own submission and the deadline; for the
 * teacher on whether it is published and whether the deadline has passed.
 * Every state is shown as a word in a badge (colour is never the only sign).
 */
final class AssignmentState
{
    /** Student-facing: state => [label, badge variant]. */
    public const STUDENT = [
        'new'       => ['E re', 'info'],
        'submitted' => ['E dorëzuar', ''],
        'late'      => ['Me vonesë', 'warning'],
        'returned'  => ['Kthyer për përmirësim', 'warning'],
        'reviewed'  => ['E vlerësuar', 'success'],
        'missed'    => ['Afati ka kaluar', 'danger'],
    ];

    /**
     * A student's row in the teacher's table of the class (the same states as
     * STUDENT, in the teacher's words): work waiting for review stands out, and
     * after the deadline nothing handed in is "Mungon".
     */
    public const ROSTER = [
        'new'       => ['Pa dorëzuar', ''],
        'submitted' => ['E dorëzuar', 'info'],
        'late'      => ['Me vonesë', 'warning'],
        'returned'  => ['Kthyer për përmirësim', ''],
        'reviewed'  => ['E vlerësuar', 'success'],
        'missed'    => ['Mungon', 'danger'],
    ];

    /** Teacher-facing: state => [label, badge variant]. A draft stands out: students cannot see it yet. */
    public const TEACHER = [
        'draft'  => ['Skicë', 'warning'],
        'active' => ['E publikuar', 'info'],
        'past'   => ['Afati kaloi', ''],
    ];

    /**
     * new        nothing handed in, the deadline is ahead
     * submitted  handed in on time        late      handed in after the deadline
     * returned   sent back for revision   reviewed  the teacher has reviewed it
     * missed     nothing handed in and the deadline has passed
     */
    public static function forStudent(string $dueAt, ?string $submissionStatus, ?string $submittedAt, DateTimeInterface $now): string
    {
        $due = new DateTimeImmutable($dueAt);

        if ($submissionStatus === null) {
            return $due < $now ? 'missed' : 'new';
        }

        return match ($submissionStatus) {
            'returned' => 'returned',
            'reviewed' => 'reviewed',
            default    => $submittedAt !== null && new DateTimeImmutable($submittedAt) > $due ? 'late' : 'submitted',
        };
    }

    /**
     * A student's assignments (Assignment::forStudent(), soonest deadline first)
     * by where they stand, each with its 'state': still to do (new, returned)
     * soonest first; handed in and missed most recent first.
     *
     * @return array{todo: list<array>, done: list<array>, missed: list<array>}
     */
    public static function groupForStudent(array $assignments, DateTimeInterface $now): array
    {
        $groups = ['todo' => [], 'done' => [], 'missed' => []];

        foreach ($assignments as $assignment) {
            $assignment['state'] = self::forStudent($assignment['due_at'], $assignment['submission_status'], $assignment['submitted_at'], $now);
            $group = match ($assignment['state']) {
                'new', 'returned' => 'todo',
                'missed'          => 'missed',
                default           => 'done',
            };
            $groups[$group][] = $assignment;
        }

        $groups['done'] = array_reverse($groups['done']);
        $groups['missed'] = array_reverse($groups['missed']);

        return $groups;
    }

    /** draft, active (published, deadline ahead) or past (published, deadline passed). */
    public static function forTeacher(string $status, string $dueAt, DateTimeInterface $now): string
    {
        if ($status !== 'published') {
            return 'draft';
        }

        return new DateTimeImmutable($dueAt) < $now ? 'past' : 'active';
    }

    /** <span class="badge …">label</span> for a state of either list. */
    public static function badge(string $state, bool $teacher = false): string
    {
        return self::badgeFrom(($teacher ? self::TEACHER : self::STUDENT)[$state] ?? [$state, '']);
    }

    /** The badge of a student's row in the teacher's table (ROSTER). */
    public static function rosterBadge(string $state): string
    {
        return self::badgeFrom(self::ROSTER[$state] ?? [$state, '']);
    }

    /** @param array{0: string, 1: string} $labelAndVariant */
    private static function badgeFrom(array $labelAndVariant): string
    {
        [$label, $variant] = $labelAndVariant;

        return '<span class="badge' . ($variant !== '' ? ' badge--' . e($variant) : '') . '">' . e($label) . '</span>';
    }

    /**
     * How long is left, in words, while the deadline is ahead ('' once it has passed
     * or when it is more than a week away — the date says enough then):
     * "Edhe 40 minuta", "Sot, deri në 23:59", "Nesër, deri në 23:59", "Edhe 3 ditë".
     */
    public static function remaining(DateTimeInterface $due, DateTimeInterface $now): string
    {
        if ($due < $now) {
            return '';
        }

        $minutes = intdiv($due->getTimestamp() - $now->getTimestamp(), 60);
        if ($minutes < 60) {
            return $minutes <= 1 ? 'Edhe 1 minutë' : 'Edhe ' . $minutes . ' minuta';
        }

        $today = new DateTimeImmutable($now->format('Y-m-d'));
        $days = (int) $today->diff(new DateTimeImmutable($due->format('Y-m-d')))->days;

        return match (true) {
            $days === 0 => 'Sot, deri në ' . $due->format('H:i'),
            $days === 1 => 'Nesër, deri në ' . $due->format('H:i'),
            $days <= 7  => 'Edhe ' . $days . ' ditë',
            default     => '',
        };
    }
}
