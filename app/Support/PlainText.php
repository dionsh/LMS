<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Text typed into a textarea (an assignment's description, a teacher's
 * feedback), shown as HTML. Everything is escaped; the only things read from
 * the text are paragraphs (a blank line), line breaks and http(s) links.
 * Nothing else is ever interpreted, so no HTML can be smuggled in.
 */
final class PlainText
{
    public static function toHtml(?string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $text));

        if ($text === '') {
            return '';
        }

        $html = '';
        foreach (preg_split('/\n[ \t]*\n\s*/', $text) ?: [] as $paragraph) {
            $html .= '<p>' . self::linkify(trim($paragraph)) . '</p>';
        }

        return $html;
    }

    /** Escapes the text and turns http(s) addresses into links that open in a new tab. */
    private static function linkify(string $raw): string
    {
        $parts = preg_split('~(https?://[^\s<>"\']+)~iu', $raw, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $html = '';

        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $html .= nl2br(e($part), false);
                continue;
            }

            // Punctuation after an address ends the sentence, not the link: "… https://x.com/a)."
            $trail = '';
            while (preg_match('/[.,;:!?\]]$/u', $part) === 1
                || (str_ends_with($part, ')') && substr_count($part, '(') < substr_count($part, ')'))) {
                $trail = substr($part, -1) . $trail;
                $part = substr($part, 0, -1);
            }

            $html .= '<a href="' . e($part) . '" rel="noopener noreferrer nofollow" target="_blank">' . e($part) . '</a>' . e($trail);
        }

        return $html;
    }
}
