<?php
/**
 * One news post as a card (Ballina, Lajme, "Më shumë lajme"): its cover — the
 * logo's lines when it has none — its section and day, the title and the
 * summary. The title is the link; the whole card answers to it.
 *
 * @var array  $post     Post::published() row
 * @var bool   $lead     the large first story of a list
 * @var bool   $summary  show the summary (default true)
 * @var string $heading  'h2' or 'h3' (default h3)
 */

use App\Services\CoverImages;
use App\Services\PostFormatter;
use App\Support\Format;

$lead ??= false;
$summary ??= true;
$heading = ($heading ?? 'h3') === 'h2' ? 'h2' : 'h3';
$cover = CoverImages::url($post['cover_image']);
$text = $post['excerpt'] !== null && $post['excerpt'] !== '' ? (string) $post['excerpt'] : PostFormatter::excerpt($post['body'], $lead ? 220 : 140);
?>
<article class="story<?= $lead ? ' story--lead' : '' ?>" data-reveal>
    <?php if ($cover !== null): ?>
        <div class="story__media"><img src="<?= e($cover) ?>" alt="" loading="lazy"></div>
    <?php else: ?>
        <div class="story__media story__media--placeholder" aria-hidden="true"></div>
    <?php endif; ?>
    <div class="story__body">
        <p class="kicker<?= $lead ? ' kicker--clay' : '' ?> story__kicker">
            <?= $post['category_name'] !== null ? e($post['category_name']) . ' · ' : '' ?><time datetime="<?= e(substr((string) $post['published_at'], 0, 10)) ?>"><?= e(Format::date($post['published_at'])) ?></time>
        </p>
        <<?= $heading ?> class="story__title"><a class="story__link" href="<?= e(url('/lajme/' . $post['slug'])) ?>"><?= e($post['title']) ?></a></<?= $heading ?>>
        <?php if ($summary && $text !== ''): ?><p class="story__excerpt"><?= e($text) ?></p><?php endif; ?>
    </div>
</article>
