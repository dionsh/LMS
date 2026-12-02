<?php
/**
 * The grade book of one class-subject (Ditari i notave) in one term: every
 * student's marks, the weighted average and the term grade the teacher decides,
 * and a mark entered by hand.
 *
 * @var array $classSubject  ClassSubject::find()
 * @var array $class         SchoolClass::find()
 * @var list<array> $terms   the year's terms @var array $term the one shown
 * @var list<array> $rows    GradeBook::rows()
 * @var list<array> $students the class's students now (for the new mark)
 * @var array<int, string>|null $typedTerm @var array<int, string> $termErrors
 * @var list<array> $gradeTypes @var array $markValues @var array $markErrors
 * @var string $today @var int $assessments how many assessments the class-subject has
 */

use App\Services\GradeBook;
use App\Support\Format;
use App\Support\Labels;

$csId = (int) $classSubject['id'];
$base = '/mesimdhenesi/klasat/' . $csId;
$label = Format::classSubject($classSubject);
$termOrder = (int) $term['sort_order'];
$withMarks = count(array_filter($rows, static fn (array $row): bool => $row['marks'] !== []));
$decided = count(array_filter($rows, static fn (array $row): bool => $row['term_grade'] !== null));
$inClass = count(array_filter($rows, static fn (array $row): bool => $row['in_class']));
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/mesimdhenesi/klasat')) ?>">Klasat</a></li>
                <li><a href="<?= e(url($base)) ?>"><?= e($label) ?></a></li>
                <li aria-current="page">Ditari i notave</li>
            </ol>
        </nav>
        <h1 class="page-header__title">Ditari i notave</h1>
        <p class="lead"><?= e($label) ?> · <?= e($inClass) ?> nxënës</p>
    </div>
    <div class="detail-actions">
        <a class="btn btn--secondary" href="<?= e(url('/mesimdhenesi/vleresimet', ['lenda' => $csId])) ?>"><?= icon('check-circle') ?>Vlerësimet<?= $assessments > 0 ? ' (' . e($assessments) . ')' : '' ?></a>
        <a class="btn btn--primary" href="<?= e(url('/mesimdhenesi/vleresimet/krijo', ['lenda' => $csId])) ?>"><?= icon('plus') ?>Vlerësim i ri</a>
    </div>
</header>

<div class="list-toolbar">
    <nav class="segmented" aria-label="Gjysmëvjetori">
        <?php foreach ($terms as $item): ?>
            <a class="segmented__item" href="<?= e(url($base . '/ditari', ['gjysmevjetori' => $item['sort_order']])) ?>"<?= (int) $item['sort_order'] === $termOrder ? ' aria-current="page"' : '' ?>><?= e(Labels::term((int) $item['sort_order'])) ?></a>
        <?php endforeach; ?>
    </nav>
    <p class="meta">
        <?= e(Format::date($term['starts_on'], 'day_month')) ?> – <?= e(Format::date($term['ends_on'])) ?>
        <?php if ($rows !== []): ?> · <?= e($withMarks) ?> nxënës me nota · <?= e($decided) ?> me notë të gjysmëvjetorit<?php endif; ?>
    </p>
</div>

