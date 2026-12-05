<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\Grade;
use App\Models\LessonPeriod;
use App\Models\ScheduleEntry;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Models\TermGrade;
use App\Services\GradeBook;
use App\Services\SchoolFacts;
use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\Labels;
use App\Support\Timetable;
use DateTimeImmutable;

/**
 * The assistant's own answers (T28), from the same models the portal's pages
 * use, so a time or a mark in the chat is the one on the page. No model is
 * asked: nothing leaves the server, nothing is paid for, and these answers
 * work while the model is busy or its key is refused.
 *
 * A reader learns here what their own pages show them: a visitor a class's
 * lessons and the bell times, never a name; a student their own homework,
 * tests and marks; a teacher their own week.
 *
 * @phpstan-type Answer array{text: string, follow_ups: list<string>, page: ?string}
 */
final class DataAnswers
{
    private const ORDINALS = [1 => 'e parë', 2 => 'e dytë', 3 => 'e tretë', 4 => 'e katërt', 5 => 'e pestë',
                              6 => 'e gjashtë', 7 => 'e shtatë', 8 => 'e tetë', 9 => 'e nëntë'];

    /** Homework, tests and lessons listed in one answer at most. */
    private const ITEMS = 6;

    private readonly ?array $year;
    private readonly ?string $role;

    public function __construct(private readonly ?array $user, private readonly DateTimeImmutable $now)
    {
        $this->year = AcademicYear::current();
        $this->role = $user['role'] ?? null;
    }

    /** @return Answer|null null when the portal has nothing to say here: the model then answers */
    public function answer(array $intent, string $question): ?array
    {
        return match ($intent['name']) {
            'off_topic' => $this->reply('Mund t’ju ndihmoj vetëm me pyetje për shkollën, për mësimin dhe sistemin shkollor, si dhe për portalin.'),
            'greeting'  => $this->greeting(),
            'thanks'    => $this->reply('S’ka përse. Nëse keni pyetje tjetër, jam këtu.'),
            'help'      => $this->help(),
            'own_work'  => $this->reply(Reply::OWN_WORK, $this->role === 'student' ? 'detyrat' : null, $this->role === 'student'
                ? ['Cilat detyra më presin?', 'Si dorëzohet një detyrë?', 'Si të përgatitem për një test?']
                : ['Si të përgatitem për një test?', 'Çka është matura shtetërore?', 'Kur fillon mësimi?']),
            'now'       => $this->now($intent),
            'day'       => $this->day($intent),
            'bells'     => $this->bells($intent),
            'homework'  => $this->homework(),
            'tests'     => $this->tests(),
            'marks'     => $this->marks($question),
            'terms'     => $this->terms(),
            'contact'   => $this->contact(),
            'teachers'  => $this->teachers($intent, $question),
            'page'      => $this->page((string) ($intent['page'] ?? '')),
            default     => null,
        };
    }

    /** @return list<string> questions to try next, for this reader */
    public function defaultFollowUps(): array
    {
        return match ($this->role) {
            'student' => ['Çfarë kam sot?', 'Cilat detyra më presin?', 'Çka është matura shtetërore?'],
            'teacher' => ['Ku kam orë nesër?', 'Kur mbaron gjysmëvjetori?', 'Çka është matura shtetërore?'],
            'admin'   => ['Kur mbaron gjysmëvjetori?', 'Kur fillon mësimi?', 'Çka është matura shtetërore?'],
            default   => ['Çfarë ka XII-1 sot?', 'Kur fillon mësimi?', 'Çka është gjysmëvjetori?'],
        };
    }

    /** @return list<string> questions the portal answers by itself: offered when the model cannot answer */
    public function dataFollowUps(): array
    {
        return match ($this->role) {
            'student' => ['Çfarë kam sot?', 'Cilat detyra më presin?', 'Sa është mesatarja ime?'],
            'teacher' => ['Ku kam orë nesër?', 'Kur fillon mësimi?', 'Kur mbaron gjysmëvjetori?'],
            'admin'   => ['Kur fillon mësimi?', 'Kur mbaron gjysmëvjetori?', 'Numri i telefonit të shkollës?'],
            default   => ['Çfarë ka XII-1 sot?', 'Kur fillon mësimi?', 'Numri i telefonit të shkollës?'],
        };
    }

    // ---------------------------------------------------------------- conversation

    private function greeting(): array
    {
        $name = $this->user !== null ? ', ' . $this->user['first_name'] : '';
        $what = match ($this->role) {
            'student' => 'me orarin, detyrat, testet dhe notat tuaja',
            'teacher' => 'me orarin tuaj dhe të klasave',
            'admin'   => 'me orarin e klasave dhe me portalin',
            default   => 'me orarin e klasave dhe oraret e zileve',
        };

        return $this->reply('Përshëndetje' . $name . '. Jam asistenti i shkollës. Mund t’ju ndihmoj ' . $what
            . ', me pyetje për shkollën dhe për sistemin shkollor (gjysmëvjetori, notat, matura) dhe me përdorimin e portalit.');
    }

