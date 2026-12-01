<?php
/**
 * One class-subject the teacher teaches: its homework, its lessons in the week and its students.
 *
 * @var array $classSubject  ClassSubject::find()
 * @var array $class         SchoolClass::find()
 * @var list<array> $lessons ScheduleEntry::forClassSubject()
 * @var list<array> $students
 * @var list<array> $assignments Assignment::forClassSubject()
 * @var DateTimeImmutable $now
 */

use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\Labels;

$label = Format::classLabel((int) $class['grade_level'], (int) $class['section']);
$newAssignment = url('/mesimdhenesi/detyrat/krijo', ['lenda' => $classSubject['id']]);
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol><li><a href="<?= e(url('/mesimdhenesi/klasat')) ?>">Klasat</a></li><li aria-current="page"><?= e($label) ?> · <?= e($classSubject['subject_name']) ?></li></ol>
        </nav>
        <h1 class="page-header__title"><?= e($label) ?> · <?= e($classSubject['subject_name']) ?></h1>
        <p class="lead">
            <?= e(Labels::shift((int) $class['shift'])) ?>
            <?= $classSubject['hours'] !== null ? ' · ' . e($classSubject['hours']) . ' orë në javë' : '' ?>
            <?php if ($class['teacher_first_name'] !== null): ?> · Kujdestari: <?= e(Format::personName($class['teacher_title'], $class['teacher_first_name'], $class['teacher_last_name'])) ?><?php endif; ?>
            <?= $class['room_name'] !== null ? ' · ' . e($class['room_name']) : '' ?>
        </p>
    </div>
    <a class="btn btn--primary" href="<?= e($newAssignment) ?>"><?= icon('plus') ?>Detyrë e re</a>
</header>

<div class="stack--lg">
<section class="card" aria-labelledby="assignments-title">
    <header class="card__head">
        <h2 class="card__title" id="assignments-title">Detyrat</h2>
        <?php if ($assignments !== []): ?>
            <a class="link-arrow" href="<?= e(url('/mesimdhenesi/detyrat', ['lenda' => $classSubject['id']])) ?>">Të gjitha <?= icon('arrow-right') ?></a>
        <?php endif; ?>
    </header>
    <?php if ($assignments === []): ?>
        <p class="meta">Ende nuk keni dhënë detyra në këtë klasë. <a href="<?= e($newAssignment) ?>">Krijoni të parën</a>.</p>
    <?php else: ?>
        <ul class="item-list" role="list">
            <?php foreach (array_slice($assignments, 0, 5) as $item): ?>
                <li>
                    <div>
                        <a class="item__title" href="<?= e(url('/mesimdhenesi/detyrat/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                        <span class="item__meta">Afati: <?= e(sq_date($item['due_at'], 'deadline')) ?></span>
                    </div>
                    <?= AssignmentState::badge(AssignmentState::forTeacher($item['status'], $item['due_at'], $now), true) ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<div class="class-columns">
    <section class="card" aria-labelledby="students-title">
        <header class="card__head">
            <h2 class="card__title" id="students-title">Nxënësit</h2>
            <span class="meta num"><?= e(count($students)) ?></span>
        </header>
        <?php if ($students === []): ?>
            <p class="meta">Klasa nuk ka ende nxënës.</p>
        <?php else: ?>
            <ol class="roster">
                <?php foreach ($students as $student): ?>
                    <li><?= e($student['first_name'] . ' ' . $student['last_name']) ?></li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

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
</div>
</div>
