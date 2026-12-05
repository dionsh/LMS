<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use DateTimeImmutable;

/**
 * The questions people ask most, understood without a model (T28), as
 * EnergyFlow's assistant does: a greeting, thanks, what the assistant can
 * do, a question far from school, and the portal's own data — the lesson
 * now, a day's timetable, the bell times, homework, tests, marks, the terms,
 * the teachers, the school's contacts, where a page is. DataAnswers answers
 * them from the database: no model call, no cost, never a wrong time or mark.
 *
 * Deliberately narrow: a question that only looks like one of these is
 * better answered by the model than mis-answered by a keyword. "Why",
 * "how", "what is", "explain" and advice go to the model, with the same
 * data; when such a question also names data ("how can I raise my
 * average?"), the data answer waits behind the model as its fallback
 * ('defer').
 *
 * Questions are read lowercased and without diacritics (ë → e, ç → c), as
 * people often type them: "cka kemi neser", "kur fillon mesimi".
 */
final class Intents
{
    /**
     * A student's own work asked of the assistant: "ma zgjidh detyrën", "zgjidhe ekuacionin",
     * "më shkruaj esenë", "solve…". Declined by the portal itself: a model asked to solve an
     * exercise tends to solve it, whatever its instructions say. "Si ta shkruaj një ese?" asks
     * how, and goes to the model.
     */
    private const OWN_WORK_VERB = '/(?<![a-z])(?:(?:ma|me|na) (?:zgjidh|shkruaj|shkruani|bej|beni|llogarit)|zgjidhe|zgjidhni|zgjidhesh|zgjidhja|shkruaje|shkruajeni|beje|bejeni)(?![a-z])/';
    private const OWN_WORK_THING = ['detyr', 'ushtrim', 'ekuacion', ' ese', 'hartim', 'punim', 'referat', 'projekt', 'test'];
    private const OWN_WORK_ENGLISH = ['solve this', 'solve my', 'solve the', 'do my homework', 'do my assignment', 'write my essay', 'write an essay for me'];

    /** Answered from the portal's data (DataAnswers), and the only ones a follow-up ("Po nesër?") continues. */
    public const DATA = ['now', 'day', 'bells', 'homework', 'tests', 'marks', 'terms', 'contact', 'teachers', 'page'];

    /** Clearly not about school: refused before any model call. Matched at the start of a word. */
    private const OFF_TOPIC = ['futboll', 'basketboll', 'champions league', 'messi', 'ronaldo', 'real madrid', 'barcelona', 'netflix',
        'horoskop', 'recet', 'gatim', 'bitcoin', 'kripto', 'kazino', 'baste sportive', 'lotari', 'fortnite', 'minecraft',
        'kush fitoi', 'football', 'soccer', 'celebrit', 'recipe', 'horoscope', 'crypto', 'lottery', 'girlfriend', 'boyfriend', 'dating'];

    /** School words: a question with one of these is never refused as far from school. */
    private const SCHOOL = ['shkoll', 'mesim', 'nxenes', 'profesor', 'klas', 'orar', 'detyr', 'test', 'provim', 'matur', 'not',
        'gjysmevjetor', 'lend', 'universitet', 'fakultet', 'studim', 'portal', 'kujdestar', 'drejtor', 'edukat', 'arsim', 'school', 'exam'];

    private const GREETINGS = [' pershendetje', ' tung ', ' tungjatjeta', ' ckemi', " c'kemi", ' miredita', ' mirdita', ' miremengjes',
        ' mirmengjes', ' mirembrema', ' mirmbrema', ' hello', ' hi ', ' hey ', ' hej ', ' si je ', ' si jeni ', ' si jeni'];

    private const THANKS = [' faleminderit', ' flm', ' rrofsh', ' ju falemnderit', ' thank'];

    private const HELP = ['cka mund te besh', 'cfare mund te besh', 'cka di te besh', 'cfare di te besh', 'si mund te me ndihmosh',
        'si mund te me ndihmoni', 'per cka mund te', 'per cfare mund te', 'cka mund te te pyes', 'cfare mund te te pyes',
        'cka mund t ju pyes', 'what can you do', 'how can you help'];

    /** "Why", "how", "what is", "explain", advice: the model's questions. */
    private const FOR_MODEL_START = [' si ', ' pse ', ' per cfare ', ' per cka ', ' shpjego', ' cka eshte', ' cfare eshte', " c'eshte",
        ' ceshte', ' cka jane', ' cfare jane', ' cili eshte dallimi', ' a mund te me shpjegoni', ' a mund te me shpjegosh',
        ' what ', ' why ', ' how ', ' explain'];
    private const FOR_MODEL_ANY = [' pse ', 'shpjego', 'si funksionon', 'si llogarit', 'do te thote', 'dallim', 'keshill', 'si te pergat',
        'si mund', 'rekomand', 'sugjer', 'a duhet te', 'si ta permiresoj', 'si te permiresoj', 'si ta rris', 'a eshte mire'];

