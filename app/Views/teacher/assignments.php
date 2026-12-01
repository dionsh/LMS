<?php
/**
 * The teacher's homework and projects this year.
 *
 * @var list<array> $assignments       Assignment::forTeacher()
 * @var array<int, array> $teaching    the teacher's class-subjects this year, keyed by id
 * @var array|null $classSubject       the class-subject the list is filtered on
 * @var string $state                  '' | aktive | skicat | te-kaluara
 * @var array{all: int, active: int, draft: int, past: int} $counts
 * @var App\Support\Paginator $paginator @var array $query
 * @var DateTimeImmutable $now
 */

use App\Support\AssignmentState;
use App\Support\Format;

$byClass = $classSubject !== null ? ['lenda' => $classSubject['id']] : [];
$tabs = [
    ''           => ['Të gjitha', $counts['all']],
    'aktive'     => ['Aktive', $counts['active']],
    'skicat'     => ['Skicat', $counts['draft']],
    'te-kaluara' => ['Të kaluara', $counts['past']],
];
$label = static fn (array $item): string => Format::classLabel((int) $item['grade_level'], (int) $item['section']) . ' · ' . $item['subject_name'];
$empty = [
    ''           => ['Ende nuk keni krijuar asnjë detyrë.', 'Krijoni një detyrë për një nga klasat tuaja: nxënësit e shohin sapo ta publikoni.'],
    'aktive'     => ['Nuk keni detyra me afat përpara.', 'Detyrat e publikuara shfaqen këtu derisa t’u kalojë afati.'],
    'skicat'     => ['Nuk keni skica.', 'Detyrat që i ruani pa i publikuar mbeten këtu, të padukshme për nxënësit.'],
    'te-kaluara' => ['Asnjë detyrë nuk ka afat të kaluar.', 'Detyrat e publikuara kalojnë këtu kur u mbaron afati.'],
][$state];
?>
<header class="page-header">
    <div>
        <p class="kicker"><?= $classSubject !== null ? e($label($classSubject)) : 'Mësimi' ?></p>
        <h1 class="page-header__title">Detyrat</h1>
        <p class="lead">
            <?php if ($counts['all'] > 0): ?>
                <?= e(sq_number($counts['all'])) ?> <?= $counts['all'] === 1 ? 'detyrë' : 'detyra' ?> këtë vit shkollor<?= $counts['draft'] > 0 ? ' · ' . e($counts['draft']) . ' ' . ($counts['draft'] === 1 ? 'skicë' : 'skica') : '' ?>
            <?php else: ?>
                Detyrat e shtëpisë dhe projektet e klasave tuaja.
            <?php endif; ?>
        </p>
    </div>
    <?php if ($teaching !== []): ?>
        <a class="btn btn--primary" href="<?= e(url('/mesimdhenesi/detyrat/krijo', $byClass)) ?>"><?= icon('plus') ?>Detyrë e re</a>
    <?php endif; ?>
</header>

<?php if ($teaching === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk ju është caktuar asnjë klasë.</h2>
        <p class="empty__text">Detyrat u jepen klasave ku jepni mësim. Ato shfaqen sapo administrata t’jua caktojë.</p>
    </div>
<?php else: ?>
    <div class="list-toolbar">
        <nav class="segmented" aria-label="Gjendja e detyrave">
            <?php foreach ($tabs as $key => [$tabLabel, $count]): ?>
                <a class="segmented__item" href="<?= e(url('/mesimdhenesi/detyrat', $byClass + ($key !== '' ? ['gjendja' => $key] : []))) ?>"<?= $state === $key ? ' aria-current="page"' : '' ?>>
                    <?= e($tabLabel) ?> <span class="segmented__count"><?= e($count) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if (count($teaching) > 1): ?>
            <form class="inline-form" method="get" action="<?= e(url('/mesimdhenesi/detyrat')) ?>">
                <?php if ($state !== ''): ?><input type="hidden" name="gjendja" value="<?= e($state) ?>"><?php endif; ?>
                <div class="field">
                    <label class="field__label" for="lenda">Klasa dhe lënda</label>
                    <select class="select" id="lenda" name="lenda">
                        <option value="">Të gjitha klasat</option>
                        <?php foreach ($teaching as $item): ?>
                            <option value="<?= e($item['id']) ?>"<?= $classSubject !== null && (int) $classSubject['id'] === (int) $item['id'] ? ' selected' : '' ?>><?= e($label($item)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn--secondary" type="submit">Shfaq</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($assignments === []): ?>
        <div class="empty">
            <div class="empty__mark motif" aria-hidden="true"></div>
            <h2 class="empty__title"><?= e($empty[0]) ?></h2>
            <p class="empty__text"><?= e($empty[1]) ?></p>
        </div>
    <?php else: ?>
        <?php if ($paginator->pages() > 1): ?>
            <p class="list-summary meta">Po shfaqen <?= e($paginator->from()) ?>–<?= e($paginator->to()) ?> nga <?= e(sq_number($paginator->total)) ?></p>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="table table--stack">
                <thead>
                    <tr>
                        <th scope="col">Detyra</th>
                        <th scope="col">Klasa</th>
                        <th scope="col">Afati</th>
                        <th scope="col">Gjendja</th>
                        <th scope="col" class="num">Dorëzime</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assignments as $item): ?>
                        <?php
                        $itemState = AssignmentState::forTeacher($item['status'], $item['due_at'], $now);
                        $left = $itemState === 'active' ? AssignmentState::remaining(new DateTimeImmutable($item['due_at']), $now) : '';
                        ?>
                        <tr>
                            <td data-label="Detyra">
                                <span>
                                    <a class="table__primary table__link" href="<?= e(url('/mesimdhenesi/detyrat/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                                    <span class="table__secondary"><?= e($item['type_name']) ?><?= (int) $item['files'] > 0 ? ' · ' . e($item['files']) . ' ' . ((int) $item['files'] === 1 ? 'skedar' : 'skedarë') : '' ?></span>
                                </span>
                            </td>
                            <td data-label="Klasa"><?= e($label($item)) ?></td>
                            <td data-label="Afati">
                                <span>
                                    <?= e(sq_date($item['due_at'], 'deadline')) ?>
                                    <?php if ($left !== ''): ?><span class="table__secondary"><?= e($left) ?></span><?php endif; ?>
                                </span>
                            </td>
                            <td data-label="Gjendja"><?= AssignmentState::badge($itemState, true) ?></td>
                            <td data-label="Dorëzime" class="num">
                                <?= $item['status'] === 'published' ? e($item['submissions']) . ' / ' . e($item['students']) : '<span class="meta">—</span>' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => $query]) ?>
    <?php endif; ?>
<?php endif; ?>
