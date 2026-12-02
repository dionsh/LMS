<?php
/**
 * One announcement as it is read: for whom it is and when it was published,
 * the title, the text and who wrote it. A pinned one is marked. Used on the
 * Njoftimet pages (and on the dashboards).
 *
 * @var array $announcement        Announcement::forStudent() / forTeacher() row
 * @var DateTimeInterface $now     for "Sot, 08:50"
 * @var string|null $editPath      where its author changes it, when it is theirs
 */

use App\Support\Format;
use App\Support\Labels;
use App\Support\PlainText;

$editPath ??= null;
$id = (int) $announcement['id'];
$pinned = (int) $announcement['is_pinned'] === 1;
$author = match ($announcement['author_role']) {
    'teacher' => Format::personName($announcement['author_title'], (string) $announcement['author_first_name'], (string) $announcement['author_last_name']),
    'admin'   => 'Administrata e shkollës',
    default   => null,
};
?>
<article class="card announcement<?= $pinned ? ' announcement--pinned' : '' ?>" id="njoftimi-<?= e($id) ?>" aria-labelledby="njoftimi-<?= e($id) ?>-titulli">
    <p class="announcement__meta">
        <?php if ($pinned): ?><span class="badge badge--plain badge--info"><?= icon('pin') ?>I fiksuar</span><?php endif; ?>
        <span><?= e(Labels::audience(
            (string) $announcement['audience'],
            $announcement['grade_level'] !== null ? (int) $announcement['grade_level'] : null,
            $announcement['section'] !== null ? (int) $announcement['section'] : null,
        )) ?></span>
        <span aria-hidden="true">·</span>
        <time datetime="<?= e(str_replace(' ', 'T', (string) $announcement['published_at'])) ?>"><?= e(Format::moment($announcement['published_at'], $now)) ?></time>
    </p>
    <h2 class="announcement__title" id="njoftimi-<?= e($id) ?>-titulli"><?= e($announcement['title']) ?></h2>
    <div class="text-body announcement__body"><?= PlainText::toHtml($announcement['body']) ?></div>
    <?php if ($author !== null || $editPath !== null): ?>
        <footer class="announcement__foot">
            <?php if ($author !== null): ?><span class="announcement__author"><?= e($author) ?></span><?php endif; ?>
            <?php if ($editPath !== null): ?>
                <a class="btn btn--quiet btn--sm" href="<?= e(url($editPath)) ?>"><?= icon('pencil') ?>Ndrysho<span class="visually-hidden"> njoftimin “<?= e($announcement['title']) ?>”</span></a>
            <?php endif; ?>
        </footer>
    <?php endif; ?>
</article>
