<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use DateTimeInterface;

/**
 * News for the public website (`posts`, W6). The administrator writes a post
 * as a draft, with a category, a cover and a summary, and publishes it; from
 * then on it is on Lajme, and a featured one (`is_featured`) leads "Në fokus".
 * The body is kept as the small markup PostFormatter reads, never as HTML.
 */
final class Post extends Model
{
    /** The administrator's list filters (?gjendja=), each a fixed SQL condition. */
    private const STATES = [
        'draft'     => "p.status = 'draft'",
        'published' => "p.status = 'published'",
        'featured'  => "p.status = 'published' AND p.is_featured = 1",
    ];

    private const COLUMNS = 'p.id, p.category_id, p.author_id, p.title, p.slug, p.excerpt, p.body, p.cover_image, p.cover_caption,
                    p.is_featured, p.status, p.published_at, p.created_at, p.updated_at,
                    pc.name AS category_name, pc.slug AS category_slug,
                    u.first_name AS author_first_name, u.last_name AS author_last_name';

    private const JOINS = 'LEFT JOIN post_categories pc ON pc.id = p.category_id
               LEFT JOIN users u ON u.id = p.author_id';

    public static function find(int $id): ?array
    {
        return self::fetchOne('SELECT ' . self::COLUMNS . ' FROM posts p ' . self::JOINS . ' WHERE p.id = ?', [$id]);
    }

