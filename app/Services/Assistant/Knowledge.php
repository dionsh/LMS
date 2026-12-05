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
 * What the model knows before anyone asks (T25, T28), in three parts after
 * its instructions (instructions.md):
 *
 *   SCHOOL     the school's details as the public site shows them, the year
 *              and its terms, the classes of each shift; the bell times, the
 *              programmes, the published answers and the school's own texts
 *              when the question touches them;
 *   EDUCATION  the education system of Kosovo (education-kosovo.md): its
 *              glossary always, each other section on its topic;
 *   PORTAL     how the portal works (portal-guide.md): the reader's own part
 *              always, the others on their topic.
 *
 * Sending only what a question touches keeps a request well inside Groq's
 * free tokens per minute, as EnergyFlow does. A provider that caches the
 * prompt (Anthropic) gets all of it every time instead, so its cache holds.
 *
 * It holds no names: the principal's and the teachers' come only with a
 * signed-in reader's context (Context).
 */
final class Knowledge
{
    /** The longest texts of the school taken in whole; longer ones are cut. */
    private const ABOUT_CHARACTERS = 2500;
    private const MESSAGE_CHARACTERS = 1200;

    /** EDUCATION's sections after the glossary, and the words (lowercase, without diacritics) that bring each in. */
    private const EDUCATION = [
        'Sistemi arsimor në Kosovë' => ['sistem', 'arsim', 'nivel', 'gjimnaz', 'profesional', 'ministri', 'mash', 'dka', 'drejtim',
            'shkolla e mesme', 'shkollat', 'fillor', 'kurrikul', 'korniz', 'inspektor', 'ligj'],
        'Viti shkollor, gjysmëvjetorët dhe pushimet' => ['gjysmevjetor', 'semest', 'vit shkollor', 'viti shkollor', 'vitit shkollor',
            'pushim', 'kalendar', 'dimer', 'pranver', 'vjesht', 'veror', 'fest', 'fillon shkolla', 'mbaron shkolla', 'fund te vitit', 'fundi i vitit'],
        'Notat dhe vlerësimi' => ['not', 'mesatar', 'vleresim', 'sukses', 'formues', 'formativ', 'permbledhes', 'riprovim', 'perserit',
            'ngel', 'plotesues', 'kalim', 'kaloj', 'kalon', 'pike', 'perqind', 'gjysmevjetor', 'ankes'],
        'Matura shtetërore' => ['matur', 'shteteror', 'ekosov', 'klasa e 12', 'klasen e 12', 'klases se 12', 'universitet',
            'fakultet', 'studim', 'pragu', 'lende zgjedhore', 'lenden zgjedhore'],
        'Testi i Arritshmërisë dhe regjistrimi në klasën e 10-të' => ['arritshm', 'klasa e 9', 'klases se 9', 'klasa e nente',
            'regjistrim', 'pranim', 'klasa e 10', 'klasen e 10', 'semimatur'],
        'Pas maturës: studimet' => ['universitet', 'fakultet', 'studim', 'student', 'bachelor', 'master', 'kolegj', 'pranim', 'konkurs',
            'karrier', 'profesion'],
        'Rolet dhe dokumentet në shkollë' => ['drejtor', 'kujdestar', 'pedagog', 'psikolog', 'keshill', 'prind', 'deftes', 'diplom',
            'certifikat', 'ditar', 'libri ame', 'munges', 'sjellj', 'arsyet'],
    ];

    /** PORTAL's sections (portal-guide.md), each brought in by its words; the reader's own always. */
    private const PORTAL = [
        'Llogaria dhe hyrja' => ['hyr', 'fjalekalim', 'llogari', 'perdorues', 'flete', 'fleta', 'regjistr', 'profil', 'email', 'harrova', 'harruar', 'dil '],
        'Nxënësi'            => ['nxenes', 'dorez', 'detyr', 'lendet', 'njoftim', 'lajmerim'],
        'Mësimdhënësi'       => ['mesimdhenes', 'publiko', 'ditari', 'rezultat', 'vleresim', 'test', 'kujdestari'],
        'Administratori'     => ['administrator', 'admin', 'fletet e hyrjes', 'orarin e klases', 'ndertues', 'statistik', 'cilesim'],
        'Faqja publike'      => ['ballin', 'lajme', 'rreth nesh', 'programet', 'pyetje te shpeshta', 'kontakt', 'staf', 'faqja'],
        'Notat'              => ['not', 'mesatar', 'pike'],
    ];

