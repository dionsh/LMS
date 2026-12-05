<?php

declare(strict_types=1);

namespace App\Services\Assistant;

/**
 * Reads the model's tagged answer (T28), the format instructions.md asks
 * for, as in EnergyFlow:
 *
 *   SCOPE: in
 *   SOURCES: school, data
 *   PAGE: orari
 *   FOLLOW_UPS: Po nesër? | Kur mbaron mësimi?
 *   ANSWER:
 *   …the answer…
 *
 * Plain lines, not JSON: an answer inside JSON is where models most often
 * break the format. A reply with no tags at all is taken whole as the answer.
 */
final class ModelOutput
{
    /** The longest follow-up question kept, and how many. */
    private const FOLLOW_UP_CHARACTERS = 120;
    private const FOLLOW_UPS = 3;

    /**
     * @return array{scope: string, sources: list<string>, page: ?string, follow_ups: list<string>, answer: string}
     */
    public static function parse(string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        $field = static fn (string $name): ?string => preg_match('/^[ \t*_]*' . $name . '[ \t*_]*:[ \t]*(.*)$/mi', $text, $m) ? trim($m[1], " \t*_") : null;
        $list = static function (?string $value, string $separator): array {
            if ($value === null) {
                return [];
            }
            $items = array_map(static fn (string $v): string => trim($v, " \t\"'`“”„*-"), explode($separator, $value));

            return array_values(array_filter($items, static fn (string $v): bool => $v !== '' && !in_array(mb_strtolower($v), ['none', 'null', 'asnjë', 'asnje'], true)));
        };

        if (preg_match('/^[ \t*_]*ANSWER[ \t*_]*:[ \t]*(.*)\z/msi', $text, $m)) {
            // A tag line the model put after the answer is not part of it
            $answer = trim(preg_replace('/^[ \t*_]*(SCOPE|SOURCES|PAGE|FOLLOW_UPS)[ \t*_]*:.*$/mi', '', $m[1]) ?? $m[1]);
        } else {
            // No ANSWER line: the whole reply is the answer, unless it is only tags
            $answer = preg_match('/^[ \t*_]*(SCOPE|SOURCES|PAGE|FOLLOW_UPS)[ \t*_]*:/mi', $text) ? '' : $text;
        }

        $page = $field('PAGE');
        $followUps = [];
        foreach ($list($field('FOLLOW_UPS'), '|') as $question) {
            if (mb_strlen($question) <= self::FOLLOW_UP_CHARACTERS) {
                $followUps[] = $question;
            }
        }

        return [
            'scope'      => strtolower((string) $field('SCOPE')) === 'out' ? 'out' : 'in',
            'sources'    => array_map('strtolower', $list($field('SOURCES'), ',')),
            'page'       => $page !== null && preg_match('/^[a-z-]+$/', strtolower($page)) && strtolower($page) !== 'none' ? strtolower($page) : null,
            'follow_ups' => array_slice(array_values(array_unique($followUps)), 0, self::FOLLOW_UPS),
            'answer'     => $answer,
        ];
    }
}
