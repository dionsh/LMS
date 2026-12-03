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
 *   - the class's students are notified about the ones still open;
 *   - some demo students have handed work in (one of them late); Ariana
 *     Gashi has not, so every step can be tried with her account;
 *   - the teachers have marked some of it and returned one for revision;
 *   - tests: one held with its results, one held and waiting for them, two
 *     ahead; and a few marks entered by hand in the grade book (an oral
 *     answer, work in class).
 *
 *   php database/demo/coursework.php
 *
 * Run it after school.php. Safe to run again: an assignment that already exists
 * (the same title in the same class and subject) is left as it is. The tests
 * never depend on it.
 */

use App\Core\Database;
use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\AssignmentFile;
use App\Models\ClassSubject;
use App\Models\Grade;
use App\Models\GradeType;
use App\Models\Notification;
use App\Models\SchoolClass;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\Term;
use App\Models\User;
use App\Services\AssessmentResults;
use App\Services\Assessments;
use App\Services\Assignments;
use App\Services\FileStorage;
use App\Services\Marks;
use App\Services\Reviews;
use App\Support\Format;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/app/bootstrap.php';

// Development, or the class project's hosted copy through database/install.php --demo (mode.php)
require __DIR__ . '/mode.php';
demo_allowed();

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
     'Ese e shtypur ose e shkruar me dorë dhe e fotografuar qartë.', 4, 'homework', null, true, null],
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
$ids = [];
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
    $existing = Assignment::idIn((int) $classSubject['id'], $title);
    if ($existing !== null) {
        $ids[$title] = $existing;
        $kept++;
        continue;
    }

    $due = $today->modify(($days >= 0 ? '+' : '') . $days . ' days')->setTime(23, 59);
    // On the hosted copy the files would land on the computer running the installer, not on the
    // server: there the sample homework comes without attachments (demo_hosted(), mode.php)
    $stored = $material !== null && !demo_hosted() ? [FileStorage::put($material[1], $material[0], 'assignments')] : [];

    $ids[$title] = Database::transaction(static function () use ($classSubject, $type, $types, $title, $description, $instructions, $due, $points, $published, $stored, $days): int {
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

        return $id;
    });

    $added++;
    printf("  %-6s %-14s %s%s\n", $label, $subjectName, $title, $published ? '' : ' (skicë)');
}

printf("\nU shtuan %d detyra; %d ekzistonin tashmë.\n", $added, $kept);

// ---------------------------------------------------------------------
// Work the demo students handed in (T11): [assignment, student, answer,
// days from today it was handed in (negative = before), time, a file]
// Ariana Gashi hands in nothing here, so the test account can try it all.
// ---------------------------------------------------------------------
$handedIn = [
    ['Ekuacionet kuadratike', 'blend.hoxha', 'Zgjidhjet janë në skedar. Te ushtrimi 9 diskriminanti doli negativ, prandaj nuk ka zgjidhje reale.', -1, '19:40',
     ['zgjidhjet.txt', "1) x = 2, x = 3\n2) x = 1/2, x = -2\n3) D < 0: pa zgjidhje reale\n"]],
    ['Ekuacionet kuadratike', 'diellza.morina', "Ushtrimet 1–12 i zgjidha të gjitha.\n\nTe ushtrimi 7 nuk jam e sigurt për shenjën e rrënjës së dytë.", 0, '08:15', null],
    ['Ese: gjuha dhe identiteti', 'lorik.berisha', 'Gjuha nuk është vetëm mjet komunikimi; ajo mban kujtesën e një populli… (eseja e plotë, 520 fjalë)', -1, '21:05', null],
    ['Pyetjet e kapitullit 4: qeliza', 'blend.hoxha', 'Përgjigjet e pyetjeve 1–8: 1) membrana qelizore kontrollon… 8) mitokondria prodhon energji.', -7, '17:30', null],
    ['Pyetjet e kapitullit 4: qeliza', 'diellza.morina', 'Më vjen keq për vonesën. Përgjigjet 1–8 janë këtu.', -5, '09:10', null],
    ['Progresionet aritmetike', 'erion.shala', 'Detyra 3: d = 4; detyra 5: a10 = 37; detyra 7: S20 = 610; detyra 9: diferenca gjendet nga a5 − a4 = 3.', -1, '16:20', null],
    ['Bashkësitë dhe veprimet me to', 'dea.hasani', 'A ∪ B = {1, 2, 3, 4, 5}; A ∩ B = {3, 4}; A \\ B = {1, 2}; B \\ A = {5}. Diagramin e Venit e bashkëngjita në fletore.', 0, '07:45', null],
];

