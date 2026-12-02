<?php
/**
 * The student's announcements: from the school and the teachers, for
 * everyone, the students or their class. Pinned ones first.
 *
 * @var list<array> $announcements        Announcement::forStudent()
 * @var App\Support\Paginator $paginator
 * @var array|null $class                 the student's class this year
 * @var DateTimeImmutable $now
 */

use App\Support\Format;
?>
<header class="page-header">
    <div>
        <h1 class="page-header__title">Njoftimet</h1>
        <p class="lead">
            Nga shkolla dhe nga mësimdhënësit<?= $class !== null ? ', për të gjithë dhe për klasën ' . e(Format::classLabel((int) $class['grade_level'], (int) $class['section'])) : '' ?>.
        </p>
    </div>
</header>

<?php if ($announcements === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Nuk ka njoftime tani.</h2>
        <p class="empty__text">Kur shkolla ose mësimdhënësit tuaj shkruajnë diçka për ju apo për klasën tuaj, e gjeni këtu.</p>
    </div>
<?php else: ?>
    <ul class="announcement-list" role="list">
        <?php foreach ($announcements as $announcement): ?>
            <li><?= partial('partials/announcement-item', ['announcement' => $announcement, 'now' => $now]) ?></li>
        <?php endforeach; ?>
    </ul>
    <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => []]) ?>
<?php endif; ?>
