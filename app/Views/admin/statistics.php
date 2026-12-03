<?php
/**
 * Statistikat: the school year in figures — who has started using the
 * portal, how homework is handed in and marked, how the marks are spread,
 * and the same per class. Bars are <progress> elements (no inline styles).
 *
 * @var array|null $year
 * @var array{access: array, coursework: array, marks: array, classes: list<array>} $stats  SchoolStatistics::forYear()
 */

use App\Services\SchoolStatistics;
use App\Support\Format;
use App\Support\Labels;

$access = $stats['access'];
$work = $stats['coursework'];
$marks = $stats['marks'];
$most = max(1, ...array_values($marks['distribution']));
$average = null;
if ($marks['total'] > 0) {
    $sum = 0;
    foreach ($marks['distribution'] as $grade => $count) {
        $sum += $grade * $count;
    }
    $average = $sum / $marks['total'];
}
?>
<header class="page-header">
    <div>
        <p class="kicker">Sistemi<?= $year !== null ? ' · Viti shkollor ' . e($year['name']) : '' ?></p>
        <h1 class="page-header__title">Statistikat</h1>
        <p class="lead">Viti shkollor në shifra: hyrja në portal, detyrat dhe notat, për gjithë shkollën dhe për çdo klasë.</p>
    </div>
</header>

<div class="grid grid--stats">
    <div class="stat">
        <span class="stat__label">Nxënës që kanë hyrë</span>
        <span class="stat__value"><?= e(SchoolStatistics::percent($access['students_share'])) ?></span>
        <span class="stat__meta"><?= e(sq_number($access['students_signed'])) ?> nga <?= e(sq_number($access['students'])) ?> · <?= e(sq_number($access['students_credentials'])) ?> me fletë hyrjeje</span>
    </div>
    <div class="stat">
        <span class="stat__label">Mësimdhënës që kanë hyrë</span>
        <span class="stat__value"><?= e(SchoolStatistics::percent($access['teachers_share'])) ?></span>
        <span class="stat__meta"><?= e(sq_number($access['teachers_signed'])) ?> nga <?= e(sq_number($access['teachers'])) ?> · <?= e(sq_number($access['teachers_credentials'])) ?> me fletë hyrjeje</span>
    </div>
    <div class="stat">
        <span class="stat__label">Detyra të dorëzuara</span>
        <span class="stat__value"><?= e(SchoolStatistics::percent($work['handed_share'])) ?></span>
        <span class="stat__meta"><?= $work['expected'] > 0 ? e(sq_number($work['handed_in_due'])) . ' nga ' . e(sq_number($work['expected'])) . ', me afat të kaluar' : 'Ende asnjë afat i kaluar' ?></span>
    </div>
    <div class="stat">
        <span class="stat__label">Nota këtë vit</span>
        <span class="stat__value"><?= e(sq_number($marks['total'])) ?></span>
        <span class="stat__meta"><?= $average !== null ? 'Mesatarja ' . e(Format::average($average)) : 'Ende pa nota' ?></span>
    </div>
</div>

