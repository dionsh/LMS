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
}
