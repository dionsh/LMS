<?php
/**
 * Faqja e shkollës · Lidhjet e dobishme: the links in the public site's
 * footer, in their order; http(s) addresses only.
 *
 * @var list<array> $links   UsefulLink::forAdmin()
 * @var array $values @var array $errors  the form to add one
 * @var array<int, array{values: array, errors: array}> $editing  a row whose changes were refused
 */
?>
<header class="page-header">
    <div>
        <p class="kicker">Sistemi</p>
        <h1 class="page-header__title">Faqja e shkollës</h1>
        <p class="lead">Lidhjet që shfaqen në fund të çdo faqeje publike, në këtë renditje: ministria, komuna, provimet … Hapen në një skedë të re.</p>
    </div>
</header>

<?= partial('admin/partials/site-tabs', ['current' => 'links']) ?>

<section class="card admin-note" aria-labelledby="add-link-title">
    <header class="card__head"><h2 class="card__title" id="add-link-title">Shto lidhje</h2></header>
    <form class="form" method="post" action="<?= e(url('/admin/faqja/lidhjet/shto')) ?>" novalidate>
        <?= csrf_field() ?>
        <?= partial('admin/partials/link-fields', ['prefix' => 'new', 'values' => $values, 'errors' => $errors]) ?>
        <div class="form-actions"><button class="btn btn--secondary" type="submit"><?= icon('plus') ?>Shto lidhjen</button></div>
    </form>
</section>

<?php if ($links === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk ka lidhje.</h2>
        <p class="empty__text">Pa lidhje, kolona “Lidhje të dobishme” nuk shfaqet në faqen publike.</p>
    </div>
<?php else: ?>
    <ul class="faq-admin" role="list">
        <?php foreach ($links as $link): ?>
            <?php
            $id = (int) $link['id'];
            $row = $editing[$id] ?? null;
            $rowValues = $row['values'] ?? ['title' => (string) $link['title'], 'url' => (string) $link['url'], 'description' => (string) ($link['description'] ?? ''), 'sort_order' => (string) $link['sort_order']];
            ?>
            <li class="card faq-admin__item">
                <form class="form" method="post" action="<?= e(url('/admin/faqja/lidhjet/' . $id)) ?>" novalidate>
                    <?= csrf_field() ?>
                    <?= partial('admin/partials/link-fields', ['prefix' => 'link-' . $id, 'values' => $rowValues, 'errors' => $row['errors'] ?? []]) ?>
                    <div class="form-actions">
                        <button class="btn btn--secondary" type="submit">Ruaj<span class="visually-hidden"> lidhjen “<?= e($link['title']) ?>”</span></button>
                        <a class="btn btn--quiet" href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external') ?>Hap</a>
                    </div>
                </form>
                <form class="faq-admin__delete" method="post" action="<?= e(url('/admin/faqja/lidhjet/' . $id . '/fshij')) ?>"
                      data-confirm="Të fshihet lidhja “<?= e($link['title']) ?>”?" data-confirm-text="Fshirja nuk kthehet mbrapsht." data-confirm-button="Fshij lidhjen">
                    <?= csrf_field() ?>
                    <button class="btn btn--quiet btn--sm account-side__danger" type="submit"><?= icon('trash') ?>Fshij<span class="visually-hidden"> lidhjen “<?= e($link['title']) ?>”</span></button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