    private function help(): array
    {
        $own = match ($this->role) {
            'student' => "- detyrat, testet dhe notat tuaja;\n",
            'teacher' => "- orët tuaja të javës;\n",
            default   => '',
        };

        return $this->reply("Ja për çfarë mund t’ju ndihmoj:\n"
            . "- orari: çfarë orë ka një klasë sot, nesër ose në një ditë, kur fillon dhe kur mbaron mësimi;\n"
            . $own
            . "- shkolla: adresa, kontakti, programet, viti shkollor dhe gjysmëvjetorët;\n"
            . "- sistemi shkollor në Kosovë: notat, riprovimi, matura shtetërore, Testi i Arritshmërisë, pranimi në universitet;\n"
            . "- portali: hyrja, dorëzimi i detyrave, njoftimet.\n"
            . 'Nuk mund të ndryshoj asgjë në portal dhe nuk i shoh notat e të tjerëve.');
    }

    // ---------------------------------------------------------------- timetables

    /** The lesson in progress and the next one: of a class, of the teacher who asks, or the bell in each shift. */
    private function now(array $intent): array
    {
        if ($this->year === null) {
            return $this->noYear();
        }
        $day = (int) $this->now->format('N');
        if (!in_array($day, Labels::SCHOOL_DAYS, true)) {
            return $this->reply('Sot është ' . Labels::day($day) . ': nuk ka mësim. Mësimi vazhdon të hënën.', $this->role !== null ? 'orari' : null,
                [$this->role === 'student' ? 'Çfarë kam të hënën?' : 'Çfarë ka XII-1 të hënën?', 'Kur fillon mësimi?', 'Kur mbaron gjysmëvjetori?']);
        }

        [$class, $problem] = $this->classFor($intent);
        if ($problem !== null) {
            return $this->reply($problem);
        }
        if ($class === null && $this->role === 'teacher') {
            return $this->teacherNow($day);
        }
        if ($class === null) {
            return $this->bellNow();
        }

        $own = $this->isOwn($intent);
        $label = Format::classLabel((int) $class['grade_level'], (int) $class['section']);
        $lessons = $this->classDay($class, $day);
        if ($lessons === []) {
            return $this->reply(($own ? 'Sot nuk keni' : 'Sot klasa ' . $label . ' nuk ka') . ' orë në portal.', 'orari');
        }

        $state = Timetable::nowNext($lessons, $this->now);
        $lines = [];
        if ($state['current'] !== null) {
            $lines[] = ($own ? 'Tani keni orën ' : 'Tani klasa ' . $label . ' ka orën ') . $this->lesson($state['current'])
                . ', edhe ' . $state['minutes_left'] . ' minuta.';
            if ($state['next'] !== null) {
                $lines[] = 'Pastaj: ora ' . $this->lesson($state['next']) . '.';
            }
        } elseif ($state['next'] !== null) {
            $lines[] = ($own ? 'Tani nuk keni orë.' : 'Tani klasa ' . $label . ' nuk ka orë.') . ' Ora e radhës: '
                . $this->ordinal($state['next']['period']) . ', ' . $this->subject($state['next']) . ', në ' . $state['next']['starts_at'] . '.';
        } else {
            $lines[] = 'Për sot mësimi ' . ($own ? '' : 'i klasës ' . $label . ' ') . 'ka mbaruar.';
        }

        return $this->reply(implode(' ', $lines), $this->role !== null ? 'orari' : null, $own
            ? [$day === 5 ? 'Çfarë kam të hënën?' : 'Çfarë kam nesër?', 'Kur mbaron mësimi sot?', 'Cilat detyra më presin?']
            : [$this->nextDayQuestion($day, 'sot'), 'Kur mbaron mësimi?', 'Çka është gjysmëvjetori?']);
    }

    private function teacherNow(int $day): array
    {
        $lessons = $this->teacherDay($day);
        if ($lessons === []) {
            return $this->reply('Sot nuk keni orë.', 'orari', ['Ku kam orë nesër?', 'Kur mbaron gjysmëvjetori?', 'Çka është matura shtetërore?']);
        }
        $state = Timetable::nowNext($lessons, $this->now);
        if ($state['current'] !== null) {
            $text = 'Tani keni orë me ' . $state['current']['subject'] . ' (' . $state['current']['starts_at'] . '–' . $state['current']['ends_at']
                . '), edhe ' . $state['minutes_left'] . ' minuta.';
            if ($state['next'] !== null) {
                $text .= ' Pastaj: ' . $state['next']['subject'] . ', në ' . $state['next']['starts_at'] . '.';
            }
        } elseif ($state['next'] !== null) {
            $text = 'Tani nuk keni orë. E radhës: ' . $state['next']['subject'] . ', në ' . $state['next']['starts_at'] . '.';
        } else {
            $text = 'Për sot orët tuaja kanë mbaruar.';
        }

        return $this->reply($text, 'orari', ['Ku kam orë nesër?', 'Kur fillon mësimi?', 'Kur mbaron gjysmëvjetori?']);
    }