$submitted = 0;
foreach ($handedIn as [$title, $username, $body, $days, $time, $file]) {
    $assignmentId = $ids[$title] ?? null;
    $student = User::findForLogin($username);

    if ($assignmentId === null || $student === null || Submission::findFor($assignmentId, (int) $student['id']) !== null) {
        continue;
    }

    [$hour, $minute] = array_map('intval', explode(':', $time));
    $at = min(new DateTimeImmutable(), $today->modify(($days >= 0 ? '+' : '') . $days . ' days')->setTime($hour, $minute));
    $stored = $file !== null && !demo_hosted() ? FileStorage::put($file[1], $file[0], 'submissions') : null;

    Database::transaction(static function () use ($assignmentId, $student, $body, $at, $stored): void {
        $id = Submission::handIn($assignmentId, (int) $student['id'], $body, $at);
        if ($stored !== null) {
            SubmissionFile::create($id, $stored);
        }
    });

    $submitted++;
}

printf("U shtuan %d dorëzime.\n", $submitted);

// ---------------------------------------------------------------------
// The teachers' answers (T12): [assignment, student, mark or null = back
// for revision, points, comment]. Only work still waiting is touched.
// ---------------------------------------------------------------------
$answers = [
    ['Ekuacionet kuadratike', 'blend.hoxha', 4, '17', 'Punë e mirë. Te ushtrimi 9 shpjegove saktë pse nuk ka zgjidhje reale; kujdes me shenjat te ushtrimi 4.'],
    ['Ekuacionet kuadratike', 'diellza.morina', null, null, 'Te ushtrimi 7 kontrollo shenjën e rrënjës së dytë dhe shkruaj hapat e zgjidhjes. Pastaj dorëzoje përsëri.'],
    ['Pyetjet e kapitullit 4: qeliza', 'blend.hoxha', 5, null, 'Përgjigje të plota dhe të sakta.'],
    ['Pyetjet e kapitullit 4: qeliza', 'diellza.morina', 3, null, 'Përgjigjet janë kryesisht të sakta, por u dorëzuan me vonesë dhe pyetja 6 mungon.'],
];

$reviewed = 0;
foreach ($answers as [$title, $username, $mark, $points, $comment]) {
    $assignmentId = $ids[$title] ?? null;
    $student = User::findForLogin($username);
    $own = $assignmentId !== null && $student !== null ? Submission::findFor($assignmentId, (int) $student['id']) : null;

    if ($own === null || $own['status'] !== 'submitted') {
        continue;
    }

    $submission = Submission::find((int) $own['id']);
    $assignment = Assignment::find($assignmentId);
    $teacherId = (int) $assignment['teacher_id'];

    if ($mark === null) {
        Reviews::returnForRevision($submission, $assignment, $comment, $teacherId);
    } else {
        $pointsValue = $points !== null && $assignment['max_points'] !== null ? number_format((float) $points, 2, '.', '') : null;
        Reviews::review($submission, $assignment, $mark, $pointsValue, $comment, $teacherId);
    }
    $reviewed++;
}

printf("U vlerësuan ose u kthyen %d dorëzime.\n", $reviewed);

