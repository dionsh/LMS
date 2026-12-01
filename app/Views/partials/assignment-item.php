<?php
/**
 * One assignment in a student's list (an <li> of .item-list).
 *
 * @var array $item             Assignment::forStudent() row with its 'state' (AssignmentState::groupForStudent())
 * @var DateTimeImmutable $now
 * @var bool $showSubject       false on the subject's own page
 */

use App\Support\AssignmentState;

$due = new DateTimeImmutable($item['due_at']);
$left = in_array($item['state'], ['new', 'returned'], true) ? AssignmentState::remaining($due, $now) : '';
?>
<li>
    <div>
        <?php if ($showSubject ?? true): ?><span class="item__kicker"><?= e($item['subject_name']) ?></span><?php endif; ?>
        <a class="item__title" href="<?= e(url('/nxenesi/detyrat/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
        <span class="item__meta">
            Afati: <?= e(sq_date($due, 'deadline')) ?><?= $left !== '' ? ' · ' . e($left) : '' ?><?= $item['state'] === 'missed' && (int) $item['allow_late'] === 1 ? ' · pranohet me vonesë' : '' ?>
        </span>
    </div>
    <div class="assignment-item__side">
        <?= AssignmentState::badge($item['state']) ?>
        <?php if ((int) $item['files'] > 0): ?>
            <span class="meta assignment-item__files"><?= icon('paperclip', 'icon--sm') ?><span class="visually-hidden">Materiale:</span><?= e($item['files']) ?></span>
        <?php endif; ?>
    </div>
</li>
