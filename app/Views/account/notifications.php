<?php
/**
 * The signed-in user's notifications (the bell, Lajmërimet), newest first,
 * the unread ones marked. Each one opens through a small form (POST): it is
 * marked as read and leads to what it is about.
 *
 * @var list<array> $notifications       Notification::forUser()
 * @var App\Support\Paginator $paginator
 * @var int $unread                      unread in all (the bell's number)
 */

use App\Support\Clock;
use App\Support\Format;
use App\Support\Labels;

$now = Clock::now();
?>
<header class="page-header">
    <div>
        <h1 class="page-header__title">Lajmërimet</h1>
        <p class="lead">
            <?php if ($unread === 0): ?>
                Nuk keni lajmërime të palexuara.
            <?php else: ?>
                <?= $unread === 1 ? 'Keni 1 lajmërim të palexuar.' : 'Keni ' . e($unread) . ' lajmërime të palexuara.' ?>
            <?php endif; ?>
        </p>
    </div>
    <?php if ($unread > 0): ?>
        <form class="detail-actions" method="post" action="<?= e(url('/lajmerimet/lexuar')) ?>">
            <?= csrf_field() ?>
            <button class="btn btn--secondary" type="submit"><?= icon('check') ?>Shëno të gjitha si të lexuara</button>
        </form>
    <?php endif; ?>
</header>

<?php if ($notifications === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Nuk keni lajmërime.</h2>
        <p class="empty__text">Kur ka diçka të re për ju, si një detyrë, një notë apo një ndryshim në orar, e gjeni këtu.</p>
    </div>
<?php else: ?>
    <div class="card card--flush">
        <ul class="notice-list" role="list">
            <?php foreach ($notifications as $item): ?>
                <?php
                [$kind, $iconName] = Labels::notification($item['type']);
                $isUnread = $item['read_at'] === null;
                ?>
                <li>
                    <form method="post" action="<?= e(url('/lajmerimet/' . $item['id'])) ?>">
                        <?= csrf_field() ?>
                        <button class="notice<?= $isUnread ? ' notice--unread' : '' ?>" type="submit">
                            <span class="notice__icon" aria-hidden="true"><?= icon($iconName) ?></span>
                            <span class="notice__text">
                                <span class="notice__kicker"><?= e($kind) ?><?php if ($isUnread): ?><span class="visually-hidden"> · i palexuar</span><?php endif; ?></span>
                                <span class="notice__title"><?= e($item['title']) ?></span>
                                <?php if ($item['body'] !== null && $item['body'] !== ''): ?>
                                    <span class="notice__body"><?= e($item['body']) ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="notice__time"><?= e(Format::moment($item['created_at'], $now)) ?></span>
                        </button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => []]) ?>
<?php endif; ?>
