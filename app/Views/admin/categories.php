<?php
/**
 * The sections of the news: add one, rename it or move it in the order, and
 * delete one that holds no post.
 *
 * @var list<array> $categories  PostCategory::all()
 * @var array $values @var array $errors  the form to add one
 * @var array<int, array{values: array, errors: array}> $editing  a row whose changes were refused
 */
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/admin/lajmet')) ?>">Lajmet</a></li>
                <li aria-current="page">Kategoritë</li>
            </ol>
        </nav>
        <h1 class="page-header__title">Kategoritë e lajmeve</h1>
        <p class="lead">Çdo lajm i përket një kategorie; në faqen e shkollës lajmet mund të shfletohen sipas tyre, në këtë renditje.</p>
    </div>
</header>

<section class="card admin-note" aria-labelledby="add-category-title">
    <h2 class="card__title" id="add-category-title">Shto kategori</h2>
    <form class="inline-form inline-form--room" method="post" action="<?= e(url('/admin/kategorite/shto')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
            <label class="field__label" for="name">Emri<span class="field__required" aria-hidden="true">*</span></label>
            <input class="input" id="name" name="name" value="<?= e($values['name']) ?>" maxlength="80" placeholder="P.sh. Sport" autocomplete="off"<?= field_invalid($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>
        <div class="field">
            <label class="field__label" for="sort_order">Renditja</label>
            <input class="input input--short" id="sort_order" name="sort_order" value="<?= e($values['sort_order']) ?>" inputmode="numeric" maxlength="2"
                   <?= field_invalid($errors, 'sort_order', 'sort_order-hint') ?: ' aria-describedby="sort_order-hint"' ?>>
            <?= field_error($errors, 'sort_order') ?>
        </div>
        <button class="btn btn--secondary" type="submit"><?= icon('plus') ?>Shto</button>
    </form>
    <p class="field__hint" id="sort_order-hint">Renditja: 1 del e para. Bosh: në fund.</p>
</section>

<?php if ($categories === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk ka kategori.</h2>
        <p class="empty__text">Shtoni të paktën një (p.sh. Lajme), që të mund të shkruani lajme.</p>
    </div>
<?php else: ?>
    <div class="card">
        <ul class="item-list category-list" role="list">
            <?php foreach ($categories as $category): ?>
                <?php
                $id = (int) $category['id'];
                $row = $editing[$id] ?? null;
                $rowValues = $row['values'] ?? ['name' => (string) $category['name'], 'sort_order' => (string) $category['sort_order']];
                $rowErrors = $row['errors'] ?? [];
                $posts = (int) $category['posts'];
                ?>
                <li class="category-list__item">
                    <form class="inline-form category-list__form" method="post" action="<?= e(url('/admin/kategorite/' . $id)) ?>" novalidate>
                        <?= csrf_field() ?>
                        <div class="field">
                            <label class="field__label" for="name-<?= e($id) ?>">Emri</label>
                            <input class="input" id="name-<?= e($id) ?>" name="name" value="<?= e($rowValues['name']) ?>" maxlength="80" autocomplete="off"<?= field_invalid($rowErrors, 'name') ?>>
                            <?= field_error($rowErrors, 'name') ?>
                        </div>
                        <div class="field">
                            <label class="field__label" for="order-<?= e($id) ?>">Renditja</label>
                            <input class="input input--short" id="order-<?= e($id) ?>" name="sort_order" value="<?= e($rowValues['sort_order']) ?>" inputmode="numeric" maxlength="2"<?= field_invalid($rowErrors, 'sort_order') ?>>
                            <?= field_error($rowErrors, 'sort_order') ?>
                        </div>
                        <button class="btn btn--secondary" type="submit">Ruaj<span class="visually-hidden"> kategorinë “<?= e($category['name']) ?>”</span></button>
                    </form>
                    <div class="category-list__side">
                        <a class="meta" href="<?= e(url('/admin/lajmet', ['kategoria' => $id])) ?>">
                            <?= $posts === 0 ? 'Pa lajme' : e($posts) . ' ' . ($posts === 1 ? 'lajm' : 'lajme') . ' · ' . e($category['published']) . ' të publikuara' ?>
                        </a>
                        <?php if ($posts === 0): ?>
                            <form method="post" action="<?= e(url('/admin/kategorite/' . $id . '/fshij')) ?>"
                                  data-confirm="Të fshihet kategoria “<?= e($category['name']) ?>”?"
                                  data-confirm-text="Nuk ka lajme në të. Fshirja nuk kthehet mbrapsht."
                                  data-confirm-button="Fshij kategorinë">
                                <?= csrf_field() ?>
                                <button class="btn btn--quiet btn--sm account-side__danger" type="submit"><?= icon('trash') ?>Fshij<span class="visually-hidden"> kategorinë “<?= e($category['name']) ?>”</span></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
