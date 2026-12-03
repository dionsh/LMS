<?php
/**
 * The student's dashboard (Paneli, ARCHITECTURE §11.7): the greeting with the
 * class and its homeroom teacher, then five modules — the day (the lesson now
 * and next, today's lessons), homework still to do, the assessments ahead,
 * the latest marks with the term's average, and the announcements. Each one
 * says so in a sentence when it has nothing to show.
 *
 * @var array $user
 * @var DateTimeImmutable $now
 * @var array|null  $class     SchoolClass::forStudent(), with the homeroom teacher
 * @var array|null  $view      TimetableView::forClass()
 * @var list<array> $todo      assignments still to do (new, returned), soonest deadline first, each with its 'state'
 * @var int         $todoCount
 * @var int         $lateOpen  assignments whose deadline has passed but which still accept late work
 * @var list<array> $tests     Assessment::forStudent(…, upcoming: true), the first few
 * @var int         $testCount
 * @var list<array> $marks     Grade::recentForStudent()
 * @var array|null  $term      the term of today
 * @var array{value: ?float, basis: ?string, counted: int} $overall  GradeBook::overall() of that term
 * @var list<array> $announcements
 * @var int         $announcementCount
 * @var array|null  $schoolNews  the newest published post of the school's site
 */

use App\Services\Assessments;
use App\Services\GradeBook;
use App\Services\Marks;
use App\Support\Format;
use App\Support\Labels;

$hasLessons = $view !== null && $view['lessons'] > 0;
$today = $now->format('Y-m-d');
$count = static fn (int $n): string => $n > 0 ? ' <span class="card__count">' . e($n) . '</span>' : '';
?>
<header class="page-header">
    <div>
        <p class="kicker"><?= e(Format::ucfirst(sq_date($now, 'long'))) ?></p>
        <h1 class="page-header__title"><?= e(Format::greeting($now)) ?>, <?= e($user['first_name']) ?>.</h1>
        <?php if ($class !== null): ?>
            <p class="lead">
                Klasa <?= e(Format::classLabel((int) $class['grade_level'], (int) $class['section'])) ?>
                <?php if ($class['teacher_first_name'] !== null): ?>
                    · Kujdestari: <?= e(Format::personName($class['teacher_title'], $class['teacher_first_name'], $class['teacher_last_name'])) ?>
                <?php endif; ?>
            </p>
        <?php else: ?>
            <p class="lead">Ende nuk jeni regjistruar në një klasë. Për ndihmë drejtohuni administratës së shkollës.</p>
        <?php endif; ?>
    </div>
    <?php if ($hasLessons): ?>
        <a class="btn btn--secondary" href="<?= e(url('/nxenesi/orari')) ?>"><?= icon('calendar') ?>Orari javor</a>
    <?php endif; ?>
</header>

