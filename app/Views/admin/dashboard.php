<?php
/**
 * The administrator's dashboard (Paneli, ARCHITECTURE §11.7): four live
 * numbers that each open their list, the latest entries of the activity log,
 * shortcuts to the everyday tasks, and how far the school's setup has come.
 *
 * @var array      $user
 * @var DateTimeImmutable $now
 * @var array|null $year
 * @var array      $users        active accounts per role
 * @var int        $classes
 * @var int        $neverSigned  active accounts that have never signed in
 * @var int        $withoutCredentials
 * @var list<array{0: string, 1: string, 2: bool, 3: ?string}> $setup  label, detail, done, page
 * @var list<array> $activity    ActivityLog::recent()
 * @var list<array> $posts       Post::latest(): the news written for the public site, drafts too
 * @var list<array> $messages    ContactMessage::latestUnread(): opening one marks it as read (a POST)
 * @var int        $unreadMessages
 */

use App\Support\Format;
use App\Support\Labels;

$done = count(array_filter($setup, static fn (array $step): bool => $step[2]));
$shortcuts = [
    ['Shto nxënës', 'user', '/admin/nxenesit/shto'],
    ['Shto mësimdhënës', 'graduation', '/admin/mesimdhenesit/shto'],
    ['Klasë e re', 'layers', '/admin/klasat/shto'],
    ['Njoftim i ri', 'megaphone', '/admin/njoftimet/shto'],
    ['Shkruaj lajm', 'newspaper', '/admin/lajmet/shto'],
    ['Orari i shkollës', 'calendar', '/admin/orari'],
];
?>
<header class="page-header">
    <div>
        <p class="kicker"><?= e(Format::ucfirst(sq_date($now, 'long'))) ?><?= $year ? ' · Viti shkollor ' . e($year['name']) : '' ?></p>
        <h1 class="page-header__title"><?= e(Format::greeting($now)) ?>, <?= e($user['first_name']) ?>.</h1>
        <p class="lead">Paneli i administratës.</p>
    </div>
</header>

<div class="grid grid--stats">
    <a class="stat stat--link" href="<?= e(url('/admin/nxenesit', ['gjendja' => 'aktiv'])) ?>">
        <span class="stat__label">Nxënës aktivë</span>
        <span class="stat__value"><?= e(sq_number($users['student'])) ?></span>
    </a>
    <a class="stat stat--link" href="<?= e(url('/admin/mesimdhenesit', ['gjendja' => 'aktiv'])) ?>">
        <span class="stat__label">Mësimdhënës</span>
        <span class="stat__value"><?= e(sq_number($users['teacher'])) ?></span>
    </a>
    <a class="stat stat--link" href="<?= e(url('/admin/klasat')) ?>">
        <span class="stat__label">Klasa</span>
        <span class="stat__value"><?= e(sq_number($classes)) ?></span>
    </a>
    <a class="stat stat--link" href="<?= e(url('/admin/perdoruesit', ['gjendja' => 'aktiv', 'hyrja' => 'asnjehere'])) ?>">
        <span class="stat__label">Pa hyrë asnjëherë</span>
        <span class="stat__value"><?= e(sq_number($neverSigned)) ?></span>
        <span class="stat__meta"><?= $withoutCredentials > 0 ? 'Prej tyre ' . e(sq_number($withoutCredentials)) . ' pa fletë hyrjeje' : 'Fleta e hyrjes ende e papërdorur' ?></span>
    </a>
</div>

