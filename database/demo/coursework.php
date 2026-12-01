<?php

declare(strict_types=1);

/*
 * DEVELOPMENT ONLY — sample homework for the classes that have demo students
 * (XII-1, XI-5, X-13), so the student and teacher pages have something to show:
 *   - a few assignments per class, in several subjects, each set by the
 *     teacher of that subject in the class (prove.mesimdhenes teaches
 *     Matematikë in all three);
 *   - deadlines counted from the day the script runs: one has passed, the
 *     others are ahead; one is still a draft; one has a short text file as material;
 *   - the class's students are notified about the ones still open.
 *
 *   php database/demo/coursework.php
 *
 * Run it after school.php. Safe to run again: an assignment that already exists
 * (the same title in the same class and subject) is left as it is. The tests
 * never depend on it.
 */

use App\Core\Database;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentFile;
use App\Models\ClassSubject;
use App\Models\GradeType;
use App\Models\Notification;
use App\Models\SchoolClass;
use App\Services\Assignments;
use App\Services\FileStorage;
use App\Support\Format;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/app/bootstrap.php';

if (config('app.env') !== 'development') {
    fwrite(STDERR, "Refuzohet: ky skript punon vetëm në mjedisin e zhvillimit (app.env = development).\n");
    exit(1);
}

$year = AcademicYear::current() ?? exit("Nuk ka vit shkollor aktual. Ekzekutoni së pari database/demo/school.php.\n");

// [grade, section, subject, title, description, instructions, days until the deadline, type, points, published, material]
$samples = [
    [12, 1, 'Matematikë', 'Ekuacionet kuadratike',
     "Zgjidhni ushtrimet 1–12 në faqen 48 të librit.\n\nPër secilin ekuacion shkruani diskriminantin dhe sa zgjidhje ka, para se ta zgjidhni.",
     'Dorëzojeni si foto të qartë ose si PDF. Shkruani emrin në krye të çdo faqeje.', 3, 'homework', '20', true,
     ['Ushtrime shtesë.txt', "Ushtrime shtesë – ekuacionet kuadratike\n\n1. x² − 5x + 6 = 0\n2. 2x² + 3x − 2 = 0\n3. x² + 4x + 5 = 0\n"]],
    [12, 1, 'Matematikë', 'Funksioni eksponencial: grafikët',
     'Vizatoni grafikët e funksioneve y = 2^x dhe y = (1/2)^x në të njëjtin sistem koordinativ dhe krahasojini.',
     null, 10, 'homework', null, false, null],
    [12, 1, 'Gjuhë shqipe', 'Ese: gjuha dhe identiteti',
     'Shkruani një ese prej 400–600 fjalësh me temë “Gjuha si shtëpia jonë e përbashkët”. Mbështetuni në të paktën dy vepra që kemi lexuar këtë gjysmëvjetor.',
     'Ese e shtypur ose e shkruar me dorë dhe e fotografuar qartë.', 7, 'homework', null, true, null],
    [12, 1, 'Fizikë', 'Raport laboratori: lavjerrësi',
     "Përdorni matjet që morëm në orë për lavjerrësin e thjeshtë.\n\nLlogaritni periodën për secilën gjatësi të fillit, ndërtoni grafikun T² ndaj l dhe nxirrni vlerën e nxitimit të rënies së lirë.",
     'Raporti: qëllimi, mjetet, matjet në tabelë, grafiku, përfundimi. Puna bëhet në grupe me nga tre nxënës.', 14, 'project', '30', true, null],
    [12, 1, 'Biologji', 'Pyetjet e kapitullit 4: qeliza',
     'Përgjigjuni pyetjeve 1–8 në fund të kapitullit 4.', null, -6, 'homework', null, true, null],
    [11, 5, 'Matematikë', 'Progresionet aritmetike',
     'Zgjidhni detyrat 3, 5, 7 dhe 9 në faqen 112. Te detyra 9 shpjegoni me fjalë si e gjetët diferencën.', null, 4, 'homework', null, true, null],
    [11, 5, 'Kimi', 'Tabela periodike: grupet kryesore',
     'Plotësoni tabelën me vetitë e elementeve të grupeve 1, 2, 17 dhe 18 (valenca, metal ose jometal, një përdorim në jetën e përditshme).',
     null, 2, 'homework', null, true, null],
    [10, 13, 'Matematikë', 'Bashkësitë dhe veprimet me to',
     'Për bashkësitë A = {1, 2, 3, 4} dhe B = {3, 4, 5} gjeni A ∪ B, A ∩ B, A \\ B dhe B \\ A, dhe paraqitini me diagram të Venit.',
     null, 5, 'homework', '10', true, null],
    [10, 13, 'Gjuhë angleze', 'Writing: my town',
     'Shkruani në anglisht një tekst prej rreth 150 fjalësh për qytetin tuaj: çfarë ju pëlqen, çfarë do të ndryshonit dhe ku do ta çonit një mik që vjen për herë të parë.',
     null, 6, 'homework', null, true, null],
];

