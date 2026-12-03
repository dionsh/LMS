<?php

declare(strict_types=1);

namespace App\Controllers\Site;

use App\Controllers\Controller;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Models\Faq;
use App\Models\TeacherProfile;
use App\Services\SchoolFacts;

/**
 * The public pages about the school itself: Rreth nesh, Programet, Stafi and
 * Pyetje të shpeshta. Everything comes from the data the school keeps; a
 * text the school has not written yet is simply not shown.
 */
final class SchoolController extends Controller
{
    /** GET /rreth-nesh */
    public function about(): Response
    {
        $year = AcademicYear::current();

        return $this->view('site/about', [
            'title'       => 'Rreth nesh',
            'description' => setting('school_name', 'Shkolla') . ': klasat, ndërrimet, drejtoria dhe kontakti.',
            'year'        => $year,
            'numbers'     => SchoolFacts::numbers($year),
            'shifts'      => SchoolFacts::shifts($year),
            'city'        => SchoolFacts::city(),
        ]);
    }

    /** GET /programet */
    public function programs(): Response
    {
        $year = AcademicYear::current();

        return $this->view('site/programs', [
            'title'       => 'Programet',
            'description' => 'Plani mësimor i klasave X, XI dhe XII: lëndët dhe orët në javë.',
            'year'        => $year,
            'programmes'  => SchoolFacts::programmes($year),
        ]);
    }

    /** GET /stafi */
    public function staff(): Response
    {
        $year = AcademicYear::current();

        return $this->view('site/staff', [
            'title'       => 'Stafi',
            'description' => setting('school_name', 'Shkolla') . ': mësimdhënësit e shkollës.',
            'teachers'    => TeacherProfile::forWebsite((int) ($year['id'] ?? 0)),
        ]);
    }

    /** GET /pyetje-te-shpeshta */
    public function faq(): Response
    {
        return $this->view('site/faq', [
            'title'       => 'Pyetje të shpeshta',
            'description' => 'Përgjigje për pyetjet që na bëhen më shpesh.',
            'faqs'        => Faq::published(),
        ]);
    }
}