<div class="dashboard portal-section">
    <section class="card span-7" aria-labelledby="work-title">
        <header class="card__head"><h2 class="card__title" id="work-title">Detyrat</h2><a class="link-arrow" href="<?= e(url('/admin/detyrat')) ?>">Të gjitha <?= icon('arrow-right') ?></a></header>
        <dl class="details">
            <div><dt>Të publikuara</dt><dd><?= e(sq_number($work['published'])) ?><?= $work['drafts'] > 0 ? ' <span class="meta">· ' . e($work['drafts']) . ' skica</span>' : '' ?></dd></div>
            <div><dt>Me afat të kaluar</dt><dd><?= e(sq_number($work['due'])) ?></dd></div>
            <div><dt>Të dorëzuara prej tyre</dt><dd><?= e(sq_number($work['handed_in_due'])) ?> nga <?= e(sq_number($work['expected'])) ?> të pritura · <?= e(SchoolStatistics::percent($work['handed_share'])) ?></dd></div>
            <div><dt>Me vonesë</dt><dd><?= e(sq_number($work['late'])) ?> nga <?= e(sq_number($work['handed_in'])) ?> · <?= e(SchoolStatistics::percent($work['late_share'])) ?></dd></div>
            <div><dt>Të vlerësuara</dt><dd><?= e(sq_number($work['reviewed'])) ?></dd></div>
            <div><dt>Në pritje të vlerësimit</dt><dd><?= e(sq_number($work['waiting'])) ?></dd></div>
            <div><dt>Kthyer për përmirësim</dt><dd><?= e(sq_number($work['returned'])) ?></dd></div>
        </dl>
    </section>

    <section class="card span-5" aria-labelledby="marks-title">
        <header class="card__head"><h2 class="card__title" id="marks-title">Notat</h2><a class="link-arrow" href="<?= e(url('/admin/notat')) ?>">Të gjitha <?= icon('arrow-right') ?></a></header>
        <?php if ($marks['total'] === 0): ?>
            <?= partial('partials/module-empty', ['icon' => 'chart', 'title' => 'Ende nuk ka nota këtë vit shkollor.']) ?>
        <?php else: ?>
            <ul class="spread" role="list">
                <?php foreach ([5, 4, 3, 2, 1] as $grade): ?>
                    <?php $count = (int) ($marks['distribution'][$grade] ?? 0); ?>
                    <li class="spread__row">
                        <span class="grade grade--sm grade--<?= e($grade) ?>"><?= e($grade) ?></span>
                        <span class="spread__label"><?= e(Labels::grade($grade)) ?></span>
                        <progress class="progress spread__bar" value="<?= e($count) ?>" max="<?= e($most) ?>" aria-hidden="true"></progress>
                        <span class="spread__count num"><?= e(sq_number($count)) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <dl class="details spread__terms">
                <?php foreach ($marks['terms'] as $term): ?>
                    <div>
                        <dt><?= e(Labels::term((int) $term['term']['sort_order'])) ?></dt>
                        <dd><?= $term['marks'] > 0 ? e(sq_number($term['marks'])) . ' nota · mesatarja ' . e(Format::average($term['average'])) : '<span class="meta">Ende pa nota</span>' ?>
                            <?= $term['decided'] > 0 ? '<span class="meta"> · ' . e(sq_number($term['decided'])) . ' nota gjysmëvjetori</span>' : '' ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </section>
</div>

<section class="portal-section" aria-labelledby="classes-title">
    <header class="section-head">
        <h2 class="section-head__title" id="classes-title">Sipas klasave</h2>
        <span class="meta"><?= e(count($stats['classes'])) ?> klasa</span>
    </header>
    <?php if ($stats['classes'] === []): ?>
        <p class="meta">Ky vit shkollor ende nuk ka klasa.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--stack">
                <caption class="visually-hidden">Hyrja në portal, detyrat dhe notat e çdo klase</caption>
                <thead>
                    <tr>
                        <th scope="col">Klasa</th>
                        <th scope="col" class="num">Nxënës</th>
                        <th scope="col">Kanë hyrë</th>
                        <th scope="col" class="num">Detyra</th>
                        <th scope="col">Të dorëzuara</th>
                        <th scope="col" class="num">Nota</th>
                        <th scope="col" class="num">Mesatarja</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($stats['classes'] as $class): ?>
                        <?php $students = (int) $class['students']; ?>
                        <tr>
                            <th scope="row" data-label="Klasa"><a class="table__link" href="<?= e(url('/admin/klasat/' . $class['id'])) ?>"><?= e(Format::classLabel((int) $class['grade_level'], (int) $class['section'])) ?></a></th>
                            <td data-label="Nxënës" class="num"><?= e($students) ?></td>
                            <td data-label="Kanë hyrë"><?= $students > 0 ? e($class['signed_in']) . ' nga ' . e($students) : '<span class="meta">—</span>' ?></td>
                            <td data-label="Detyra" class="num"><?= e($class['assignments']) ?></td>
                            <td data-label="Të dorëzuara"><?= e(SchoolStatistics::percent($class['handed_share'])) ?></td>
                            <td data-label="Nota" class="num"><?= e($class['marks']) ?></td>
                            <td data-label="Mesatarja" class="num"><?= e(Format::average($class['average'] !== null ? (float) $class['average'] : null)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
