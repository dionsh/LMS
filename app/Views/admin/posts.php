<?php
/**
 * The news of the school's site: drafts first, then the newest; find one by
 * its title, section and state; write one; manage the sections.
 *
 * @var list<array> $posts                 Post::search()
 * @var App\Support\Paginator $paginator @var array $filters @var array $query
 * @var array<int, array> $categories      PostCategory::all(), keyed by id
 * @var array|null $category               the section the list is filtered on
 * @var string $state                      '' | skicat | te-publikuara | ne-fokus
 * @var array{all: int, draft: int, published: int, featured: int} $counts
 */

use App\Services\CoverImages;
use App\Services\PostFormatter;
use App\Support\Format;

$filtered = $query !== [];
$byCategory = $category !== null ? ['kategoria' => $category['id']] : [];
$tabs = [
    ''              => ['Të gjitha', $counts['all']],
    'skicat'        => ['Skicat', $counts['draft']],
    'te-publikuara' => ['Të publikuara', $counts['published']],
    'ne-fokus'      => ['Në fokus', $counts['featured']],
];
?>
<header class="page-header">
    <div>
        <p class="kicker">Komunikimi</p>
        <h1 class="page-header__title">Lajmet</h1>
        <p class="lead">
            <?php if ($counts['all'] > 0): ?>
                <?= e(sq_number($counts['published'])) ?> <?= $counts['published'] === 1 ? 'lajm i publikuar' : 'lajme të publikuara' ?> në faqen e shkollës<?= $counts['draft'] > 0 ? ' · ' . e($counts['draft']) . ' ' . ($counts['draft'] === 1 ? 'skicë' : 'skica') : '' ?>
            <?php else: ?>
                Lajmet, arritjet dhe aktivitetet e shkollës, për faqen publike.
            <?php endif; ?>
        </p>
    </div>
    <div class="cluster">
        <a class="btn btn--secondary" href="<?= e(url('/admin/kategorite')) ?>"><?= icon('layers') ?>Kategoritë</a>
        <a class="btn btn--primary" href="<?= e(url('/admin/lajmet/shto', $byCategory)) ?>"><?= icon('plus') ?>Shkruaj lajm</a>
    </div>
</header>

<div class="list-toolbar">
    <nav class="segmented" aria-label="Gjendja e lajmeve">
        <?php foreach ($tabs as $key => [$label, $count]): ?>
            <a class="segmented__item" href="<?= e(url('/admin/lajmet', $byCategory + ($key !== '' ? ['gjendja' => $key] : []))) ?>"<?= $state === $key ? ' aria-current="page"' : '' ?>>
                <?= e($label) ?> <span class="segmented__count"><?= e($count) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <form class="inline-form" method="get" action="<?= e(url('/admin/lajmet')) ?>" role="search">
        <?php if ($state !== ''): ?><input type="hidden" name="gjendja" value="<?= e($state) ?>"><?php endif; ?>
        <div class="field">
            <label class="field__label" for="q">Kërko</label>
            <input class="input" id="q" name="q" type="search" value="<?= e($filters['q']) ?>" placeholder="Titulli">
        </div>
        <div class="field">
            <label class="field__label" for="kategoria">Kategoria</label>
            <select class="select" id="kategoria" name="kategoria">
                <option value="">Të gjitha</option>
                <?php foreach ($categories as $item): ?>
                    <option value="<?= e($item['id']) ?>"<?= $category !== null && (int) $category['id'] === (int) $item['id'] ? ' selected' : '' ?>><?= e($item['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn--secondary" type="submit"><?= icon('search') ?>Kërko</button>
    </form>
</div>

<?php if ($posts === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <?php if ($filtered): ?>
            <h2 class="empty__title">Asnjë lajm nuk përputhet me kërkimin.</h2>
            <p class="empty__text">Provoni fjalë të tjera ose <a href="<?= e(url('/admin/lajmet')) ?>">shfaqni të gjitha lajmet</a>.</p>
        <?php else: ?>
            <h2 class="empty__title">Ende nuk ka lajme.</h2>
            <p class="empty__text">Shkruani lajmin e parë: ruajeni si skicë, shihni si duket dhe publikojeni kur të jetë gati. Lajmet e publikuara shfaqen në faqen e shkollës.</p>
            <a class="btn btn--primary" href="<?= e(url('/admin/lajmet/shto')) ?>"><?= icon('plus') ?>Shkruaj lajm</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <?php if ($paginator->pages() > 1): ?>
        <p class="list-summary meta">Po shfaqen <?= e($paginator->from()) ?>–<?= e($paginator->to()) ?> nga <?= e(sq_number($paginator->total)) ?></p>
    <?php endif; ?>
    <div class="table-wrap">
        <table class="table table--stack">
            <thead>
                <tr>
                    <th scope="col">Lajmi</th>
                    <th scope="col">Kategoria</th>
                    <th scope="col">Gjendja</th>
                    <th scope="col">Data</th>
                    <th scope="col"><span class="visually-hidden">Veprime</span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($posts as $item): ?>
                    <?php
                    $thumb = CoverImages::url($item['cover_image']);
                    $summary = $item['excerpt'] !== null && $item['excerpt'] !== '' ? (string) $item['excerpt'] : PostFormatter::excerpt($item['body'], 110);
                    ?>
                    <tr>
                        <td data-label="Lajmi">
                            <span class="post-row">
                                <?php if ($thumb !== null): ?><img class="post-row__thumb" src="<?= e($thumb) ?>" alt="" loading="lazy"><?php endif; ?>
                                <span>
                                    <a class="table__primary table__link" href="<?= e(url('/admin/lajmet/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                                    <span class="table__secondary"><?= e(mb_strimwidth($summary, 0, 110, '…')) ?></span>
                                </span>
                            </span>
                        </td>
                        <td data-label="Kategoria"><?= $item['category_name'] !== null ? e($item['category_name']) : '<span class="meta">—</span>' ?></td>
                        <td data-label="Gjendja">
                            <span class="cluster cluster--tight">
                                <?= $item['status'] === 'published' ? '<span class="badge badge--success">E publikuar</span>' : '<span class="badge badge--warning">Skicë</span>' ?>
                                <?php if ((int) $item['is_featured'] === 1): ?><span class="badge badge--info">Në fokus</span><?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Data">
                            <?php if ($item['status'] === 'published'): ?>
                                <?= e(Format::date($item['published_at'])) ?>
                            <?php else: ?>
                                <span><span class="meta">Shkruar</span> <?= e(Format::date($item['created_at'])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Veprime"><a class="btn btn--quiet btn--sm" href="<?= e(url('/admin/lajmet/' . $item['id'] . '/ndrysho')) ?>">Ndrysho<span class="visually-hidden"> lajmin “<?= e($item['title']) ?>”</span></a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => $query]) ?>
<?php endif; ?>