    /** Where the bell is in each shift right now. */
    private function bellNow(): array
    {
        $parts = [];
        foreach (SchoolFacts::shifts($this->year) as $shift) {
            $periods = LessonPeriod::forShift((int) $shift['shift']);
            $clock = Timetable::clock($periods, $this->now);
            $name = Labels::shift((int) $shift['shift'], true);
            $parts[] = match (true) {
                $clock['current'] !== null => $name . ' po zhvillohet ora ' . $this->ordinal($clock['current']) . ' ('
                    . $periods[$clock['current']]['starts_at'] . '–' . $periods[$clock['current']]['ends_at'] . ')',
                $clock['next'] !== null && $clock['next'] === array_key_first($periods) => $name . ' mësimi fillon në ' . $shift['from'],
                $clock['next'] !== null => $name . ' është pushim; ora ' . $this->ordinal($clock['next']) . ' fillon në ' . $periods[$clock['next']]['starts_at'],
                default => $name . ' mësimi ka mbaruar për sot',
            };
        }
        if ($parts === []) {
            return $this->reply('Oraret e zileve ende nuk janë caktuar në portal.');
        }

        return $this->reply('Tani: ' . implode('; ', $parts) . '. Për orën e një klase, shkruani klasën, p.sh. “Çfarë ka XII-2 tani?”', null,
            ['Çfarë ka XII-1 tani?', 'Kur fillon mësimi?', 'Çka është gjysmëvjetori?']);
    }

    /** A day's lessons, or one lesson of it ("ora e dytë"): of a class, or of the teacher who asks. */
    private function day(array $intent): array
    {
        if ($this->year === null) {
            return $this->noYear();
        }

        [$day, $date, $relative] = $this->dayOf($intent);
        $when = $this->when($day, $date, $relative);
        if (!in_array($day, Labels::SCHOOL_DAYS, true)) {
            return $this->reply(Format::ucfirst(Labels::DAYS_ON[$day]) . ' nuk ka mësim: mësimi zhvillohet nga e hëna deri të premten.', null,
                [$this->role === 'student' ? 'Çfarë kam të hënën?' : 'Kur fillon mësimi?', 'Kur mbaron gjysmëvjetori?', 'Çka është gjysmëvjetori?']);
        }

        [$class, $problem] = $this->classFor($intent);
        if ($problem !== null) {
            return $this->reply($problem);
        }
        if ($class === null && $this->role === 'teacher') {
            return $this->teacherDayAnswer($day, $when, $intent['period'] ?? null, $this->nextDayQuestion($day, $relative));
        }
        if ($class === null) {
            return $this->reply('Për cilën klasë? Shkruajeni si “XII-2”, p.sh. “Çfarë ka XII-2 të premten?”', null,
                ['Çfarë ka XII-1 sot?', 'Çfarë ka X-3 nesër?', 'Kur fillon mësimi?']);
        }

        $own = $this->isOwn($intent);
        $label = Format::classLabel((int) $class['grade_level'], (int) $class['section']);
        $lessons = $this->classDay($class, $day);
        $page = $this->role !== null ? 'orari' : null;
        $next = $this->nextDayQuestion($day, $relative);
        $followUps = $own ? [$next, 'Cilat detyra më presin?', 'Kur kam test?'] : [$next, 'Kur mbaron mësimi?', 'Çka është gjysmëvjetori?'];

        $period = $intent['period'] ?? null;
        if ($period !== null) {
            $lesson = $period === -1 ? ($lessons === [] ? null : end($lessons)) : (array_values(array_filter($lessons, static fn (array $l): bool => $l['period'] === $period))[0] ?? null);
            if ($lesson === null) {
                $which = $period === -1 ? 'asnjë orë' : 'orën ' . $this->ordinal($period);
                return $this->reply(($own ? 'Nuk keni ' : 'Klasa ' . $label . ' nuk ka ') . $which . ' ' . Labels::DAYS_ON[$day] . '.', $page, $followUps);
            }

            return $this->reply($when . ', ' . ($own ? 'ora juaj ' . $this->ordinal($lesson['period']) : 'ora ' . $this->ordinal($lesson['period']) . ' e klasës ' . $label)
                . ' (' . $lesson['starts_at'] . '–' . $lesson['ends_at'] . ') është ' . $this->subject($lesson) . '.', $page, $followUps);
        }

        if ($lessons === []) {
            return $this->reply(($own ? 'Nuk keni' : 'Klasa ' . $label . ' nuk ka') . ' orë ' . Labels::DAYS_ON[$day] . ' në portal.', $page, $followUps);
        }
        // "Sot (e premte, 11 dhjetor) keni…", but "Të hënën, 14 dhjetor, keni…" and "Sot (…), klasa XII-2 ka…"
        $separator = $own && str_ends_with($when, ')') ? '' : ',';
        $lines = [$when . $separator . ($own ? ' keni ' : ' klasa ' . $label . ' ka ') . count($lessons) . ' orë:'];
        foreach ($lessons as $lesson) {
            $lines[] = '- ora ' . $this->ordinal($lesson['period']) . ' ' . $lesson['starts_at'] . '–' . $lesson['ends_at'] . ': ' . $this->subject($lesson);
        }

        return $this->reply(implode("\n", $lines), $page, $followUps);
    }

