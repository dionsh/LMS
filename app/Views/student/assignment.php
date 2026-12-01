<?php
/**
 * One assignment, as a student of its class sees it.
 *
 * @var array $assignment       Assignment::find()
 * @var list<array> $files
 * @var array|null $submission  the student's own submission
 * @var string $state           AssignmentState::forStudent()
 * @var DateTimeImmutable $now
 */

use App\Services\AssignmentForm;
use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\PlainText;

$due = new DateTimeImmutable($assignment['due_at']);
$left = in_array($state, ['new', 'returned'], true) ? AssignmentState::remaining($due, $now) : '';
$teacher = $assignment['teacher_first_name'] !== null
    ? Format::personName($assignment['teacher_title'], $assignment['teacher_first_name'], $assignment['teacher_last_name'])
    : null;
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol><li><a href="<?= e(url('/nxenesi/detyrat')) ?>">Detyrat</a></li><li aria-current="page"><?= e($assignment['title']) ?></li></ol>
        </nav>
        <h1 class="page-header__title"><?= e($assignment['title']) ?></h1>
        <p class="lead">
            <a href="<?= e(url('/nxenesi/lendet/' . $assignment['class_subject_id'])) ?>"><?= e($assignment['subject_name']) ?></a>
            · <?= e($assignment['type_name']) ?><?= $teacher !== null ? ' · ' . e($teacher) : '' ?>
        </p>
    </div>
</header>

<div class="detail-layout">
    <article class="card">
        <section class="detail-block" aria-labelledby="description-title">
            <h2 class="kicker kicker--muted" id="description-title">Përshkrimi</h2>
            <div class="text-body"><?= PlainText::toHtml($assignment['description']) ?></div>
        </section>

        <?php if ($assignment['instructions'] !== null && trim($assignment['instructions']) !== ''): ?>
            <section class="detail-block" aria-labelledby="instructions-title">
                <h2 class="kicker kicker--muted" id="instructions-title">Udhëzimet</h2>
                <div class="text-body"><?= PlainText::toHtml($assignment['instructions']) ?></div>
            </section>
        <?php endif; ?>

        <?php if ($files !== []): ?>
            <section class="detail-block" aria-labelledby="files-title">
                <h2 class="kicker kicker--muted" id="files-title">Materialet</h2>
                <?= partial('partials/file-list', ['files' => $files, 'type' => 'detyre']) ?>
            </section>
        <?php endif; ?>
    </article>

    <aside class="detail-side">
        <section class="card" aria-labelledby="due-title">
            <h2 class="kicker kicker--muted" id="due-title">Afati</h2>
            <div class="due">
                <p class="due__date"><?= e(Format::ucfirst(sq_date($due, 'long'))) ?>, <?= e(sq_date($due, 'time')) ?></p>
                <?php if ($left !== ''): ?><p class="due__left"><?= e($left) ?></p><?php endif; ?>
            </div>
            <dl class="details">
                <div><dt>Gjendja</dt><dd><?= AssignmentState::badge($state) ?></dd></div>
                <div><dt>Pas afatit</dt><dd><?= (int) $assignment['allow_late'] === 1 ? 'Pranohet, si “Me vonesë”' : 'Nuk pranohet' ?></dd></div>
                <?php if ($assignment['max_points'] !== null): ?>
                    <div><dt>Pikët</dt><dd><?= e(AssignmentForm::pointsText((string) $assignment['max_points'])) ?></dd></div>
                <?php endif; ?>
                <div><dt>Publikuar</dt><dd><?= e(sq_date($assignment['published_at'], 'datetime')) ?></dd></div>
            </dl>
        </section>
    </aside>
</div>
