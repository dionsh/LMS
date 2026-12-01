<?php
/**
 * What one student handed in, as the teacher sees it.
 *
 * @var array $submission  Submission::find()
 * @var list<array> $files
 * @var string $state      AssignmentState::forStudent()
 * @var int|null $previous @var int|null $next  the neighbouring submissions (by surname)
 * @var array{0: int, 1: int} $position
 * @var DateTimeImmutable $now
 */

use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\PlainText;

$student = $submission['student_first_name'] . ' ' . $submission['student_last_name'];
$assignmentUrl = '/mesimdhenesi/detyrat/' . $submission['assignment_id'];
$due = new DateTimeImmutable($submission['due_at']);
$submittedAt = new DateTimeImmutable($submission['submitted_at']);
$late = $submittedAt > $due;
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/mesimdhenesi/detyrat')) ?>">Detyrat</a></li>
                <li><a href="<?= e(url($assignmentUrl)) ?>"><?= e($submission['title']) ?></a></li>
                <li aria-current="page"><?= e($student) ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= e($student) ?></h1>
        <p class="lead"><?= e($submission['title']) ?> · <?= e(Format::classLabel((int) $submission['grade_level'], (int) $submission['section'])) ?> · <?= e($submission['subject_name']) ?></p>
    </div>
    <nav class="detail-actions" aria-label="Dorëzimet e tjera">
        <?php if ($previous !== null): ?>
            <a class="btn btn--secondary" href="<?= e(url('/mesimdhenesi/dorezimet/' . $previous)) ?>"><?= icon('arrow-left') ?>I mëparshmi</a>
        <?php endif; ?>
        <?php if ($next !== null): ?>
            <a class="btn btn--secondary" href="<?= e(url('/mesimdhenesi/dorezimet/' . $next)) ?>">Tjetri<?= icon('arrow-right') ?></a>
        <?php endif; ?>
    </nav>
</header>

<div class="detail-layout">
    <article class="card">
        <section class="detail-block" aria-labelledby="answer-title">
            <h2 class="kicker kicker--muted" id="answer-title">Përgjigja</h2>
            <?php if ($submission['body'] !== null && trim($submission['body']) !== ''): ?>
                <div class="text-body"><?= PlainText::toHtml($submission['body']) ?></div>
            <?php else: ?>
                <p class="meta">Nxënësi nuk shkroi tekst; shikoni skedarët.</p>
            <?php endif; ?>
        </section>

        <?php if ($files !== []): ?>
            <section class="detail-block" aria-labelledby="files-title">
                <h2 class="kicker kicker--muted" id="files-title">Skedarët</h2>
                <?= partial('partials/file-list', ['files' => $files, 'type' => 'dorezim']) ?>
            </section>
        <?php endif; ?>
    </article>

    <aside class="detail-side">
        <section class="card" aria-labelledby="handed-title">
            <h2 class="kicker kicker--muted" id="handed-title">Dorëzimi</h2>
            <div class="due">
                <p class="due__date"><?= e(Format::ucfirst(sq_date($submittedAt, 'long'))) ?>, <?= e(sq_date($submittedAt, 'time')) ?></p>
                <?php if ($late): ?><p class="due__left">Pas afatit</p><?php endif; ?>
            </div>
            <dl class="details">
                <div><dt>Gjendja</dt><dd><?= AssignmentState::rosterBadge($state) ?></dd></div>
                <div><dt>Afati</dt><dd><?= e(sq_date($due, 'deadline')) ?></dd></div>
                <div><dt>Në listë</dt><dd><?= e($position[0]) ?> nga <?= e($position[1]) ?> dorëzime</dd></div>
            </dl>
        </section>
    </aside>
</div>
