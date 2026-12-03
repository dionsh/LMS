<?php
/**
 * Faqja e shkollës · Pyetjet e shpeshta: the questions of the public page, in
 * their order — published or kept aside — each changed in its own form.
 *
 * @var list<array> $faqs    Faq::all()
 * @var array $values @var array $errors  the form to add one
 * @var array<int, array{values: array, errors: array}> $editing  a row whose changes were refused
 */
?>
<header class="page-header">
    <div>
        <p class="kicker">Sistemi</p>
        <h1 class="page-header__title">Faqja e shkollës</h1>
        <p class="lead">Pyetjet që shfaqen te “Pyetje të shpeshta”, në këtë renditje. Një pyetje e pa publikuar ruhet, por nuk shfaqet.</p>
    </div>
    <a class="btn btn--secondary" href="<?= e(url('/pyetje-te-shpeshta')) ?>" target="_blank" rel="noopener"><?= icon('external') ?>Shiko faqen</a>
</header>

<?= partial('admin/partials/site-tabs', ['current' => 'faq']) ?>

<section class="card admin-note" aria-labelledby="add-faq-title">
    <header class="card__head"><h2 class="card__title" id="add-faq-title">Shto pyetje</h2></header>
    <form class="form faq-form" method="post" action="<?= e(url('/admin/faqja/pyetjet/shto')) ?>" novalidate>
        <?= csrf_field() ?>
        <?= partial('admin/partials/faq-fields', ['prefix' => 'new', 'values' => $values, 'errors' => $errors]) ?>
        <div class="form-actions"><button class="btn btn--secondary" type="submit"><?= icon('plus') ?>Shto pyetjen</button></div>
    </form>
</section>

<?php if ($faqs === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk ka pyetje.</h2>
        <p class="empty__text">Pa pyetje, faqja publike u sugjeron vizitorëve të shkruajnë te Kontakti.</p>
    </div>
<?php else: ?>
    <ul class="faq-admin" role="list">
        <?php foreach ($faqs as $faq): ?>
            <?php
            $id = (int) $faq['id'];
            $row = $editing[$id] ?? null;
            $rowValues = $row['values'] ?? ['question' => (string) $faq['question'], 'answer' => (string) $faq['answer'], 'sort_order' => (string) $faq['sort_order'], 'is_published' => (int) $faq['is_published'] === 1];
            ?>
            <li class="card faq-admin__item" id="pyetja-<?= e($id) ?>">
                <form class="form faq-form" method="post" action="<?= e(url('/admin/faqja/pyetjet/' . $id)) ?>" novalidate>
                    <?= csrf_field() ?>
                    <p class="faq-admin__state"><?= (int) $faq['is_published'] === 1 ? '<span class="badge badge--success">E publikuar</span>' : '<span class="badge">E pa publikuar</span>' ?></p>
                    <?= partial('admin/partials/faq-fields', ['prefix' => 'faq-' . $id, 'values' => $rowValues, 'errors' => $row['errors'] ?? []]) ?>
                    <div class="form-actions">
                        <button class="btn btn--secondary" type="submit">Ruaj<span class="visually-hidden"> pyetjen “<?= e($faq['question']) ?>”</span></button>
                    </div>
                </form>
                <form class="faq-admin__delete" method="post" action="<?= e(url('/admin/faqja/pyetjet/' . $id . '/fshij')) ?>"
                      data-confirm="Të fshihet pyetja “<?= e($faq['question']) ?>”?" data-confirm-text="Fshirja nuk kthehet mbrapsht." data-confirm-button="Fshij pyetjen">
                    <?= csrf_field() ?>
                    <button class="btn btn--quiet btn--sm account-side__danger" type="submit"><?= icon('trash') ?>Fshij<span class="visually-hidden"> pyetjen “<?= e($faq['question']) ?>”</span></button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
