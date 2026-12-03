<?php

declare(strict_types=1);

namespace App\Controllers\Site;

use App\Controllers\Controller;
use App\Core\HttpException;
use App\Core\Response;
use App\Models\Post;
use App\Models\PostCategory;
use App\Services\CoverImages;
use App\Services\PostFormatter;
use App\Support\Paginator;

/**
 * Lajme: the school's published news, newest first, by section, and one
 * article to read. Drafts are never on the site (404).
 */
final class NewsController extends Controller
{
    public const PER_PAGE = 12;

    /** GET /lajme (?faqja=) */
    public function index(): Response
    {
        return $this->listing(null);
    }

    /** GET /lajme/kategoria/{slug} */
    public function category(string $slug): Response
    {
        return $this->listing(PostCategory::findBySlug($slug) ?? throw new HttpException(404));
    }

    /** GET /lajme/{slug} */
    public function show(string $slug): Response
    {
        $post = Post::findPublished($slug) ?? throw new HttpException(404);
        $id = (int) $post['id'];

        // More of its section first, then the newest of the others
        $related = $post['category_id'] !== null ? Post::published((int) $post['category_id'], 3, 0, [$id]) : [];
        if (count($related) < 3) {
            $related = array_merge($related, Post::published(null, 3 - count($related), 0, array_merge([$id], array_column($related, 'id'))));
        }

        $summary = $post['excerpt'] !== null && $post['excerpt'] !== '' ? (string) $post['excerpt'] : PostFormatter::excerpt($post['body'], 160);
        $cover = CoverImages::url($post['cover_image']);

        return $this->view('site/article', [
            'title'       => $post['title'],
            'description' => $summary,
            'canonical'   => absolute_url('/lajme/' . $post['slug']),
            'og'          => [
                'type'        => 'article',
                'title'       => $post['title'],
                'description' => $summary,
                'image'       => $cover !== null ? absolute_url('/uploads/' . $post['cover_image']) : null,
            ],
            'post'        => $post,
            'related'     => $related,
        ]);
    }

    private function listing(?array $category): Response
    {
        $categoryId = $category !== null ? (int) $category['id'] : null;
        $paginator = Paginator::fromRequest($this->request, Post::countPublished($categoryId), self::PER_PAGE);

        return $this->view('site/news', [
            'title'       => $category !== null ? $category['name'] . ' · Lajme' : 'Lajme',
            'description' => setting('school_name', 'Shkolla') . ': lajmet, arritjet dhe aktivitetet e shkollës.',
            'posts'       => Post::published($categoryId, $paginator->perPage, $paginator->offset()),
            'paginator'   => $paginator,
            'categories'  => PostCategory::withPublished(),
            'category'    => $category,
        ]);
    }
}
