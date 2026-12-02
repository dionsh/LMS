<?php

declare(strict_types=1);

/*
 * DEVELOPMENT ONLY — sample announcements, so the Njoftimet pages (and the
 * dashboards) have something to show:
 *   - from the administration (prove.admin): a pinned welcome for everyone,
 *     one for the students, one for the teachers, and one for the students
 *     whose last day has passed (it shows only in the administrator's list);
 *   - from prove.mesimdhenes: one for XII-1 and one for XI-5 that shows
 *     until a few days from now.
 * Times are counted from the day the script runs.
 *
 *   php database/demo/announcements.php
 *
 * Run it after test-accounts.php and school.php. Safe to run again: an
 * announcement its author already has (the same title) is left as it is.
 * The tests never depend on it.
 */

use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\SchoolClass;
use App\Models\User;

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
$admin = User::findForLogin('prove.admin') ?? exit("Mungon llogaria prove.admin. Ekzekutoni së pari database/demo/test-accounts.php.\n");
$teacher = User::findForLogin('prove.mesimdhenes') ?? exit("Mungon llogaria prove.mesimdhenes. Ekzekutoni së pari database/demo/test-accounts.php.\n");

$classId = static function (int $grade, int $section) use ($year): ?int {
    foreach (SchoolClass::optionsForYear((int) $year['id']) as $class) {
        if ((int) $class['grade_level'] === $grade && (int) $class['section'] === $section) {
            return (int) $class['id'];
        }
    }

    return null;
};

$now = new DateTimeImmutable();
$today = $now->setTime(0, 0);

// [author, audience, [grade, section] or null, title, body, pinned, published: days ago and time, last day: days from today or null]
$samples = [
    [$admin, 'everyone', null, 'Mirë se vini në portalin e shkollës',
     "Këtu gjeni orarin, detyrat, vlerësimet dhe notat tuaja, si dhe njoftimet e shkollës dhe të mësimdhënësve.\n\nNëse keni harruar fjalëkalimin ose diçka nuk punon si duhet, drejtojuni administratës së shkollës.",
     true, [6, '08:00'], null],
    [$admin, 'students', null, 'Mbledhja me prindër',
     "Të enjten, në ora 17:00, mbahet mbledhja me prindër për të gjitha klasat. Ju lutemi njoftoni prindërit tuaj.\n\nKujdestarët i presin prindërit në klasat e tyre.",
     false, [1, '10:30'], 9],
    [$admin, 'teachers', null, 'Mbledhja e këshillit të mësimdhënësve',
     'Mbledhja e këshillit të mësimdhënësve mbahet të hënën pas orës së fundit të paradites, në sallën e mësimdhënësve. Rendi i ditës: rezultatet e gjysmëvjetorit të parë dhe garat shkollore.',
     false, [2, '12:00'], null],
    [$admin, 'students', null, 'Regjistrimi për garat e matematikës',
     'Nxënësit që duan të marrin pjesë në garat shkollore të matematikës regjistrohen te kujdestari i klasës deri të premten.',
     false, [20, '09:00'], -5],
    [$teacher, 'class', [12, 1], 'Testi i ardhshëm në matematikë',
     "Për testin e ardhshëm përsëritni ushtrimet e kapitullit që zgjidhëm në orë.\n\nLejohet makina llogaritëse e thjeshtë; telefonat jo.",
     false, [0, '07:40'], null],
    [$teacher, 'class', [11, 5], 'Konsultime në matematikë',
     'Këtë javë, të mërkurën pas orës së pestë, jam në kabinetin e matematikës për këdo që ka pyetje nga detyrat e shtëpisë.',
     false, [3, '13:20'], 4],
];

$added = 0;
foreach ($samples as [$author, $audience, $class, $title, $body, $pinned, [$daysAgo, $time], $lastDay]) {
    if (Announcement::idByTitle((int) $author['id'], $title) !== null) {
        continue;
    }

    $class = $class !== null ? $classId(...$class) : null;
    if ($audience === 'class' && $class === null) {
        continue;
    }

    // Never ahead of now: one "from this morning" run at 07:00 is published a few minutes ago
    [$hour, $minute] = array_map('intval', explode(':', $time));
    $published = min($today->modify('-' . $daysAgo . ' days')->setTime($hour, $minute), $now->modify('-5 minutes'));

    Announcement::create([
        'title'        => $title,
        'body'         => $body,
        'audience'     => $audience,
        'class_id'     => $class,
        'is_pinned'    => $pinned,
        'published_at' => $published->format('Y-m-d H:i:s'),
        'expires_at'   => $lastDay !== null ? $today->modify(($lastDay >= 0 ? '+' : '') . $lastDay . ' days')->format('Y-m-d') . ' 23:59:59' : null,
    ], (int) $author['id']);
    $added++;
}

printf("U shtuan %d njoftime.\n", $added);