// ---------------------------------------------------------------------
// Tests and marks in the grade book (T13). Assessments: [grade, section,
// subject, title, description, days from today, type, points, results
// (username => points)]. One was held and has its results, one was held and
// waits for them, the others are ahead. The students are notified of their marks.
// ---------------------------------------------------------------------
$tests = [
    [12, 1, 'Matematikë', 'Testi i kapitullit 2: funksionet', 'Funksioni linear dhe ai kuadratik: grafikët, zerot, monotonia.', -8, 'test', '20',
     ['ariana.gashi' => '15', 'blend.hoxha' => '18', 'diellza.morina' => '13', 'lorik.berisha' => '11']],
    [12, 1, 'Matematikë', 'Provimi i gjysmëvjetorit', 'E gjithë lënda e gjysmëvjetorit të parë. Sillni kalkulatorin.', 9, 'exam', '50', []],
    [11, 5, 'Matematikë', 'Kontroll: progresionet', 'Progresionet aritmetike: termi i n-të dhe shuma e n termave të parë.', 2, 'test', null, []],
    [10, 13, 'Matematikë', 'Testi: bashkësitë', 'Veprimet me bashkësi dhe diagramet e Venit.', -3, 'test', '25', []],
];

$gradeTypes = array_column(GradeType::all(), null, 'code');
$classSubjectOf = static function (int $grade, int $section, string $subjectName) use ($classes): ?array {
    foreach (isset($classes[$grade . '-' . $section]) ? ClassSubject::forClass($classes[$grade . '-' . $section]) : [] as $row) {
        if ($row['subject_name'] === $subjectName && $row['teacher_id'] !== null) {
            return $row;
        }
    }

    return null;
};

$scheduled = 0;
foreach ($tests as [$grade, $section, $subjectName, $title, $description, $days, $type, $points, $results]) {
    $classSubject = $classSubjectOf($grade, $section, $subjectName);
    if ($classSubject === null || Assessment::idIn((int) $classSubject['id'], $title) !== null) {
        continue;
    }

    $date = $today->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    $teacherId = (int) $classSubject['teacher_id'];
    $id = Assessments::create([
        'class_subject_id' => (int) $classSubject['id'],
        'term_id'          => (int) (Term::forDate((int) $year['id'], $date)['id'] ?? 0),
        'grade_type_id'    => (int) $gradeTypes[$type]['id'],
        'title'            => $title,
        'description'      => $description,
        'scheduled_on'     => $date,
        'max_points'       => $points !== null ? number_format((float) $points, 2, '.', '') : null,
    ], $teacherId);
    $scheduled++;

    if ($results !== []) {
        $assessment = Assessment::find($id);
        $byStudent = [];
        foreach ($results as $username => $score) {
            $student = User::findForLogin($username);
            if ($student !== null) {
                $byStudent[(int) $student['id']] = $score;
            }
        }
        [$rows] = AssessmentResults::read($assessment, array_keys($byStudent), [], $byStudent);
        AssessmentResults::save($assessment, $rows, $teacherId);
    }
}

printf("U caktuan %d vlerësime.\n", $scheduled);

// Marks entered by hand: [grade, section, subject, username, mark, type, for what, comment, days from today]
$manual = [
    [12, 1, 'Matematikë', 'ariana.gashi', 4, 'oral', 'Funksioni linear', null, -5],
    [12, 1, 'Matematikë', 'lorik.berisha', 3, 'oral', 'Funksioni linear', 'Përgjigje e saktë, por pa i shpjeguar hapat.', -4],
    [12, 1, 'Matematikë', 'diellza.morina', 5, 'classwork', 'Puna në grupe: grafikët', null, -2],
    [11, 5, 'Matematikë', 'era.kelmendi', 5, 'oral', 'Progresionet aritmetike', null, -1],
];

$marked = 0;
foreach ($manual as [$grade, $section, $subjectName, $username, $mark, $type, $title, $comment, $days]) {
    $classSubject = $classSubjectOf($grade, $section, $subjectName);
    $student = User::findForLogin($username);
    if ($classSubject === null || $student === null || Grade::manualIdIn((int) $classSubject['id'], (int) $student['id'], $title) !== null) {
        continue;
    }

    $date = $today->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    Marks::addManual($classSubject, [
        'student_id'    => (int) $student['id'],
        'term_id'       => (int) (Term::forDate((int) $year['id'], $date)['id'] ?? 0),
        'grade_type_id' => (int) $gradeTypes[$type]['id'],
        'grade'         => $mark,
        'title'         => $title,
        'comment'       => $comment,
        'graded_on'     => $date,
    ], $gradeTypes[$type]['name'], (int) $classSubject['teacher_id']);
    $marked++;
}

printf("U shtuan %d nota në ditar.\n", $marked);
