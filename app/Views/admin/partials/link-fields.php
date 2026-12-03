<?php
/**
 * The fields of a useful link (to add one, or of each row).
 *
 * @var string $prefix  unique per form, for the ids
 * @var array{title: string, url: string, description: string, sort_order: string} $values
 * @var array $errors
 */

use App\Services\SiteContent;
?>
<div class="form-grid">
    <div class="field">
        <label class="field__label" for="<?= e($prefix) ?>-title">Emri<span class="field__required" aria-hidden="true">*</span></label>
        <input class="input" id="<?= e($prefix) ?>-title" name="title" value="<?= e($values['title']) ?>" maxlength="<?= e(SiteContent::LINK_TITLE_MAX) ?>" autocomplete="off" placeholder="P.sh. Ministria e Arsimit"<?= field_invalid($errors, 'title') ?>>
        <?= field_error($errors, 'title') ?>
    </div>
    <div class="field">
        <label class="field__label" for="<?= e($prefix) ?>-url">Adresa<span class="field__required" aria-hidden="true">*</span></label>
        <input class="input" id="<?= e($prefix) ?>-url" name="url" type="url" inputmode="url" value="<?= e($values['url']) ?>" maxlength="<?= e(SiteContent::LINK_URL_MAX) ?>" placeholder="https://"<?= field_invalid($errors, 'url') ?>>
        <?= field_error($errors, 'url') ?>
    </div>
</div>
<div class="cluster faq-form__row">
    <div class="field faq-form__grow">
        <label class="field__label" for="<?= e($prefix) ?>-description">Përshkrimi</label>
        <input class="input" id="<?= e($prefix) ?>-description" name="description" value="<?= e($values['description']) ?>" maxlength="<?= e(SiteContent::LINK_DESCRIPTION_MAX) ?>" autocomplete="off"<?= field_invalid($errors, 'description') ?>>
        <?= field_error($errors, 'description') ?>
    </div>
    <div class="field">
        <label class="field__label" for="<?= e($prefix) ?>-order">Renditja</label>
        <input class="input input--short" id="<?= e($prefix) ?>-order" name="sort_order" value="<?= e($values['sort_order']) ?>" inputmode="numeric" maxlength="3"<?= field_invalid($errors, 'sort_order') ?>>
        <?= field_error($errors, 'sort_order') ?>
    </div>
</div>
