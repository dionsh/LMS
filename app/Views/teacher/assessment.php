<?php
/**
 * One test, exam, oral answer …, as its teacher sees it, with the results of
 * every student of the class in one grid.
 *
 * @var array $assessment          Assessment::find()
 * @var list<array> $students      the class's students now
 * @var list<array> $former        students with a result who have since left the class
 * @var array<int, array> $results student id => their result (Grade::forAssessment)
 * @var array|null $typed          ['grade' => [id => text], 'points' => [id => text]] after an error
 * @var array<int, string> $errors one message per student
 * @var bool $held                 results can be entered (the day has come)
 * @var string $today
 * @var array $thresholds          GradeScale::thresholds()
 */

use App\Services\GradeScale;
use App\Support\Format;
use App\Support\Input;
use App\Support\Labels;
use App\Support\PlainText;

$id = (int) $assessment['id'];
$base = '/mesimdhenesi/vleresimet/' . $id;
$maxPoints = $assessment['max_points'] !== null ? (string) $assessment['max_points'] : null;
$count = (int) $assessment['results'];
$classLabel = Format::classLabel((int) $assessment['grade_level'], (int) $assessment['section']);

$gradeValue = static function (int $studentId) use ($typed, $results): string {
    if ($typed !== null) {
        return (string) ($typed['grade'][$studentId] ?? '');
    }

    return isset($results[$studentId]) ? (string) $results[$studentId]['grade'] : '';
};
$pointsValue = static function (int $studentId) use ($typed, $results): string {
    if ($typed !== null) {
        return (string) ($typed['points'][$studentId] ?? '');
    }

    return isset($results[$studentId]) && $results[$studentId]['points'] !== null ? Format::points((string) $results[$studentId]['points']) : '';
};

// How the marks spread, 5 down to 1
$spread = array_fill_keys([5, 4, 3, 2, 1], 0);
foreach ($results as $result) {
    $spread[(int) $result['grade']]++;
}
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol><li><a href="<?= e(url('/mesimdhenesi/vleresimet')) ?>">Vlerësimet</a></li><li aria-current="page"><?= e($assessment['title']) ?></li></ol>
        </nav>
        <h1 class="page-header__title"><?= e($assessment['title']) ?></h1>
        <p class="lead"><?= e(Format::classSubject($assessment)) ?> · <?= e($assessment['type_name']) ?> · <?= e(sq_date($assessment['scheduled_on'], 'long')) ?></p>
    </div>
    <div class="detail-actions">
        <a class="btn btn--secondary" href="<?= e(url('/mesimdhenesi/klasat/' . $assessment['class_subject_id'] . '/ditari')) ?>"><?= icon('chart') ?>Ditari i notave</a>
        <a class="btn btn--secondary" href="<?= e(url($base . '/ndrysho')) ?>"><?= icon('pencil') ?>Ndrysho</a>
    </div>
</header>