    private function teacherDayAnswer(int $day, string $when, ?int $period, string $next): array
    {
        $lessons = $this->teacherDay($day);
        $followUps = [$next, 'Kur mbaron gjysmëvjetori?', 'Si hyjnë rezultatet e një testi?'];
        if ($period !== null && $lessons !== []) {
            // "Ora e dytë" can be in either shift: every lesson the teacher has at that number, or the day's last
            $lessons = $period === -1 ? [end($lessons)] : array_values(array_filter($lessons, static fn (array $l): bool => $l['period'] === $period));
            if ($lessons === []) {
                return $this->reply('Nuk keni orën ' . $this->ordinal($period) . ' ' . Labels::DAYS_ON[$day] . '.', 'orari', $followUps);
            }
        }
        if ($lessons === []) {
            return $this->reply('Nuk keni orë ' . Labels::DAYS_ON[$day] . '.', 'orari', $followUps);
        }

        $lines = [$when . ($period === null ? (str_ends_with($when, ')') ? '' : ',') . ' keni ' . count($lessons) . ' orë:' : ':')];
        foreach ($lessons as $lesson) {
            $lines[] = '- ' . $lesson['starts_at'] . '–' . $lesson['ends_at'] . ': ' . $lesson['subject']
                . ' (ora ' . $this->ordinal($lesson['period']) . ', ' . $lesson['shift'] . ')';
        }

        return $this->reply(implode("\n", $lines), 'orari', $followUps);
    }

    /** The bell times: of the shift of a class (the reader's own, or the one named), or of both shifts. */
    private function bells(array $intent): array
    {
        if ($this->year === null) {
            return $this->noYear();
        }
        [$class] = $this->classFor($intent);
        $shifts = SchoolFacts::shifts($this->year);
        if ($class !== null) {
            $shifts = array_values(array_filter($shifts, static fn (array $s): bool => $s['shift'] === (int) $class['shift']));
        }
        if ($shifts === []) {
            return $this->reply('Oraret e zileve ende nuk janë caktuar në portal.');
        }

        $period = $intent['period'] ?? null;
        $lines = [];
        $lengths = [];
        $breaks = [];
        foreach ($shifts as $shift) {
            $periods = LessonPeriod::forShift((int) $shift['shift']);
            $name = Labels::shift((int) $shift['shift']);
            if ($period !== null) {
                $number = $period === -1 ? array_key_last($periods) : $period;
                $lines[] = isset($periods[$number])
                    ? $name . ': ora ' . $this->ordinal($number) . ' ' . $periods[$number]['starts_at'] . '–' . $periods[$number]['ends_at'] . '.'
                    : $name . ' nuk ka orë ' . str_replace('e ', 'të ', $this->ordinal($number)) . '.';
                continue;
            }
            $lines[] = $name . ' (' . $shift['from'] . '–' . $shift['to'] . ', ' . $shift['lessons'] . ' orë): '
                . implode('; ', array_map(static fn (int $n, array $p): string => 'ora ' . $n . ' ' . $p['starts_at'] . '–' . $p['ends_at'], array_keys($periods), $periods)) . '.';
            $previous = null;
            foreach ($periods as $p) {
                $lengths[Timetable::length($p)] = true;
                if ($previous !== null) {
                    $breaks[(int) ((strtotime($p['starts_at']) - strtotime($previous)) / 60)] = true;
                }
                $previous = $p['ends_at'];
            }
        }
        if ($period === null && count($lengths) === 1) {
            ksort($breaks);
            $lines[] = 'Një orë zgjat ' . array_key_first($lengths) . ' minuta' . ($breaks !== [] ? '; pushimet zgjasin ' . implode(' ose ', array_keys($breaks)) . ' minuta.' : '.');
        }

        return $this->reply(implode("\n", $lines), $this->role !== null ? 'orari' : null,
            $this->role === 'student' ? ['Çfarë kam sot?', 'Çfarë kam tani?', 'Kur mbaron gjysmëvjetori?'] : ['Çfarë ka XII-1 sot?', 'Kur mbaron gjysmëvjetori?', 'Çka është gjysmëvjetori?']);
    }

