<?php
/**
 * Mesazhet: what was written through the public site's contact form, the
 * newest first, the new ones marked. Opening one is a button (it is marked
 * as read, and nothing changes on a GET).
 *
 * @var list<array> $messages  ContactMessage::search()
 * @var App\Support\Paginator $paginator @var array $filters @var array $query
 * @var int $unread @var int $all
 * @var DateTimeImmutable $now
 */

use App\Support\Format;

$onlyNew = $filters['unread'];
?>
<header class="page-header">
    <div>
        <p class="kicker">Komunikimi</p>
        <h1 class="page-header__title">Mesazhet</h1>
        <p class="lead">
            <?= $all === 0 ? 'Mesazhet që vizitorët dërgojnë nga faqja “Kontakti”.'
                : e(sq_number($all)) . ' ' . ($all === 1 ? 'mesazh' : 'mesazhe') . ' nga faqja “Kontakti”' . ($unread > 0 ? ' · ' . e($unread) . ' ' . ($unread === 1 ? 'i ri' : 'të rinj') : '') ?>
        </p>
    </div>
</header>

<div class="list-toolbar">
    <nav class="segmented" aria-label="Cilat mesazhe">
        <a class="segmented__item" href="<?= e(url('/admin/mesazhet', array_filter(['q' => $filters['q']]))) ?>"<?= !$onlyNew ? ' aria-current="page"' : '' ?>>Të gjitha <span class="segmented__count"><?= e($all) ?></span></a>
        <a class="segmented__item" href="<?= e(url('/admin/mesazhet', array_filter(['lista' => 'te-palexuara', 'q' => $filters['q']]))) ?>"<?= $onlyNew ? ' aria-current="page"' : '' ?>>Të palexuara <span class="segmented__count"><?= e($unread) ?></span></a>
    </nav>
    <form class="inline-form" method="get" action="<?= e(url('/admin/mesazhet')) ?>" role="search">
        <?php if ($onlyNew): ?><input type="hidden" name="lista" value="te-palexuara"><?php endif; ?>
        <div class="field">
            <label class="field__label" for="q">Kërko</label>
            <input class="input" id="q" name="q" type="search" value="<?= e($filters['q']) ?>" placeholder="Emri, email-i ose tema">
        </div>
        <button class="btn btn--secondary" type="submit"><?= icon('search') ?>Kërko</button>
    </form>
</div>

<?php if ($messages === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <?php if ($filters['q'] !== ''): ?>
            <h2 class="empty__title">Asnjë mesazh nuk përputhet me kërkimin.</h2>
        <?php elseif ($onlyNew): ?>
            <h2 class="empty__title">Nuk ka mesazhe të palexuara.</h2>
            <p class="empty__text">Të gjitha mesazhet janë lexuar.</p>
        <?php else: ?>
            <h2 class="empty__title">Ende nuk ka mesazhe.</h2>
            <p class="empty__text">Mesazhet që shkruajnë vizitorët te faqja “Kontakti” vijnë këtu.</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="card card--flush">
        <ul class="notice-list" role="list">
            <?php foreach ($messages as $message): ?>
                <?php $new = $message['read_at'] === null; ?>
                <li>
                    <form method="post" action="<?= e(url('/admin/mesazhet/' . $message['id'] . '/hap')) ?>">
                        <?= csrf_field() ?>
                        <button class="notice<?= $new ? ' notice--unread' : '' ?>" type="submit">
                            <span class="notice__icon" aria-hidden="true"><?= icon('mail') ?></span>
                            <span class="notice__text">
                                <span class="notice__kicker"><?= e($message['name']) ?><?php if ($new): ?><span class="visually-hidden"> · i palexuar</span><?php endif; ?></span>
                                <span class="notice__title"><?= e($message['subject']) ?></span>
                                <span class="notice__body"><?= e(mb_strimwidth((string) preg_replace('/\s+/u', ' ', (string) $message['message']), 0, 140, '…')) ?></span>
                            </span>
                            <span class="notice__time"><?= e(Format::moment($message['created_at'], $now)) ?></span>
                        </button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => $query]) ?>
<?php endif; ?>
