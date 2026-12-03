<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * One question put to the assistant (T25): who asked (as a hash of their
 * account or network, never the address itself), how many tokens it took
 * and how it ended. Never the question or the answer. Feeds the limits per
 * visitor and per day, and the cost on the administrator's statistics.
 */
final class AssistantRequest extends Model
{
    public static function record(string $clientKey, ?int $userId, int $inputTokens, int $outputTokens, string $outcome): void
    {
        self::insert(
            'INSERT INTO assistant_requests (client_key, user_id, input_tokens, output_tokens, outcome) VALUES (?, ?, ?, ?, ?)',
            [$clientKey, $userId, $inputTokens, $outputTokens, $outcome]
        );
    }

    /** Questions from one visitor or account since a moment ('Y-m-d H:i:s'). */
    public static function countFromSince(string $clientKey, string $since): int
    {
        return (int) self::fetchValue(
            'SELECT COUNT(*) FROM assistant_requests WHERE client_key = ? AND created_at >= ?',
            [$clientKey, $since]
        );
    }

    /** Questions from everyone since a moment: the limit per day. */
    public static function countSince(string $since): int
    {
        return (int) self::fetchValue('SELECT COUNT(*) FROM assistant_requests WHERE created_at >= ?', [$since]);
    }

    /**
     * Questions and tokens since a moment, for the statistics.
     *
     * @return array{questions: int, input_tokens: int, output_tokens: int}
     */
    public static function totalsSince(string $since): array
    {
        $row = self::fetchOne(
            'SELECT COUNT(*) AS questions, COALESCE(SUM(input_tokens), 0) AS input_tokens, COALESCE(SUM(output_tokens), 0) AS output_tokens
               FROM assistant_requests WHERE created_at >= ?',
            [$since]
        );

        return [
            'questions'     => (int) ($row['questions'] ?? 0),
            'input_tokens'  => (int) ($row['input_tokens'] ?? 0),
            'output_tokens' => (int) ($row['output_tokens'] ?? 0),
        ];
    }
}
