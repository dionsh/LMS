<?php
/**
 * Lajme: the published news, newest first — all of it or one section — the
 * first story of the first page large, the rest as cards, with pages.
 *
 * @var list<array> $posts        Post::published()
 * @var App\Support\Paginator $paginator
 * @var list<array> $categories   the sections with published posts
 * @var array|null  $category     the section shown
 */

$first = $paginator->page === 1 && $posts !== [];
?>
<section class="page-intro">
    <div class="container">
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/')) ?>">Ballina</a></li>
                <?php if ($category !== null): ?><li><a href="<?= e(url('/lajme')) ?>">Lajme</a></li><?php endif; ?>
                <li aria-current="page"><?= $category !== null ? e($category['name']) : 'Lajme' ?></li>
            </ol>
        </nav>
        <h1 class="page-intro__title"><?= $category !== null ? e($category['name']) : 'Lajmet e shkollës' ?></h1>
        <p class="lead">
            <?= $category !== null
                ? 'Lajmet e kategorisë “' . e($category['name']) . '”, më të rejat në krye.'
                : 'Arritjet, aktivitetet dhe njoftimet e shkollës, më të rejat në krye.' ?>
        </p>

        <?php if ($categories !== []): ?>
            <nav class="pills" aria-label="Kategoritë e lajmeve">
                <a class="pill" href="<?= e(url('/lajme')) ?>"<?= $category === null ? ' aria-current="page"' : '' ?>>Të gjitha</a>
                <?php foreach ($categories as $item): ?>
                    <a class="pill" href="<?= e(url('/lajme/kategoria/' . $item['slug'])) ?>"<?= $category !== null && (int) $category['id'] === (int) $item['id'] ? ' aria-current="page"' : '' ?>>
                        <?= e($item['name']) ?> <span class="pill__count"><?= e($item['published']) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </div>
</section>

<section class="section section--follow">
    <div class="container">
        <?php if ($posts === []): ?>
            <div class="empty">
                <div class="empty__mark motif" aria-hidden="true"></div>
                <h2 class="empty__title"><?= $category !== null ? 'Ende nuk ka lajme në këtë kategori.' : 'Ende nuk ka lajme.' ?></h2>
                <p class="empty__text">Lajmet e shkollës shfaqen këtu sapo administrata t’i publikojë.</p>
                <?php if ($category !== null): ?><a class="link-arrow" href="<?= e(url('/lajme')) ?>">Të gjitha lajmet <?= icon('arrow-right') ?></a><?php endif; ?>
            </div>
        <?php else: ?>
            <h2 class="visually-hidden">Lista e lajmeve</h2>
            <?php if ($first): ?>
                <div class="news-lead">
                    <?= partial('partials/story', ['post' => $posts[0], 'lead' => true]) ?>
                </div>
            <?php endif; ?>
            <?php $rest = $first ? array_slice($posts, 1) : $posts; ?>
            <?php if ($rest !== []): ?>
                <div class="story-grid">
                    <?php foreach ($rest as $post): ?>
                        <?= partial('partials/story', ['post' => $post]) ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => []]) ?>
        <?php endif; ?>
    </div>
</section>
