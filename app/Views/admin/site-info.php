<?php
/**
 * Faqja e shkollës · Të dhënat: what the public site says about the school —
 * its name, contact details, social pages and the texts of Rreth nesh. A field
 * left empty is not shown on the site.
 *
 * @var array<string, string> $values @var array<string, string> $errors
 */

use App\Services\SchoolSettings;
?>
<header class="page-header">
    <div>
        <p class="kicker">Sistemi</p>
        <h1 class="page-header__title">Faqja e shkollës</h1>
        <p class="lead">Çfarë thotë faqja publike për shkollën. Një fushë e lënë bosh nuk shfaqet në faqe: asgjë nuk vihet në vend të saj.</p>
    </div>
    <a class="btn btn--secondary" href="<?= e(url('/')) ?>" target="_blank" rel="noopener"><?= icon('external') ?>Shiko faqen</a>
</header>

<?= partial('admin/partials/site-tabs', ['current' => 'info']) ?>

<?php if ($errors !== []): ?>
    <div class="alert alert--danger admin-note" role="alert">
        <?= icon('alert') ?>
        <p class="alert__body">Formulari ka <?= e(count($errors)) ?> <?= count($errors) === 1 ? 'gabim' : 'gabime' ?>. Shikoni fushat e shënuara më poshtë.</p>
    </div>
<?php endif; ?>

<form class="card form account-form" method="post" action="<?= e(url('/admin/faqja')) ?>" novalidate>
    <?= csrf_field() ?>
    <?php foreach (SchoolSettings::GROUPS as $group => $fields): ?>
        <fieldset class="form-section">
            <legend class="form-section__title"><?= e($group) ?></legend>
            <?php foreach ($fields as $key => [$label, $max, $kind]): ?>
                <?php
                $hint = SchoolSettings::HINTS[$key] ?? null;
                $describedBy = $hint !== null ? $key . '-hint' : '';
                $attributes = field_invalid($errors, $key, $describedBy) ?: ($hint !== null ? ' aria-describedby="' . e($describedBy) . '"' : '');
                ?>
                <div class="field">
                    <label class="field__label" for="<?= e($key) ?>"><?= e($label) ?><?= $key === 'school_name' ? '<span class="field__required" aria-hidden="true">*</span>' : '' ?></label>
                    <?php if ($kind === 'textarea'): ?>
                        <textarea class="textarea<?= $max <= 400 ? ' textarea--short' : '' ?>" id="<?= e($key) ?>" name="<?= e($key) ?>" rows="<?= $max <= 400 ? 3 : 8 ?>" maxlength="<?= e($max) ?>"<?= $attributes ?>><?= e($values[$key]) ?></textarea>
                    <?php else: ?>
                        <input class="input<?= $kind === 'year' || $kind === 'figure' ? ' input--short' : '' ?>" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($values[$key]) ?>" maxlength="<?= e($max) ?>"
                               <?= match ($kind) { 'email' => 'type="email" autocomplete="off"', 'url' => 'type="url" inputmode="url" placeholder="https://"', 'phone' => 'type="tel"', 'year' => 'inputmode="numeric"', default => 'autocomplete="off"' } ?><?= $attributes ?>>
                    <?php endif; ?>
                    <?php if ($hint !== null): ?><p class="field__hint" id="<?= e($describedBy) ?>"><?= e($hint) ?></p><?php endif; ?>
                    <?= field_error($errors, $key) ?>
                </div>
            <?php endforeach; ?>
            <?php if ($group === 'Shkolla në numra'): ?>
                <p class="field__hint">Në Ballinë dhe te “Rreth nesh”. Një fushë e lënë bosh tregon numrin nga të dhënat e portalit.</p>
            <?php elseif ($group === 'Rreth nesh'): ?>
                <p class="field__hint">Një rresht bosh fillon paragraf të ri. Adresat https://… bëhen lidhje; HTML nuk lejohet.</p>
            <?php endif; ?>
        </fieldset>
    <?php endforeach; ?>

    <div class="form-actions">
        <button class="btn btn--primary" type="submit"><?= icon('check') ?>Ruaj ndryshimet</button>
    </div>
</form>
