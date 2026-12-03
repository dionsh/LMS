<?php
/**
 * What one student handed in, read-only (oversight): the text, the files
 * (downloadable, as the policy allows), when it came in, and the teacher's
 * review — the mark and the comment.
 *
 * @var array $submission   Submission::find()
 * @var list<array> $files  SubmissionFile::forSubmission()
 * @var array|null $grade   Grade::forAssignment()
 */

use App\Support\Format;
use App\Support\Labels;
use App\Support\PlainText;

$late = $submission['submitted_at'] !== null && $submission['submitted_at'] > $submission['due_at'];
$status = ['submitted' => ['Në pritje të vlerësimit', 'info'], 'returned' => ['Kthyer për përmirësim', 'warning'], 'reviewed' => ['E vlerësuar', 'success']][$submission['status']] ?? [$submission['status'], ''];
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/admin/detyrat')) ?>">Detyrat</a></li>
                <li><a href="<?= e(url('/admin/detyrat/' . $submission['assignment_id'])) ?>"><?= e($submission['title']) ?></a></li>
                <li aria-current="page"><?= e($submission['student_first_name'] . ' ' . $submission['student_last_name']) ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= e($submission['student_first_name'] . ' ' . $submission['student_last_name']) ?></h1>
        <p class="lead"><?= e($submission['title']) ?> · <?= e(Format::classSubject($submission)) ?></p>
    </div>
    <span class="badge badge--<?= e($status[1]) ?>"><?= e($status[0]) ?></span>
</header>

<div class="detail-layout">
    <div class="card detail-main">
        <section class="detail-block" aria-labelledby="answer-title">
            <h2 class="kicker kicker--muted" id="answer-title">Përgjigjja</h2>
            <?php if ($submission['body'] !== null && trim((string) $submission['body']) !== ''): ?>
                <div class="text-body"><?= PlainText::toHtml($submission['body']) ?></div>
            <?php else: ?>
                <p class="meta">Pa tekst.</p>
            <?php endif; ?>
        </section>
        <?php if ($files !== []): ?>
            <section class="detail-block" aria-labelledby="files-title">
                <h2 class="kicker kicker--muted" id="files-title">Skedarët</h2>
                <?= partial('partials/file-list', ['files' => $files, 'type' => 'dorezim']) ?>
            </section>
        <?php endif; ?>
        <?php if ($submission['feedback'] !== null && trim((string) $submission['feedback']) !== ''): ?>
            <section class="detail-block" aria-labelledby="feedback-title">
                <h2 class="kicker kicker--muted" id="feedback-title">Komenti i mësimdhënësit</h2>
                <blockquote class="feedback"><div class="text-body"><?= PlainText::toHtml($submission['feedback']) ?></div></blockquote>
            </section>
        <?php endif; ?>
    </div>

    <aside class="detail-side">
        <section class="card" aria-labelledby="facts-title">
            <h2 class="card__title" id="facts-title">Dorëzimi</h2>
            <dl class="details">
                <div><dt>Dorëzuar</dt><dd><?= e(Format::date($submission['submitted_at'], 'datetime')) ?><?= $late ? ' <span class="badge badge--warning">Me vonesë</span>' : '' ?></dd></div>
                <div><dt>Afati</dt><dd><?= e(sq_date($submission['due_at'], 'deadline')) ?></dd></div>
                <?php if ($submission['reviewed_at'] !== null): ?><div><dt>Vlerësuar</dt><dd><?= e(Format::date($submission['reviewed_at'], 'datetime')) ?></dd></div><?php endif; ?>
                <div><dt>Nota</dt><dd><?= $grade !== null ? '<span class="grade grade--sm grade--' . e($grade['grade']) . '">' . e($grade['grade']) . '</span> ' . e(Labels::grade((int) $grade['grade'])) . ($grade['points'] !== null ? ' · ' . e(Format::points((string) $grade['points'])) . ' pikë' : '') : '<span class="meta">Ende pa notë</span>' ?></dd></div>
            </dl>
            <?php if ($grade !== null): ?>
                <p class="meta detail-side__note">Një notë e gabuar korrigjohet te <a href="<?= e(url('/admin/notat/' . $grade['id'])) ?>">faqja e notës</a>, me arsye.</p>
            <?php endif; ?>
        </section>
    </aside>
</div>
