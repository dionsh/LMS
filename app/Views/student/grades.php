<?php
/**
 * The student's marks in a term (Notat, ARCHITECTURE §9.3): per subject the
 * marks as chips — each says what it was for and opens it on the subject's
 * page — the weighted average and the term grade once decided; above them,
 * the overall average of the term.
 *
 * @var array|null $class    SchoolClass::forStudent()
 * @var array|null $year     the current school year
 * @var list<array> $terms   @var array|null $term  the term shown
 * @var list<array{subject: array, marks: list<array>, average: ?float, term_grade: ?int, former: bool}> $rows
 * @var array{value: ?float, basis: ?string, counted: int} $overall  GradeBook::overall()
 */

use App\Services\GradeBook;
use App\Support\Format;
use App\Support\Labels;

$termOrder = $term !== null ? (int) $term['sort_order'] : 1;
$withMarks = count(array_filter($rows, static fn (array $row): bool => $row['marks'] !== []));
$decided = count(array_filter($rows, static fn (array $row): bool => $row['term_grade'] !== null));
$markCount = array_sum(array_map(static fn (array $row): int => count($row['marks']), $rows));

// The most recent mark of the term, with its subject
$latest = null;
foreach ($rows as $row) {
    foreach ($row['marks'] as $mark) {
        if ($latest === null || [$mark['graded_on'], (int) $mark['id']] > [$latest['mark']['graded_on'], (int) $latest['mark']['id']]) {
            $latest = ['mark' => $mark, 'subject' => $row['subject']['subject_name']];
        }
    }
}
?>
<header class="page-header">
    <div>
        <p class="kicker"><?= $class !== null ? 'Klasa ' . e(Format::classLabel((int) $class['grade_level'], (int) $class['section'])) : 'Notat' ?></p>
        <h1 class="page-header__title">Notat</h1>
        <?php if ($year !== null): ?><p class="lead">Viti shkollor <?= e($year['name']) ?></p><?php endif; ?>
    </div>
</header>

