<?php
/**
 * One subject of the student's class: who teaches it, the student's marks
 * per term (each row an anchor #nota-{id} that the chips on Notat open), its
 * lessons in the week, its homework.
 *
 * @var array $classSubject  ClassSubject::find()
 * @var array $class         SchoolClass::find()
 * @var list<array> $lessons ScheduleEntry::forClassSubject()
 * @var array{todo: list<array>, done: list<array>, missed: list<array>} $groups
 * @var list<array> $terms               terms that have started or hold a mark
 * @var array<int, list<array>> $byTerm  term id => the student's marks
 * @var array<int, array> $termGrades    term id => term grade
 * @var DateTimeImmutable $now
 */

use App\Services\GradeBook;
use App\Support\Format;
use App\Support\Labels;

$assignments = array_merge($groups['todo'], $groups['done'], $groups['missed']);
$teacher = $classSubject['teacher_first_name'] !== null
    ? Format::personName($classSubject['teacher_title'], $classSubject['teacher_first_name'], $classSubject['teacher_last_name'])
    : null;
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol><li><a href="<?= e(url('/nxenesi/lendet')) ?>">Lëndët</a></li><li aria-current="page"><?= e($classSubject['subject_name']) ?></li></ol>
        </nav>
        <h1 class="page-header__title"><?= e($classSubject['subject_name']) ?></h1>
        <p class="lead">
            <?= $teacher !== null ? e($teacher) : 'Ende pa mësimdhënës' ?>
            <?= $classSubject['hours'] !== null ? ' · ' . e($classSubject['hours']) . ' orë në javë' : '' ?>
            · Klasa <?= e(Format::classLabel((int) $class['grade_level'], (int) $class['section'])) ?>
        </p>
    </div>
</header>

<div class="detail-layout">
    <div class="detail-main">
        <section class="card" id="notat" aria-labelledby="marks-title">
            <header class="card__head">
                <h2 class="card__title" id="marks-title">Notat</h2>
                <a class="link-arrow" href="<?= e(url('/nxenesi/notat')) ?>">Të gjitha lëndët <?= icon('arrow-right') ?></a>
            </header>
            <?php if ($byTerm === []): ?>
                <p class="meta">Ende nuk keni nota në këtë lëndë.</p>
            <?php endif; ?>
            <?php foreach ($byTerm === [] ? [] : $terms as $term): ?>
                <?php
                $termId = (int) $term['id'];
                $marks = $byTerm[$termId] ?? [];
                $termGrade = $termGrades[$termId] ?? null;
                $headingId = 'marks-term-' . $term['sort_order'];
                ?>
                <section class="detail-block" aria-labelledby="<?= e($headingId) ?>">
                    <header class="marks-term">
                        <h3 class="kicker kicker--muted" id="<?= e($headingId) ?>"><?= e(Labels::term((int) $term['sort_order'])) ?></h3>
                        <p class="meta">
                            Mesatarja <strong><?= e(Format::average(GradeBook::average($marks))) ?></strong>
                            · Nota e gjysmëvjetorit:
                            <?php if ($termGrade !== null): ?>
                                <span class="grade grade--<?= e($termGrade['grade']) ?> grade--sm"><?= e($termGrade['grade']) ?></span> <?= e(Labels::grade((int) $termGrade['grade'])) ?>
                            <?php else: ?>
                                ende e pavendosur
                            <?php endif; ?>
                        </p>
                    </header>
                    <?php if ($marks === []): ?>
                        <p class="meta">Pa nota në këtë gjysmëvjetor.</p>
                    <?php else: ?>
                        <?= partial('partials/marks-table', [
                            'marks'   => $marks,
                            'caption' => 'Notat e ' . Labels::termOf((int) $term['sort_order']) . ' në ' . $classSubject['subject_name'],
                            'teacher' => false,
                        ]) ?>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </section>

        <section class="card" aria-labelledby="assignments-title">
            <header class="card__head">
                <h2 class="card__title" id="assignments-title">Detyrat</h2>
                <?php if ($assignments !== []): ?>
                    <span class="meta"><?= e(count($groups['todo'])) ?> në pritje · <?= e(count($assignments)) ?> gjithsej</span>
                <?php endif; ?>
            </header>
            <?php if ($assignments === []): ?>
                <p class="meta">Ende nuk ka detyra në këtë lëndë.</p>
            <?php else: ?>
                <ul class="item-list" role="list">
                    <?php foreach ($assignments as $item): ?>
                        <?= partial('partials/assignment-item', ['item' => $item, 'now' => $now, 'showSubject' => false]) ?>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <aside class="detail-side">
        <section class="card" aria-labelledby="lessons-title">
            <h2 class="card__title" id="lessons-title">Orët në javë</h2>
            <?php if ($lessons === []): ?>
                <p class="meta class-columns__details">Kjo lëndë nuk është ende në orarin e klasës.</p>
            <?php else: ?>
                <ul class="item-list class-columns__details" role="list">
                    <?php foreach ($lessons as $lesson): ?>
                        <li>
                            <div>
                                <span class="item__title"><?= e(Format::ucfirst(Labels::day((int) $lesson['day']))) ?> · Ora <?= e($lesson['period']) ?></span>
                                <span class="item__meta">
                                    <?= $lesson['starts_at'] !== null ? e($lesson['starts_at']) . '–' . e($lesson['ends_at']) : '' ?>
                                    <?= $lesson['room_name'] !== null ? ' · ' . e($lesson['room_name']) : '' ?>
                                </span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </aside>
</div>
