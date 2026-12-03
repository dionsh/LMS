<?php
/**
 * How to reach the school: address (with the map when the school has given
 * one), phone, e-mail and its social pages — only what the administrator has
 * filled in. Rreth nesh and Kontakti.
 *
 * @var string $headingId   id for the card's heading
 * @var bool   $writeButton show "Na shkruani" (not on Kontakti itself)
 */

$writeButton ??= true;
$address = trim(setting('school_address') . (setting('school_city') !== '' ? ', ' . setting('school_city') : ''), ', ');
$phone = setting('school_phone');
$email = setting('school_email');
$map = setting('school_map_url');
$social = array_filter([
    'Facebook'  => setting('facebook_url'),
    'Instagram' => setting('instagram_url'),
], static fn (string $link): bool => preg_match('~^https?://~i', $link) === 1);
?>
<div class="card contact-card">
    <h2 class="card__title" id="<?= e($headingId) ?>">Na gjeni</h2>
    <ul class="contact-card__list" role="list">
        <?php if ($address !== ''): ?>
            <li><?= icon('map-pin') ?><span><?= e($address) ?><?php if (preg_match('~^https?://~i', $map) === 1): ?><br><a href="<?= e($map) ?>" rel="noopener noreferrer" target="_blank">Shihni në hartë</a><?php endif; ?></span></li>
        <?php endif; ?>
        <?php if ($phone !== ''): ?>
            <li><?= icon('phone') ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $phone)) ?>"><?= e($phone) ?></a></li>
        <?php endif; ?>
        <?php if ($email !== ''): ?>
            <li><?= icon('mail') ?><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></li>
        <?php endif; ?>
        <?php foreach ($social as $network => $link): ?>
            <li><?= icon('external') ?><a href="<?= e($link) ?>" rel="noopener noreferrer" target="_blank"><?= e($network) ?></a></li>
        <?php endforeach; ?>
    </ul>
    <?php if ($writeButton): ?>
        <a class="btn btn--secondary btn--block" href="<?= e(url('/kontakti')) ?>"><?= icon('message') ?>Na shkruani</a>
    <?php endif; ?>
</div>