<?php if ($rows === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Klasa nuk ka ende nxënës.</h2>
        <p class="empty__text">Ditari mbushet sapo administrata t’i regjistrojë nxënësit në klasë.</p>
    </div>
<?php else: ?>
    <?php if ($termErrors !== []): ?>
        <div class="alert alert--danger admin-note" role="alert">
            <?= icon('alert') ?>
            <p class="alert__body">Notat e gjysmëvjetorit nuk u ruajtën. Korrigjoni rreshtat e shënuar dhe ruajini përsëri.</p>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url($base . '/ditari/gjysmevjetori')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="gjysmevjetori" value="<?= e($termOrder) ?>">
        <div class="table-wrap">
            <table class="table table--stack gradebook">
                <caption class="visually-hidden">Notat e <?= e(Labels::termOf($termOrder)) ?>, <?= e($label) ?></caption>
                <thead>
                    <tr>
                        <th scope="col">Nxënësi</th>
                        <th scope="col">Notat</th>
                        <th scope="col" class="num">Mesatarja</th>
                        <th scope="col">Nota e gjysmëvjetorit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $student = $row['student'];
                        $sid = (int) $student['id'];
                        $name = $student['first_name'] . ' ' . $student['last_name'];
                        $chosen = $typedTerm !== null && array_key_exists($sid, $typedTerm)
                            ? (string) $typedTerm[$sid]
                            : ($row['term_grade'] !== null ? (string) $row['term_grade']['grade'] : '');
                        $error = $termErrors[$sid] ?? null;
                        ?>
                        <tr<?= $row['in_class'] ? '' : ' class="gradebook__former"' ?>>
                            <th scope="row" data-label="Nxënësi">
                                <span>
                                    <a class="table__primary table__link" href="<?= e(url($base . '/nxenesit/' . $sid)) ?>"><?= e($name) ?></a>
                                    <?php if (!$row['in_class']): ?><span class="table__secondary">Nuk është më në klasë</span><?php endif; ?>
                                </span>
                            </th>
                            <td data-label="Notat" class="gradebook__marks">
                                <?php if ($row['marks'] === []): ?>
                                    <span class="meta">Pa nota</span>
                                <?php else: ?>
                                    <ul class="grades" role="list">
                                        <?php foreach ($row['marks'] as $mark): ?>
                                            <?php $what = GradeBook::describe($mark); ?>
                                            <li><a class="grade grade--<?= e($mark['grade']) ?>" href="<?= e(url(GradeBook::teacherUrl($mark))) ?>" title="<?= e($what) ?>" aria-label="<?= e($mark['grade'] . ' — ' . $what) ?>"><?= e($mark['grade']) ?></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </td>
                            <td data-label="Mesatarja" class="num gradebook__average"><?= e(Format::average($row['average'])) ?></td>
                            <td data-label="Nota e gjysmëvjetorit">
                                <?php if ($row['in_class']): ?>
                                    <div class="gradebook__term">
                                        <select class="select select--grade" name="term_grade[<?= e($sid) ?>]" aria-label="Nota e gjysmëvjetorit për <?= e($name) ?>"
                                                <?= $error !== null ? ' aria-invalid="true" aria-describedby="term-' . e($sid) . '-error"' : '' ?>>
                                            <option value="">—</option>
                                            <?php foreach (Labels::GRADES as $value => $word): ?>
                                                <option value="<?= e($value) ?>"<?= (string) $value === $chosen ? ' selected' : '' ?>><?= e($value . ' · ' . $word) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if ($row['suggested'] !== null && (string) $row['suggested'] !== $chosen): ?>
                                            <span class="meta">Sipas mesatares: <?= e($row['suggested']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($error !== null): ?><p class="field__error" id="term-<?= e($sid) ?>-error"><?= icon('alert', 'icon--sm') ?><?= e($error) ?></p><?php endif; ?>
                                <?php elseif ($row['term_grade'] !== null): ?>
                                    <span class="grade grade--<?= e($row['term_grade']['grade']) ?>" title="<?= e(Labels::grade((int) $row['term_grade']['grade'])) ?>"><?= e($row['term_grade']['grade']) ?></span>
                                <?php else: ?>
                                    <span class="meta">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($inClass > 0): ?>
            <div class="results-actions">
                <button class="btn btn--primary" type="submit"><?= icon('check') ?>Ruaj notat e gjysmëvjetorit</button>
                <p class="meta">Mesatarja peshon notat sipas llojit të tyre; nota e gjysmëvjetorit është vendimi juaj. Zgjidhni “—” për ta hequr një notë të vendosur.</p>
            </div>
        <?php endif; ?>
    </form>

    <?php if ($students !== []): ?>
        <section class="card portal-section" id="nota-e-re" aria-labelledby="new-mark-title">
            <header class="card__head">
                <h2 class="card__title" id="new-mark-title">Notë e re</h2>
            </header>
            <p class="meta card__lead">Për një përgjigje me gojë, aktivitet në orë ose detyrë të kontrolluar në fletore. Për një test të gjithë klasës, krijoni një <a href="<?= e(url('/mesimdhenesi/vleresimet/krijo', ['lenda' => $csId])) ?>">vlerësim</a>: rezultatet shënohen për të gjithë në një tabelë.</p>
            <?php if ($markErrors !== []): ?>
                <div class="alert alert--danger submission-note" role="alert">
                    <?= icon('alert') ?>
                    <p class="alert__body">Nota nuk u ruajt. Shikoni fushat e shënuara më poshtë.</p>
                </div>
            <?php endif; ?>
            <form class="form" method="post" action="<?= e(url($base . '/ditari/nota')) ?>" novalidate>
                <?= csrf_field() ?>
                <?= partial('partials/manual-mark-form', [
                    'values'     => $markValues,
                    'errors'     => $markErrors,
                    'students'   => $students,
                    'gradeTypes' => $gradeTypes,
                    'today'      => $today,
                    'prefix'     => 'mark',
                ]) ?>
                <div class="form-actions">
                    <button class="btn btn--primary" type="submit"><?= icon('plus') ?>Shto notën</button>
                </div>
            </form>
        </section>
    <?php endif; ?>
<?php endif; ?>
