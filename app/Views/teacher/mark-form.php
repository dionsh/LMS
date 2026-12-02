<?php
/**
 * Change or delete a mark the teacher entered by hand.
 *
 * @var array $grade   Grade::find()
 * @var array $values  @var array $errors  ManualMarkForm values and errors
 * @var list<array> $gradeTypes
 * @var string $today
 */

use App\Support\Format;
use App\Support\Labels;

$id = (int) $grade['id'];
$csId = (int) $grade['class_subject_id'];
$label = Format::classSubject($grade);
$student = $grade['student_first_name'] . ' ' . $grade['student_last_name'];
$bookUrl = '/mesimdhenesi/klasat/' . $csId . '/ditari?gjysmevjetori=' . (int) $grade['term_order'];
$changed = $grade['updated_by'] !== null && $grade['updated_at'] !== null;
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/mesimdhenesi/klasat')) ?>">Klasat</a></li>
                <li><a href="<?= e(url('/mesimdhenesi/klasat/' . $csId)) ?>"><?= e($label) ?></a></li>
                <li><a href="<?= e(url($bookUrl)) ?>">Ditari i notave</a></li>
                <li aria-current="page">Ndrysho notën</li>
            </ol>
        </nav>
        <h1 class="page-header__title">Ndrysho notën</h1>
        <p class="lead"><a class="table__link" href="<?= e(url('/mesimdhenesi/klasat/' . $csId . '/nxenesit/' . $grade['student_id'])) ?>"><?= e($student) ?></a> · <?= e($label) ?></p>
    </div>
</header>

<div class="detail-layout">
    <div class="detail-main">
        <?php if ($errors !== []): ?>
            <div class="alert alert--danger admin-note" role="alert">
                <?= icon('alert') ?>
                <p class="alert__body">Nota nuk u ruajt. Shikoni fushat e shënuara më poshtë.</p>
            </div>
        <?php endif; ?>

        <form class="card form" method="post" action="<?= e(url('/mesimdhenesi/notat/' . $id)) ?>" novalidate>
            <?= csrf_field() ?>
            <?= partial('partials/manual-mark-form', [
                'values'     => $values,
                'errors'     => $errors,
                'students'   => null,
                'gradeTypes' => $gradeTypes,
                'today'      => $today,
                'prefix'     => 'mark',
            ]) ?>
            <p class="field__hint">Kur ndryshon vetë nota, nxënësi njoftohet. Data vendos gjysmëvjetorin ku hyn nota.</p>
            <div class="form-actions">
                <button class="btn btn--primary" type="submit"><?= icon('check') ?>Ruaj ndryshimet</button>
                <a class="btn btn--secondary" href="<?= e(url($bookUrl)) ?>">Anulo</a>
            </div>
        </form>
    </div>

    <aside class="detail-side">
        <section class="card" aria-labelledby="mark-facts-title">
            <h2 class="kicker kicker--muted" id="mark-facts-title">Nota</h2>
            <dl class="details">
                <div><dt>Tani</dt><dd><span class="grade grade--<?= e($grade['grade']) ?> grade--sm"><?= e($grade['grade']) ?></span> <?= e(Labels::grade((int) $grade['grade'])) ?></dd></div>
                <div><dt>Gjysmëvjetori</dt><dd><?= e(Labels::term((int) $grade['term_order'])) ?></dd></div>
                <div><dt>Dhënë</dt><dd><?= e(Format::date($grade['graded_on'])) ?><?php if ($grade['graded_by_first_name'] !== null): ?>, nga <?= e($grade['graded_by_first_name'] . ' ' . $grade['graded_by_last_name']) ?><?php endif; ?></dd></div>
                <?php if ($changed): ?>
                    <div><dt>Ndryshuar</dt><dd><?= e(Format::date($grade['updated_at'], 'datetime')) ?><?php if ($grade['updated_by_first_name'] !== null): ?>, nga <?= e($grade['updated_by_first_name'] . ' ' . $grade['updated_by_last_name']) ?><?= $grade['updated_by_role'] === 'admin' ? ' (administrata)' : '' ?><?php endif; ?></dd></div>
                <?php endif; ?>
            </dl>
            <form method="post" action="<?= e(url('/mesimdhenesi/notat/' . $id . '/fshij')) ?>"
                  data-confirm="Të fshihet nota <?= e($grade['grade']) ?> e <?= e($student) ?>?"
                  data-confirm-text="Nota hiqet nga ditari dhe nga faqja e nxënësit. Mesatarja llogaritet përsëri pa të."
                  data-confirm-button="Fshij notën">
                <?= csrf_field() ?>
                <button class="btn btn--quiet btn--block account-side__danger" type="submit"><?= icon('trash') ?>Fshij notën</button>
            </form>
        </section>
    </aside>
</div>
