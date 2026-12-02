<?php
/**
 * The marks — or the term grades — of the current school year, for oversight
 * and corrections.
 *
 * @var bool $termList            true: term grades; false: marks
 * @var list<array> $rows         Grade::search() or TermGrade::search()
 * @var App\Support\Paginator $paginator @var array $filters @var array $query
 * @var array|null $class @var array $classes grouped options
 * @var list<array> $subjects     the chosen class's subjects @var array|null $subject
 * @var list<array> $terms        @var array|null $term
 */

use App\Services\GradeBook;
use App\Support\Format;
use App\Support\Labels;

$filtered = array_diff_key($query, ['lista' => true]) !== [];
$listQuery = static fn (bool $terms): array => array_merge(array_diff_key($query, ['lista' => true]), $terms ? ['lista' => 'gjysmevjetori'] : []);
?>
<header class="page-header">
    <div>
        <p class="kicker">Mësimi</p>
        <h1 class="page-header__title">Notat</h1>
        <p class="lead"><?= e(sq_number($paginator->total)) ?> <?= $termList ? 'nota të gjysmëvjetorit' : 'nota' ?><?= $filtered ? ' sipas kërkimit' : ' këtë vit shkollor' ?></p>
    </div>
</header>

<nav class="segmented portal-section" aria-label="Lista">
    <a class="segmented__item" href="<?= e(url('/admin/notat', $listQuery(false))) ?>"<?= $termList ? '' : ' aria-current="page"' ?>>Notat</a>
    <a class="segmented__item" href="<?= e(url('/admin/notat', $listQuery(true))) ?>"<?= $termList ? ' aria-current="page"' : '' ?>>Notat e gjysmëvjetorit</a>
</nav>

<form class="filters" method="get" action="<?= e(url('/admin/notat')) ?>" role="search">
    <?php if ($termList): ?><input type="hidden" name="lista" value="gjysmevjetori"><?php endif; ?>
    <div class="field filters__search">
        <label class="field__label" for="q">Kërko</label>
        <input class="input" id="q" name="q" type="search" value="<?= e($filters['q']) ?>" placeholder="Emri ose mbiemri i nxënësit">
    </div>
    <div class="field">
        <label class="field__label" for="klasa">Klasa</label>
        <select class="select" id="klasa" name="klasa">
            <option value="">Të gjitha klasat</option>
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
        <select class="select" id="lenda" name="lenda"<?= $class === null ? ' disabled aria-describedby="lenda-hint"' : '' ?>>
            <option value="">Të gjitha lëndët</option>
            <?php foreach ($subjects as $item): ?>
                <option value="<?= e($item['id']) ?>"<?= $subject !== null && (int) $subject['id'] === (int) $item['id'] ? ' selected' : '' ?>><?= e($item['subject_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($class === null): ?><p class="field__hint" id="lenda-hint">Zgjidhni së pari klasën.</p><?php endif; ?>
    </div>
    <div class="field">
        <label class="field__label" for="gjysmevjetori">Gjysmëvjetori</label>
        <select class="select" id="gjysmevjetori" name="gjysmevjetori">
            <option value="">Të dy</option>
            <?php foreach ($terms as $item): ?>
                <option value="<?= e($item['sort_order']) ?>"<?= $term !== null && (int) $term['id'] === (int) $item['id'] ? ' selected' : '' ?>><?= e(Labels::term((int) $item['sort_order'])) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filters__actions">
        <button class="btn btn--secondary" type="submit"><?= icon('search') ?>Kërko</button>
        <?php if ($filtered): ?><a class="btn btn--quiet" href="<?= e(url('/admin/notat', $termList ? ['lista' => 'gjysmevjetori'] : [])) ?>">Pastro</a><?php endif; ?>
    </div>
</form>

<?php if ($rows === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <?php if ($filtered): ?>
            <h2 class="empty__title">Asnjë notë nuk përputhet me kërkimin.</h2>
            <p class="empty__text">Provoni një emër tjetër ose pastroni filtrat.</p>
        <?php elseif ($termList): ?>
            <h2 class="empty__title">Ende nuk është vendosur asnjë notë e gjysmëvjetorit.</h2>
            <p class="empty__text">Mësimdhënësit i vendosin në ditarin e notave, në fund të çdo gjysmëvjetori.</p>
        <?php else: ?>
            <h2 class="empty__title">Ende nuk ka nota këtë vit shkollor.</h2>
            <p class="empty__text">Notat shfaqen këtu sapo mësimdhënësit t’i japin: te detyrat, te vlerësimet ose në ditarin e notave.</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <p class="list-summary meta">Po shfaqen <?= e($paginator->from()) ?>–<?= e($paginator->to()) ?> nga <?= e(sq_number($paginator->total)) ?>, të ndryshuarat së fundi në krye</p>
    <div class="table-wrap">
        <table class="table table--stack">
            <thead>
                <tr>
                    <th scope="col">Nxënësi</th>
                    <th scope="col">Lënda</th>
                    <th scope="col">Nota</th>
                    <th scope="col"><?= $termList ? 'Gjysmëvjetori' : 'Për çfarë' ?></th>
                    <th scope="col"><?= $termList ? 'Vendosur nga' : 'Dhënë nga' ?></th>
                    <th scope="col"><span class="visually-hidden">Veprime</span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $student = $row['student_first_name'] . ' ' . $row['student_last_name'];
                    $by = $termList
                        ? [$row['decided_by_first_name'], $row['decided_by_last_name'], $row['decided_by_role']]
                        : [$row['graded_by_first_name'], $row['graded_by_last_name'], null];
                    $corrected = $termList ? $row['decided_by_role'] === 'admin' : $row['updated_by_role'] === 'admin';
                    $edit = $termList ? '/admin/notat/gjysmevjetori/' . $row['id'] : '/admin/notat/' . $row['id'];
                    ?>
                    <tr>
                        <td data-label="Nxënësi">
                            <span>
                                <a class="table__primary table__link" href="<?= e(url($edit)) ?>"><?= e($student) ?></a>
                                <span class="table__secondary">Klasa <?= e(Format::classLabel((int) $row['grade_level'], (int) $row['section'])) ?></span>
                            </span>
                        </td>
                        <td data-label="Lënda"><?= e($row['subject_name']) ?></td>
                        <td data-label="Nota"><span class="grade grade--<?= e($row['grade']) ?>" title="<?= e(Labels::grade((int) $row['grade'])) ?>"><?= e($row['grade']) ?></span></td>
                        <td data-label="<?= $termList ? 'Gjysmëvjetori' : 'Për çfarë' ?>">
                            <?php if ($termList): ?>
                                <?= e(Labels::term((int) $row['term_order'])) ?>
                            <?php else: ?>
                                <span>
                                    <span><?= e(GradeBook::title($row) ?? $row['type_name']) ?></span>
                                    <span class="table__secondary"><?= e($row['type_name']) ?> · <?= e(Format::date($row['graded_on'])) ?></span>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td data-label="<?= $termList ? 'Vendosur nga' : 'Dhënë nga' ?>">
                            <span>
                                <?= $by[0] !== null ? e($by[0] . ' ' . $by[1]) : '<span class="meta">—</span>' ?>
                                <?php if ($corrected): ?><span class="table__secondary">Korrigjuar nga administrata</span><?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Veprime"><a class="btn btn--quiet btn--sm" href="<?= e(url($edit)) ?>">Korrigjo<span class="visually-hidden"> notën e <?= e($student) ?></span></a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => $query]) ?>
<?php endif; ?>
