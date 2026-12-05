<?php

declare(strict_types=1);

namespace App\Services\Assistant;

/**
 * An answer for the panel (T25, T27, T28): how it came about (answered by
 * the model, by the portal itself, refused, failed), the HTTP status, the
 * text the reader sees (the answer, or a short Albanian sentence when it
 * failed), the tokens it took and the model that gave it — and, since T28,
 * the questions to try next and a link to the page that shows more.
 */
final class Reply
{
    public const UNAVAILABLE = 'Asistenti nuk është i disponueshëm tani. Provoni përsëri më vonë.';
    public const BUSY = 'Asistenti është i zënë. Provoni përsëri pas pak.';
    public const NO_TIME = 'Asistenti nuk u përgjigj në kohë. Provoni përsëri.';
    public const EMPTY = 'Asistenti nuk dha përgjigje. Provoni ta shkruani pyetjen ndryshe.';
    public const REFUSED = 'Për këtë nuk mund t’ju ndihmoj. Pyetni për shkollën, orarin ose portalin.';
    public const OWN_WORK = 'Detyrën ose testin nuk mund ta bëj në vendin tuaj. Mund t’ju ndihmoj me afatin, me dorëzimin ose me pyetje për shkollën; për vetë detyrën pyetni mësimdhënësin e lëndës.';

    /**
     * @param list<string>                         $followUps
     * @param array{url: string, label: string}|null $link
     */
    private function __construct(
        public readonly string $outcome,
        public readonly int $status,
        public readonly string $text,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly ?string $model = null,
        public readonly array $followUps = [],
        public readonly ?array $link = null,
    ) {
    }

    public static function answered(string $text, int $inputTokens, int $outputTokens, ?string $model = null): self
    {
        return new self('answered', 200, $text, $inputTokens, $outputTokens, $model);
    }

    /** Answered by the portal itself, from its own data: no model, no tokens. */
    public static function portal(string $text): self
    {
        return new self('portal', 200, $text, 0, 0);
    }

    public static function refused(int $inputTokens, int $outputTokens, ?string $model = null, string $text = self::REFUSED): self
    {
        return new self('refused', 200, $text, $inputTokens, $outputTokens, $model);
    }

    public static function failed(int $status, string $message, int $inputTokens = 0, int $outputTokens = 0, ?string $model = null): self
    {
        return new self('failed', $status, $message, $inputTokens, $outputTokens, $model);
    }

    /** "Busy": with the wait the API asked for, when it said one (a rate limit's retry-after). */
    public static function busy(?int $retryAfter = null): self
    {
        $message = $retryAfter !== null && $retryAfter > 0 && $retryAfter <= 120
            ? 'Asistenti është i zënë. Provoni përsëri pas ' . $retryAfter . ' sekondash.'
            : self::BUSY;

        return self::failed(503, $message);
    }

    /**
     * The same reply with what the panel shows besides it: questions to try
     * next and a link; and, when given, other text or tokens.
     *
     * @param list<string>                         $followUps
     * @param array{url: string, label: string}|null $link
     */
    public function with(array $followUps, ?array $link = null, ?string $text = null, ?int $inputTokens = null, ?int $outputTokens = null): self
    {
        return new self($this->outcome, $this->status, $text ?? $this->text, $inputTokens ?? $this->inputTokens,
            $outputTokens ?? $this->outputTokens, $this->model, array_values($followUps), $link);
    }

    /** @return array{status: int, reply?: string, error?: string, follow_ups?: list<string>, link?: array{url: string, label: string}} what the panel receives */
    public function toArray(): array
    {
        $data = $this->outcome === 'failed'
            ? ['status' => $this->status, 'error' => $this->text]
            : ['status' => $this->status, 'reply' => $this->text];
        if ($this->followUps !== []) {
            $data['follow_ups'] = $this->followUps;
        }
        if ($this->link !== null && $this->outcome !== 'failed') {
            $data['link'] = $this->link;
        }

        return $data;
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
