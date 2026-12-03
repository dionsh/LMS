<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Questions and answers for the public site (`faqs`, Pyetje të shpeshta),
 * in the order the administrator gives them. Only published ones show there.
 */
final class Faq extends Model
{
    /** The published ones, in order. */
    public static function published(): array
    {
        return self::fetchAll(
            'SELECT id, question, answer FROM faqs WHERE is_published = 1 ORDER BY sort_order, id'
        );
    }

    /** Every one, published or not, in order (the administrator's list). */
    public static function all(): array
    {
        return self::fetchAll('SELECT id, question, answer, sort_order, is_published FROM faqs ORDER BY sort_order, id');
    }

    public static function find(int $id): ?array
    {
        return self::fetchOne('SELECT id, question, answer, sort_order, is_published FROM faqs WHERE id = ?', [$id]);
    }

    /** The next place at the end of the list. */
    public static function nextSortOrder(): int
    {
        return min(999, (int) self::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM faqs'));
    }

    public static function create(string $question, string $answer, int $sortOrder, bool $published): int
    {
        return self::insert(
            'INSERT INTO faqs (question, answer, sort_order, is_published) VALUES (?, ?, ?, ?)',
            [$question, $answer, $sortOrder, $published ? 1 : 0]
        );
    }

    public static function update(int $id, string $question, string $answer, int $sortOrder, bool $published): void
    {
        self::execute(
            'UPDATE faqs SET question = ?, answer = ?, sort_order = ?, is_published = ? WHERE id = ?',
            [$question, $answer, $sortOrder, $published ? 1 : 0, $id]
        );
    }

    public static function delete(int $id): void
    {
        self::execute('DELETE FROM faqs WHERE id = ?', [$id]);
    }
}
