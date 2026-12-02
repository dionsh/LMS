<?php
/**
 * The teacher's announcements: "Për ju" (for everyone, the teachers and their
 * classes, while they show) and "Të shkruara nga ju" (their own, every state).
 *
 * @var bool $own                        true: the ones they wrote
 * @var list<array> $announcements       Announcement::forTeacher() or byAuthor()
 * @var App\Support\Paginator $paginator
 * @var int $ownCount                    how many they have written
 * @var bool $hasClasses                 they teach or lead a class this year
 * @var int $teacherId
 * @var DateTimeImmutable $now
 */

use App\Services\Announcements;
use App\Support\Format;
use App\Support\Labels;

$moment = $now->format('Y-m-d H:i:s');
?>
<header class="page-header">
    <div>
        <h1 class="page-header__title">Njoftimet</h1>
        <p class="lead">
            <?= $own ? 'Njoftimet që keni shkruar për klasat tuaja.' : 'Nga administrata dhe për klasat ku jepni mësim.' ?>
        </p>
    </div>
    <?php if ($hasClasses): ?>
        <div class="cluster">
            <a class="btn btn--primary" href="<?= e(url('/mesimdhenesi/njoftimet/krijo')) ?>"><?= icon('plus') ?>Njoftim i ri</a>
        </div>
    <?php endif; ?>
</header>

<nav class="segmented portal-section" aria-label="Lista">
    <a class="segmented__item" href="<?= e(url('/mesimdhenesi/njoftimet')) ?>"<?= $own ? '' : ' aria-current="page"' ?>>Për ju</a>
    <a class="segmented__item" href="<?= e(url('/mesimdhenesi/njoftimet', ['lista' => 'tuajat'])) ?>"<?= $own ? ' aria-current="page"' : '' ?>>Të shkruara nga ju<span class="meta num"> · <?= e($ownCount) ?></span></a>
</nav>

<?php if (!$own): ?>
    <?php if ($announcements === []): ?>
        <div class="empty">
            <div class="empty__mark motif" aria-hidden="true"></div>
            <h2 class="empty__title">Nuk ka njoftime tani.</h2>
            <p class="empty__text">Njoftimet e administratës dhe ato për klasat ku jepni mësim shfaqen këtu.</p>
        </div>
    <?php else: ?>
        <ul class="announcement-list" role="list">
            <?php foreach ($announcements as $announcement): ?>
                <li><?= partial('partials/announcement-item', [
                    'announcement' => $announcement,
                    'now'          => $now,
                    'editPath'     => (int) $announcement['author_id'] === $teacherId ? '/mesimdhenesi/njoftimet/' . $announcement['id'] . '/ndrysho' : null,
                ]) ?></li>
            <?php endforeach; ?>
        </ul>
        <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => []]) ?>
    <?php endif; ?>
<?php elseif ($announcements === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk keni shkruar asnjë njoftim.</h2>
        <p class="empty__text">
            <?= $hasClasses
                ? 'Shkruani një njoftim për një klasë ku jepni mësim: nxënësit e saj e shohin te faqja e tyre “Njoftimet”.'
                : 'Njoftimet u shkruhen klasave ku jepni mësim ose ku jeni kujdestar. Mund t’i shkruani sapo administrata t’jua caktojë.' ?>
        </p>
        <?php if ($hasClasses): ?>
            <a class="btn btn--primary" href="<?= e(url('/mesimdhenesi/njoftimet/krijo')) ?>"><?= icon('plus') ?>Njoftim i ri</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="table-wrap">
        <table class="table table--stack">
            <thead>
                <tr>
                    <th scope="col">Njoftimi</th>
                    <th scope="col">Për kë</th>
                    <th scope="col">Publikuar</th>
                    <th scope="col"><span class="visually-hidden">Veprime</span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($announcements as $item): ?>
                    <?php
                    $edit = '/mesimdhenesi/njoftimet/' . $item['id'] . '/ndrysho';
                    $expired = Announcements::hasExpired($item, $moment);
                    ?>
                    <tr>
                        <td data-label="Njoftimi">
                            <span>
                                <a class="table__primary table__link" href="<?= e(url($edit)) ?>"><?= e($item['title']) ?></a>
                                <span class="table__secondary"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string) $item['body']) ?? '', 0, 110, '…')) ?></span>
                                <?php if ((int) $item['is_pinned'] === 1 || $expired): ?>
                                    <span class="cluster cluster--tight table__badges">
                                        <?php if ((int) $item['is_pinned'] === 1): ?><span class="badge badge--plain badge--info"><?= icon('pin') ?>I fiksuar</span><?php endif; ?>
                                        <?php if ($expired): ?><span class="badge badge--warning">Ka skaduar</span><?php endif; ?>
                                    </span>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Për kë"><?= e(Labels::audience($item['audience'], $item['grade_level'] !== null ? (int) $item['grade_level'] : null, $item['section'] !== null ? (int) $item['section'] : null)) ?></td>
                        <td data-label="Publikuar">
                            <span>
                                <?= e(Format::date($item['published_at'], 'datetime')) ?>
                                <?php if ($item['expires_at'] !== null): ?>
                                    <span class="table__secondary"><?= $expired ? 'U shfaq' : 'Shfaqet' ?> deri më <?= e(Format::date($item['expires_at'])) ?></span>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Veprime"><a class="btn btn--quiet btn--sm" href="<?= e(url($edit)) ?>">Ndrysho<span class="visually-hidden"> njoftimin “<?= e($item['title']) ?>”</span></a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => ['lista' => 'tuajat']]) ?>
<?php endif; ?>