    // ---------------------------------------------------------------- a student's own work

    private function homework(): array
    {
        if ($this->role !== 'student') {
            return match ($this->role) {
                'teacher' => $this->reply('Detyrat që keni dhënë dhe dorëzimet që presin vlerësim janë te faqja Detyrat.', 'detyrat'),
                'admin'   => $this->reply('Të gjitha detyrat e vitit janë te faqja Detyrat.', 'detyrat'),
                default   => $this->reply('Detyrat e veta i sheh çdo nxënës te faqja Detyrat, pasi të hyjë në portal.', 'hyr'),
            };
        }
        $class = $this->ownClass();
        if ($class === null) {
            return $this->reply('Ende nuk jeni në një klasë këtë vit shkollor, ndaj nuk keni detyra.');
        }

        $todo = AssignmentState::groupForStudent(Assignment::forStudent((int) $this->user['id'], (int) $class['id']), $this->now)['todo'];
        $followUps = ['Kur kam test?', 'Si dorëzohet një detyrë?', 'Çfarë kam nesër?'];
        if ($todo === []) {
            return $this->reply('Nuk keni detyra për të dorëzuar tani.', 'detyrat', $followUps);
        }

        $lines = [count($todo) === 1 ? 'Keni një detyrë për të dorëzuar:' : 'Keni ' . count($todo) . ' detyra për të dorëzuar:'];
        foreach (array_slice($todo, 0, self::ITEMS) as $assignment) {
            $lines[] = '- ' . $assignment['subject_name'] . ': “' . $assignment['title'] . '”, afati ' . Format::date($assignment['due_at'], 'deadline')
                . (($assignment['state'] ?? '') === 'returned' ? ' (kthyer për përmirësim)' : '');
        }
        if (count($todo) > self::ITEMS) {
            $lines[] = 'Edhe ' . (count($todo) - self::ITEMS) . ' të tjera te faqja Detyrat.';
        }

        return $this->reply(implode("\n", $lines), 'detyrat', $followUps);
    }

    private function tests(): array
    {
        if ($this->role !== 'student') {
            return match ($this->role) {
                'teacher' => $this->reply('Testet që keni planifikuar dhe ato që presin rezultate janë te faqja Vlerësimet.', 'vleresimet'),
                'admin'   => $this->reply('Testet i planifikojnë mësimdhënësit për klasat e tyre; notat e vitit janë te faqja Notat.', 'notat'),
                default   => $this->reply('Testet e klasës i sheh çdo nxënës te faqja Vlerësimet, pasi të hyjë në portal.', 'hyr'),
            };
        }
        $class = $this->ownClass();
        if ($class === null) {
            return $this->reply('Ende nuk jeni në një klasë këtë vit shkollor.');
        }

        $tests = Assessment::forStudent((int) $this->user['id'], (int) $class['id'], $this->now->format('Y-m-d'), true);
        $followUps = ['Cilat detyra më presin?', 'Sa është mesatarja ime?', 'Si të përgatitem për një test?'];
        if ($tests === []) {
            return $this->reply('Klasa juaj nuk ka teste të planifikuara në portal.', 'vleresimet', $followUps);
        }

        $today = $this->now->format('Y-m-d');
        $tomorrow = $this->now->modify('+1 day')->format('Y-m-d');
        $lines = ['Testet e ardhshme të klasës suaj:'];
        foreach (array_slice($tests, 0, self::ITEMS) as $test) {
            $day = match ((string) $test['scheduled_on']) {
                $today    => 'sot',
                $tomorrow => 'nesër',
                default   => Format::date($test['scheduled_on'], 'day'),
            };
            $lines[] = '- ' . $test['subject_name'] . ': “' . $test['title'] . '” (' . mb_strtolower((string) $test['type_name']) . '), ' . $day;
        }

        return $this->reply(implode("\n", $lines), 'vleresimet', $followUps);
    }