<div class="detail-layout">
    <section class="card" aria-labelledby="results-title">
        <header class="card__head">
            <h2 class="card__title" id="results-title">Rezultatet</h2>
            <?php if ($held && $students !== []): ?>
                <span class="meta"><?= e($count) ?> nga <?= e(count($students)) ?> nxënës</span>
            <?php endif; ?>
        </header>

        <?php if (!$held): ?>
            <p class="meta">Vlerësimi është caktuar për <?= e(sq_date($assessment['scheduled_on'], 'long')) ?>. Rezultatet shënohen nga ajo ditë; deri atëherë nxënësit e shohin te vlerësimet e ardhshme.</p>
        <?php elseif ($students === []): ?>
            <p class="meta">Klasa <?= e($classLabel) ?> nuk ka ende nxënës.</p>
        <?php else: ?>
            <?php if ($errors !== []): ?>
                <div class="alert alert--danger admin-note" role="alert">
                    <?= icon('alert') ?>
                    <p class="alert__body">
                        <?= count($errors) === 1 ? '1 rresht ka gabim' : e(count($errors)) . ' rreshta kanë gabime' ?>. Asgjë nuk u ruajt: korrigjoni rreshtat e shënuar dhe ruajeni përsëri.
                    </p>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url($base . '/rezultatet')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="table-wrap">
                    <table class="table table--stack results-table" data-sheet-grid data-results
                           <?php if ($maxPoints !== null): ?>data-max="<?= e((float) $maxPoints) ?>" data-thresholds="<?= e(implode(',', $thresholds)) ?>"<?php endif; ?>>
                        <thead>
                            <tr>
                                <th scope="col">Nxënësi</th>
                                <?php if ($maxPoints !== null): ?><th scope="col" class="num">Pikët <span class="results-table__max">nga <?= e(Format::points($maxPoints)) ?></span></th><?php endif; ?>
                                <th scope="col" class="num">Nota</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <?php
                                $sid = (int) $student['id'];
                                $name = $student['first_name'] . ' ' . $student['last_name'];
                                $error = $errors[$sid] ?? null;
                                $described = $error !== null ? ' aria-invalid="true" aria-describedby="row-' . $sid . '-error"' : '';
                                $points = $pointsValue($sid);
                                $suggested = $maxPoints !== null && $points !== '' && ($p = Input::decimal($points, 0, (float) $maxPoints)) !== null
                                    ? (string) GradeScale::suggest((float) $p, (float) $maxPoints) : '';
                                ?>
                                <tr data-result-row>
                                    <th scope="row" data-label="Nxënësi">
                                        <span>
                                            <span class="table__primary"><?= e($name) ?></span>
                                            <?php if ($student['status'] !== 'active'): ?><span class="table__secondary">Llogari joaktive</span><?php endif; ?>
                                            <?php if ($error !== null): ?><span class="field__error" id="row-<?= e($sid) ?>-error"><?= icon('alert', 'icon--sm') ?><?= e($error) ?></span><?php endif; ?>
                                        </span>
                                    </th>
                                    <?php if ($maxPoints !== null): ?>
                                        <td data-label="Pikët" class="num">
                                            <input class="input input--hours" name="points[<?= e($sid) ?>]" value="<?= e($points) ?>" inputmode="decimal" maxlength="7" autocomplete="off"
                                                   aria-label="Pikët e <?= e($name) ?>" data-result-points<?= $described ?>>
                                        </td>
                                    <?php endif; ?>
                                    <td data-label="Nota" class="num">
                                        <input class="input input--hours" name="grade[<?= e($sid) ?>]" value="<?= e($gradeValue($sid)) ?>" inputmode="numeric" maxlength="1" autocomplete="off"
                                               placeholder="<?= e($suggested !== '' ? $suggested : '–') ?>" aria-label="Nota e <?= e($name) ?>" data-result-grade<?= $described ?>>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="results-actions">
                    <button class="btn btn--primary" type="submit"><?= icon('check') ?>Ruaj rezultatet</button>
                    <p class="meta">
                        <?php if ($maxPoints !== null): ?>
                            Shkruani pikët, notën ose të dyja. Pa notë, pikët e sugjerojnë (<?= e(implode(' / ', array_map(static fn (float $t): string => Format::points($t), $thresholds))) ?> % për 2 / 3 / 4 / 5).
                        <?php else: ?>
                            Shkruani notën 1–5 për çdo nxënës që u vlerësua.
                        <?php endif; ?>
                        Një rresht bosh heq rezultatin. Shigjetat dhe Enter kalojnë te nxënësi tjetër.
                    </p>
                </div>
            </form>

            <?php if ($former !== []): ?>
                <div class="detail-block">
                    <h3 class="kicker kicker--muted">Nuk janë më në klasë</h3>
                    <ul class="item-list" role="list">
                        <?php foreach ($former as $student): ?>
                            <?php $result = $results[(int) $student['id']] ?? null; ?>
                            <li>
                                <span class="item__title"><?= e($student['first_name'] . ' ' . $student['last_name']) ?></span>
                                <?php if ($result !== null): ?>
                                    <span class="grade grade--<?= e($result['grade']) ?>" title="<?= e(Labels::grade((int) $result['grade'])) ?>"><?= e($result['grade']) ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <aside class="detail-side">
        <section class="card" aria-labelledby="details-title">
            <h2 class="kicker kicker--muted" id="details-title">Detajet</h2>
            <dl class="details">
                <div><dt>Data</dt><dd><?= e(Format::ucfirst(sq_date($assessment['scheduled_on'], 'long'))) ?></dd></div>
                <div><dt>Gjysmëvjetori</dt><dd><?= e(Labels::term((int) $assessment['term_order'])) ?></dd></div>
                <div><dt>Lloji</dt><dd><?= e($assessment['type_name']) ?></dd></div>
                <?php if ($maxPoints !== null): ?><div><dt>Pikët</dt><dd><?= e(Format::points($maxPoints)) ?></dd></div><?php endif; ?>
                <div><dt>Klasa</dt><dd><?= e($classLabel) ?> · <?= e($assessment['students']) ?> nxënës</dd></div>
                <?php if ($count > 0): ?>
                    <div><dt>Mesatarja</dt><dd class="num"><?= e(Format::average((float) $assessment['average'])) ?></dd></div>
                <?php endif; ?>
            </dl>
            <?php if ($count > 0): ?>
                <ul class="grade-spread" role="list" aria-label="Si u shpërndanë notat">
                    <?php foreach ($spread as $grade => $times): ?>
                        <li><span class="grade grade--<?= e($grade) ?>"><?= e($grade) ?></span><span class="grade-spread__count num"><?= e($times) ?></span><span class="visually-hidden"> nxënës me notën <?= e($grade) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <?php if ($assessment['description'] !== null && trim($assessment['description']) !== ''): ?>
            <section class="card" aria-labelledby="description-title">
                <h2 class="kicker kicker--muted" id="description-title">Çfarë përfshin</h2>
                <div class="text-body"><?= PlainText::toHtml($assessment['description']) ?></div>
            </section>
        <?php endif; ?>

        <section class="card" aria-labelledby="manage-title">
            <h2 class="kicker kicker--muted" id="manage-title">Veprime</h2>
            <?php if ($count > 0): ?>
                <p class="meta">Vlerësimi ka rezultate, prandaj nuk mund të fshihet. Nëse është gabim, hiqni së pari rezultatet.</p>
            <?php else: ?>
                <form method="post" action="<?= e(url($base . '/fshij')) ?>"
                      data-confirm="Të fshihet vlerësimi “<?= e($assessment['title']) ?>”?"
                      data-confirm-text="Nxënësit nuk do ta shohin më te Vlerësimet."
                      data-confirm-button="Fshij vlerësimin">
                    <?= csrf_field() ?>
                    <button class="btn btn--quiet btn--block account-side__danger" type="submit"><?= icon('trash') ?>Fshij vlerësimin</button>
                </form>
            <?php endif; ?>
        </section>
    </aside>
</div>