    /** The reader's own section of the portal guide. */
    private const OWN_PORTAL = ['student' => ['Nxënësi'], 'teacher' => ['Mësimdhënësi'], 'admin' => ['Administratori'], 'guest' => ['Faqja publike', 'Llogaria dhe hyrja']];

    /** Words of a question about time, which bring in the bell times. */
    private const TIME_WORDS = ['ora', 'ore', 'oren', 'orar', 'zile', 'fillon', 'mbaron', 'pushim', 'nderrim', 'ndrrim', 'paradite',
        'pasdite', 'tani', 'sot', 'neser', 'mesim', 'minuta', 'zgjat', 'kur '];

    /** Words that bring in the programmes, besides the subjects' names. */
    private const PROGRAMME_WORDS = ['lend', 'program', 'plan', 'kurrikul', 'jave', 'zgjedhor', 'drejtim', 'profil'];

    /** Words that bring in the school's own texts and the principal's word. */
    private const ABOUT_WORDS = ['rreth', 'histor', 'themel', 'vizion', 'misio', 'vlera', 'drejtor', 'ofron', 'vecori', 'arritje',
        'pse ta zgjedh', 'pse te zgjedh', 'si eshte shkolla', 'per shkollen', 'tregom', 'prezant'];

    /**
     * @param string      $identity what the model is (Provider::identity()), for "Who are you?"
     * @param string      $topic    the question, with the one before it (a follow-up needs what that one needed)
     * @param string|null $role     who asks: student, teacher, admin, or null for a visitor
     * @param bool        $whole    everything, whatever the topic (a provider that caches the prompt)
     */
    public static function systemPrompt(string $identity = 'an AI language model', string $topic = '', ?string $role = null, bool $whole = false): string
    {
        $year = AcademicYear::current();
        $school = setting('school_name', 'Gjimnazi “Kuvendi i Arbërit”');
        $city = SchoolFacts::city();
        $t = Intents::normalize($topic);
        $about = static fn (array $words): bool => $whole || self::mentions($t, $words);

        $instructions = strtr((string) file_get_contents(__DIR__ . '/instructions.md'), [
            '{school}'   => $school,
            '{city}'     => $city !== '' ? $city . ', Kosovë' : 'Kosovë',
            '{identity}' => $identity,
            '{pages}'    => implode(', ', Pages::keys($role)),
        ]);

        $schoolParts = ["# Shkolla\n" . self::school($school, $about(self::ABOUT_WORDS)), "# Viti shkollor\n" . self::year($year)];
        if ($about(self::TIME_WORDS) || Context::namedClasses([$topic]) !== []) {
            $schoolParts[] = "# Ndërrimet dhe oraret e zileve\n" . self::bells($year);
        }
        $programmes = SchoolFacts::programmes($year);
        if ($about(self::PROGRAMME_WORDS) || self::mentions($t, self::subjectWords($programmes))) {
            $schoolParts[] = "# Programet (lëndët dhe orët në javë)\n" . self::programmes($programmes);
        }
        $faqs = self::faqs($whole ? null : $t);
        if ($faqs !== '') {
            $schoolParts[] = "# Pyetje të shpeshta\n" . $faqs;
        }

        $parts = [
            trim($instructions),
            "SCHOOL\n\n" . implode("\n\n", $schoolParts),
            "EDUCATION\n\n" . self::sections(__DIR__ . '/education-kosovo.md', ['Fjalorth'], self::EDUCATION, $t, $whole),
            "PORTAL\n\n" . self::sections(__DIR__ . '/portal-guide.md', self::OWN_PORTAL[in_array($role, ['student', 'teacher', 'admin'], true) ? $role : 'guest'], self::PORTAL, $t, $whole),
        ];

        return implode("\n\n", $parts) . "\n";
    }

