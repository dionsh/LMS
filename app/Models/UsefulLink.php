<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Useful links (`useful_links`): sites the school points to (the ministry,
 * the municipality, exam information …), shown in the public site's footer.
 * Addresses are only ever http(s).
 */
final class UsefulLink extends Model
{
    /** Every link in order, http(s) ones only (a stored address is checked again before it is shown). */
    public static function all(): array
    {
        return array_values(array_filter(
            self::forAdmin(),
            static fn (array $link): bool => preg_match('~^https?://~i', (string) $link['url']) === 1,
        ));
    }

    /** Every link in order, as stored (the administrator's list). */
    public static function forAdmin(): array
    {
        return self::fetchAll('SELECT id, title, url, description, sort_order FROM useful_links ORDER BY sort_order, title, id');
    }

    public static function find(int $id): ?array
    {
        return self::fetchOne('SELECT id, title, url, description, sort_order FROM useful_links WHERE id = ?', [$id]);
    }

    /** The next place at the end of the list. */
    public static function nextSortOrder(): int
    {
        return min(999, (int) self::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM useful_links'));
    }

    public static function create(string $title, string $url, ?string $description, int $sortOrder): int
    {
        return self::insert(
            'INSERT INTO useful_links (title, url, description, sort_order) VALUES (?, ?, ?, ?)',
            [$title, $url, $description, $sortOrder]
        );
    }

    public static function update(int $id, string $title, string $url, ?string $description, int $sortOrder): void
    {
        self::execute(
            'UPDATE useful_links SET title = ?, url = ?, description = ?, sort_order = ? WHERE id = ?',
            [$title, $url, $description, $sortOrder, $id]
        );
    }

    public static function delete(int $id): void
    {
        self::execute('DELETE FROM useful_links WHERE id = ?', [$id]);
    }
}
