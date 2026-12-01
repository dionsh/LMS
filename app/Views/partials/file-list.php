<?php
/**
 * Attached files, each a download link (/skedari/{type}/{id}: the server checks
 * who may have it).
 *
 * @var list<array> $files  rows with id, original_name, size_bytes
 * @var string      $type   'detyre' (assignment materials) …
 */

use App\Support\Format;

if ($files === []) {
    return;
}
?>
<ul class="file-list" role="list">
    <?php foreach ($files as $file): ?>
        <li>
            <a class="file-list__item" href="<?= e(url('/skedari/' . $type . '/' . $file['id'])) ?>" download>
                <?= icon('file') ?>
                <span class="file-list__name"><?= e($file['original_name']) ?></span>
                <span class="file-list__meta"><?= e(Format::fileSize((int) $file['size_bytes'])) ?></span>
                <?= icon('download', 'icon--sm') ?>
                <span class="visually-hidden">Shkarko</span>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
