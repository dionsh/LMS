<?php
/**
 * An administrator corrects a mark or a term grade: the new mark and the
 * reason (both go into the activity log), beside the record and its history.
 *
 * @var 'mark'|'term' $kind
 * @var array $record   Grade::find() or TermGrade::find()
 * @var array $values   @var array $errors  CorrectionForm values and errors
 * @var list<array> $history ActivityLog::forSubject()
 */

use App\Services\CorrectionForm;
use App\Services\GradeBook;
use App\Support\Format;
use App\Support\Labels;

$isTerm = $kind === 'term';
$student = $record['student_first_name'] . ' ' . $record['student_last_name'];
$action = $isTerm ? '/admin/notat/gjysmevjetori/' . $record['id'] : '/admin/notat/' . $record['id'];
$listUrl = url('/admin/notat', $isTerm ? ['lista' => 'gjysmevjetori', 'klasa' => $record['class_id']] : ['klasa' => $record['class_id']]);
$heading = $isTerm ? 'Korrigjo notën e gjysmëvjetorit' : 'Korrigjo notën';
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e($listUrl) ?>">Notat</a></li>
                <li aria-current="page"><?= e($student) ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= e($heading) ?></h1>
        <p class="lead"><?= e($student) ?> · <?= e(Format::classSubject($record)) ?> · <?= e(Labels::term((int) $record['term_order'])) ?></p>
    </div>
</header>

<div class="detail-layout">
    <div class="detail-main">
        <?php if ($errors !== []): ?>
            <div class="alert alert--danger admin-note" role="alert">
                <?= icon('alert') ?>
                <p class="alert__body">Korrigjimi nuk u ruajt. Shikoni fushat e shënuara më poshtë.</p>
            </div>
        <?php endif; ?>

        <form class="card form" method="post" action="<?= e(url($action)) ?>" novalidate>
            <?= csrf_field() ?>
            <fieldset class="field">
                <legend class="field__label">Nota e saktë<span class="field__required" aria-hidden="true">*</span></legend>
                <div class="grade-picker">
                    <?php foreach (Labels::GRADES as $value => $word): ?>
                        <label class="grade-option">
                            <input type="radio" name="grade" value="<?= e($value) ?>"<?= (string) $value === $values['grade'] ? ' checked' : '' ?><?= field_invalid($errors, 'grade') ?>>
                            <span class="grade grade--<?= e($value) ?>"><?= e($value) ?></span>
                            <span><?= e($word) ?><?= (int) $value === (int) $record['grade'] ? ' (tani)' : '' ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?= field_error($errors, 'grade') ?>
            </fieldset>

            <div class="field">
                <label class="field__label" for="reason">Arsyeja<span class="field__required" aria-hidden="true">*</span></label>
                <textarea class="textarea textarea--short" id="reason" name="reason" rows="2" maxlength="<?= e(CorrectionForm::REASON_MAX) ?>" required
                          <?= field_invalid($errors, 'reason', 'reason-hint') ?: ' aria-describedby="reason-hint"' ?>><?= e($values['reason']) ?></textarea>
                <p class="field__hint" id="reason-hint">P.sh. “Gabim gjatë shënimit: testi ishte 18 nga 20 pikë.” Ruhet në regjistrin e aktivitetit bashkë me notën e vjetër dhe të renë.</p>
                <?= field_error($errors, 'reason') ?>
            </div>

            <p class="meta">Nxënësi njoftohet për notën e korrigjuar. Mësimdhënësi e sheh ndryshimin në ditarin e notave.</p>
            <div class="form-actions">
                <button class="btn btn--primary" type="submit"><?= icon('check') ?><?= e($heading) ?></button>
                <a class="btn btn--secondary" href="<?= e($listUrl) ?>">Anulo</a>
            </div>
        </form>
    </div>

    <aside class="detail-side">
        <section class="card" aria-labelledby="record-title">
            <h2 class="kicker kicker--muted" id="record-title"><?= $isTerm ? 'Nota e gjysmëvjetorit' : 'Nota' ?></h2>
            <dl class="details">
                <div><dt>Tani</dt><dd><span class="grade grade--<?= e($record['grade']) ?> grade--sm"><?= e($record['grade']) ?></span> <?= e(Labels::grade((int) $record['grade'])) ?></dd></div>
                <?php if ($isTerm): ?>
                    <div><dt>Vendosur</dt><dd><?= e(Format::date($record['updated_at'] ?? $record['decided_at'], 'datetime')) ?><?php if ($record['decided_by_first_name'] !== null): ?>, nga <?= e($record['decided_by_first_name'] . ' ' . $record['decided_by_last_name']) ?><?php endif; ?></dd></div>
                <?php else: ?>
                    <div><dt>Për çfarë</dt><dd><?= e(GradeBook::title($record) ?? '—') ?></dd></div>
                    <div><dt>Lloji</dt><dd><?= e($record['type_name']) ?></dd></div>
                    <?php if ($record['points'] !== null && $record['max_points'] !== null): ?>
                        <div><dt>Pikët</dt><dd><?= e(Format::points((string) $record['points'])) ?> nga <?= e(Format::points((string) $record['max_points'])) ?></dd></div>
                    <?php endif; ?>
                    <div><dt>Dhënë</dt><dd><?= e(Format::date($record['graded_on'])) ?><?php if ($record['graded_by_first_name'] !== null): ?>, nga <?= e($record['graded_by_first_name'] . ' ' . $record['graded_by_last_name']) ?><?php endif; ?></dd></div>
                    <?php if ($record['updated_by'] !== null && $record['updated_at'] !== null): ?>
                        <div><dt>Ndryshuar</dt><dd><?= e(Format::date($record['updated_at'], 'datetime')) ?><?php if ($record['updated_by_first_name'] !== null): ?>, nga <?= e($record['updated_by_first_name'] . ' ' . $record['updated_by_last_name']) ?><?= $record['updated_by_role'] === 'admin' ? ' (administrata)' : '' ?><?php endif; ?></dd></div>
                    <?php endif; ?>
                    <?php if ($record['comment'] !== null && $record['comment'] !== ''): ?>
                        <div><dt>Komenti</dt><dd><?= e($record['comment']) ?></dd></div>
                    <?php endif; ?>
                <?php endif; ?>
            </dl>
        </section>

        <section class="card" aria-labelledby="history-title">
            <h2 class="kicker kicker--muted" id="history-title">Korrigjimet</h2>
            <?php if ($history === []): ?>
                <p class="meta">Kjo notë nuk është korrigjuar asnjëherë.</p>
            <?php else: ?>
                <ul class="history" role="list">
                    <?php foreach ($history as $entry): ?>
                        <li class="history__item">
                            <p><?= e($entry['description']) ?></p>
                            <p class="meta"><?= e(Format::date($entry['created_at'], 'datetime')) ?><?= $entry['user_first_name'] !== null ? ' · ' . e($entry['user_first_name'] . ' ' . $entry['user_last_name']) : '' ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </aside>
</div>
