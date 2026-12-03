<?php

declare(strict_types=1);

namespace App\Controllers\Site;

use App\Controllers\Controller;
use App\Core\Response;
use App\Models\AcademicYear;
use App\Models\Post;
use App\Models\PostCategory;
use App\Services\SchoolFacts;

final class HomeController extends Controller
{
    /**
     * Ballina (ARCHITECTURE §11.6), a magazine cover from top to bottom: the
     * school's statement over its photo, the story "Në fokus", the latest
     * news, the school in numbers, its programmes, its achievements, the
     * principal's word and the way into the portal. A part with nothing to
     * show is left out.
     */
    public function index(): Response
    {
        $year = AcademicYear::current();
        $featured = Post::featured();
        $shown = $featured !== null ? [(int) $featured['id']] : [];
        $latest = Post::published(null, 4, 0, $shown);
        $shown = array_merge($shown, array_map('intval', array_column($latest, 'id')));
        $achievementsCategory = PostCategory::findBySlug('arritje');

        return $this->view('site/home', [
            'featured'             => $featured,
            'latest'               => $latest,
            'achievements'         => $achievementsCategory !== null ? Post::published((int) $achievementsCategory['id'], 3, 0, $shown) : [],
            'achievementsCategory' => $achievementsCategory,
            'numbers'              => SchoolFacts::numbers($year),
            'programmes'           => SchoolFacts::programmes($year),
            'city'                 => SchoolFacts::city(),
        ]);
    }
}
