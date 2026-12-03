<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\PortalController;
use App\Core\HttpException;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Support\Format;

/**
 * Base for the admin area. Lists and forms work on the current school year.
 */
abstract class AdminController extends PortalController
{
    protected function yearId(): int
    {
        return (int) (AcademicYear::current()['id'] ?? 0);
    }

    /**
     * A class the administrator may still change: of the current year, or of
     * a later one being prepared. A past year stays as it was (W8) → 404.
     */
    protected function openClassOrFail(int $id): array
    {
        $class = SchoolClass::find($id);
        $year = $class !== null ? AcademicYear::find((int) $class['academic_year_id']) : null;
        $current = AcademicYear::current();

        if ($class === null || $year === null || ($current !== null && $year['starts_on'] < $current['starts_on'])) {
            throw new HttpException(404);
        }

        return $class;
    }

    /** Classes of the current year, grouped for <optgroup>: ['X' => [[id, label], …], …] */
    protected function classOptions(): array
    {
        $groups = [];
        foreach (SchoolClass::optionsForYear($this->yearId()) as $class) {
            $groups[Format::grade((int) $class['grade_level'])][] = [
                'id'    => (int) $class['id'],
                'label' => Format::classLabel((int) $class['grade_level'], (int) $class['section']),
            ];
        }

        return $groups;
    }
}
