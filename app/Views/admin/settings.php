<?php
/**
 * Cilësimet: how points suggest a mark, the largest file that can be
 * uploaded, and how much each category of mark weighs in an average.
 *
 * @var array{thresholds: list<string>, upload_max_mb: string, weights: array<int, string>} $values
 * @var array<string, string> $errors
 * @var list<array> $types     GradeType::all()
 * @var int $ceiling           the largest upload this server takes, in MB
 */

use App\Support\Labels;
?>
<header class="page-header">
    <div>
        <p class="kicker">Sistemi</p>
        <h1 class="page-header__title">Cilësimet</h1>
        <p class="lead">Si punon platforma: kur pikët sugjerojnë një notë, sa i madh mund të jetë një skedar, dhe sa peshon çdo lloj note në mesatare.</p>
    </div>
</header>

<?php if ($errors !== []): ?>
    <div class="alert alert--danger admin-note" role="alert">
        <?= icon('alert') ?>
        <p class="alert__body">Formulari ka <?= e(count($errors)) ?> <?= count($errors) === 1 ? 'gabim' : 'gabime' ?>. Asgjë nuk u ndryshua.</p>
    </div>
<?php endif; ?>

<form class="card form account-form" method="post" action="<?= e(url('/admin/cilesimet')) ?>" novalidate>
    <?= csrf_field() ?>

    <fieldset class="form-section">
        <legend class="form-section__title">Nga pikët te nota</legend>
        <p class="field__hint" id="thresholds-hint">Përqindja më e ulët e pikëve për çdo notë. Sugjerimi vlen kur mësimdhënësi shkruan pikët; nota që zgjedh vetë ka gjithmonë përparësi.</p>
        <div class="thresholds">
            <?php foreach ([2, 3, 4, 5] as $i => $grade): ?>
                <div class="field">
                    <label class="field__label" for="threshold_<?= e($grade) ?>"><span class="grade grade--sm grade--<?= e($grade) ?>"><?= e($grade) ?></span> <?= e(Labels::grade($grade)) ?></label>
                    <span class="input-unit">
                        <input class="input input--short" id="threshold_<?= e($grade) ?>" name="threshold_<?= e($grade) ?>" value="<?= e($values['thresholds'][$i]) ?>" inputmode="numeric" maxlength="3"
                               aria-describedby="thresholds-hint"<?= isset($errors['thresholds']) ? ' aria-invalid="true"' : '' ?>>
                        <span aria-hidden="true">%</span>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
        <?= field_error($errors, 'thresholds') ?>
    </fieldset>

    <fieldset class="form-section">
        <legend class="form-section__title">Skedarët</legend>
        <div class="field">
            <label class="field__label" for="upload_max_mb">Madhësia më e madhe e një skedari</label>
            <span class="input-unit">
                <input class="input input--short" id="upload_max_mb" name="upload_max_mb" value="<?= e($values['upload_max_mb']) ?>" inputmode="numeric" maxlength="2"
                       <?= field_invalid($errors, 'upload_max_mb', 'upload-hint') ?: ' aria-describedby="upload-hint"' ?>>
                <span aria-hidden="true">MB</span>
            </span>
            <p class="field__hint" id="upload-hint">Për materialet e detyrave dhe për punët që dorëzojnë nxënësit (1–<?= e($ceiling) ?> MB në këtë server). Fotografitë e lajmeve kanë kufirin e tyre: 5 MB.</p>
            <?= field_error($errors, 'upload_max_mb') ?>
        </div>
    </fieldset>

    <fieldset class="form-section">
        <legend class="form-section__title">Peshat e notave</legend>
        <p class="field__hint">Mesatarja e lëndës = Σ nota × pesha / Σ peshat. Me peshë 2, një provim vlen sa dy teste. Ndryshimi vlen menjëherë për të gjitha mesataret.</p>
        <div class="weights">
            <?php foreach ($types as $type): ?>
                <?php $field = 'weight_' . $type['id']; ?>
                <div class="field">
                    <label class="field__label" for="<?= e($field) ?>"><?= e($type['name']) ?></label>
                    <input class="input input--short" id="<?= e($field) ?>" name="<?= e($field) ?>" value="<?= e($values['weights'][(int) $type['id']] ?? '') ?>" inputmode="decimal" maxlength="5"<?= field_invalid($errors, $field) ?>>
                    <?= field_error($errors, $field) ?>
                </div>
            <?php endforeach; ?>
        </div>
    </fieldset>

    <div class="form-actions">
        <button class="btn btn--primary" type="submit"><?= icon('check') ?>Ruaj cilësimet</button>
    </div>
</form>
