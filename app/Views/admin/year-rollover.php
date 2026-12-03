<?php
/**
 * The end of the school year (W8): what moving the current year's classes
 * into the next year will do — each class one grade up with its students,
 * the highest grade finishing school — before it is done. Nothing changes
 * until the button is pressed.
 *
 * @var array $from  the current year
 * @var array $to    the year the classes move into
 * @var array $plan  YearRollover::plan()
 */

use App\Services\YearRollover;
use App\Support\Format;
use App\Support\Labels;

$students = array_sum(array_column($plan['classes'], 'students'));
$graduates = count($plan['graduates']);
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/admin/vitet-shkollore')) ?>">Vitet shkollore</a></li>
                <li aria-current="page">Kalimi në <?= e($to['name']) ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title">Kalimi në vitin <?= e($to['name']) ?></h1>
        <p class="lead">Klasat e vitit <?= e($from['name']) ?> kalojnë një klasë më lart, me nxënësit e tyre. Para se të shtypni butonin, shihni çfarë do të ndodhë: asgjë nuk ndryshon deri atëherë.</p>
    </div>
</header>

<?php if ($plan['problems'] !== []): ?>
    <div class="alert alert--danger admin-note" role="alert">
        <?= icon('alert') ?>
        <div class="alert__body">
            <?php foreach ($plan['problems'] as $problem): ?><p><?= e($problem) ?></p><?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid--stats">
    <div class="stat">
        <span class="stat__label">Klasa në <?= e($to['name']) ?></span>
        <span class="stat__value"><?= e(sq_number(count($plan['classes']))) ?></span>
        <span class="stat__meta">Secila një klasë më lart</span>
    </div>
    <div class="stat">
        <span class="stat__label">Nxënës që kalojnë</span>
        <span class="stat__value"><?= e(sq_number($students)) ?></span>
        <span class="stat__meta">Vetëm llogaritë aktive</span>
    </div>
    <div class="stat">
        <span class="stat__label">Maturantë</span>
        <span class="stat__value"><?= e(sq_number($graduates)) ?></span>
        <span class="stat__meta">Klasa <?= e(Format::grade($plan['highest'])) ?> e mbaron shkollën</span>
    </div>
</div>

<div class="detail-layout portal-section">
    <section class="card detail-main" aria-labelledby="moves-title">
        <header class="card__head">
            <h2 class="card__title" id="moves-title">Klasat</h2>
            <span class="meta"><?= e(count($plan['classes'])) ?> klasa</span>
        </header>
        <?php if ($plan['classes'] === []): ?>
            <p class="meta">Asnjë klasë nuk kalon.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--stack">
                    <caption class="visually-hidden">Çdo klasë dhe klasa ku kalon</caption>
                    <thead>
                        <tr>
                            <th scope="col">Kalimi</th>
                            <th scope="col">Ndërrimi</th>
                            <th scope="col">Kujdestari</th>
                            <th scope="col" class="num">Nxënës</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($plan['classes'] as $move): ?>
                            <tr>
                                <th scope="row" data-label="Kalimi"><?= e(YearRollover::label($move)) ?></th>
                                <td data-label="Ndërrimi"><?= e(Labels::shift($move['shift'])) ?></td>
                                <td data-label="Kujdestari"><?= $move['from']['teacher_first_name'] !== null ? e(Format::personName($move['from']['teacher_title'], $move['from']['teacher_first_name'], $move['from']['teacher_last_name'])) : '<span class="meta">Pa kujdestar</span>' ?></td>
                                <td data-label="Nxënës" class="num"><?= e($move['students']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <aside class="detail-side">
        <section class="card" aria-labelledby="after-title">
            <h2 class="card__title" id="after-title">Pas kalimit</h2>
            <ul class="rollover-notes" role="list">
                <li>Çdo klasë merr lëndët e planit mësimor të klasës së re. Një lëndë që vazhdon e mban mësimdhënësin e saj; kujdestari mbetet me klasën.</li>
                <li>Klasat e reja <?= e(Format::grade($plan['lowest'])) ?>, sallat, orari dhe lëndët zgjedhore caktohen për vitin e ri.</li>
                <li>Një nxënës që e përsërit klasën zhvendoset pastaj te llogaria e tij.</li>
                <li>Viti <?= e($to['name']) ?> bëhet vit aktual vetëm kur ta zgjidhni te “Vitet shkollore”. Pas kësaj, viti <?= e($from['name']) ?> ruhet ashtu siç është: nuk ndryshohet më.</li>
            </ul>
        </section>

        <?php if ($plan['problems'] === []): ?>
            <form class="card" method="post" action="<?= e(url('/admin/vitet-shkollore/' . $to['id'] . '/kalimi')) ?>"
                  data-confirm="Të kalojnë klasat në vitin <?= e($to['name']) ?>?" data-confirm-text="<?= e(count($plan['classes'])) ?> klasa dhe <?= e($students) ?> nxënës. Kalimi bëhet vetëm një herë." data-confirm-button="Kalo klasat">
                <?= csrf_field() ?>
                <h2 class="card__title">Kalo klasat</h2>
                <?php if ($graduates > 0): ?>
                    <label class="check rollover-close">
                        <input type="checkbox" name="mbyll_maturantet" value="1" checked>
                        Mbyll llogaritë e <?= e(sq_number($graduates)) ?> maturantëve (nuk hyjnë më në portal)
                    </label>
                <?php endif; ?>
                <button class="btn btn--primary btn--block" type="submit"><?= icon('arrow-right') ?>Kalo klasat në <?= e($to['name']) ?></button>
            </form>
        <?php endif; ?>
    </aside>
</div>
