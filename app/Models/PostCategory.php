<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * The sections of the news (`post_categories`): Lajme, Arritje, Aktivitete,
 * Shpallje … in the order the administrator gives them. Each has its own
 * address on the public site (/lajme/kategoria/{slug}).
 */
final class PostCategory extends Model
{
    /** Every category in order, with how many posts it holds and how many of them are published. */
    public static function all(): array
    {
        return self::fetchAll(
            "SELECT pc.id, pc.name, pc.slug, pc.sort_order,
                    (SELECT COUNT(*) FROM posts p WHERE p.category_id = pc.id) AS posts,
                    (SELECT COUNT(*) FROM posts p WHERE p.category_id = pc.id AND p.status = 'published') AS published
               FROM post_categories pc
              ORDER BY pc.sort_order, pc.name, pc.id"
        );
    }

    /** The sections that have published posts, in order (the public site's tabs). */
    public static function withPublished(): array
    {
        return self::fetchAll(
            "SELECT pc.id, pc.name, pc.slug, COUNT(p.id) AS published
               FROM post_categories pc
               JOIN posts p ON p.category_id = pc.id AND p.status = 'published'
              GROUP BY pc.id, pc.name, pc.slug, pc.sort_order
              ORDER BY pc.sort_order, pc.name, pc.id"
        );
    }

    public static function findBySlug(string $slug): ?array
    {
        return self::fetchOne('SELECT id, name, slug, sort_order FROM post_categories WHERE slug = ?', [$slug]);
    }

    public static function find(int $id): ?array
    {
        return self::fetchOne(
            'SELECT pc.id, pc.name, pc.slug, pc.sort_order, (SELECT COUNT(*) FROM posts p WHERE p.category_id = pc.id) AS posts
               FROM post_categories pc WHERE pc.id = ?',
            [$id]
        );
    }

    public static function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return (bool) self::fetchValue(
            'SELECT EXISTS (SELECT 1 FROM post_categories WHERE name = ? AND id <> ?)',
            [$name, $exceptId ?? 0]
        );
    }

    public static function slugTaken(string $slug, ?int $exceptId = null): bool
    {
        return (bool) self::fetchValue(
            'SELECT EXISTS (SELECT 1 FROM post_categories WHERE slug = ? AND id <> ?)',
            [$slug, $exceptId ?? 0]
        );
    }

    /** The next place at the end of the list. */
    public static function nextSortOrder(): int
    {
        return min(255, (int) self::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM post_categories'));
    }

    public static function create(string $name, string $slug, int $sortOrder): int
    {
        return self::insert('INSERT INTO post_categories (name, slug, sort_order) VALUES (?, ?, ?)', [$name, $slug, $sortOrder]);
    }

    public static function update(int $id, string $name, string $slug, int $sortOrder): void
    {
        self::execute('UPDATE post_categories SET name = ?, slug = ?, sort_order = ? WHERE id = ?', [$name, $slug, $sortOrder, $id]);
    }

    /** Only one without posts is deleted (a post never loses its section by accident). */
    public static function delete(int $id): void
    {
        self::execute('DELETE FROM post_categories WHERE id = ?', [$id]);
    }
}
