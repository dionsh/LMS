<?php
/**
 * Choosing files to upload. Works without JavaScript; app.js lists the chosen
 * files, flags ones that are too large or too many, and accepts files dropped
 * onto the zone. The server checks everything again.
 *
 * @var string $id        input id
 * @var string $name      input name, e.g. 'files[]'
 * @var int    $maxFiles  how many more files may be added
 * @var array  $errors    form errors (key 'files')
 */

use App\Services\FileStorage;

$maxMb = FileStorage::maxMegabytes();
$hint = $id . '-hint';
?>
<div class="field">
    <label class="file-drop" for="<?= e($id) ?>" data-file-drop>
        <?= icon('upload') ?>
        <strong>Zgjidhni skedarët</strong>
        <span class="meta"><span data-drop-hint hidden>ose tërhiqini këtu · </span><?= e(FileStorage::typesLabel()) ?> · deri në <?= e($maxMb) ?> MB secili</span>
        <input class="visually-hidden" id="<?= e($id) ?>" name="<?= e($name) ?>" type="file" multiple
               accept="<?= e(FileStorage::accept()) ?>"
               data-max-files="<?= e($maxFiles) ?>" data-max-bytes="<?= e(FileStorage::maxBytes()) ?>"
               <?= field_invalid($errors, 'files', $hint) ?: ' aria-describedby="' . e($hint) . '"' ?>>
    </label>
    <p class="field__hint" id="<?= e($hint) ?>">
        <?= $maxFiles > 0 ? 'Mund të shtoni edhe ' . e($maxFiles) . ' ' . ($maxFiles === 1 ? 'skedar' : 'skedarë') . '.' : 'Keni arritur numrin më të madh të skedarëve.' ?>
    </p>
    <ul class="file-list file-list--chosen" role="list" data-file-list aria-live="polite" hidden></ul>
    <?= field_error($errors, 'files') ?>
</div>