$classes = [];
foreach (SchoolClass::optionsForYear((int) $year['id']) as $class) {
    $classes[(int) $class['grade_level'] . '-' . (int) $class['section']] = (int) $class['id'];
}
$types = array_column(GradeType::forAssignments(), 'id', 'code');
$today = new DateTimeImmutable('today');
$added = 0;
$kept = 0;

foreach ($samples as [$grade, $section, $subjectName, $title, $description, $instructions, $days, $type, $points, $published, $material]) {
    $label = Format::classLabel($grade, $section);
    $classId = $classes[$grade . '-' . $section] ?? null;
    $classSubject = null;
    foreach ($classId !== null ? ClassSubject::forClass($classId) : [] as $row) {
        if ($row['subject_name'] === $subjectName) {
            $classSubject = $row;
        }
    }

    if ($classSubject === null || $classSubject['teacher_id'] === null) {
        printf("  %-6s %-14s pa mësimdhënës: kapërcehet\n", $label, $subjectName);
        continue;
    }
    if (Assignment::existsIn((int) $classSubject['id'], $title)) {
        $kept++;
        continue;
    }

    $due = $today->modify(($days >= 0 ? '+' : '') . $days . ' days')->setTime(23, 59);
    $stored = $material !== null ? [FileStorage::put($material[1], $material[0], 'assignments')] : [];

    Database::transaction(static function () use ($classSubject, $type, $types, $title, $description, $instructions, $due, $points, $published, $stored, $days): void {
        $id = Assignment::create([
            'class_subject_id' => (int) $classSubject['id'],
            'grade_type_id'    => (int) $types[$type],
            'title'            => $title,
            'description'      => $description,
            'instructions'     => $instructions,
            'due_at'           => $due->format('Y-m-d H:i:s'),
            'max_points'       => $points !== null ? number_format((float) $points, 2, '.', '') : null,
            'allow_late'       => true,
        ], (int) $classSubject['teacher_id']);

        foreach ($stored as $file) {
            AssignmentFile::create($id, $file);
        }

        if ($published) {
            // Published a week before its deadline, but never later than today
            $publishedAt = min(new DateTimeImmutable(), $due->modify('-7 days'));
            Assignment::publish($id, $publishedAt);

            if ($days >= 0) {
                $assignment = Assignment::find($id);
                Notification::notifyClassAbout(
                    (int) $assignment['class_id'],
                    'assignment.published',
                    mb_substr('Detyrë e re: ' . $title, 0, 200),
                    $assignment['subject_name'] . ' · afati ' . Format::date($assignment['due_at'], 'deadline'),
                    Assignments::studentUrl($id)
                );
            }
        }
    });

    $added++;
    printf("  %-6s %-14s %s%s\n", $label, $subjectName, $title, $published ? '' : ' (skicë)');
}

printf("\nU shtuan %d detyra; %d ekzistonin tashmë.\n", $added, $kept);
