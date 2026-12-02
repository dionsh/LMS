<?php
/**
 * One class-subject the teacher teaches: its homework and assessments, its
 * lessons in the week, its students — and the way to its grade book.
 *
 * @var array $classSubject  ClassSubject::find()
 * @var array $class         SchoolClass::find()
 * @var list<array> $lessons ScheduleEntry::forClassSubject()
 * @var list<array> $students
 * @var list<array> $assignments Assignment::forClassSubject()
 * @var list<array> $assessments Assessment::forTeacher() for this class-subject: still to come first
 * @var DateTimeImmutable $now
 */

use App\Services\Assessments;
use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\Labels;

$csId = (int) $classSubject['id'];
$label = Format::classLabel((int) $class['grade_level'], (int) $class['section']);
$newAssignment = url('/mesimdhenesi/detyrat/krijo', ['lenda' => $csId]);
$newAssessment = url('/mesimdhenesi/vleresimet/krijo', ['lenda' => $csId]);
$today = $now->format('Y-m-d');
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
    <div class="detail-actions">
        <a class="btn btn--secondary" href="<?= e(url('/mesimdhenesi/klasat/' . $csId . '/ditari')) ?>"><?= icon('chart') ?>Ditari i notave</a>
        <a class="btn btn--secondary" href="<?= e(url('/mesimdhenesi/njoftimet/krijo', ['klasa' => $class['id']])) ?>"><?= icon('megaphone') ?>Njoftim për klasën</a>
        <a class="btn btn--primary" href="<?= e($newAssignment) ?>"><?= icon('plus') ?>Detyrë e re</a>
    </div>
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

<section class="card" aria-labelledby="assessments-title">
    <header class="card__head">
        <h2 class="card__title" id="assessments-title">Vlerësimet</h2>
        <?php if ($assessments !== []): ?>
            <a class="link-arrow" href="<?= e(url('/mesimdhenesi/vleresimet', ['lenda' => $csId])) ?>">Të gjitha <?= icon('arrow-right') ?></a>
        <?php endif; ?>
    </header>
    <?php if ($assessments === []): ?>
        <p class="meta">Ende nuk keni caktuar teste apo vlerësime të tjera në këtë klasë. <a href="<?= e($newAssessment) ?>">Caktoni të parin</a>.</p>
    <?php else: ?>
        <ul class="item-list" role="list">
            <?php foreach (array_slice($assessments, 0, 4) as $item): ?>
                <?php
                $held = Assessments::isHeld($item, $today);
                $soon = $held ? '' : Assessments::soon((string) $item['scheduled_on'], $today);
                ?>
                <li>
                    <div>
                        <a class="item__title" href="<?= e(url('/mesimdhenesi/vleresimet/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                        <span class="item__meta"><?= e($item['type_name']) ?> · <?= e(sq_date($item['scheduled_on'], 'long')) ?><?= $soon !== '' ? ' · ' . e($soon) : '' ?></span>
                    </div>
                    <?php if (!$held): ?>
                        <span class="badge">E caktuar</span>
                    <?php elseif ((int) $item['results'] === 0): ?>
                        <span class="badge badge--warning">Pa rezultate</span>
                    <?php else: ?>
                        <span class="badge badge--success">Mesatarja <?= e(Format::average((float) $item['average'])) ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<div class="class-columns">
    <section class="card" aria-labelledby="students-title">
        <header class="card__head">
            <h2 class="card__title" id="students-title">Nxënësit <span class="meta num"><?= e(count($students)) ?></span></h2>
            <?php if ($students !== []): ?>
                <a class="link-arrow" href="<?= e(url('/mesimdhenesi/klasat/' . $csId . '/ditari')) ?>">Ditari i notave <?= icon('arrow-right') ?></a>
            <?php endif; ?>
        </header>
        <?php if ($students === []): ?>
            <p class="meta">Klasa nuk ka ende nxënës.</p>
        <?php else: ?>
            <ol class="roster">
                <?php foreach ($students as $student): ?>
                    <li><a class="table__link" href="<?= e(url('/mesimdhenesi/klasat/' . $csId . '/nxenesit/' . $student['id'])) ?>"><?= e($student['first_name'] . ' ' . $student['last_name']) ?></a></li>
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
