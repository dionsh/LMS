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
            self::fetchAll('SELECT id, title, url, description FROM useful_links ORDER BY sort_order, title, id'),
            static fn (array $link): bool => preg_match('~^https?://~i', (string) $link['url']) === 1,
        ));
    }
}
