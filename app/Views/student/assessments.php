<?php
/**
 * The tests, exams and oral answers of the student's class.
 *
 * @var array|null $class       SchoolClass::forStudent()
 * @var list<array> $upcoming   Assessment::forStudent(…, upcoming: true)
 * @var list<array> $past       Assessment::forStudent(…, upcoming: false), with the student's mark
 * @var DateTimeImmutable $now
 */

use App\Support\Format;
use App\Support\Labels;

$when = static function (string $date) use ($now): string {
    $days = (int) (new DateTimeImmutable($now->format('Y-m-d')))->diff(new DateTimeImmutable($date))->days;

    return match (true) {
        $days === 0 => 'Sot',
        $days === 1 => 'Nesër',
        $days <= 13 => 'Pas ' . $days . ' ditësh',
        default     => '',
    };
};
?>
<header class="page-header">
    <div>
        <p class="kicker"><?= $class !== null ? 'Klasa ' . e(Format::classLabel((int) $class['grade_level'], (int) $class['section'])) : 'Vlerësimet' ?></p>
        <h1 class="page-header__title">Vlerësimet</h1>
        <p class="lead">Testet, provimet dhe vlerësimet e tjera në klasë, me notat tuaja.</p>
    </div>
</header>

<?php if ($class === null): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk jeni regjistruar në një klasë.</h2>
        <p class="empty__text">Vlerësimet shfaqen këtu sapo administrata t’ju regjistrojë në klasën tuaj.</p>
    </div>
<?php elseif ($upcoming === [] && $past === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Nuk ka ende teste apo provime të caktuara.</h2>
        <p class="empty__text">Kur mësimdhënësit caktojnë një test, ai shfaqet këtu bashkë me datën dhe çfarë përfshin.</p>
    </div>
<?php else: ?>
    <section class="assignment-group" aria-labelledby="upcoming-title">
        <header class="section-head">
            <h2 class="section-head__title" id="upcoming-title">Të ardhshme</h2>
            <span class="meta num"><?= e(count($upcoming)) ?></span>
        </header>
        <?php if ($upcoming === []): ?>
            <p class="meta">Nuk ka teste apo provime të caktuara për ditët në vijim.</p>
        <?php else: ?>
            <div class="card">
                <ul class="item-list" role="list">
                    <?php foreach ($upcoming as $item): ?>
                        <?php $soon = $when($item['scheduled_on']); ?>
                        <li>
                            <div>
                                <span class="item__kicker"><?= e($item['subject_name']) ?> · <?= e($item['type_name']) ?></span>
                                <span class="item__title"><?= e($item['title']) ?></span>
                                <span class="item__meta"><?= e(Format::ucfirst(sq_date($item['scheduled_on'], 'long'))) ?><?= $soon !== '' ? ' · ' . e($soon) : '' ?></span>
                                <?php if ($item['description'] !== null && trim($item['description']) !== ''): ?>
                                    <span class="item__meta"><?= e($item['description']) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($item['max_points'] !== null): ?>
                                <span class="meta num"><?= e(Format::points((string) $item['max_points'])) ?> pikë</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($past !== []): ?>
        <section class="assignment-group" aria-labelledby="past-title">
            <header class="section-head">
                <h2 class="section-head__title" id="past-title">Të mbajtura</h2>
                <span class="meta num"><?= e(count($past)) ?></span>
            </header>
            <div class="card">
                <ul class="item-list" role="list">
                    <?php foreach ($past as $item): ?>
                        <li>
                            <div>
                                <span class="item__kicker"><?= e($item['subject_name']) ?> · <?= e($item['type_name']) ?></span>
                                <span class="item__title"><?= e($item['title']) ?></span>
                                <span class="item__meta">
                                    <?= e(Format::ucfirst(sq_date($item['scheduled_on'], 'long'))) ?>
                                    <?php if ($item['grade'] !== null && $item['points'] !== null && $item['max_points'] !== null): ?>
                                        · <?= e(Format::points((string) $item['points'])) ?> nga <?= e(Format::points((string) $item['max_points'])) ?> pikë
                                    <?php endif; ?>
                                </span>
                            </div>
                            <?php if ($item['grade'] !== null): ?>
                                <span class="assignment-item__mark">
                                    <span class="visually-hidden">Nota:</span>
                                    <span class="grade grade--<?= e($item['grade']) ?>" title="<?= e(Labels::grade((int) $item['grade'])) ?>"><?= e($item['grade']) ?></span>
                                </span>
                            <?php else: ?>
                                <span class="meta">Pa notë ende</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>
