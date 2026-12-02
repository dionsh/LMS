<?php
/**
 * A dashboard module with nothing to show: what that means, in a sentence,
 * and where to go from here when there is something to do about it.
 *
 * @var string      $title   e.g. "Nuk keni detyra në pritje."
 * @var string|null $text    one more sentence
 * @var string|null $icon    check-circle by default (nothing left to do)
 * @var array{0: string, 1: string}|null $action  [label, path]
 */

$text ??= null;
$action ??= null;
?>
<div class="module-empty">
    <span class="module-empty__icon" aria-hidden="true"><?= icon($icon ?? 'check-circle') ?></span>
    <div>
        <p class="module-empty__title"><?= e($title) ?></p>
        <?php if ($text !== null): ?><p class="module-empty__text"><?= e($text) ?></p><?php endif; ?>
        <?php if ($action !== null): ?>
            <a class="link-arrow module-empty__action" href="<?= e(url($action[1])) ?>"><?= e($action[0]) ?> <?= icon('arrow-right') ?></a>
        <?php endif; ?>
    </div>
</div>
