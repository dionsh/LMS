<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Assignment;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Models\TermGrade;
use App\Models\User;
use DateTimeInterface;

/**
 * The school year in figures, for the administrator (Statistikat): who has
 * started using the portal, how homework is handed in and marked, how the
 * marks are spread, and the same per class. Shares are worked out here so
 * the page only shows them; a share with nothing to count is null ("—").
 */
final class SchoolStatistics
{
    /**
     * @param array|null $year AcademicYear::current()
     * @return array{access: array, coursework: array, marks: array, classes: list<array>}
     */
    public static function forYear(?array $year, DateTimeInterface $now): array
    {
        $yearId = (int) ($year['id'] ?? 0);
        $access = User::accessCounts($yearId);
        $coursework = Assignment::statistics($yearId, $now);
        $distribution = Grade::distribution($yearId);

        $terms = [];
        $byTerm = Grade::byTerm($yearId);
        $decided = TermGrade::countByTerm($yearId);
        foreach ($year !== null ? Term::forYear($yearId) : [] as $term) {
            $id = (int) $term['id'];
            $terms[] = [
                'term'    => $term,
                'marks'   => $byTerm[$id]['marks'] ?? 0,
                'average' => $byTerm[$id]['average'] ?? null,
                'decided' => $decided[$id] ?? 0,
            ];
        }

        $classes = [];
        foreach ($year !== null ? SchoolClass::statistics($yearId, $now) : [] as $row) {
            // One hand-in expected from every active student for every assignment whose deadline has passed
            $expected = (int) $row['due'] * (int) $row['students'];
            $classes[] = $row + [
                'expected'     => $expected,
                'handed_share' => self::share((int) $row['handed_in_due'], $expected),
            ];
        }

        return [
            'access'     => $access + [
                'students_share' => self::share($access['students_signed'], $access['students']),
                'teachers_share' => self::share($access['teachers_signed'], $access['teachers']),
            ],
            'coursework' => $coursework + [
                'handed_share' => self::share($coursework['handed_in_due'], $coursework['expected']),
                'late_share'   => self::share($coursework['late'], $coursework['handed_in']),
            ],
            'marks'      => [
                'total'        => array_sum($distribution),
                'distribution' => $distribution,
                'terms'        => $terms,
            ],
            'classes'    => $classes,
        ];
    }

    /** 0.4567 → "46%" (a whole percent, as a reader wants it); null → "—". */
    public static function percent(?float $share): string
    {
        return $share === null ? '—' : (int) round($share * 100) . '%';
    }

    private static function share(int $part, int $whole): ?float
    {
        return $whole > 0 ? $part / $whole : null;
    }
}