    private const NAVIGATE = [' hap ', ' hape ', ' hapni ', 'me dergo', 'shko te', 'shko tek', 'ku i shoh', 'ku e shoh', 'ku i gjej', 'ku e gjej',
        'ku gjenden', 'ku jane ', 'ku eshte faqja', 'ku mund t i shoh', "ku mund t'i shoh", 'ku mund ti shoh', 'ku i gjeni', 'ku i shihni'];

    /** Page key => the words that name it in a "where is / open" question (matched at the start of a word). */
    private const PAGE_WORDS = [
        'pyetjet'    => ['pyetje te shpeshta', 'pyetjet e shpeshta'],
        'rreth-nesh' => ['rreth nesh'],
        'klasat'     => ['ditari i notave', 'ditarin e notave', 'klasat'],
        'orari'      => ['orar'],
        'detyrat'    => ['detyr'],
        'vleresimet' => ['vleresim', 'testet', 'testin'],
        'notat'      => ['notat', 'noten', 'nota', 'mesatar'],
        'njoftimet'  => ['njoftim'],
        'lajmerimet' => ['lajmerim'],
        'profili'    => ['profil', 'fjalekalim'],
        'lendet'     => ['lendet', 'lende'],
        'kontakti'   => ['kontakt'],
        'programet'  => ['program'],
        'lajme'      => ['lajme', 'lajmet'],
        'stafi'      => ['staf'],
        'hyr'        => ['hyrja', 'hyrjen', 'hyr '],
        'paneli'     => ['panel'],
        'ballina'    => ['ballin'],
    ];

    /** About the reader themself ("my", "I have", "how many"), as whole words. */
    private const MINE = [' ime ', ' im ', ' mia ', ' mia', ' tim ', ' time ', ' tona ', ' tone ', ' tona', ' jone ', ' kam ', ' kemi ',
        ' me ', ' mua ', ' na ', ' sa ', ' cilat ', ' cila '];

    private const ORDINALS = ['pare' => 1, 'dyte' => 2, 'trete' => 3, 'katert' => 4, 'peste' => 5, 'gjashte' => 6, 'shtate' => 7, 'tete' => 8];

    private const WEEKDAYS = ['hene' => 1, 'henen' => 1, 'marte' => 2, 'marten' => 2, 'merkure' => 3, 'merkuren' => 3, 'enjte' => 4,
        'enjten' => 4, 'premte' => 5, 'premten' => 5, 'shtune' => 6, 'shtunen' => 6, 'diel' => 7, 'diele' => 7, 'dielen' => 7];

    /**
     * What a question asks, when it is one of these; null for the model.
     *
     * @param array|null $previous the conversation's last intent, for a follow-up such as "Po nesër?"
     * @return array{name: string, defer?: bool, day?: ?int, date?: ?string, relative?: ?string, period?: ?int,
     *               class?: ?array{0: int, 1: int}, page?: string}|null
     */
    public static function detect(string $question, DateTimeImmutable $now, ?array $previous = null): ?array
    {
        $m = self::normalize($question);
        $words = count(preg_split('/\s+/u', trim($m)) ?: []);
        $has = static fn (array $needles): bool => self::contains($m, $needles);

        if (self::startsWord($m, self::OFF_TOPIC) && !self::contains($m, self::SCHOOL)) {
            return ['name' => 'off_topic'];
        }
        if ($words <= 4 && $has(self::GREETINGS)) {
            return ['name' => 'greeting'];
        }
        if ($words <= 6 && $has(self::THANKS)) {
            return ['name' => 'thanks'];
        }
        if ($has(self::HELP) || in_array(trim($m), ['ndihme', 'ndihm', 'help'], true)) {
            return ['name' => 'help'];
        }
        if (self::ownWork($question)) {
            return ['name' => 'own_work'];
        }

        $intent = self::data($m, $question, $now) ?? self::followUp($m, $words, $question, $now, $previous);
        if ($intent === null) {
            return null;
        }
        if (self::forModel($m)) {
            // "Where is…" in a how-question is the portal guide's; the rest is the model's, the data behind it
            return $intent['name'] === 'page' ? null : $intent + ['defer' => true];
        }

        return $intent;
    }