    /**
     * The administrator's list: filters q (title), category_id, state (one of
     * STATES). Drafts first — they are being worked on — then the newest.
     */
    public static function search(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::conditions($filters);

        return self::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM posts p ' . self::JOINS . '
              WHERE ' . $where . "
              ORDER BY p.status = 'draft' DESC, COALESCE(p.published_at, p.created_at) DESC, p.id DESC
              LIMIT :limit OFFSET :offset",
            $params + ['limit' => $limit, 'offset' => $offset]
        );
    }

    public static function countSearch(array $filters): int
    {
        [$where, $params] = self::conditions($filters);

        return (int) self::fetchValue('SELECT COUNT(*) FROM posts p WHERE ' . $where, $params);
    }

    /** @return array{all: int, draft: int, published: int, featured: int} for the list's tabs */
    public static function counts(): array
    {
        $row = self::fetchOne(
            "SELECT COUNT(*) AS all_count,
                    COALESCE(SUM(status = 'draft'), 0) AS draft,
                    COALESCE(SUM(status = 'published'), 0) AS published,
                    COALESCE(SUM(status = 'published' AND is_featured = 1), 0) AS featured
               FROM posts"
        );

        return [
            'all'       => (int) ($row['all_count'] ?? 0),
            'draft'     => (int) ($row['draft'] ?? 0),
            'published' => (int) ($row['published'] ?? 0),
            'featured'  => (int) ($row['featured'] ?? 0),
        ];
    }

    /** The latest posts, drafts too, by when they were published or written (the administrator's dashboard). */
    public static function latest(int $limit): array
    {
        return self::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM posts p ' . self::JOINS . '
              ORDER BY COALESCE(p.published_at, p.created_at) DESC, p.id DESC
              LIMIT :limit',
            ['limit' => $limit]
        );
    }

    // ------------------------------------------------------------------
    // The public site: published posts only
    // ------------------------------------------------------------------

    /**
     * Published posts, the newest first — of one section when given, without
     * the ones in $except (already shown higher up the page).
     *
     * @param list<int> $except
     */
    public static function published(?int $categoryId, int $limit, int $offset = 0, array $except = []): array
    {
        [$where, $params] = self::publicConditions($categoryId, $except);

        return self::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM posts p ' . self::JOINS . '
              WHERE ' . $where . '
              ORDER BY p.published_at DESC, p.id DESC
              LIMIT :limit OFFSET :offset',
            $params + ['limit' => $limit, 'offset' => $offset]
        );
    }

    public static function countPublished(?int $categoryId): int
    {
        [$where, $params] = self::publicConditions($categoryId, []);

        return (int) self::fetchValue('SELECT COUNT(*) FROM posts p WHERE ' . $where, $params);
    }

    /** The published post at this address, or null (a draft is not on the site). */
    public static function findPublished(string $slug): ?array
    {
        return self::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM posts p ' . self::JOINS . " WHERE p.slug = ? AND p.status = 'published'",
            [$slug]
        );
    }

    /** The newest published post marked "Në fokus", or null. */
    public static function featured(): ?array
    {
        return self::fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM posts p ' . self::JOINS . "
              WHERE p.status = 'published' AND p.is_featured = 1
              ORDER BY p.published_at DESC, p.id DESC
              LIMIT 1"
        );
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private static function publicConditions(?int $categoryId, array $except): array
    {
        $where = "p.status = 'published'";
        $params = [];

        if ($categoryId !== null) {
            $where .= ' AND p.category_id = :category';
            $params['category'] = $categoryId;
        }

        foreach (array_values(array_unique(array_map('intval', $except))) as $i => $id) {
            $where .= ' AND p.id <> :except' . $i;
            $params['except' . $i] = $id;
        }

        return [$where, $params];
    }

    public static function slugTaken(string $slug, ?int $exceptId = null): bool
    {
        return (bool) self::fetchValue(
            'SELECT EXISTS (SELECT 1 FROM posts WHERE slug = ? AND id <> ?)',
            [$slug, $exceptId ?? 0]
        );
    }

    /**
     * A new draft.
     *
     * @param array{category_id: ?int, title: string, slug: string, excerpt: ?string, body: string,
     *              cover_image: ?string, cover_caption: ?string, is_featured: bool} $data
     */
    public static function create(array $data, int $authorId): int
    {
        return self::insert(
            "INSERT INTO posts (category_id, author_id, title, slug, excerpt, body, cover_image, cover_caption, is_featured, status)
             VALUES (:category, :author, :title, :slug, :excerpt, :body, :cover, :caption, :featured, 'draft')",
            self::columns($data) + ['author' => $authorId]
        );
    }

    /** Everything but the author, the state and the moment it was published. @param array $data as for create() */
    public static function update(int $id, array $data): void
    {
        self::execute(
            'UPDATE posts SET category_id = :category, title = :title, slug = :slug, excerpt = :excerpt, body = :body,
                              cover_image = :cover, cover_caption = :caption, is_featured = :featured
              WHERE id = :id',
            self::columns($data) + ['id' => $id]
        );
    }

    /**
     * From a draft to the public site, at $at — or, for one taken back for a
     * correction, again at the moment it was first published.
     */
    public static function publish(int $id, DateTimeInterface $at): void
    {
        self::execute(
            "UPDATE posts SET status = 'published', published_at = COALESCE(published_at, ?) WHERE id = ? AND status = 'draft'",
            [$at, $id]
        );
    }

    /** Back to a draft: off the public site. It keeps the moment it was first published, so its address stays. */
    public static function unpublish(int $id): void
    {
        self::execute("UPDATE posts SET status = 'draft' WHERE id = ?", [$id]);
    }

    public static function delete(int $id): void
    {
        self::execute('DELETE FROM posts WHERE id = ?', [$id]);
    }

    /** The post with this title, if any (the demo loader runs twice). */
    public static function idByTitle(string $title): ?int
    {
        $id = self::fetchValue('SELECT id FROM posts WHERE title = ? LIMIT 1', [$title]);

        return $id !== null && $id !== false ? (int) $id : null;
    }

    private static function columns(array $data): array
    {
        return [
            'category' => $data['category_id'],
            'title'    => $data['title'],
            'slug'     => $data['slug'],
            'excerpt'  => $data['excerpt'],
            'body'     => $data['body'],
            'cover'    => $data['cover_image'],
            'caption'  => $data['cover_caption'],
            'featured' => $data['is_featured'] ? 1 : 0,
        ];
    }

    /**
     * Only fixed SQL fragments are joined; every value is a bound parameter.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private static function conditions(array $filters): array
    {
        $where = ['1 = 1'];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = 'p.title LIKE :q';
            $params['q'] = '%' . addcslashes($q, '\\%_') . '%';
        }

        if (($filters['category_id'] ?? null) !== null) {
            $where[] = 'p.category_id = :category';
            $params['category'] = (int) $filters['category_id'];
        }

        $state = self::STATES[$filters['state'] ?? ''] ?? null;
        if ($state !== null) {
            $where[] = $state;
        }

        return [implode(' AND ', $where), $params];
    }
}
