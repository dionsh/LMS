<?php
/**
 * Detyrat (oversight): every assignment of the school year — open, drafts
 * and past — by class, subject, state and a word, with its teacher and how
 * many of the class handed it in. Read-only: the teachers manage them.
 *
 * @var list<array> $assignments  Assignment::searchForAdmin()
 * @var App\Support\Paginator $paginator @var array $filters @var array $query
 * @var array|null $class @var array $classes   grouped options
 * @var array|null $subject @var array<int, array> $subjects
 * @var string $state                      '' | aktive | skicat | te-kaluara
 * @var DateTimeImmutable $now
 */

use App\Support\AssignmentState;
use App\Support\Format;

$filtered = $query !== [];
?>
<header class="page-header">
    <div>
        <p class="kicker">Mësimi</p>
        <h1 class="page-header__title">Detyrat</h1>
        <p class="lead">Të gjitha detyrat e vitit shkollor, me mësimdhënësin dhe sa nxënës i kanë dorëzuar. Detyrat i menaxhojnë mësimdhënësit; këtu shihen vetëm.</p>
    </div>
</header>

<form class="filters filters--three" method="get" action="<?= e(url('/admin/detyrat')) ?>" role="search">
    <div class="field filters__search">
        <label class="field__label" for="q">Kërko</label>
        <input class="input" id="q" name="q" type="search" value="<?= e($filters['q']) ?>" placeholder="Titulli ose mësimdhënësi">
    </div>
    <div class="field">
        <label class="field__label" for="klasa">Klasa</label>
        <select class="select" id="klasa" name="klasa">
            <option value="">Të gjitha</option>
            <?php foreach ($classes as $grade => $options): ?>
                <optgroup label="Klasa <?= e($grade) ?>">
                    <?php foreach ($options as $option): ?>
                        <option value="<?= e($option['id']) ?>"<?= $class !== null && (int) $class['id'] === $option['id'] ? ' selected' : '' ?>><?= e($option['label']) ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label class="field__label" for="lenda">Lënda</label>
        <select class="select" id="lenda" name="lenda">
            <option value="">Të gjitha</option>
            <?php foreach ($subjects as $item): ?>
                <option value="<?= e($item['id']) ?>"<?= $subject !== null && (int) $subject['id'] === (int) $item['id'] ? ' selected' : '' ?>><?= e($item['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label class="field__label" for="gjendja">Gjendja</label>
        <select class="select" id="gjendja" name="gjendja">
            <option value="">Të gjitha</option>
            <option value="aktive"<?= $state === 'aktive' ? ' selected' : '' ?>>Me afat përpara</option>
            <option value="skicat"<?= $state === 'skicat' ? ' selected' : '' ?>>Skica</option>
            <option value="te-kaluara"<?= $state === 'te-kaluara' ? ' selected' : '' ?>>Me afat të kaluar</option>
        </select>
    </div>
    <div class="filters__actions">
        <button class="btn btn--secondary" type="submit"><?= icon('search') ?>Kërko</button>
        <?php if ($filtered): ?><a class="btn btn--quiet" href="<?= e(url('/admin/detyrat')) ?>">Pastro</a><?php endif; ?>
    </div>
</form>

<?php if ($assignments === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title"><?= $filtered ? 'Asnjë detyrë nuk përputhet me kërkimin.' : 'Ende nuk ka detyra këtë vit shkollor.' ?></h2>
        <?php if (!$filtered): ?><p class="empty__text">Detyrat që krijojnë mësimdhënësit shfaqen këtu.</p><?php endif; ?>
    </div>
<?php else: ?>
    <p class="list-summary meta">Po shfaqen <?= e($paginator->from()) ?>–<?= e($paginator->to()) ?> nga <?= e(sq_number($paginator->total)) ?></p>
    <div class="table-wrap">
        <table class="table table--stack">
            <thead>
                <tr>
                    <th scope="col">Detyra</th>
                    <th scope="col">Klasa</th>
                    <th scope="col">Mësimdhënësi</th>
                    <th scope="col">Afati</th>
                    <th scope="col">Gjendja</th>
                    <th scope="col" class="num">Dorëzime</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($assignments as $item): ?>
                    <?php $itemState = AssignmentState::forTeacher($item['status'], $item['due_at'], $now); ?>
                    <tr>
                        <td data-label="Detyra">
                            <span>
                                <a class="table__primary table__link" href="<?= e(url('/admin/detyrat/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                                <span class="table__secondary"><?= e($item['type_name']) ?></span>
                            </span>
                        </td>
                        <td data-label="Klasa"><?= e(Format::classSubject($item)) ?></td>
                        <td data-label="Mësimdhënësi"><?= $item['teacher_first_name'] !== null ? e(Format::personName($item['teacher_title'], $item['teacher_first_name'], $item['teacher_last_name'])) : '<span class="meta">Pa mësimdhënës</span>' ?></td>
                        <td data-label="Afati"><?= e(sq_date($item['due_at'], 'deadline')) ?></td>
                        <td data-label="Gjendja"><?= AssignmentState::badge($itemState, true) ?></td>
                        <td data-label="Dorëzime" class="num"><?= $item['status'] === 'published' ? e($item['submissions']) . ' / ' . e($item['students']) : '<span class="meta">—</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => $query]) ?>
<?php endif; ?>
