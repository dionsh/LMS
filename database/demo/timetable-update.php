<?php

declare(strict_types=1);

/*
 * Puts the official morning timetable (timetable-morning.php) into the
 * timetable in numbers of a database that already has one (T30). The loader
 * (school.php) and the installer leave an existing sheet alone, so that the
 * admin's corrections are kept; a new printed sheet therefore reaches a
 * database, the hosted copy included, through this script.
 *
 *   php database/demo/timetable-update.php           lists the changes, asks, saves
 *   php database/demo/timetable-update.php --yes     saves without asking
 *
 * It lists every cell that changes ("XII-1, e enjte, ora 1: 60 → 36"), saves
 * the whole sheet as the file has it (logged, as a save on /admin/orari/numrat
 * is), and makes it the week of every ready class whose week was the old
 * sheet or is still the demo one. A week changed by hand in the class editor
 * is kept and named, for the admin to apply. Then it lists the problems the
 * sheet has, such as a teacher in two classes at once. Run again, it changes
 * nothing.
 *
 * Against the hosted database, with its details in the environment, as for
 * the installer (docs/DEPLOYMENT.md, A and F).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/app/bootstrap.php';
require __DIR__ . '/mode.php';
demo_allowed();

use App\Core\Config;
use App\Models\AcademicYear;
use App\Models\Diagnostics;
use App\Models\ScheduleEntry;
use App\Models\ScheduleSheet;
use App\Models\SchoolClass;
use App\Services\ScheduleSheetService;
use App\Support\Format;
use App\Support\Labels;

$say = static fn (string $line = '') => fwrite(STDOUT, $line . PHP_EOL);
$yes = in_array('--yes', $argv, true);

$database = Diagnostics::database();
$say('Databaza "' . $database['name'] . '" në ' . Config::get('db.host') . ':' . Config::get('db.port') . '.');

$year = AcademicYear::current();
if ($year === null) {
    fwrite(STDERR, "Nuk ka vit shkollor aktual: asgjë për të ndryshuar.\n");
    exit(1);
}
$yearId = (int) $year['id'];

// The file's numbers, by the database's classes
$cells = [];
foreach (require __DIR__ . '/timetable-morning.php' as $label => $days) {
    [$roman, $section] = explode('-', $label);
    $class = SchoolClass::findBySection($yearId, ['X' => 10, 'XI' => 11, 'XII' => 12][$roman], (int) $section);
    if ($class === null || (int) $class['shift'] !== 1) {
        fwrite(STDERR, "Klasa {$label} nuk është në ndërrimin paradite të vitit {$year['name']}: ndalet, asgjë nuk u ndryshua.\n");
        exit(1);
    }
    foreach (array_values($days) as $day => $line) {
        foreach (preg_split('/\s+/', trim($line)) ?: [] as $period => $number) {
            $cells[(int) $class['id']][$day + 1][$period + 1] = (int) $number;
        }
    }
}

// What changes
$labels = [];
foreach (SchoolClass::withShifts($yearId) as $class) {
    $labels[(int) $class['id']] = Format::classLabel((int) $class['grade_level'], (int) $class['section']);
}
$now = ScheduleSheet::forShift($yearId, 1);
$changes = [];
foreach ($cells as $classId => $days) {
    foreach ($days as $day => $periods) {
        foreach ($periods as $period => $number) {
            $before = $now[$classId][$day][$period] ?? null;
            if ($before !== $number) {
                $changes[] = sprintf('  %s, %s, ora %d: %s → %d', $labels[$classId], Labels::day($day), $period, $before ?? 'bosh', $number);
            }
        }
    }
}
foreach ($now as $classId => $days) {
    if (!isset($cells[$classId])) {
        $changes[] = '  ' . ($labels[$classId] ?? $classId) . ': hiqet nga orari me numra (nuk është te skedari).';
    }
}

// Before saving: the classes whose week is the sheet as it stands follow the new one too
$following = array_keys(array_filter(
    ScheduleSheetService::analyse($yearId, 1)['states'],
    static fn (string $state): bool => $state === ScheduleSheetService::APPLIED
));

if ($changes === []) {
    $say('Orari me numra i paraditës është tashmë si te timetable-morning.php: asgjë për të ndryshuar.');
} else {
    $say(count($changes) === 1 ? 'Ndryshon një orë:' : 'Ndryshojnë ' . count($changes) . ' orë:');
    array_map($say, $changes);
    if (!$yes) {
        fwrite(STDOUT, 'Shkruani “po” për t’i ruajtur: ');
        if (strtolower(trim((string) fgets(STDIN))) !== 'po') {
            $say('U anulua: asgjë nuk u ndryshua.');
            exit(1);
        }
    }
    ScheduleSheetService::save($yearId, 1, $cells, null);
    $say('U ruajt orari me numra i paraditës.');
}

// The sheet becomes the week of every ready class that followed the old sheet or still has the
// demo week (as the loader does). A week with real teachers that is not the sheet was made by
// hand in the class editor: it is kept, and named below.
$applied = ScheduleSheetService::apply($yearId, 1, null, static function (int $classId) use ($following): bool {
    if (in_array($classId, $following, true)) {
        return true;
    }
    foreach (ScheduleEntry::forClass($classId) as $lesson) {
        if ($lesson['timetable_number'] !== null) {
            return false;
        }
    }

    return true;
});

$after = ScheduleSheetService::analyse($yearId, 1);
$in = static fn (string $state): array => array_values(array_map(
    static fn (int $classId): string => $after['classes'][$classId]['label'],
    array_keys(array_filter($after['states'], static fn (string $s): bool => $s === $state))
));
if ($applied !== []) {
    $say('Morën orarin e ri si orar mësimi: ' . implode(', ', $applied) . '.');
}
$kept = $in(ScheduleSheetService::READY);
if ($kept !== []) {
    $say('Mbajnë orarin e mësimit të ndryshuar me dorë: ' . implode(', ', $kept)
        . '. Për t’ua dhënë orarin e ri: “Apliko në orar” te /admin/orari/numrat.');
}
$waiting = count($in(ScheduleSheetService::WAITING));
if ($waiting > 0) {
    $say(($waiting === 1 ? 'Një klasë pret lëndët e mësimdhënësve (staff.php) dhe mban' : $waiting . ' klasa presin lëndët e mësimdhënësve (staff.php) dhe mbajnë')
        . ' orarin e tanishëm të mësimit.');
}
if ($after['errors'] !== []) {
    $say('Probleme në orarin me numra (si te /admin/orari/numrat):');
    foreach ($after['errors'] as $problem) {
        $say('  ' . $problem);
    }
}
