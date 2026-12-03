<?php

declare(strict_types=1);

namespace App\Services\Assistant;

/**
 * What a provider answered (T25, T27): the outcome (answered, refused,
 * failed), the HTTP status for the panel, the text the reader sees (the
 * answer, or a short Albanian sentence when it failed) and the tokens used.
 */
final class Reply
{
    public const UNAVAILABLE = 'Asistenti nuk është i disponueshëm tani. Provoni përsëri më vonë.';
    public const BUSY = 'Asistenti është i zënë. Provoni përsëri pas pak.';
    public const NO_TIME = 'Asistenti nuk u përgjigj në kohë. Provoni përsëri.';
    public const EMPTY = 'Asistenti nuk dha përgjigje. Provoni ta shkruani pyetjen ndryshe.';
    public const REFUSED = 'Për këtë nuk mund t’ju ndihmoj. Pyetni për shkollën, orarin ose portalin.';

    private function __construct(
        public readonly string $outcome,
        public readonly int $status,
        public readonly string $text,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
    ) {
    }

    public static function answered(string $text, int $inputTokens, int $outputTokens): self
    {
        return new self('answered', 200, $text, $inputTokens, $outputTokens);
    }

    public static function refused(int $inputTokens, int $outputTokens): self
    {
        return new self('refused', 200, self::REFUSED, $inputTokens, $outputTokens);
    }

    public static function failed(int $status, string $message, int $inputTokens = 0, int $outputTokens = 0): self
    {
        return new self('failed', $status, $message, $inputTokens, $outputTokens);
    }

    /** "Busy": with the wait the API asked for, when it said one (a rate limit's retry-after). */
    public static function busy(?int $retryAfter = null): self
    {
        $message = $retryAfter !== null && $retryAfter > 0 && $retryAfter <= 120
            ? 'Asistenti është i zënë. Provoni përsëri pas ' . $retryAfter . ' sekondash.'
            : self::BUSY;

        return self::failed(503, $message);
    }

    /** @return array{status: int, reply?: string, error?: string} what the panel receives */
    public function toArray(): array
    {
        return $this->outcome === 'failed'
            ? ['status' => $this->status, 'error' => $this->text]
            : ['status' => $this->status, 'reply' => $this->text];
    }

    /** An answer as plain text: the panel shows it as text, so markdown marks would only be noise. */
    public static function plain(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/su', '$1', $text) ?? $text;
        $text = preg_replace('/^#{1,6}\s*/mu', '', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
