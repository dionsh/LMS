<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Messages sent through the public site's contact form (`contact_messages`).
 * The administrator reads them in the inbox; the sender's address is kept to
 * limit how many one network may send.
 */
final class ContactMessage extends Model
{
    public static function create(string $name, string $email, string $subject, string $message, ?string $ip): int
    {
        return self::insert(
            'INSERT INTO contact_messages (name, email, subject, message, ip_address) VALUES (?, ?, ?, ?, ?)',
            [$name, $email, $subject, $message, $ip]
        );
    }

    /** How many came from this address since the moment given (Y-m-d H:i:s). */
    public static function countFromSince(string $ip, string $since): int
    {
        return (int) self::fetchValue(
            'SELECT COUNT(*) FROM contact_messages WHERE ip_address = ? AND created_at >= ?',
            [$ip, $since]
        );
    }
}
