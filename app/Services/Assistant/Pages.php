<?php

declare(strict_types=1);

namespace App\Services\Assistant;

/**
 * The portal's pages an answer may lead to (T28): a short key the model
 * names (PAGE: orari), turned here into the reader's own page (a student's
 * /nxenesi/orari, a teacher's /mesimdhenesi/orari) and the link's text.
 *
 * Only these pages, and only those the reader may open: a key the model
 * makes up, or one of another role, gives no link at all. So a link in an
 * answer can never lead outside the portal or to a page that answers 403.
 */
final class Pages
{
    /** key => [the page's name, the link's text, path by who reads ('guest' for a visitor)] */
    private const PAGES = [
        'ballina'    => ['Ballina', 'Hap Ballinën', ['guest' => '/', 'student' => '/', 'teacher' => '/', 'admin' => '/']],
        'lajme'      => ['Lajme', 'Hap Lajmet', ['guest' => '/lajme', 'student' => '/lajme', 'teacher' => '/lajme', 'admin' => '/lajme']],
        'rreth-nesh' => ['Rreth nesh', 'Hap faqen “Rreth nesh”', ['guest' => '/rreth-nesh', 'student' => '/rreth-nesh', 'teacher' => '/rreth-nesh', 'admin' => '/rreth-nesh']],
        'programet'  => ['Programet', 'Hap Programet', ['guest' => '/programet', 'student' => '/programet', 'teacher' => '/programet', 'admin' => '/programet']],
        'pyetjet'    => ['Pyetje të shpeshta', 'Hap Pyetjet e shpeshta', ['guest' => '/pyetje-te-shpeshta', 'student' => '/pyetje-te-shpeshta', 'teacher' => '/pyetje-te-shpeshta', 'admin' => '/pyetje-te-shpeshta']],
        'kontakti'   => ['Kontakti', 'Hap Kontaktin', ['guest' => '/kontakti', 'student' => '/kontakti', 'teacher' => '/kontakti', 'admin' => '/kontakti']],
        'hyr'        => ['Hyr', 'Hyr në portal', ['guest' => '/hyr']],
        'stafi'      => ['Stafi', 'Hap Stafin', ['student' => '/stafi', 'teacher' => '/stafi', 'admin' => '/stafi']],
        'paneli'     => ['Paneli', 'Hap Panelin', ['student' => '/nxenesi', 'teacher' => '/mesimdhenesi', 'admin' => '/admin']],
        'orari'      => ['Orari', 'Hap Orarin', ['student' => '/nxenesi/orari', 'teacher' => '/mesimdhenesi/orari', 'admin' => '/admin/orari']],
        'detyrat'    => ['Detyrat', 'Hap Detyrat', ['student' => '/nxenesi/detyrat', 'teacher' => '/mesimdhenesi/detyrat', 'admin' => '/admin/detyrat']],
        'vleresimet' => ['Vlerësimet', 'Hap Vlerësimet', ['student' => '/nxenesi/vleresimet', 'teacher' => '/mesimdhenesi/vleresimet']],
        'notat'      => ['Notat', 'Hap Notat', ['student' => '/nxenesi/notat', 'admin' => '/admin/notat']],
        'lendet'     => ['Lëndët', 'Hap Lëndët', ['student' => '/nxenesi/lendet', 'admin' => '/admin/lendet']],
        'klasat'     => ['Klasat', 'Hap Klasat', ['teacher' => '/mesimdhenesi/klasat', 'admin' => '/admin/klasat']],
        'njoftimet'  => ['Njoftimet', 'Hap Njoftimet', ['student' => '/nxenesi/njoftimet', 'teacher' => '/mesimdhenesi/njoftimet', 'admin' => '/admin/njoftimet']],
        'lajmerimet' => ['Lajmërimet', 'Hap Lajmërimet', ['student' => '/lajmerimet', 'teacher' => '/lajmerimet', 'admin' => '/lajmerimet']],
        'profili'    => ['Profili', 'Hap Profilin', ['student' => '/profili', 'teacher' => '/profili', 'admin' => '/profili']],
    ];

    /** @return list<string> the keys this reader's answers may name, for the model's instructions */
    public static function keys(?string $role): array
    {
        $who = self::who($role);

        return array_keys(array_filter(self::PAGES, static fn (array $page): bool => isset($page[2][$who])));
    }

    /**
     * The link for a key, or null when there is no such page for this reader.
     *
     * @return array{url: string, label: string}|null
     */
    public static function link(?string $key, ?string $role): ?array
    {
        $key = strtolower(trim((string) $key));
        $page = self::PAGES[$key] ?? null;
        $path = $page[2][self::who($role)] ?? null;

        return $path === null ? null : ['url' => url($path), 'label' => $page[1]];
    }

    /** The page's name as its menu shows it ("Orari"), for any key; '' for none. */
    public static function name(string $key): string
    {
        return self::PAGES[$key][0] ?? '';
    }

    private static function who(?string $role): string
    {
        return in_array($role, ['student', 'teacher', 'admin'], true) ? $role : 'guest';
    }
}
