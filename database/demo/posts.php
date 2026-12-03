<?php

declare(strict_types=1);

/*
 * DEVELOPMENT ONLY — sample news, so the public site (Ballina, Lajme, an
 * article, "Në fokus") and the dashboards have something to show:
 *   - six published posts across the four sections, published over the last
 *     three weeks, one of them in "Në fokus" with the school's photo as its cover;
 *   - one draft, which only the administrator sees.
 * Dates are counted from the day the script runs. The texts are samples:
 * they must never reach the live server (the launch checklist removes them).
 *
 *   php database/demo/posts.php
 *
 * Run it after test-accounts.php. Safe to run again: a post with the same
 * title is left as it is. The tests never depend on it.
 */

use App\Models\Post;
use App\Models\PostCategory;
use App\Models\User;
use App\Services\CoverImages;
use App\Services\Posts;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/app/bootstrap.php';

// Development, or the class project's hosted copy through database/install.php --demo (mode.php)
require __DIR__ . '/mode.php';
demo_allowed();

$admin = User::findForLogin('prove.admin') ?? exit("Mungon llogaria prove.admin. Ekzekutoni së pari database/demo/test-accounts.php.\n");
$section = static function (string $slug): int {
    return (int) (PostCategory::findBySlug($slug)['id'] ?? exit("Mungon kategoria “{$slug}”. Importoni database/seed.sql.\n"));
};
$now = new DateTimeImmutable();

// [section, title, summary, text, published: days ago and time (null = a draft), in "Në fokus", with the school's photo]
$samples = [
    ['lajme', 'Portali mësimor i shkollës hapet për nxënësit dhe mësimdhënësit',
     'Orari, detyrat, vlerësimet, notat dhe njoftimet e shkollës tani janë në një vend, në telefon dhe në kompjuter.',
     "Nga kjo javë, nxënësit dhe mësimdhënësit e shkollës hyjnë në **portalin mësimor** me llogarinë që u jep administrata.\n\n## Çfarë gjejnë nxënësit\n- orarin e klasës dhe orën që po zhvillohet;\n- detyrat me afatin e tyre, që i dorëzojnë drejt në portal;\n- notat dhe komentet e mësimdhënësve;\n- njoftimet e shkollës dhe të klasës.\n\n## Si hyhet\nÇdo nxënës merr nga kujdestari i klasës një *fletë hyrjeje* me emrin e përdoruesit dhe një fjalëkalim të përkohshëm. Në hyrjen e parë zgjidh fjalëkalimin e vet.\n\n> Qëllimi është që askush të mos humbasë një detyrë apo një njoftim.\n\nPër çdo vështirësi, drejtohuni administratës së shkollës.",
     [5, '10:00'], true, true],
    ['shpallje', 'Orari i mësimit për vitin shkollor 2026/2027',
     'Klasat XI dhe XII e kanë mësimin paradite, klasat X pasdite. Orari i plotë i çdo klase është në portal.',
     "Mësimi zhvillohet në dy ndërrime, nga e hëna në të premten.\n\n- **Paradite**, nga ora 08:00: klasat XI-1 deri XI-7 dhe XII-1 deri XII-15.\n- **Pasdite**, nga ora 14:00: klasat X-1 deri X-15 dhe XI-8 deri XI-15.\n\nÇdo klasë ka gjashtë orë mësimi në ditë, me dy pushime të mëdha pas orës së dytë dhe të katërt. Nxënësit e shohin orarin e klasës së tyre në portal, bashkë me ndryshimet e tij.",
     [12, '09:00'], false, false],
    ['aktivitete', 'Java e shkencës: eksperimente në laboratorin e kimisë',
     'Nxënësit e klasave të njëmbëdhjeta i paraqitën shokëve eksperimentet e tyre.',
     "Gjatë javës së shkencës, nxënësit e klasave të njëmbëdhjeta përgatitën në grupe eksperimente të vogla dhe ua shpjeguan shokëve të klasave të tjera.\n\n## Disa nga eksperimentet\n1. reaksionet e acideve me bazat dhe ndryshimi i ngjyrës;\n2. kristalizimi i kripës;\n3. matja e pH-së në pije të ndryshme.\n\nAktiviteti u përgatit nga mësimdhënësit e kimisë dhe të biologjisë.",
     [8, '12:30'], false, false],
    ['arritje', 'Nxënësit e shkollës në garën rajonale të matematikës',
     'Pesë nxënës të klasave XII përfaqësuan shkollën në garën rajonale.',
     "Pesë nxënës të klasave të dymbëdhjeta përfaqësuan shkollën në garën rajonale të matematikës, ku zgjidhën detyra nga algjebra, gjeometria dhe kombinatorika.\n\nPërgatitja u bë gjatë orëve shtesë pas mësimit, me mësimdhënësit e matematikës. Urime të gjithë pjesëmarrësve!",
     [3, '15:00'], false, false],
    ['lajme', 'Takimi me prindërit e klasave të dhjeta',
     'Kujdestarët e klasave X takojnë prindërit për të folur për fillimin e gjimnazit.',
     "Kujdestarët e klasave të dhjeta i ftojnë prindërit në një takim për fillimin e gjimnazit: orari, mënyra e vlerësimit dhe portali mësimor.\n\nTakimi mbahet në sallat e klasave, pas mësimit të pasdites. Prindërit mund ta shohin orarin e klasës së fëmijës së tyre bashkë me të në portal.",
     [1, '17:30'], false, false],
    ['arritje', 'Ekipi i debatit në finalen e turneut të shkollave',
     'Ekipi i debatit të shkollës arriti finalen e turneut të shkollave të mesme.',
     "Ekipi i debatit të shkollës, i përbërë nga nxënës të klasave XI dhe XII, arriti finalen e turneut të shkollave të mesme.\n\nNë rrugën drejt finales, ekipi debatoi për tema nga arsimi, mjedisi dhe teknologjia. Faleminderit mësimdhënëseve dhe mësimdhënësve që i përgatitën.",
     [20, '11:00'], false, false],
    ['aktivitete', 'Festa e fundvitit (skicë)',
     null,
     "Teksti i kësaj skice plotësohet sapo të caktohet data e festës.",
     null, false, false],
];

$added = 0;
foreach ($samples as [$slug, $title, $summary, $body, $published, $featured, $withPhoto]) {
    if (Post::idByTitle($title) !== null) {
        continue;
    }

    $id = Post::create([
        'category_id'   => $section($slug),
        'title'         => $title,
        'slug'          => Posts::slugFor($title, null),
        'excerpt'       => $summary,
        'body'          => $body,
        // The hosted copy's disk is wiped at every restart: its photo is part of the image (Dockerfile)
        'cover_image'   => $withPhoto ? (demo_hosted() ? 'posts/demo-shkolla.jpg' : CoverImages::copy(root_path('public/assets/img/school.jpg'))) : null,
        'cover_caption' => $withPhoto ? 'Ndërtesa e shkollës' : null,
        'is_featured'   => $featured,
    ], (int) $admin['id']);

    if ($published !== null) {
        [$daysAgo, $time] = $published;
        Post::publish($id, new DateTimeImmutable($now->modify("-{$daysAgo} days")->format('Y-m-d') . ' ' . $time));
    }

    $added++;
}

echo "Lajmet shembull: {$added} të shtuara, " . (count($samples) - $added) . " ishin tashmë.\n";
