<?php
/**
 * Kontakti: how to reach the school, and a form whose messages go to the
 * administrator's inbox. The hidden field is a trap for robots; people never
 * see it.
 *
 * @var array $values @var array $errors  ('form': a message for the whole form, e.g. too many sent)
 */

use App\Services\ContactForm;
?>
<section class="page-intro">
    <div class="container">
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/')) ?>">Ballina</a></li>
                <li aria-current="page">Kontakti</li>
            </ol>
        </nav>
        <h1 class="page-intro__title">Kontakti</h1>
        <p class="lead">Na shkruani, na telefononi ose ejani në shkollë. Administrata ju përgjigjet sa më shpejt.</p>
    </div>
</section>

<section class="section section--follow">
    <div class="container contact">
        <aside class="contact__side" aria-labelledby="reach-title">
            <?= partial('partials/contact-card', ['headingId' => 'reach-title', 'writeButton' => false]) ?>
            <p class="meta contact__note">Llogaritë e portalit mësimor i jep shkolla. Për një fjalëkalim të harruar drejtohuni administratës, që ju jep një fletë të re hyrjeje.</p>
        </aside>

        <form class="card form contact__form" method="post" action="<?= e(url('/kontakti')) ?>" novalidate aria-labelledby="form-title">
            <?= csrf_field() ?>
            <h2 class="card__title" id="form-title">Na shkruani</h2>

            <?php if (isset($errors['form'])): ?>
                <div class="alert alert--danger" role="alert"><?= icon('alert') ?><p class="alert__body"><?= e($errors['form']) ?></p></div>
            <?php elseif ($errors !== []): ?>
                <div class="alert alert--danger" role="alert"><?= icon('alert') ?><p class="alert__body">Shikoni fushat e shënuara më poshtë.</p></div>
            <?php endif; ?>

            <div class="form-grid">
                <div class="field">
                    <label class="field__label" for="name">Emri dhe mbiemri<span class="field__required" aria-hidden="true">*</span></label>
                    <input class="input" id="name" name="name" value="<?= e($values['name']) ?>" maxlength="<?= e(ContactForm::NAME_MAX) ?>" autocomplete="name" required<?= field_invalid($errors, 'name') ?>>
                    <?= field_error($errors, 'name') ?>
                </div>
                <div class="field">
                    <label class="field__label" for="email">Email-i<span class="field__required" aria-hidden="true">*</span></label>
                    <input class="input" id="email" name="email" type="email" value="<?= e($values['email']) ?>" maxlength="<?= e(ContactForm::EMAIL_MAX) ?>" autocomplete="email" required<?= field_invalid($errors, 'email') ?>>
                    <?= field_error($errors, 'email') ?>
                </div>
            </div>
            <div class="field">
                <label class="field__label" for="subject">Tema<span class="field__required" aria-hidden="true">*</span></label>
                <input class="input" id="subject" name="subject" value="<?= e($values['subject']) ?>" maxlength="<?= e(ContactForm::SUBJECT_MAX) ?>" required<?= field_invalid($errors, 'subject') ?>>
                <?= field_error($errors, 'subject') ?>
            </div>
            <div class="field">
                <label class="field__label" for="message">Mesazhi<span class="field__required" aria-hidden="true">*</span></label>
                <textarea class="textarea" id="message" name="message" rows="7" maxlength="<?= e(ContactForm::MESSAGE_MAX) ?>" required<?= field_invalid($errors, 'message') ?>><?= e($values['message']) ?></textarea>
                <?= field_error($errors, 'message') ?>
            </div>

            <div class="contact__trap" aria-hidden="true">
                <label for="<?= e(ContactForm::TRAP) ?>">Mos e plotësoni këtë fushë</label>
                <input id="<?= e(ContactForm::TRAP) ?>" name="<?= e(ContactForm::TRAP) ?>" value="" tabindex="-1" autocomplete="off">
            </div>

            <div class="form-actions">
                <button class="btn btn--primary" type="submit"><?= icon('message') ?>Dërgo mesazhin</button>
                <p class="meta">Email-in tuaj e përdorim vetëm për t’ju përgjigjur.</p>
            </div>
        </form>
    </div>
</section>
