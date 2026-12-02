<?php
/**
 * A news post as it is read (ARCHITECTURE §11.6): its section and day, the
 * title, the summary, a large cover with its caption, then the text in a
 * narrow reading column, the first letter dropped. The administrator's
 * preview and the public article page show exactly this.
 *
 * @var array       $post         Post::find()
 * @var string|null $categoryUrl  where the section's name leads (the public site); null = plain text
 */

use App\Services\CoverImages;
use App\Services\PostFormatter;
use App\Support\Format;

$categoryUrl ??= null;
$cover = CoverImages::url($post['cover_image']);
$size = CoverImages::dimensions($post['cover_image']);
$day = $post['published_at'] ?? $post['created_at'];
?>
<article class="article" aria-labelledby="article-title">
    <header class="article__head">
        <p class="kicker kicker--clay article__kicker">
            <?php if ($post['category_name'] !== null): ?>
                <?php if ($categoryUrl !== null): ?>
                    <a href="<?= e(url($categoryUrl)) ?>"><?= e($post['category_name']) ?></a>
                <?php else: ?>
                    <?= e($post['category_name']) ?>
                <?php endif; ?>
                <span aria-hidden="true">·</span>
            <?php endif; ?>
            <time datetime="<?= e(substr((string) $day, 0, 10)) ?>"><?= e(Format::date($day)) ?></time>
        </p>
        <h1 class="article__title" id="article-title"><?= e($post['title']) ?></h1>
        <?php if ($post['excerpt'] !== null && $post['excerpt'] !== ''): ?>
            <p class="article__lead"><?= e($post['excerpt']) ?></p>
        <?php endif; ?>
    </header>

    <?php if ($cover !== null): ?>
        <figure class="article__cover">
            <img src="<?= e($cover) ?>" alt=""<?= $size !== null ? ' width="' . e($size[0]) . '" height="' . e($size[1]) . '"' : '' ?>>
            <?php if ($post['cover_caption'] !== null && $post['cover_caption'] !== ''): ?>
                <figcaption><?= e($post['cover_caption']) ?></figcaption>
            <?php endif; ?>
        </figure>
    <?php endif; ?>

    <div class="prose article__body"><?= PostFormatter::toHtml($post['body']) ?></div>
</article>
