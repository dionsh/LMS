<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\AcademicYear;
use App\Models\Faq;
use App\Models\LessonPeriod;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Services\SchoolFacts;
use App\Support\Format;
use App\Support\Labels;
use App\Support\PlainText;

/**
 * What the assistant knows before anyone asks (T25): how it answers
 * (instructions.md), the school's details as the public site shows them,
 * the year and its terms, the classes and their shifts, the bell times, the
 * programmes, the published questions and answers, and how the portal works
 * (portal-guide.md).
 *
 * It is the same for every reader, so the API caches it, and it holds no
 * names: the principal's and the teachers' come only with a signed-in
 * reader's context (Context).
 */
final class Knowledge
{
    /** The longest texts of the school taken in whole; longer ones are cut. */
    private const ABOUT_CHARACTERS = 2500;
    private const MESSAGE_CHARACTERS = 1200;

    /** @param string $identity what the model is (Provider::identity()), for "Who are you?" */
    public static function systemPrompt(string $identity = 'an AI language model'): string
    {
        $year = AcademicYear::current();
        $school = setting('school_name', 'Gjimnazi “Kuvendi i Arbërit”');
        $city = SchoolFacts::city();

        $instructions = strtr((string) file_get_contents(__DIR__ . '/instructions.md'), [
            '{school}' => $school,
            '{city}'   => $city !== '' ? $city . ', Kosovë' : 'Kosovë',
            '{identity}' => $identity,
        ]);

        $parts = [
            trim($instructions),
            "# Shkolla\n" . self::school($school),
            "# Viti shkollor\n" . self::year($year),
            "# Ndërrimet dhe oraret e zileve\n" . self::bells($year),
            "# Programet (lëndët dhe orët në javë)\n" . self::programmes($year),
            "# Pyetje të shpeshta\n" . self::faqs(),
            "# Si punon portali\n" . trim((string) file_get_contents(__DIR__ . '/portal-guide.md')),
        ];

        return implode("\n\n", $parts) . "\n";
    }

    private static function school(string $name): string
    {
        $lines = ['- Emri: ' . $name];
        $facts = [
            'Adresa'            => trim(setting('school_address') . ', ' . setting('school_city'), ', '),
            'Telefoni'          => setting('school_phone'),
            'Email-i'           => setting('school_email'),
            'Viti i themelimit' => setting('school_founded_year'),
            'Fjalia e shkollës' => setting('school_tagline'),
            'Harta'             => setting('school_map_url'),
            'Facebook'          => setting('facebook_url'),
            'Instagram'         => setting('instagram_url'),
        ];
        foreach ($facts as $label => $value) {
            if (trim($value) !== '') {
                $lines[] = "- {$label}: {$value}";
            }
        }

        $numbers = SchoolFacts::numbers(AcademicYear::current());
        if ($numbers !== []) {
            $lines[] = '- Shkolla në numra (si në Ballinë): ' . implode(', ', array_map(static fn (array $n): string => $n[1] . ' ' . mb_strtolower($n[0]), $numbers));
        }

        foreach (['about_intro' => 'Hyrja e “Rreth nesh”', 'about_body' => 'Teksti i shkollës'] as $key => $label) {
            $text = trim(setting($key));
            if ($text !== '') {
                $lines[] = "- {$label}: " . PlainText::excerpt($text, self::ABOUT_CHARACTERS);
            }
        }
        $message = trim(setting('principal_message'));
        if ($message !== '') {
            $lines[] = '- Fjala e drejtorit (pa emrin): ' . PlainText::excerpt($message, self::MESSAGE_CHARACTERS);
        }

        return implode("\n", $lines);
    }

    private static function year(?array $year): string
    {
        if ($year === null) {
            return '- Viti shkollor ende nuk është caktuar.';
        }

        $lines = ['- Viti shkollor ' . $year['name']];
        foreach (Term::forYear((int) $year['id']) as $term) {
            $lines[] = '- ' . $term['name'] . ': ' . Format::date($term['starts_on']) . ' – ' . Format::date($term['ends_on']);
        }

        $byShift = [];
        foreach (SchoolClass::withShifts((int) $year['id']) as $class) {
            $byShift[(int) $class['shift']][] = Format::classLabel((int) $class['grade_level'], (int) $class['section']);
        }
        ksort($byShift);
        foreach ($byShift as $shift => $classes) {
            $lines[] = '- Klasat e ndërrimit ' . Labels::shift($shift, true) . ': ' . implode(', ', $classes);
        }

        $thresholds = array_map('intval', array_filter(explode(',', setting('grade_thresholds', '50,65,80,90')), 'is_numeric'));
        if (count($thresholds) === 4) {
            $lines[] = '- Nga pikët te nota: 2 nga ' . $thresholds[0] . '%, 3 nga ' . $thresholds[1] . '%, 4 nga ' . $thresholds[2] . '%, 5 nga ' . $thresholds[3] . '%; nën ' . $thresholds[0] . '% nota 1.';
        }
        $lines[] = '- Një skedar i ngarkuar mund të ketë deri në ' . (int) setting('upload_max_mb', '10') . ' MB.';

        return implode("\n", $lines);
    }

    private static function bells(?array $year): string
    {
        $lines = [];
        foreach (SchoolFacts::shifts($year) as $shift) {
            $lines[] = '- ' . $shift['label'] . ' (' . $shift['from'] . '–' . $shift['to'] . ', ' . $shift['lessons'] . ' orë në ditë): '
                . implode(', ', array_map(static fn (array $g): string => 'klasat ' . $g['label'] . ' (' . $g['classes'] . ')', $shift['grades']));
            $periods = LessonPeriod::forShift((int) $shift['shift']);
            $lines[] = '  ' . implode('; ', array_map(
                static fn (array $p): string => 'ora ' . $p['number'] . ' ' . $p['starts_at'] . '–' . $p['ends_at'],
                $periods
            ));
        }

        return $lines !== [] ? implode("\n", $lines) : '- Oraret e zileve ende nuk janë caktuar.';
    }

    private static function programmes(?array $year): string
    {
        $lines = [];
        foreach (SchoolFacts::programmes($year) as $programme) {
            $lines[] = '- Klasa ' . $programme['label'] . ($programme['shift'] !== null ? ' (' . $programme['shift'] . ')' : '')
                . ', ' . $programme['hours'] . ' orë në javë: '
                . implode(', ', array_map(static fn (array $s): string => $s['name'] . ' ' . $s['weekly_hours'], $programme['subjects']));
            foreach ($programme['electives'] as $elective) {
                $lines[] = '  Lëndë zgjedhore: ' . ($elective['name'] ?? '') . (isset($elective['fills_name']) ? ' në vend të ' . $elective['fills_name'] : '');
            }
        }

        return $lines !== [] ? implode("\n", $lines) : '- Plani mësimor ende nuk është caktuar.';
    }

    private static function faqs(): string
    {
        $lines = [];
        foreach (Faq::published() as $faq) {
            $lines[] = '- P: ' . trim((string) $faq['question']) . "\n  Përgjigje: " . PlainText::excerpt((string) $faq['answer'], 800);
        }

        return $lines !== [] ? implode("\n", $lines) : '- Nuk ka pyetje të publikuara.';
    }
}
