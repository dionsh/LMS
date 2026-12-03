<?php
/**
 * One article (ARCHITECTURE §11.6): a narrow reading column with the cover,
 * the drop-cap text and, below it, more news — of its section first.
 *
 * @var array       $post     Post::findPublished()
 * @var list<array> $related
 */
?>
<section class="section article-page">
    <div class="container">
        <nav class="breadcrumbs article-page__crumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/')) ?>">Ballina</a></li>
                <li><a href="<?= e(url('/lajme')) ?>">Lajme</a></li>
            </ol>
        </nav>

        <?= partial('partials/article', [
            'post'        => $post,
            'categoryUrl' => $post['category_slug'] !== null ? '/lajme/kategoria/' . $post['category_slug'] : null,
        ]) ?>

        <p class="article-page__back"><a class="link-arrow" href="<?= e(url('/lajme')) ?>"><?= icon('arrow-left') ?> Të gjitha lajmet</a></p>
    </div>
</section>

<?php if ($related !== []): ?>
    <section class="section section--band" aria-labelledby="related-title">
        <div class="container">
            <header class="section-head">
                <h2 class="section-head__title" id="related-title">Më shumë lajme</h2>
                <a class="link-arrow" href="<?= e(url('/lajme')) ?>">Të gjitha <?= icon('arrow-right') ?></a>
            </header>
            <div class="story-grid">
                <?php foreach ($related as $item): ?>
                    <?= partial('partials/story', ['post' => $item]) ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>
