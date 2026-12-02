<?php
/**
 * The steps of setting up the school, each with how far it has come and the
 * page where it is done (the administrator's dashboard).
 *
 * @var list<array{0: string, 1: string, 2: bool, 3: ?string}> $setup  label, detail, done, page
 */
?>
<ul class="item-list setup-list" role="list">
    <?php foreach ($setup as [$label, $detail, $complete, $path]): ?>
        <li>
            <div class="cluster">
                <span class="setup-list__icon<?= $complete ? ' is-done' : '' ?>"><?= icon($complete ? 'check-circle' : 'clock') ?><span class="visually-hidden"><?= $complete ? 'Gati:' : 'Ende jo gati:' ?></span></span>
                <?php if ($path !== null): ?>
                    <a class="item__title" href="<?= e(url($path)) ?>"><?= e($label) ?></a>
                <?php else: ?>
                    <span class="item__title"><?= e($label) ?></span>
                <?php endif; ?>
            </div>
            <span class="badge badge--<?= $complete ? 'success' : 'plain' ?>"><?= e($detail) ?></span>
        </li>
    <?php endforeach; ?>
</ul>
