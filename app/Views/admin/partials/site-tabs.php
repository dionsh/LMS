<?php
/**
 * The tabs of Faqja e shkollës: the school's details, the questions, the links.
 *
 * @var string $current  'info' | 'faq' | 'links'
 */

$tabs = [
    'info'  => ['Të dhënat e shkollës', '/admin/faqja'],
    'faq'   => ['Pyetjet e shpeshta', '/admin/faqja/pyetjet'],
    'links' => ['Lidhjet e dobishme', '/admin/faqja/lidhjet'],
];
?>
<nav class="segmented admin-note" aria-label="Faqja e shkollës">
    <?php foreach ($tabs as $key => [$label, $path]): ?>
        <a class="segmented__item" href="<?= e(url($path)) ?>"<?= $current === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