<div class="dashboard">
    <?php if ($class !== null): ?>
        <?php if ($hasLessons): ?>
            <div class="span-7">
                <?= partial('partials/schedule-now', [
                    'state'      => $view['state'],
                    'schoolDay'  => $view['schoolDay'],
                    'hasLessons' => $view['today'] !== [],
                    'day'        => $view['day'],
                ]) ?>
            </div>
            <section class="card span-5" aria-labelledby="today-title">
                <header class="card__head">
                    <h2 class="card__title" id="today-title"><?= $view['schoolDay'] ? 'Sot' : e(Format::ucfirst(Labels::day($view['firstDay']))) ?></h2>
                    <a class="link-arrow" href="<?= e(url('/nxenesi/orari')) ?>">Java <?= icon('arrow-right') ?></a>
                </header>
                <?= partial('partials/timetable-day', [
                    'periods' => $view['periods'],
                    'lessons' => $view['week'][$view['firstDay']] ?? [],
                    'current' => $view['schoolDay'] ? $view['current'] : null,
                    'compact' => true,
                ]) ?>
            </section>
        <?php else: ?>
            <section class="card span-12" aria-labelledby="today-title">
                <header class="card__head"><h2 class="card__title" id="today-title">Orari</h2></header>
                <?= partial('partials/module-empty', [
                    'icon'  => 'calendar',
                    'title' => 'Orari i klasës suaj ende nuk është gati.',
                    'text'  => 'Sapo administrata ta plotësojë, këtu shfaqen ora që po zhvillohet dhe orët e ditës.',
                ]) ?>
            </section>
        <?php endif; ?>

        <section class="card span-7" aria-labelledby="homework-title">
            <header class="card__head">
                <h2 class="card__title" id="homework-title">Detyrat në pritje<?= $count($todoCount) ?></h2>
                <a class="link-arrow" href="<?= e(url('/nxenesi/detyrat')) ?>">Të gjitha<span class="visually-hidden"> detyrat</span> <?= icon('arrow-right') ?></a>
            </header>
            <?php if ($todo === []): ?>
                <?= partial('partials/module-empty', [
                    'title' => 'Nuk keni detyra në pritje.',
                    'text'  => 'Detyrat e reja shfaqen këtu bashkë me afatin e tyre.',
                ]) ?>
            <?php else: ?>
                <ul class="item-list" role="list">
                    <?php foreach ($todo as $item): ?>
                        <?= partial('partials/assignment-item', ['item' => $item, 'now' => $now]) ?>
                    <?php endforeach; ?>
                </ul>
                <?php if ($todoCount > count($todo)): ?>
                    <?php $more = $todoCount - count($todo); ?>
                    <p class="module-note"><?= $more === 1 ? 'Edhe 1 detyrë tjetër' : 'Edhe ' . e($more) . ' detyra të tjera' ?> te <a href="<?= e(url('/nxenesi/detyrat')) ?>">Detyrat</a>.</p>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($lateOpen > 0): ?>
                <p class="module-note">
                    <?= icon('info', 'icon--sm') ?>
                    <span><?= $lateOpen === 1 ? '1 detyrë me afat të kaluar pranohet' : e($lateOpen) . ' detyra me afat të kaluar pranohen' ?> ende me vonesë.
                    <a href="<?= e(url('/nxenesi/detyrat') . '#group-missed') ?>">Shikoji</a></span>
                </p>
            <?php endif; ?>
        </section>

        <section class="card span-5" aria-labelledby="tests-title">
            <header class="card__head">
                <h2 class="card__title" id="tests-title">Vlerësimet e ardhshme<?= $count($testCount) ?></h2>
                <a class="link-arrow" href="<?= e(url('/nxenesi/vleresimet')) ?>">Të gjitha<span class="visually-hidden"> vlerësimet</span> <?= icon('arrow-right') ?></a>
            </header>
            <?php if ($tests === []): ?>
                <?= partial('partials/module-empty', [
                    'icon'  => 'calendar',
                    'title' => 'Nuk ka teste të caktuara.',
                    'text'  => 'Kur mësimdhënësit caktojnë një test apo provim, ai shfaqet këtu me datën e tij.',
                ]) ?>
            <?php else: ?>
                <ul class="item-list" role="list">
                    <?php foreach ($tests as $test): ?>
                        <?php $soon = Assessments::soon((string) $test['scheduled_on'], $today); ?>
                        <li>
                            <div>
                                <span class="item__kicker"><?= e($test['subject_name']) ?> · <?= e($test['type_name']) ?></span>
                                <span class="item__title"><?= e($test['title']) ?></span>
                                <span class="item__meta">
                                    <?= e(Format::ucfirst(sq_date($test['scheduled_on'], 'day'))) ?><?= $test['max_points'] !== null ? ' · ' . e(Format::points((string) $test['max_points'])) . ' pikë' : '' ?>
                                </span>
                            </div>
                            <?php if ($soon !== ''): ?>
                                <span class="badge badge--<?= in_array($soon, ['Sot', 'Nesër'], true) ? 'warning' : 'info' ?>"><?= e($soon) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card span-5" aria-labelledby="marks-title">
            <header class="card__head">
                <h2 class="card__title" id="marks-title">Notat e fundit</h2>
                <a class="link-arrow" href="<?= e(url('/nxenesi/notat')) ?>">Të gjitha<span class="visually-hidden"> notat</span> <?= icon('arrow-right') ?></a>
            </header>
            <?php if ($marks === []): ?>
                <?= partial('partials/module-empty', [
                    'icon'  => 'chart',
                    'title' => 'Ende nuk keni nota këtë vit shkollor.',
                    'text'  => 'Notat shfaqen këtu sapo t’i vendosin mësimdhënësit.',
                ]) ?>
            <?php else: ?>
                <?php if ($term !== null && $overall['value'] !== null): ?>
                    <p class="module-figure">
                        <span class="module-figure__value"><?= e(Format::average($overall['value'])) ?></span>
                        <span class="module-figure__label">
                            Mesatarja e përgjithshme · <?= e(Labels::term((int) $term['sort_order'])) ?>
                            <span class="module-figure__basis"><?= $overall['basis'] === 'term' ? 'Sipas notave të gjysmëvjetorit' : 'Sipas mesatareve të lëndëve' ?></span>
                        </span>
                    </p>
                <?php endif; ?>
                <ul class="item-list" role="list">
                    <?php foreach ($marks as $mark): ?>
                        <?php
                        $grade = (int) $mark['grade'];
                        $what = Marks::what($mark['type_name'], GradeBook::title($mark));
                        $label = $grade . ' · ' . Labels::grade($grade) . ' — ' . $mark['subject_name'] . ', ' . GradeBook::describe($mark);
                        ?>
                        <li>
                            <div class="mark-line">
                                <?php if ((int) $mark['class_id'] === (int) $class['id']): ?>
                                    <a class="grade grade--<?= e($grade) ?>" href="<?= e(url('/nxenesi/lendet/' . $mark['class_subject_id']) . '#nota-' . $mark['id']) ?>" title="<?= e(Labels::grade($grade)) ?>" aria-label="<?= e($label) ?>"><?= e($grade) ?></a>
                                <?php else: ?>
                                    <span class="grade grade--<?= e($grade) ?>" title="<?= e(Labels::grade($grade)) ?>"><?= e($grade) ?><span class="visually-hidden"> · <?= e(Labels::grade($grade)) ?></span></span>
                                <?php endif; ?>
                                <span class="mark-line__text">
                                    <span class="item__title"><?= e($mark['subject_name']) ?></span>
                                    <span class="item__meta"><?= e($what) ?></span>
                                </span>
                            </div>
                            <span class="meta item__date"><?= e(Format::date($mark['graded_on'], 'day_month')) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="card <?= $class !== null ? 'span-7' : 'span-12' ?>" aria-labelledby="news-title">
        <header class="card__head">
            <h2 class="card__title" id="news-title">Njoftimet<?= $count($announcementCount) ?></h2>
            <a class="link-arrow" href="<?= e(url('/nxenesi/njoftimet')) ?>">Të gjitha<span class="visually-hidden"> njoftimet</span> <?= icon('arrow-right') ?></a>
        </header>
        <?php if ($announcements === []): ?>
            <?= partial('partials/module-empty', [
                'icon'  => 'megaphone',
                'title' => 'Nuk ka njoftime për ju.',
                'text'  => 'Njoftimet e shkollës dhe të klasës suaj shfaqen këtu.',
            ]) ?>
        <?php else: ?>
            <?= partial('partials/announcement-brief', ['announcements' => $announcements, 'listPath' => '/nxenesi/njoftimet', 'now' => $now]) ?>
        <?php endif; ?>
        <?php if ($schoolNews !== null): ?>
            <p class="module-note school-news">
                <?= icon('newspaper', 'icon--sm') ?>
                <span>Nga shkolla: <a href="<?= e(url('/lajme/' . $schoolNews['slug'])) ?>"><?= e($schoolNews['title']) ?></a></span>
            </p>
        <?php endif; ?>
    </section>
</div>
