<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\Format;

/**
 * The school's details as the public site shows them (Faqja e shkollës):
 * its name, contact details, social pages and the texts of Rreth nesh. A
 * field left empty is simply not shown on the site; nothing is put in its
 * place. Every save that changes something is logged with what changed.
 */
final class SchoolSettings
{
    /**
     * key => [label, longest, kind]; kind: text, year, phone, email, url,
     * textarea, figure. The groups are the form's sections.
     */
    public const GROUPS = [
        'Shkolla' => [
            'school_name'         => ['Emri i shkollës', 150, 'text'],
            'school_short_name'   => ['Emri i shkurtër', 80, 'text'],
            'school_tagline'      => ['Fjalia e shkollës', 200, 'text'],
            'school_founded_year' => ['Viti i themelimit', 4, 'year'],
            'principal_name'      => ['Drejtori i shkollës', 120, 'text'],
        ],
        // "Shkolla në numra" on Ballina and Rreth nesh: a figure set here is
        // shown as it is ("900+"); one left empty is counted from the data
        'Shkolla në numra' => [
            'figure_students' => ['Nxënës', 12, 'figure'],
            'figure_teachers' => ['Mësimdhënës', 12, 'figure'],
            'figure_classes'  => ['Klasa', 12, 'figure'],
            'figure_subjects' => ['Lëndë', 12, 'figure'],
        ],
        'Kontakti' => [
            'school_address' => ['Adresa', 200, 'text'],
            'school_city'    => ['Kodi postar dhe qyteti', 100, 'text'],
            'school_phone'   => ['Telefoni', 40, 'phone'],
            'school_email'   => ['Email-i', 190, 'email'],
            'school_map_url' => ['Lidhja e hartës', 500, 'url'],
            'facebook_url'   => ['Faqja në Facebook', 500, 'url'],
            'instagram_url'  => ['Faqja në Instagram', 500, 'url'],
        ],
        'Rreth nesh' => [
            'about_intro'       => ['Hyrja', 400, 'textarea'],
            'about_body'        => ['Teksti për shkollën', 10000, 'textarea'],
            'principal_message' => ['Fjala e drejtorit', 5000, 'textarea'],
        ],
    ];

    /** Where a field shows on the public site, said under it. */
    public const HINTS = [
        'school_short_name'   => 'Në logon e faqes, nën fjalën “Gjimnazi”.',
        'school_tagline'      => 'Një fjali për shkollën: në fund të çdo faqeje dhe si përshkrim kur faqja ndahet në rrjete.',
        'school_founded_year' => 'Te “Rreth nesh”, në hyrje, derisa të shkruani hyrjen tuaj.',
        'principal_name'      => 'Emri shfaqet vetëm për ata që kanë hyrë në portal.',
        'figure_students'     => 'P.sh. 900+.',
        'school_city'         => 'P.sh. 70000 Ferizaj.',
        'school_map_url'      => 'Lidhja “Shihni në hartë” te faqja Kontakti.',
        'about_intro'         => 'Fjalia e parë e “Rreth nesh”. Pa të, faqja e shkruan hyrjen nga të dhënat e shkollës.',
        'principal_message'   => 'Në Ballinë dhe te “Rreth nesh”. Emri i drejtorit shtohet vetëm për ata që kanë hyrë.',
    ];

    /** @return array<string, array{0: string, 1: int, 2: string}> every field, by key */
    public static function fields(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    /** @return array<string, string> the stored values, '' for one never set */
    public static function current(): array
    {
        $stored = Setting::all();
        $values = [];
        foreach (array_keys(self::fields()) as $key) {
            $values[$key] = (string) ($stored[$key] ?? '');
        }

        return $values;
    }

    /**
     * The form's values, trimmed, line breaks stored as "\n" (a browser sends
     * "\r\n", so the same text sent again is seen as unchanged), the e-mail in
     * lowercase.
     *
     * @return array<string, string>
     */
    public static function read(Request $request): array
    {
        $values = [];
        foreach (array_keys(self::fields()) as $key) {
            $values[$key] = str_replace(["\r\n", "\r"], "\n", $request->string($key));
        }
        $values['school_email'] = mb_strtolower($values['school_email']);

        return $values;
    }

    /** @return array<string, string> */
    public static function validate(array $values, int $thisYear): array
    {
        $v = new Validator($values);
        $v->required('school_name', 'Shkruani emrin e shkollës.');

        foreach (self::fields() as $key => [$label, $max, $kind]) {
            $value = $values[$key];
            $v->maxLength($key, $max, $label . ' mund të ketë deri në ' . Format::number($max) . ' karaktere.');

            if ($value === '') {
                continue;
            }

            match ($kind) {
                'year'  => $v->rule($key, preg_match('/^\d{4}$/', $value) === 1 && (int) $value >= 1800 && (int) $value <= $thisYear,
                                    'Shkruani vitin me katër shifra, nga 1800 deri në ' . $thisYear . '.'),
                'phone' => $v->rule($key, preg_match('/^\+?[0-9 ()\/-]{6,40}$/', $value) === 1,
                                    'Shkruani numrin me shifra, p.sh. +383 49 923 828.'),
                'email' => $v->email($key, 'Shkruani një adresë email të vlefshme.'),
                'url'   => $v->rule($key, self::isWebAddress($value),
                                    'Shkruani një adresë të plotë që fillon me https://'),
                'figure' => $v->rule($key, preg_match('/^\d[\d .]*\+?$/', $value) === 1,
                                    'Shkruani një numër, p.sh. 900 ose 900+.'),
                default => null,
            };
        }

        return $v->errors();
    }

    /**
     * Stores what changed; logs it once, naming the fields.
     *
     * @return list<string> the labels of the fields that changed
     */
    public static function save(array $values, int $adminId): array
    {
        $current = self::current();
        $changed = array_keys(array_filter($values, static fn (string $value, string $key): bool => $value !== $current[$key], ARRAY_FILTER_USE_BOTH));

        if ($changed === []) {
            return [];
        }

        $labels = array_map(static fn (string $key): string => self::fields()[$key][0], $changed);
        Database::transaction(static function () use ($values, $changed, $labels, $adminId): void {
            foreach ($changed as $key) {
                Setting::set($key, $values[$key]);
            }
            ActivityLog::record($adminId, 'settings.updated', mb_substr('Ndryshoi të dhënat e shkollës: ' . implode(', ', $labels) . '.', 0, 255), 'settings', null);
        });

        return $labels;
    }

    /** An http(s) address with a host. */
    public static function isWebAddress(string $value): bool
    {
        return preg_match('~^https?://[^\s<>"\']+$~i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true);
    }
}