<div class="dashboard portal-section">
    <section class="card span-7" aria-labelledby="activity-title">
        <header class="card__head">
            <h2 class="card__title" id="activity-title">Aktiviteti i fundit</h2>
            <a class="link-arrow" href="<?= e(url('/admin/aktiviteti')) ?>">Të gjitha<span class="visually-hidden"> veprimet</span> <?= icon('arrow-right') ?></a>
        </header>
        <?php if ($activity === []): ?>
            <?= partial('partials/module-empty', [
                'icon'  => 'activity',
                'title' => 'Ende nuk ka veprime të regjistruara.',
                'text'  => 'Ndryshimet në llogari, në strukturën e shkollës, në orar, në nota dhe në njoftime shënohen këtu.',
            ]) ?>
        <?php else: ?>
            <ol class="activity" role="list">
                <?php foreach ($activity as $entry): ?>
                    <li class="activity__item">
                        <span class="activity__icon" aria-hidden="true"><?= icon(Labels::activityIcon((string) $entry['action'])) ?></span>
                        <div>
                            <p class="activity__text"><?= e($entry['description']) ?></p>
                            <p class="item__meta">
                                <?= $entry['user_first_name'] !== null ? e($entry['user_first_name'] . ' ' . $entry['user_last_name']) : 'Sistemi' ?>
                                · <time datetime="<?= e(str_replace(' ', 'T', (string) $entry['created_at'])) ?>"><?= e(Format::moment($entry['created_at'], $now)) ?></time>
                            </p>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <div class="span-5 dashboard__stack">
        <section class="card" aria-labelledby="shortcuts-title">
            <header class="card__head">
                <h2 class="card__title" id="shortcuts-title">Veprime të shpejta</h2>
            </header>
            <ul class="shortcuts" role="list">
                <?php foreach ($shortcuts as [$label, $icon, $path]): ?>
                    <li>
                        <a class="shortcut" href="<?= e(url($path)) ?>"><span class="shortcut__icon" aria-hidden="true"><?= icon($icon) ?></span><?= e($label) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="card" aria-labelledby="messages-title">
            <header class="card__head">
                <h2 class="card__title" id="messages-title">Mesazhet e reja<?= $unreadMessages > 0 ? ' <span class="card__count">' . e($unreadMessages) . '</span>' : '' ?></h2>
                <a class="link-arrow" href="<?= e(url('/admin/mesazhet')) ?>">Të gjitha<span class="visually-hidden"> mesazhet</span> <?= icon('arrow-right') ?></a>
            </header>
            <?php if ($messages === []): ?>
                <?= partial('partials/module-empty', [
                    'icon'  => 'message',
                    'title' => 'Nuk ka mesazhe të reja.',
                    'text'  => 'Mesazhet që vizitorët dërgojnë nga faqja “Kontakti” vijnë këtu.',
                ]) ?>
            <?php else: ?>
                <ul class="item-list" role="list">
                    <?php foreach ($messages as $message): ?>
                        <li>
                            <form method="post" action="<?= e(url('/admin/mesazhet/' . $message['id'] . '/hap')) ?>">
                                <?= csrf_field() ?>
                                <span class="item__kicker"><?= e($message['name']) ?> · <?= e(Format::moment($message['created_at'], $now)) ?></span>
                                <button class="item__title item__title--button" type="submit"><?= e($message['subject']) ?></button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card" aria-labelledby="posts-title">
            <header class="card__head">
                <h2 class="card__title" id="posts-title">Lajmet e fundit</h2>
                <a class="link-arrow" href="<?= e(url('/admin/lajmet')) ?>">Të gjitha<span class="visually-hidden"> lajmet</span> <?= icon('arrow-right') ?></a>
            </header>
            <?php if ($posts === []): ?>
                <?= partial('partials/module-empty', [
                    'icon'   => 'newspaper',
                    'title'  => 'Ende nuk ka lajme.',
                    'text'   => 'Lajmet që publikoni shfaqen në faqen e shkollës.',
                    'action' => ['Shkruaj lajm', '/admin/lajmet/shto'],
                ]) ?>
            <?php else: ?>
                <ul class="item-list" role="list">
                    <?php foreach ($posts as $item): ?>
                        <li>
                            <div>
                                <span class="item__kicker"><?= $item['category_name'] !== null ? e($item['category_name']) . ' · ' : '' ?><?= e(Format::date($item['published_at'] ?? $item['created_at'], 'day_month')) ?></span>
                                <a class="item__title" href="<?= e(url('/admin/lajmet/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                            </div>
                            <?php if ($item['status'] !== 'published'): ?>
                                <span class="badge badge--warning">Skicë</span>
                            <?php elseif ((int) $item['is_featured'] === 1): ?>
                                <span class="badge badge--info">Në fokus</span>
                            <?php else: ?>
                                <span class="badge badge--success">E publikuar</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card" aria-labelledby="setup-title">
            <header class="card__head">
                <h2 class="card__title" id="setup-title">Përgatitja e shkollës</h2>
                <span class="meta num"><?= e($done) ?> nga <?= e(count($setup)) ?> hapa</span>
            </header>
            <?php // Once every step is done the list folds away: it is there to check, not to read every day ?>
            <?php if ($done === count($setup)): ?>
                <?= partial('partials/module-empty', [
                    'title' => 'Të gjithë hapat janë plotësuar.',
                    'text'  => 'Viti shkollor, struktura e shkollës, orari dhe llogaritë janë gati.',
                ]) ?>
                <details class="setup-details">
                    <summary>Shfaq hapat</summary>
                    <?= partial('admin/partials/setup-list', ['setup' => $setup]) ?>
                </details>
            <?php else: ?>
                <progress class="progress" value="<?= e($done) ?>" max="<?= e(count($setup)) ?>"><?= e($done) ?> nga <?= e(count($setup)) ?></progress>
                <?= partial('admin/partials/setup-list', ['setup' => $setup]) ?>
            <?php endif; ?>
        </section>
    </div>
</div>