    private function marks(string $question): array
    {
        if ($this->role !== 'student') {
            return match ($this->role) {
                'teacher' => $this->reply('Notat e klasave tuaja janë te Ditari i notave i secilës klasë, te faqja Klasat.', 'klasat'),
                'admin'   => $this->reply('Të gjitha notat e vitit janë te faqja Notat.', 'notat'),
                default   => $this->reply('Notat i sheh vetëm vetë nxënësi, te faqja Notat, pasi të hyjë në portal.', 'hyr'),
            };
        }
        $class = $this->ownClass();
        $term = $this->year !== null ? Term::forDate((int) $this->year['id'], $this->now->format('Y-m-d')) : null;
        if ($class === null || $term === null) {
            return $this->reply('Ende nuk keni nota këtë vit shkollor.', 'notat');
        }

        $studentId = (int) $this->user['id'];
        $marks = GradeBook::byClassSubject(Grade::forStudentTerm($studentId, (int) $term['id']));
        $termGrades = TermGrade::forStudentTerm($studentId, (int) $term['id']);
        $subjects = ClassSubject::forClass((int) $class['id']);
        $termName = 'gjysmëvjetorin e ' . (Labels::TERM_ORDINALS[(int) $term['sort_order']] ?? $term['sort_order']);
        $followUps = ['Si llogaritet nota e gjysmëvjetorit?', 'Si mund ta përmirësoj mesataren?', 'Kur kam test?'];

        // One subject, when the question names it
        $asked = Intents::normalize($question);
        $named = array_values(array_filter($subjects, static fn (array $s): bool => str_contains($asked, ' ' . trim(Intents::normalize((string) $s['subject_name'])))));

        $rows = [];
        $averages = [];
        $decided = [];
        foreach ($subjects as $subject) {
            $id = (int) $subject['id'];
            $own = $marks[$id] ?? [];
            $average = GradeBook::average($own);
            $averages[] = $average;
            $decided[] = $termGrades[$id] ?? null;
            if ($named !== [] && !in_array($subject, $named, true)) {
                continue;
            }
            if ($own === [] && !isset($termGrades[$id])) {
                continue;
            }
            $rows[] = '- ' . $subject['subject_name'] . ': ' . ($own === [] ? 'pa nota' : implode(', ', array_map(static fn (array $m): string => (string) $m['grade'], $own))
                . ' (mesatarja ' . Format::average($average) . ')') . (isset($termGrades[$id]) ? '; nota e gjysmëvjetorit ' . $termGrades[$id] : '');
        }

        if ($rows === []) {
            return $this->reply($named !== []
                ? 'Në ' . $named[0]['subject_name'] . ' ende nuk keni nota në ' . $termName . '.'
                : 'Ende nuk keni nota në ' . $termName . '.', 'notat', $followUps);
        }

        $lines = array_merge([($named !== [] ? 'Notat tuaja' : 'Notat tuaja sipas lëndëve') . ' në ' . $termName . ':'], $rows);
        if ($named === []) {
            $overall = GradeBook::overall($decided, $averages);
            if ($overall['value'] !== null) {
                $lines[] = 'Mesatarja e përgjithshme: ' . Format::average($overall['value'])
                    . ($overall['basis'] === 'term' ? ' (nga notat e gjysmëvjetorit).' : ' (nga mesataret e lëndëve).');
            }
        }

        return $this->reply(implode("\n", $lines), 'notat', $followUps);
    }

    // ---------------------------------------------------------------- the school

    private function terms(): array
    {
        if ($this->year === null) {
            return $this->noYear();
        }
        $terms = Term::forYear((int) $this->year['id']);
        if ($terms === []) {
            return $this->reply('Gjysmëvjetorët e vitit shkollor ' . $this->year['name'] . ' ende nuk janë caktuar në portal.');
        }

        $lines = ['Viti shkollor ' . $this->year['name'] . ' në këtë shkollë:'];
        foreach ($terms as $term) {
            $lines[] = '- ' . $term['name'] . ': ' . Format::date($term['starts_on']) . ' – ' . Format::date($term['ends_on']);
        }
        $today = $this->now->format('Y-m-d');
        foreach ($terms as $term) {
            if ($term['starts_on'] <= $today && $today <= $term['ends_on']) {
                $lines[] = 'Tani jemi në gjysmëvjetorin e ' . (Labels::TERM_ORDINALS[(int) $term['sort_order']] ?? $term['sort_order'])
                    . '; ai mbaron më ' . Format::date($term['ends_on']) . '.';
            }
        }

        return $this->reply(implode("\n", $lines), null, ['Kur është pushimi dimëror?', 'Çka është gjysmëvjetori?', 'Si llogaritet nota përfundimtare?']);
    }