    /** Does the topic (normalized) hold one of the words? */
    public static function mentions(string $normalizedTopic, array $words): bool
    {
        foreach ($words as $word) {
            if ($word !== '' && str_contains($normalizedTopic, $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The "## " sections of a knowledge file: those always sent, then those
     * the topic touches (or all of them), in the file's order.
     *
     * @param list<string>                $always
     * @param array<string, list<string>> $byTopic
     */
    private static function sections(string $file, array $always, array $byTopic, string $topic, bool $whole): string
    {
        $text = (string) file_get_contents($file);
        $text = preg_replace('/<!--.*?-->/s', '', $text) ?? $text;   // notes for whoever edits the file

        $chosen = [];
        foreach (preg_split('/^(?=## )/m', $text) ?: [] as $section) {
            $section = trim($section);
            if (!str_starts_with($section, '## ')) {
                continue;
            }
            $title = trim(substr(strtok($section, "\n"), 3));
            if ($whole || in_array($title, $always, true) || self::mentions($topic, $byTopic[$title] ?? [])) {
                $chosen[] = $section;
            }
        }

        return implode("\n\n", $chosen);
    }

    private static function school(string $name, bool $withTexts): string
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

        if ($withTexts) {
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
            $lines[] = '- Nga pikët te nota në këtë portal: 2 nga ' . $thresholds[0] . '%, 3 nga ' . $thresholds[1] . '%, 4 nga ' . $thresholds[2] . '%, 5 nga ' . $thresholds[3] . '%; nën ' . $thresholds[0] . '% nota 1.';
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

    /** @param list<array> $programmes SchoolFacts::programmes() */
    private static function programmes(array $programmes): string
    {
        $lines = [];
        foreach ($programmes as $programme) {
            $lines[] = '- Klasa ' . $programme['label'] . ($programme['shift'] !== null ? ' (' . $programme['shift'] . ')' : '')
                . ', ' . $programme['hours'] . ' orë në javë: '
                . implode(', ', array_map(static fn (array $s): string => $s['name'] . ' ' . $s['weekly_hours'], $programme['subjects']));
            foreach ($programme['electives'] as $elective) {
                $lines[] = '  Lëndë zgjedhore: ' . ($elective['name'] ?? '') . (isset($elective['fills_name']) ? ' në vend të ' . $elective['fills_name'] : '');
            }
        }

        return $lines !== [] ? implode("\n", $lines) : '- Plani mësimor ende nuk është caktuar.';
    }

    /** @return list<string> the subjects' names as a question writes them ("matematik", "gjuhe shqipe") */
    private static function subjectWords(array $programmes): array
    {
        $words = [];
        foreach ($programmes as $programme) {
            foreach ($programme['subjects'] as $subject) {
                $words[] = trim(Intents::normalize((string) $subject['name']));
            }
        }

        return array_values(array_unique(array_filter($words, static fn (string $w): bool => mb_strlen($w) >= 4)));
    }

    /** The published FAQs: all of them for $topic null, else those that share a word of five letters or more with it. */
    private static function faqs(?string $topic): string
    {
        $lines = [];
        foreach (Faq::published() as $faq) {
            $question = trim((string) $faq['question']);
            if ($topic !== null) {
                $words = array_filter(explode(' ', trim(Intents::normalize($question))), static fn (string $w): bool => mb_strlen($w) >= 5);
                if (!self::mentions($topic, $words)) {
                    continue;
                }
            }
            $lines[] = '- P: ' . $question . "\n  Përgjigje: " . PlainText::excerpt((string) $faq['answer'], 800);
        }

        return implode("\n", $lines);
    }
}
