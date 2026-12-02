<?php
/**
 * The teacher's tests, exams, oral answers … this year.
 *
 * @var array<int, array> $teaching  the teacher's class-subjects this year, keyed by id
 * @var array|null $classSubject     the class-subject the list is filtered on
 * @var list<array> $upcoming        today and ahead, soonest first (Assessment::forTeacher)
 * @var list<array> $past            already held, latest first
 * @var string $today                Y-m-d
 */

use App\Services\Assessments;
use App\Support\Format;

$byClass = $classSubject !== null ? ['lenda' => $classSubject['id']] : [];
$results = static function (array $item): string {
    $students = (int) $item['students'];
    $results = (int) $item['results'];

    return match (true) {
        $results === 0 => '<span class="badge badge--warning">Pa rezultate</span>',
        $results >= $students => '<span class="badge badge--success">' . e($results) . ($results === 1 ? ' rezultat' : ' rezultate') . '</span>',
        default => '<span class="badge badge--info">' . e($results) . ' nga ' . e($students) . ' rezultate</span>',
    };
};
?>
<header class="page-header">
    <div>
        <p class="kicker"><?= $classSubject !== null ? e(Format::classSubject($classSubject)) : 'Mësimi' ?></p>
        <h1 class="page-header__title">Vlerësimet</h1>
        <p class="lead">Testet, provimet, përgjigjet me gojë dhe vlerësimet e tjera në klasë, me rezultatet e tyre.</p>
    </div>
    <?php if ($teaching !== []): ?>
        <a class="btn btn--primary" href="<?= e(url('/mesimdhenesi/vleresimet/krijo', $byClass)) ?>"><?= icon('plus') ?>Vlerësim i ri</a>
    <?php endif; ?>
</header>

<?php if ($teaching === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk ju është caktuar asnjë klasë.</h2>
        <p class="empty__text">Vlerësimet u caktohen klasave ku jepni mësim. Ato shfaqen sapo administrata t’jua caktojë.</p>
    </div>
<?php else: ?>
    <?php if (count($teaching) > 1): ?>
        <div class="list-toolbar">
            <form class="inline-form" method="get" action="<?= e(url('/mesimdhenesi/vleresimet')) ?>">
                <div class="field">
                    <label class="field__label" for="lenda">Klasa dhe lënda</label>
                    <select class="select" id="lenda" name="lenda">
                        <option value="">Të gjitha klasat</option>
                        <?php foreach ($teaching as $item): ?>
                            <option value="<?= e($item['id']) ?>"<?= $classSubject !== null && (int) $classSubject['id'] === (int) $item['id'] ? ' selected' : '' ?>><?= e(Format::classSubject($item)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn--secondary" type="submit">Shfaq</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($upcoming === [] && $past === []): ?>
        <div class="empty">
            <div class="empty__mark motif" aria-hidden="true"></div>
            <h2 class="empty__title">Ende nuk keni caktuar asnjë vlerësim<?= $classSubject !== null ? ' në këtë klasë' : '' ?>.</h2>
            <p class="empty__text">Caktoni një test me datën e tij, që nxënësit ta shohin paraprakisht, ose shënoni menjëherë rezultatet e një vlerësimi që është mbajtur.</p>
        </div>
    <?php else: ?>
        <section class="assignment-group" aria-labelledby="upcoming-title">
            <header class="section-head">
                <h2 class="section-head__title" id="upcoming-title">Sot dhe në vijim</h2>
                <span class="meta num"><?= e(count($upcoming)) ?></span>
            </header>
            <?php if ($upcoming === []): ?>
                <p class="meta">Nuk keni vlerësime të caktuara për ditët në vijim.</p>
            <?php else: ?>
                <div class="card">
                    <ul class="item-list" role="list">
                        <?php foreach ($upcoming as $item): ?>
                            <?php $soon = Assessments::soon((string) $item['scheduled_on'], $today); ?>
                            <li>
                                <div>
                                    <span class="item__kicker"><?= e(Format::classSubject($item)) ?> · <?= e($item['type_name']) ?></span>
                                    <a class="item__title" href="<?= e(url('/mesimdhenesi/vleresimet/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                                    <span class="item__meta"><?= e(Format::ucfirst(sq_date($item['scheduled_on'], 'long'))) ?><?= $soon !== '' ? ' · ' . e($soon) : '' ?><?= $item['max_points'] !== null ? ' · ' . e(Format::points((string) $item['max_points'])) . ' pikë' : '' ?></span>
                                </div>
                                <?= $item['scheduled_on'] === $today ? $results($item) : '<span class="badge">E caktuar</span>' ?>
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
                                    <span class="item__kicker"><?= e(Format::classSubject($item)) ?> · <?= e($item['type_name']) ?></span>
                                    <a class="item__title" href="<?= e(url('/mesimdhenesi/vleresimet/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                                    <span class="item__meta">
                                        <?= e(Format::ucfirst(sq_date($item['scheduled_on'], 'long'))) ?>
                                        <?php if ($item['average'] !== null): ?> · Mesatarja <?= e(Format::average((float) $item['average'])) ?><?php endif; ?>
                                    </span>
                                </div>
                                <?= $results($item) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