    private function contact(): array
    {
        $name = setting('school_name', 'Gjimnazi “Kuvendi i Arbërit”');
        $address = trim(setting('school_address') . ', ' . setting('school_city'), ', ');
        $lines = [$name . ($address !== '' ? ' ndodhet në ' . $address . '.' : '.')];
        if (trim(setting('school_phone')) !== '') {
            $lines[] = 'Telefoni: ' . setting('school_phone');
        }
        if (trim(setting('school_email')) !== '') {
            $lines[] = 'Email-i: ' . setting('school_email');
        }
        $lines[] = 'Mund t’i shkruani shkollës edhe te faqja Kontakti.';

        return $this->reply(implode("\n", $lines), 'kontakti', ['Kur fillon mësimi?', 'Cilat programe ka shkolla?', 'Si hyj në portal?']);
    }

    /** Who teaches a class, or who its homeroom teacher is: for signed-in readers only, as on their pages. */
    private function teachers(array $intent, string $question): array
    {
        if ($this->role === null) {
            return $this->reply('Emrat e mësimdhënësve dhe të drejtorit shihen pasi të hyni në portal.', 'hyr');
        }
        if ($this->year === null) {
            return $this->noYear();
        }
        [$class, $problem] = $this->classFor($intent);
        if ($problem !== null) {
            return $this->reply($problem);
        }
        if ($class === null) {
            return $this->reply('Për cilën klasë? Shkruajeni si “XII-2”, p.sh. “Kush është kujdestari i XII-2?”');
        }

        $label = Format::classLabel((int) $class['grade_level'], (int) $class['section']);
        $asked = Intents::normalize($question);
        $page = $this->role === 'student' ? 'lendet' : null;
        if (str_contains($asked, 'kujdestar')) {
            $detail = SchoolClass::find((int) $class['id']);
            return $this->reply(($detail['teacher_last_name'] ?? null) !== null
                ? 'Kujdestari i klasës ' . $label . ' është ' . Format::personName($detail['teacher_title'], (string) $detail['teacher_first_name'], (string) $detail['teacher_last_name']) . '.'
                : 'Klasa ' . $label . ' ende nuk ka kujdestar në portal.', $page);
        }

        $subjects = ClassSubject::forClass((int) $class['id']);
        $named = array_values(array_filter($subjects, static fn (array $s): bool => str_contains($asked, ' ' . trim(Intents::normalize((string) $s['subject_name'])))));
        $teacher = static fn (array $s): string => $s['teacher_last_name'] !== null
            ? Format::personName($s['teacher_title'], (string) $s['teacher_first_name'], (string) $s['teacher_last_name'])
            : 'ende pa mësimdhënës';
        if ($named !== []) {
            return $this->reply('Mësimdhënësi i lëndës ' . $named[0]['subject_name'] . ' në klasën ' . $label . ': ' . $teacher($named[0]) . '.', $page);
        }

        $lines = ['Mësimdhënësit e klasës ' . $label . ':'];
        foreach ($subjects as $subject) {
            $lines[] = '- ' . $subject['subject_name'] . ': ' . $teacher($subject);
        }

        return $this->reply(implode("\n", $lines), $page);
    }

    /** "Where are my marks?", "Open the timetable": the page, when this reader may open it. */
    private function page(string $key): ?array
    {
        $name = Pages::name($key);
        if ($name === '') {
            return null;
        }
        if (Pages::link($key, $this->role) !== null) {
            return $this->reply('E gjeni te faqja ' . $name . '.', $key);
        }

        return $this->role === null ? $this->reply('Faqja ' . $name . ' hapet pasi të hyni në portal.', 'hyr') : null;
    }

    // ---------------------------------------------------------------- helpers

    /** @return Answer */
    private function reply(string $text, ?string $page = null, ?array $followUps = null): array
    {
        return ['text' => $text, 'page' => $page, 'follow_ups' => $followUps ?? $this->defaultFollowUps()];
    }

    private function noYear(): array
    {
        return $this->reply('Viti shkollor ende nuk është caktuar në portal, ndaj nuk ka orar.');
    }

    private function ownClass(): ?array
    {
        return $this->year !== null && $this->user !== null
            ? SchoolClass::forStudent((int) $this->user['id'], (int) $this->year['id'])
            : null;
    }

    /** Is it the reader's own class: a student asking without naming another? */
    private function isOwn(array $intent): bool
    {
        if ($this->role !== 'student') {
            return false;
        }
        if (empty($intent['class'])) {
            return true;
        }
        $own = $this->ownClass();

        return $own !== null && [(int) $own['grade_level'], (int) $own['section']] === [(int) $intent['class'][0], (int) $intent['class'][1]];
    }

    /**
     * The class a question is about: the one it names, else a student's own.
     *
     * @return array{0: ?array, 1: ?string} the class (null for none) and, when it cannot be, why
     */
    private function classFor(array $intent): array
    {
        if (!empty($intent['class'])) {
            [$grade, $section] = $intent['class'];
            $class = SchoolClass::findBySection((int) $this->year['id'], (int) $grade, (int) $section);

            return $class === null
                ? [null, 'Klasa ' . Format::classLabel((int) $grade, (int) $section) . ' nuk ekziston në vitin shkollor ' . $this->year['name'] . '.']
                : [$class, null];
        }
        if ($this->role === 'student') {
            $own = $this->ownClass();

            return $own === null ? [null, 'Ende nuk jeni në një klasë këtë vit shkollor.'] : [$own, null];
        }

        return [null, null];
    }

