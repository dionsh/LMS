<?php
/**
 * The announcements on a dashboard, in brief: who wrote each one and when,
 * its title (leading to it on the Njoftimet page) and the start of its text.
 * Pinned ones come first and are marked.
 *
 * @var list<array> $announcements  Announcement::forStudent() / forTeacher() rows
 * @var string $listPath            the reader's Njoftimet page
 * @var DateTimeInterface $now
 */

use App\Services\Announcements;
use App\Support\Format;
use App\Support\PlainText;
?>
<ul class="item-list" role="list">
    <?php foreach ($announcements as $announcement): ?>
        <?php
        $author = Announcements::author($announcement);
        $pinned = (int) $announcement['is_pinned'] === 1;
        ?>
        <li>
            <div class="brief">
                <span class="item__kicker brief__kicker">
                    <?php if ($pinned): ?><span class="brief__pin"><?= icon('pin', 'icon--sm') ?>I fiksuar</span><span aria-hidden="true"> · </span><?php endif; ?>
                    <?= $author !== null ? e($author) . '<span aria-hidden="true"> · </span>' : '' ?><time datetime="<?= e(str_replace(' ', 'T', (string) $announcement['published_at'])) ?>"><?= e(Format::moment($announcement['published_at'], $now)) ?></time>
                </span>
                <a class="item__title" href="<?= e(url($listPath) . '#njoftimi-' . $announcement['id']) ?>"><?= e($announcement['title']) ?></a>
                <span class="item__meta brief__text"><?= e(PlainText::excerpt($announcement['body'])) ?></span>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