    /** A student's own work asked of the assistant: solving an exercise ("2x + 3 = 7" counts), writing an essay. */
    public static function ownWork(string $question): bool
    {
        $m = self::normalize($question);
        if (self::contains($m, self::OWN_WORK_ENGLISH)) {
            return true;
        }

        return !str_starts_with($m, ' si ') && preg_match(self::OWN_WORK_VERB, $m) === 1
            && (self::contains($m, self::OWN_WORK_THING) || str_contains($question, '='));
    }

    /** Does a question name school, education or the portal? Then the model may not call it out of scope. */
    public static function inScope(string $question): bool
    {
        return self::contains(self::normalize($question), self::SCHOOL);
    }

    /** "Why", "how", "what is", "explain", advice. */
    public static function forModel(string $normalized): bool
    {
        foreach (self::FOR_MODEL_START as $start) {
            if (str_starts_with($normalized, $start)) {
                return true;
            }
        }

        return self::contains($normalized, self::FOR_MODEL_ANY);
    }

    /** Lowercase, without diacritics or punctuation (but with "-", "/", ":" and "'"), padded with spaces. */
    public static function normalize(string $text): string
    {
        $text = strtr(mb_strtolower($text), ['ë' => 'e', 'ç' => 'c', '’' => "'", '‘' => "'"]);
        $text = preg_replace("/[^\p{L}\p{N}\s\-\/:']+/u", ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return ' ' . trim($text) . ' ';
    }

    /**
     * The day a question names: today, tomorrow, the day after, or a weekday
     * (the next one, today included).
     *
     * @return array{day: int, date: string, relative: ?string}|null
     */
    public static function when(string $normalized, DateTimeImmutable $now): ?array
    {
        $today = $now->setTime(0, 0);
        if (preg_match('/(?<![a-z])(pasneser|neser|nesre|sot|sonte)(?![a-z])/', $normalized, $match)) {
            $date = match ($match[1]) {
                'pasneser'      => $today->modify('+2 days'),
                'neser', 'nesre' => $today->modify('+1 day'),
                default         => $today,
            };

            return ['day' => (int) $date->format('N'), 'date' => $date->format('Y-m-d'), 'relative' => in_array($match[1], ['sot', 'sonte'], true) ? 'sot' : ($match[1] === 'pasneser' ? 'pasnesër' : 'nesër')];
        }
        if (preg_match('/(?<![a-z])(' . implode('|', array_keys(self::WEEKDAYS)) . ')(?![a-z])/', $normalized, $match)) {
            $day = self::WEEKDAYS[$match[1]];
            $date = $today->modify('+' . (($day - (int) $today->format('N') + 7) % 7) . ' days');

            return ['day' => $day, 'date' => $date->format('Y-m-d'), 'relative' => null];
        }

        return null;
    }

    /** The period a question names ("ora e dytë", "orën 3", "ora e 2-të"), -1 for the last one, or null. */
    public static function period(string $normalized): ?int
    {
        if (preg_match('/(?<![a-z])or(?:a|en|es|e)\s+e\s+(' . implode('|', array_keys(self::ORDINALS)) . '|fundit)(?![a-z])/', $normalized, $match)) {
            return $match[1] === 'fundit' ? -1 : self::ORDINALS[$match[1]];
        }
        if (preg_match('/(?<![a-z])or(?:a|en|es|e)\s+(?:e\s+)?([1-9])(?:\s*-?\s*(?:te|re|t))?(?![\d:.])/', $normalized, $match)) {
            return (int) $match[1];
        }

        return null;
    }

    /** The intents that read the portal's data. */
    private static function data(string $m, string $question, DateTimeImmutable $now): ?array
    {
        $has = static fn (array $needles): bool => self::contains($m, $needles);
        $starts = static fn (array $needles): bool => self::startsWord($m, $needles);
        $classes = Context::namedClasses([$question]);
        $base = ['class' => $classes[0] ?? null];

        if ($has(self::NAVIGATE)) {
            foreach (self::PAGE_WORDS as $page => $needles) {
                if ($starts($needles)) {
                    return ['name' => 'page', 'page' => $page];
                }
            }
        }
        if ($starts(['nota', 'notat', 'noten', 'note ', 'notave', 'mesatar', 'sukses']) && $has(self::MINE)) {
            return ['name' => 'marks'];
        }
        if ($starts(['detyr']) && $has([' kam ', ' kemi ', ' me presin', ' na presin', ' duhet ', 'pa dorezuar', ' mbetur', ' cilat ', ' sa ',
            'per te dorezuar', ' te reja', ' ka per ', ' afat'])) {
            return ['name' => 'homework'];
        }
        if ($starts(['test', 'vleresim', 'provim', 'kontrollim']) && !$has(['matur', 'arritshm', 'pranues'])
            && $has([' kur ', ' cilat ', ' kam ', ' kemi ', 'ardhsh', 'radhes', ' sa ', ' te reja', 'planifik'])) {
            return ['name' => 'tests'];
        }
        if ($has(['gjysmevjetor', 'vit shkollor', 'viti shkollor', 'vitit shkollor'])
            && $has([' kur ', 'fillon', 'mbaron', 'perfundon', ' data', ' datat', 'sa zgjat', 'deri kur', 'deri me'])) {
            return ['name' => 'terms'];
        }
        if ($has(['telefon', 'numri i shkolles', 'numrin e shkolles', 'email', 'e-mail', 'adresa', 'adresen', 'ku ndodhet shkolla',
            'ku gjendet shkolla', 'ku eshte shkolla', 'lokacion', 'kontaktoj shkollen', 'kontakti i shkolles'])) {
            return ['name' => 'contact'];
        }
        if ($has([' kush ', ' cili ', ' cila ']) && $has([' jep ', ' na jep', ' me jep', 'kujdestar', 'mesimdhenes', 'profesor'])) {
            return ['name' => 'teachers'] + $base;
        }

        $when = self::when($m, $now);
        $period = self::period($m);
        if ($has([' tani', 'ora e radhes', 'oren e radhes', 'ora tjeter', 'oren tjeter', 'ora e ardhshme', 'ora qe vjen', 'ora pasuese',
            'po zhvillohet']) && $has([' ore', ' ora', ' oren', 'mesim', ' kemi', ' kam ', ' ka ', ' lend', 'zhvillohet'])) {
            return ['name' => 'now'] + $base;
        }
        if (!$has(['dimer', 'pranver', 'vjesht', 'veror', 'festa', 'pushimet'])
            && (($has(['fillon', 'mbaron', 'perfundon', ' nis ', ' nisin ']) && $has(['mesim', ' ora ', ' oren ', ' ndrrim', ' nderrim', ' paradite', ' pasdite']))
                || $has(['zile', 'pushim i madh', 'pushimi i madh', 'pushimi i vogel', 'sa zgjat ora', 'sa zgjat nje ore', 'sa minuta zgjat']))) {
            return ['name' => 'bells', 'period' => $period] + $base;
        }
        $asks = $has([' cka ', ' cfare ', ' cila ', ' cilat ', ' sa ', ' kemi ', ' kam ', ' ka ', ' ku kam ', ' a ka ', ' a kemi ', ' a kam ']);
        if (($starts(['orar']) && !$has(['orari i zileve', 'oraret e zileve'])) || ($asks && ($when !== null || $period !== null || $classes !== []))) {
            return ['name' => 'day', 'day' => $when['day'] ?? null, 'date' => $when['date'] ?? null, 'relative' => $when['relative'] ?? null,
                'period' => $period] + $base;
        }

        return null;
    }

    /**
     * "Po nesër?", "Po XII-3?", "Ora e tretë?": the last timetable question
     * again, with only what changed. Short: up to three words, or six that
     * begin with "po", "dhe" or "edhe".
     */
    private static function followUp(string $m, int $words, string $question, DateTimeImmutable $now, ?array $previous): ?array
    {
        if ($previous === null || !in_array($previous['name'] ?? '', ['day', 'now', 'bells'], true)) {
            return null;
        }
        $continues = preg_match('/^ (po|dhe|edhe) /', $m) === 1;
        if ($words > ($continues ? 6 : 3)) {
            return null;
        }
        $when = self::when($m, $now);
        $period = self::period($m);
        $classes = Context::namedClasses([$question]);
        if ($when === null && $period === null && $classes === []) {
            return null;
        }

        $intent = $previous;
        unset($intent['defer']);
        if ($when !== null) {
            // "Now" asked again for another day is that day's timetable; the bells are the same every day
            $intent['name'] = $previous['name'] === 'now' ? 'day' : $previous['name'];
            $intent['day'] = $when['day'];
            $intent['date'] = $when['date'];
            $intent['relative'] = $when['relative'];
        }
        if ($period !== null) {
            $intent['period'] = $period;
        }
        if ($classes !== []) {
            $intent['class'] = $classes[0];
        }

        return $intent;
    }

    private static function contains(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** Like contains(), but each needle must begin a word ("not" in "notat", not in "dinoti"). */
    private static function startsWord(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote(trim($needle), '/') . '/u', $haystack)) {
                return true;
            }
        }

        return false;
    }
}