<?php if ($rows === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <?php if ($class === null): ?>
            <h2 class="empty__title">Ende nuk jeni regjistruar në një klasë.</h2>
            <p class="empty__text">Notat tuaja shfaqen këtu sapo administrata t’ju regjistrojë në klasën tuaj.</p>
        <?php else: ?>
            <h2 class="empty__title">Lëndët e klasës suaj ende nuk janë caktuar.</h2>
        <?php endif; ?>
    </div>
<?php else: ?>
    <?php if (count($terms) > 1): ?>
        <div class="list-toolbar">
            <nav class="segmented" aria-label="Gjysmëvjetori">
                <?php foreach ($terms as $item): ?>
                    <a class="segmented__item" href="<?= e(url('/nxenesi/notat', ['gjysmevjetori' => $item['sort_order']])) ?>"<?= (int) $item['sort_order'] === $termOrder ? ' aria-current="page"' : '' ?>><?= e(Labels::term((int) $item['sort_order'])) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if ($term !== null): ?>
                <p class="meta"><?= e(Format::date($term['starts_on'], 'day_month')) ?> – <?= e(Format::date($term['ends_on'])) ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="grid grid--stats grades-summary">
        <div class="stat">
            <span class="stat__label">Mesatarja e përgjithshme</span>
            <span class="stat__value"><?= e(Format::average($overall['value'])) ?></span>
            <span class="stat__meta">
                <?php if ($overall['basis'] === 'term'): ?>
                    Sipas notave të gjysmëvjetorit (<?= e($overall['counted']) ?> lëndë)
                <?php elseif ($overall['basis'] === 'averages'): ?>
                    Sipas mesatareve të lëndëve
                <?php else: ?>
                    Ende pa nota
                <?php endif; ?>
            </span>
        </div>
        <div class="stat">
            <span class="stat__label">Notat</span>
            <span class="stat__value"><?= e($markCount) ?></span>
            <span class="stat__meta">Në <?= e($withMarks) ?> nga <?= e(count($rows)) ?> lëndë</span>
        </div>
        <div class="stat">
            <span class="stat__label">Nota e fundit</span>
            <?php if ($latest !== null): ?>
                <span class="stat__value"><?= e($latest['mark']['grade']) ?> <span class="stat__unit"><?= e(Labels::grade((int) $latest['mark']['grade'])) ?></span></span>
                <span class="stat__meta"><?= e($latest['subject']) ?> · <?= e(Format::date($latest['mark']['graded_on'], 'day_month')) ?></span>
            <?php else: ?>
                <span class="stat__value">—</span>
                <span class="stat__meta">Ende pa nota këtë gjysmëvjetor</span>
            <?php endif; ?>
        </div>
        <div class="stat">
            <span class="stat__label">Notat e gjysmëvjetorit</span>
            <span class="stat__value"><?= e($decided) ?></span>
            <span class="stat__meta"><?= $decided === 0 ? 'Mësimdhënësit i vendosin në fund të gjysmëvjetorit' : 'Nga ' . e(count($rows)) . ' lëndë' ?></span>
        </div>
    </div>

    <div class="table-wrap">
        <table class="table table--stack grades-table">
            <caption class="visually-hidden">Notat e <?= e(Labels::termOf($termOrder)) ?></caption>
            <thead>
                <tr>
                    <th scope="col">Lënda</th>
                    <th scope="col">Notat</th>
                    <th scope="col" class="num">Mesatarja</th>
                    <th scope="col">Nota e gjysmëvjetorit</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $subject = $row['subject'];
                    $csId = (int) $subject['id'];
                    $teacher = $subject['teacher_first_name'] !== null
                        ? Format::personName($subject['teacher_title'], $subject['teacher_first_name'], $subject['teacher_last_name'])
                        : null;
                    ?>
                    <tr id="lenda-<?= e($csId) ?>">
                        <th scope="row" data-label="Lënda">
                            <span>
                                <?php if ($row['former']): ?>
                                    <span class="table__primary"><?= e($subject['subject_name']) ?></span>
                                    <span class="table__secondary">Klasa e mëparshme, <?= e(Format::classLabel((int) $subject['grade_level'], (int) $subject['section'])) ?></span>
                                <?php else: ?>
                                    <a class="table__primary table__link" href="<?= e(url('/nxenesi/lendet/' . $csId)) ?>"><?= e($subject['subject_name']) ?></a>
                                    <?php if ($teacher !== null): ?><span class="table__secondary"><?= e($teacher) ?></span><?php endif; ?>
                                <?php endif; ?>
                            </span>
                        </th>
                        <td data-label="Notat">
                            <?php if ($row['marks'] === []): ?>
                                <span class="meta">Pa nota</span>
                            <?php else: ?>
                                <ul class="grades" role="list">
                                    <?php foreach ($row['marks'] as $mark): ?>
                                        <?php $what = GradeBook::describe($mark); ?>
                                        <li>
                                            <?php if ($row['former']): ?>
                                                <span class="grade grade--<?= e($mark['grade']) ?>" title="<?= e($what) ?>"><?= e($mark['grade']) ?><span class="visually-hidden"> — <?= e($what) ?></span></span>
                                            <?php else: ?>
                                                <a class="grade grade--<?= e($mark['grade']) ?>" href="<?= e(url('/nxenesi/lendet/' . $csId) . '#nota-' . $mark['id']) ?>" title="<?= e($what) ?>" aria-label="<?= e($mark['grade'] . ' · ' . Labels::grade((int) $mark['grade']) . ' — ' . $what) ?>"><?= e($mark['grade']) ?></a>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </td>
                        <td data-label="Mesatarja" class="num gradebook__average"><?= e(Format::average($row['average'])) ?></td>
                        <td data-label="Nota e gjysmëvjetorit">
                            <?php if ($row['term_grade'] !== null): ?>
                                <span class="term-grade">
                                    <span class="grade grade--<?= e($row['term_grade']) ?>"><?= e($row['term_grade']) ?></span>
                                    <?= e(Labels::grade($row['term_grade'])) ?>
                                </span>
                            <?php else: ?>
                                <span class="meta">Ende e pavendosur</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="meta grades-note">Prekni një notë për të parë për çfarë ishte. Mesatarja e lëndës i peshon notat sipas llojit të tyre; notën e gjysmëvjetorit e vendos mësimdhënësi. Deri sa të vendosen notat e gjysmëvjetorit, mesatarja e përgjithshme llogaritet nga mesataret e lëndëve.</p>
<?php endif; ?>
