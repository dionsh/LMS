<?php
/**
 * Aktiviteti: the whole activity log — what was done, by whom, when and from
 * which address — newest first, by area and by a word.
 *
 * @var list<array> $entries   ActivityLog::search()
 * @var App\Support\Paginator $paginator @var array $filters @var array $query
 * @var DateTimeImmutable $now
 */

use App\Support\Format;
use App\Support\Labels;

$filtered = $query !== [];
?>
<header class="page-header">
    <div>
        <p class="kicker">Sistemi</p>
        <h1 class="page-header__title">Aktiviteti</h1>
        <p class="lead">Kush bëri çfarë dhe kur: ndryshimet në llogari, në strukturën e shkollës, në orar, në detyra, në nota, në njoftime dhe në faqe.</p>
    </div>
</header>

<form class="filters" method="get" action="<?= e(url('/admin/aktiviteti')) ?>" role="search">
    <div class="field filters__search">
        <label class="field__label" for="q">Kërko</label>
        <input class="input" id="q" name="q" type="search" value="<?= e($filters['q']) ?>" placeholder="Çfarë u bë, ose emri i kujt e bëri">
    </div>
    <div class="field">
        <label class="field__label" for="fusha">Fusha</label>
        <select class="select" id="fusha" name="fusha">
            <option value="">Të gjitha</option>
            <?php foreach (Labels::ACTIVITY_AREAS as $value => [$label]): ?>
                <option value="<?= e($value) ?>"<?= $filters['area'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filters__actions">
        <button class="btn btn--secondary" type="submit"><?= icon('search') ?>Kërko</button>
        <?php if ($filtered): ?><a class="btn btn--quiet" href="<?= e(url('/admin/aktiviteti')) ?>">Pastro</a><?php endif; ?>
    </div>
</form>

<?php if ($entries === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title"><?= $filtered ? 'Asnjë veprim nuk përputhet me kërkimin.' : 'Ende nuk ka veprime të regjistruara.' ?></h2>
    </div>
<?php else: ?>
    <p class="list-summary meta">Po shfaqen <?= e($paginator->from()) ?>–<?= e($paginator->to()) ?> nga <?= e(sq_number($paginator->total)) ?>, më të rejat në krye</p>
    <div class="card">
        <ol class="activity" role="list">
            <?php foreach ($entries as $entry): ?>
                <li class="activity__item">
                    <span class="activity__icon" aria-hidden="true"><?= icon(Labels::activityIcon((string) $entry['action'])) ?></span>
                    <div>
                        <p class="activity__text"><?= e($entry['description']) ?></p>
                        <p class="item__meta">
                            <?= $entry['user_first_name'] !== null ? e($entry['user_first_name'] . ' ' . $entry['user_last_name']) . ' (' . e(mb_strtolower(Labels::role((string) $entry['user_role']))) . ')' : 'Sistemi' ?>
                            · <time datetime="<?= e(str_replace(' ', 'T', (string) $entry['created_at'])) ?>"><?= e(Format::moment($entry['created_at'], $now)) ?></time>
                            <?php if ($entry['ip_address'] !== null): ?> · <span class="activity__ip"><?= e($entry['ip_address']) ?></span><?php endif; ?>
                        </p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    </div>
    <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => $query]) ?>
<?php endif; ?>