    /**
     * One day of a class, in period order, with times; the teacher's name only for a signed-in reader.
     *
     * @return list<array{period: int, starts_at: string, ends_at: string, subject: string, teacher: ?string}>
     */
    private function classDay(array $class, int $day): array
    {
        $periods = LessonPeriod::forShift((int) $class['shift']);
        $lessons = [];
        foreach (ScheduleEntry::forClass((int) $class['id']) as $entry) {
            $period = (int) $entry['period'];
            if ((int) $entry['day'] !== $day || !isset($periods[$period])) {
                continue;
            }
            $lessons[] = [
                'period'    => $period,
                'starts_at' => $periods[$period]['starts_at'],
                'ends_at'   => $periods[$period]['ends_at'],
                'subject'   => (string) $entry['subject_name'],
                'teacher'   => $this->role !== null && $entry['teacher_last_name'] !== null
                    ? Format::personName($entry['teacher_title'], (string) $entry['teacher_first_name'], (string) $entry['teacher_last_name'])
                    : null,
            ];
        }
        usort($lessons, static fn (array $a, array $b): int => $a['period'] <=> $b['period']);

        return $lessons;
    }

    /** @return list<array{period: int, starts_at: string, ends_at: string, subject: string, shift: string}> the teacher's lessons of a day */
    private function teacherDay(int $day): array
    {
        $lessons = [];
        foreach (ScheduleEntry::forTeacher((int) $this->user['id'], (int) $this->year['id']) as $entry) {
            if ((int) $entry['day'] !== $day || $entry['starts_at'] === null) {
                continue;
            }
            $lessons[] = [
                'period'    => (int) $entry['period'],
                'starts_at' => (string) $entry['starts_at'],
                'ends_at'   => (string) $entry['ends_at'],
                'subject'   => Format::classLabel((int) $entry['grade_level'], (int) $entry['section']) . ', ' . $entry['subject_name'],
                'shift'     => Labels::shift((int) $entry['shift'], true),
            ];
        }
        usort($lessons, static fn (array $a, array $b): int => $a['starts_at'] <=> $b['starts_at']);

        return $lessons;
    }

    /** @return array{0: int, 1: string, 2: ?string} the day asked about: named, else today on a school day, else Monday */
    private function dayOf(array $intent): array
    {
        if (!empty($intent['day'])) {
            return [(int) $intent['day'], (string) $intent['date'], $intent['relative'] ?? null];
        }
        $today = (int) $this->now->format('N');
        if (in_array($today, Labels::SCHOOL_DAYS, true)) {
            return [$today, $this->now->format('Y-m-d'), 'sot'];
        }

        return [1, $this->now->modify('next monday')->format('Y-m-d'), null];
    }

    /** The question for the school day after the one just answered: "Po nesër?", "Po të martën?", after a Friday "Po të hënën?". */
    private function nextDayQuestion(int $day, ?string $relative): string
    {
        if ($relative === 'sot' && $day < 5) {
            return 'Po nesër?';
        }

        return 'Po ' . Labels::DAYS_ON[$day >= 5 ? 1 : $day + 1] . '?';
    }

    /** How an answer names the day: "Sot (e hënë, 7 dhjetor)", "Të premten, 11 dhjetor". */
    private function when(int $day, string $date, ?string $relative): string
    {
        return match ($relative) {
            'sot'      => 'Sot (' . Format::date($date, 'day') . ')',
            'nesër'    => 'Nesër (' . Format::date($date, 'day') . ')',
            'pasnesër' => 'Pasnesër (' . Format::date($date, 'day') . ')',
            default    => Format::ucfirst(Labels::DAYS_ON[$day]) . ', ' . Format::date($date, 'day_month'),
        };
    }

    /** "e tretë, Fizikë (09:45–10:30)", with the teacher for a signed-in reader. */
    private function lesson(array $lesson): string
    {
        return $this->ordinal($lesson['period']) . ', ' . $this->subject($lesson) . ' (' . $lesson['starts_at'] . '–' . $lesson['ends_at'] . ')';
    }

    private function subject(array $lesson): string
    {
        return $lesson['subject'] . (!empty($lesson['teacher']) ? ', me ' . $lesson['teacher'] : '');
    }

    private function ordinal(int $number): string
    {
        return self::ORDINALS[$number] ?? 'e ' . $number . '-të';
    }
}
