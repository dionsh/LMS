<?php

declare(strict_types=1);

namespace App\Services;

/**
 * The body of a news post (ARCHITECTURE §9.4), written in a small markup and
 * shown as HTML. Everything is escaped first, so no HTML typed into a post is
 * ever stored as markup or shown as such; only these are read from the text:
 *
 *   a blank line          a new paragraph (a single line break stays a break)
 *   ## Titull             a heading (### a smaller one; a single # counts as ##)
 *   - pikë  /  * pikë     a bulleted list        1. pikë   a numbered list
 *   > citim               a quotation
 *   **i trashë**          bold                   *i pjerrët*  /  _i pjerrët_   italic
 *   [teksti](https://…)   a link; a bare https://… address becomes one too
 *
 * Links are only ever http(s) (never javascript: or data:) and open in a new tab.
 */
final class PostFormatter
{
    /** A link written as [text](address), or a bare address. Only http(s). */
    private const LINK = '~\[([^\]\n]{1,300})\]\((https?://[^\s()<>"\']{1,2000})\)|(https?://[^\s<>"\']{1,2000})~iu';

    public static function toHtml(?string $markup): string
    {
        $html = '';

        foreach (self::blocks($markup) as [$type, $lines]) {
            $html .= match ($type) {
                'h2', 'h3' => '<' . $type . '>' . self::inline($lines[0]) . '</' . $type . '>',
                'ul', 'ol' => '<' . $type . '>' . implode('', array_map(static fn (string $item): string => '<li>' . self::inline($item) . '</li>', $lines)) . '</' . $type . '>',
                'quote'    => '<blockquote><p>' . implode('<br>', array_map(self::inline(...), $lines)) . '</p></blockquote>',
                default    => '<p>' . implode('<br>', array_map(self::inline(...), $lines)) . '</p>',
            };
        }

        return $html;
    }

    /**
     * The text without its markup, on one line: for summaries and for the
     * page's description. Plain text — escape it with e() like any other.
     */
    public static function toText(?string $markup): string
    {
        $parts = [];
        foreach (self::blocks($markup) as [, $lines]) {
            foreach ($lines as $line) {
                $parts[] = self::plainInline($line);
            }
        }

        return trim((string) preg_replace('/\s+/u', ' ', implode(' ', $parts)));
    }

    /** The beginning of the text without its markup, cut at a word ("…" when shortened). */
    public static function excerpt(?string $markup, int $max = 200): string
    {
        $text = self::toText($markup);

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $cut = mb_substr($text, 0, $max);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > (int) ($max * 0.6)) {
            $cut = mb_substr($cut, 0, $space);
        }

        return preg_replace('/[\s,.;:–-]+$/u', '', $cut) . '…';
    }

    /**
     * The text cut into blocks: headings, lists, quotations and paragraphs.
     *
     * @return list<array{0: string, 1: list<string>}> [type, its lines (list items, without their markers)]
     */
    private static function blocks(?string $markup): array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", (string) $markup));
        $blocks = [];
        $type = null;
        $current = [];

        $close = static function () use (&$blocks, &$type, &$current): void {
            if ($type !== null && $current !== []) {
                $blocks[] = [$type, $current];
            }
            $type = null;
            $current = [];
        };

        foreach ($lines as $line) {
            $text = trim($line);

            if ($text === '') {
                $close();
                continue;
            }

            if (preg_match('/^(#{1,3})\s+(.+)$/u', $text, $m) === 1) {
                $close();
                $blocks[] = [strlen($m[1]) === 3 ? 'h3' : 'h2', [trim($m[2], " #\t")]];
                continue;
            }

            [$lineType, $content] = match (true) {
                preg_match('/^[-*•]\s+(.+)$/u', $text, $m) === 1       => ['ul', $m[1]],
                preg_match('/^\d{1,3}[.)]\s+(.+)$/u', $text, $m) === 1 => ['ol', $m[1]],
                preg_match('/^>\s?(.*)$/u', $text, $m) === 1           => ['quote', $m[1]],
                default                                                => ['p', $text],
            };

            if ($lineType !== $type) {
                $close();
                $type = $lineType;
            }

            if ($lineType !== 'quote' || trim($content) !== '' || $current !== []) {
                $current[] = $content;
            }
        }
        $close();

        return $blocks;
    }

    /** One line: links pulled out first, the rest escaped, then bold and italic. */
    private static function inline(string $raw): string
    {
        $html = '';
        $offset = 0;

        if (preg_match_all(self::LINK, $raw, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            foreach ($matches as $match) {
                [$whole, $start] = $match[0];
                $html .= self::emphasis(e(substr($raw, $offset, $start - $offset)));

                if (isset($match[3]) && $match[3][1] !== -1) {
                    // A bare address: punctuation after it ends the sentence, not the link
                    [$url, $trail] = self::splitTrail($whole);
                    $html .= self::anchor($url, e($url)) . e($trail);
                } else {
                    $html .= self::anchor($match[2][0], self::emphasis(e($match[1][0])));
                }

                $offset = $start + strlen($whole);
            }
        }

        return $html . self::emphasis(e(substr($raw, $offset)));
    }

    /** **bold** and *italic* / _italic_, on text that is already escaped. */
    private static function emphasis(string $escaped): string
    {
        $escaped = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $escaped);
        $escaped = (string) preg_replace('/(?<![\w*])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![\w*])/u', '<em>$1</em>', $escaped);

        return (string) preg_replace('/(?<![\w])_(?=\S)(.+?)(?<=\S)_(?![\w])/u', '<em>$1</em>', $escaped);
    }

    private static function plainInline(string $raw): string
    {
        $text = (string) preg_replace('~\[([^\]\n]{1,300})\]\((https?://[^\s()<>"\']{1,2000})\)~iu', '$1', $raw);
        $text = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '$1', $text);
        $text = (string) preg_replace('/(?<![\w*])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![\w*])/u', '$1', $text);

        return (string) preg_replace('/(?<![\w])_(?=\S)(.+?)(?<=\S)_(?![\w])/u', '$1', $text);
    }

    private static function anchor(string $url, string $html): string
    {
        return '<a href="' . e($url) . '" rel="noopener noreferrer nofollow" target="_blank">' . $html . '</a>';
    }

    /** @return array{0: string, 1: string} the address and the punctuation after it */
    private static function splitTrail(string $url): array
    {
        $trail = '';
        while (preg_match('/[.,;:!?\]]$/u', $url) === 1
            || (str_ends_with($url, ')') && substr_count($url, '(') < substr_count($url, ')'))) {
            $trail = substr($url, -1) . $trail;
            $url = substr($url, 0, -1);
        }

        return [$url, $trail];
    }
}
