<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Addresses made from words, without diacritics: a news post's title becomes
 * its address (/lajme/dy-nxenes-fitojne-hackathonin-kombetar), a person's
 * name their username. Albanian letters lose their marks (ë → e, ç → c), and
 * so do the letters of neighbouring languages that turn up in names.
 */
final class Slugger
{
    private const TRANSLITERATION = [
        'ë' => 'e', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'â' => 'a',
        'ä' => 'a', 'ö' => 'o', 'ó' => 'o', 'ü' => 'u', 'ú' => 'u', 'í' => 'i', 'ı' => 'i', 'ş' => 's',
        'š' => 's', 'ğ' => 'g', 'ć' => 'c', 'č' => 'c', 'đ' => 'dj', 'ž' => 'z', 'ñ' => 'n',
    ];

    /** Lowercase, and the letters above without their marks; anything else is left as it is. */
    public static function ascii(string $value): string
    {
        return strtr(mb_strtolower(trim($value)), self::TRANSLITERATION);
    }

    /**
     * "Dy nxënës fitojnë Hackathonin Kombëtar!" → "dy-nxenes-fitojne-hackathonin-kombetar":
     * a–z, 0–9 and single hyphens, at most $max characters, cut at a word.
     * Empty when the text has no letter or digit that can be written so.
     */
    public static function slug(string $text, int $max = 120): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', self::ascii($text)), '-');

        if (strlen($slug) > $max) {
            $slug = substr($slug, 0, $max);
            $cut = strrpos($slug, '-');
            if ($cut !== false && $cut > intdiv($max, 2)) {
                $slug = substr($slug, 0, $cut);
            }
            $slug = rtrim($slug, '-');
        }

        return $slug;
    }

    /** $base itself, or $base-2, $base-3 … : the first one $taken() says is free. */
    public static function unique(string $base, callable $taken): string
    {
        $candidate = $base;
        for ($n = 2; $taken($candidate); $n++) {
            $candidate = $base . '-' . $n;
        }

        return $candidate;
    }
}
