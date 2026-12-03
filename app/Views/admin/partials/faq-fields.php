<?php
/**
 * The fields of a question of Pyetje të shpeshta (to add one, or of each row).
 *
 * @var string $prefix  unique per form, for the ids
 * @var array{question: string, answer: string, sort_order: string, is_published: bool} $values
 * @var array $errors
 */

use App\Services\SiteContent;
?>
<div class="field">
    <label class="field__label" for="<?= e($prefix) ?>-question">Pyetja<span class="field__required" aria-hidden="true">*</span></label>
    <input class="input" id="<?= e($prefix) ?>-question" name="question" value="<?= e($values['question']) ?>" maxlength="<?= e(SiteContent::QUESTION_MAX) ?>" autocomplete="off"<?= field_invalid($errors, 'question') ?>>
    <?= field_error($errors, 'question') ?>
</div>
<div class="field">
    <label class="field__label" for="<?= e($prefix) ?>-answer">Përgjigjja<span class="field__required" aria-hidden="true">*</span></label>
    <textarea class="textarea textarea--short" id="<?= e($prefix) ?>-answer" name="answer" rows="3" maxlength="<?= e(SiteContent::ANSWER_MAX) ?>"<?= field_invalid($errors, 'answer') ?>><?= e($values['answer']) ?></textarea>
    <?= field_error($errors, 'answer') ?>
</div>
<div class="cluster faq-form__row">
    <div class="field">
        <label class="field__label" for="<?= e($prefix) ?>-order">Renditja</label>
        <input class="input input--short" id="<?= e($prefix) ?>-order" name="sort_order" value="<?= e($values['sort_order']) ?>" inputmode="numeric" maxlength="3"<?= field_invalid($errors, 'sort_order') ?>>
        <?= field_error($errors, 'sort_order') ?>
    </div>
    <label class="check"><input type="checkbox" name="is_published" value="1"<?= $values['is_published'] ? ' checked' : '' ?>> E publikuar në faqe</label>
</div>
