<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Messages sent through the public site's contact form (`contact_messages`).
 * The administrator reads them in the inbox (Mesazhet); the sender's network
 * address is kept to limit how many one network may send.
 */
final class ContactMessage extends Model
{
    private const COLUMNS = 'id, name, email, subject, message, ip_address, read_at, created_at';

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

    public static function find(int $id): ?array
    {
        return self::fetchOne('SELECT ' . self::COLUMNS . ' FROM contact_messages WHERE id = ?', [$id]);
    }

    /**
     * The inbox, newest first: filters q (name, e-mail or subject) and unread (bool).
     */
    public static function search(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::conditions($filters);

        return self::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM contact_messages WHERE ' . $where . '
              ORDER BY created_at DESC, id DESC
              LIMIT :limit OFFSET :offset',
            $params + ['limit' => $limit, 'offset' => $offset]
        );
    }

    public static function countSearch(array $filters): int
    {
        [$where, $params] = self::conditions($filters);

        return (int) self::fetchValue('SELECT COUNT(*) FROM contact_messages WHERE ' . $where, $params);
    }

    public static function countUnread(): int
    {
        return (int) self::fetchValue('SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL');
    }

    /** The newest unread ones (the administrator's dashboard). */
    public static function latestUnread(int $limit): array
    {
        return self::fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM contact_messages WHERE read_at IS NULL ORDER BY created_at DESC, id DESC LIMIT :limit',
            ['limit' => $limit]
        );
    }

    public static function markRead(int $id): void
    {
        self::execute('UPDATE contact_messages SET read_at = COALESCE(read_at, NOW()) WHERE id = ?', [$id]);
    }

    public static function markUnread(int $id): void
    {
        self::execute('UPDATE contact_messages SET read_at = NULL WHERE id = ?', [$id]);
    }

    public static function delete(int $id): void
    {
        self::execute('DELETE FROM contact_messages WHERE id = ?', [$id]);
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
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where[] = '(name LIKE :q1 OR email LIKE :q2 OR subject LIKE :q3)';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }

        if (!empty($filters['unread'])) {
            $where[] = 'read_at IS NULL';
        }

        return [implode(' AND ', $where), $params];
    }
}
