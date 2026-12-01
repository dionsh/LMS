<?php
/**
 * The homework and projects of the student's class.
 *
 * @var array|null $class   SchoolClass::forStudent()
 * @var array{todo: list<array>, done: list<array>, missed: list<array>}|null $groups  AssignmentState::groupForStudent()
 * @var DateTimeImmutable $now
 */

use App\Support\Format;

$total = $groups !== null ? count($groups['todo']) + count($groups['done']) + count($groups['missed']) : 0;
$sections = [
    'todo'   => 'Në pritje',
    'done'   => 'Të dorëzuara',
    'missed' => 'Afati ka kaluar',
];
?>
<header class="page-header">
    <div>
        <p class="kicker"><?= $class !== null ? 'Klasa ' . e(Format::classLabel((int) $class['grade_level'], (int) $class['section'])) : 'Detyrat' ?></p>
        <h1 class="page-header__title">Detyrat</h1>
        <?php if ($total > 0): ?>
            <p class="lead"><?= e(count($groups['todo'])) ?> në pritje · <?= e($total) ?> gjithsej këtë vit shkollor</p>
        <?php endif; ?>
    </div>
</header>

<?php if ($class === null): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk jeni regjistruar në një klasë.</h2>
        <p class="empty__text">Detyrat shfaqen këtu sapo administrata t’ju regjistrojë në klasën tuaj.</p>
    </div>
<?php elseif ($total === 0): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Nuk keni detyra në pritje.</h2>
        <p class="empty__text">Kur mësimdhënësit publikojnë detyra të reja, ato shfaqen këtu bashkë me afatin.</p>
    </div>
<?php else: ?>
    <?php if ($groups['todo'] === []): ?>
        <div class="callout" role="status">
            <div><strong>Nuk keni detyra në pritje.</strong><p class="meta">Detyrat e reja shfaqen këtu sapo mësimdhënësit t’i publikojnë.</p></div>
        </div>
    <?php endif; ?>

    <?php foreach ($sections as $key => $heading): ?>
        <?php if ($groups[$key] === []) { continue; } ?>
        <section class="assignment-group" aria-labelledby="group-<?= e($key) ?>">
            <header class="section-head">
                <h2 class="section-head__title" id="group-<?= e($key) ?>"><?= e($heading) ?></h2>
                <span class="meta num"><?= e(count($groups[$key])) ?></span>
            </header>
            <div class="card">
                <ul class="item-list" role="list">
                    <?php foreach ($groups[$key] as $item): ?>
                        <?= partial('partials/assignment-item', ['item' => $item, 'now' => $now]) ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
