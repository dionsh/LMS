<?php
/**
 * One assignment, as a student of its class sees it, with their own submission.
 *
 * @var array $assignment       Assignment::find()
 * @var list<array> $files      the assignment's materials
 * @var array|null $submission  the student's own submission
 * @var array|null $grade       the mark for it (Grade::forAssignment())
 * @var list<array> $handedIn   the files of that submission
 * @var string $state           AssignmentState::forStudent()
 * @var string|null $blocked    why work cannot be handed in (or changed) now, or null
 * @var bool $showForm          show the hand-in form
 * @var array $errors @var array $posted @var bool $filesLost
 * @var DateTimeImmutable $now
 */

use App\Services\AssignmentForm;
use App\Services\FileStorage;
use App\Services\Submissions;
use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\Labels;
use App\Support\PlainText;

$id = (int) $assignment['id'];
$due = new DateTimeImmutable($assignment['due_at']);
$passed = $due < $now;
$left = in_array($state, ['new', 'returned'], true) ? AssignmentState::remaining($due, $now) : '';
$teacher = $assignment['teacher_first_name'] !== null
    ? Format::personName($assignment['teacher_title'], $assignment['teacher_first_name'], $assignment['teacher_last_name'])
    : null;
$removing = $posted['remove'] ?? [];
$late = $submission !== null && new DateTimeImmutable($submission['submitted_at']) > $due;
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol><li><a href="<?= e(url('/nxenesi/detyrat')) ?>">Detyrat</a></li><li aria-current="page"><?= e($assignment['title']) ?></li></ol>
        </nav>
        <h1 class="page-header__title"><?= e($assignment['title']) ?></h1>
        <p class="lead">
            <a href="<?= e(url('/nxenesi/lendet/' . $assignment['class_subject_id'])) ?>"><?= e($assignment['subject_name']) ?></a>
            · <?= e($assignment['type_name']) ?><?= $teacher !== null ? ' · ' . e($teacher) : '' ?>
        </p>
    </div>
</header>

<div class="detail-layout">
    <div class="detail-main">
        <article class="card">
            <section class="detail-block" aria-labelledby="description-title">
                <h2 class="kicker kicker--muted" id="description-title">Përshkrimi</h2>
                <div class="text-body"><?= PlainText::toHtml($assignment['description']) ?></div>
            </section>

            <?php if ($assignment['instructions'] !== null && trim($assignment['instructions']) !== ''): ?>
                <section class="detail-block" aria-labelledby="instructions-title">
                    <h2 class="kicker kicker--muted" id="instructions-title">Udhëzimet</h2>
                    <div class="text-body"><?= PlainText::toHtml($assignment['instructions']) ?></div>
                </section>
            <?php endif; ?>

            <?php if ($files !== []): ?>
                <section class="detail-block" aria-labelledby="files-title">
                    <h2 class="kicker kicker--muted" id="files-title">Materialet</h2>
                    <?= partial('partials/file-list', ['files' => $files, 'type' => 'detyre']) ?>
                </section>
            <?php endif; ?>
        </article>

        <section class="card" id="dorezimi" aria-labelledby="submission-title">
            <header class="card__head">
                <h2 class="card__title" id="submission-title">Dorëzimi juaj</h2>
                <?= AssignmentState::badge($state) ?>
            </header>

            <?php if ($submission !== null && $submission['status'] === 'returned'): ?>
                <div class="alert alert--warning submission-note" role="status">
                    <?= icon('warning') ?>
                    <div class="alert__body">
                        <strong class="alert__title">Mësimdhënësi jua ktheu për përmirësim.</strong>
                        <?php if ($submission['feedback'] !== null && trim($submission['feedback']) !== ''): ?>
                            <div class="text-body"><?= PlainText::toHtml($submission['feedback']) ?></div>
                        <?php endif; ?>
                        <p>Përmirësojeni dhe dorëzojeni përsëri.</p>
                    </div>
                </div>
            <?php elseif ($submission !== null && $submission['status'] === 'reviewed'): ?>
                <div class="review-result">
                    <?php if ($grade !== null): ?>
                        <div class="mark">
                            <span class="grade grade--lg grade--<?= e($grade['grade']) ?>"><?= e($grade['grade']) ?></span>
                            <span>
                                <span class="mark__word"><?= e(Labels::grade((int) $grade['grade'])) ?></span>
                                <span class="mark__meta">
                                    Nota<?php if ($grade['points'] !== null && $assignment['max_points'] !== null): ?> · <?= e(AssignmentForm::pointsText((string) $grade['points'])) ?> nga <?= e(AssignmentForm::pointsText((string) $assignment['max_points'])) ?> pikë<?php endif; ?>
                                </span>
                            </span>
                        </div>
                    <?php endif; ?>
                    <p class="meta">Mësimdhënësi e vlerësoi dorëzimin tuaj<?= $submission['reviewed_at'] !== null ? ' më ' . e(sq_date($submission['reviewed_at'], 'datetime')) : '' ?>.</p>
                    <?php if ($submission['feedback'] !== null && trim($submission['feedback']) !== ''): ?>
                        <blockquote class="feedback">
                            <p class="kicker kicker--muted">Komenti i mësimdhënësit</p>
                            <div class="text-body"><?= PlainText::toHtml($submission['feedback']) ?></div>
                        </blockquote>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($submission !== null && !$showForm): ?>
                <p class="meta submission-when">
                    E dorëzuat më <?= e(sq_date($submission['submitted_at'], 'datetime')) ?><?= $late ? ', pas afatit' : '' ?>.
                </p>
                <?php if ($submission['body'] !== null && trim($submission['body']) !== ''): ?>
                    <div class="text-body submission-body"><?= PlainText::toHtml($submission['body']) ?></div>
                <?php endif; ?>
                <?= partial('partials/file-list', ['files' => $handedIn, 'type' => 'dorezim']) ?>

                <?php if ($blocked === null): ?>
                    <div class="submission-actions">
                        <a class="btn btn--secondary" href="<?= e(url('/nxenesi/detyrat/' . $id, ['ndrysho' => 1])) ?>#dorezimi"><?= icon('pencil') ?>Ndrysho dorëzimin</a>
                        <p class="meta">Mund ta ndryshoni deri në afat, derisa mësimdhënësi ta vlerësojë.</p>
                    </div>
                <?php elseif ($submission['status'] !== 'reviewed'): ?>
                    <p class="meta submission-actions"><?= e($blocked) ?></p>
                <?php endif; ?>
            <?php elseif ($submission === null && $blocked !== null): ?>
                <p class="meta"><?= e($blocked) ?></p>
            <?php endif; ?>

            <?php if ($showForm): ?>
                <?php if ($passed && ($submission === null || $submission['status'] !== 'returned')): ?>
                    <div class="alert alert--warning submission-note" role="status">
                        <?= icon('warning') ?>
                        <p class="alert__body">Afati ka kaluar. Mund ta dorëzoni ende, por do të shënohet “Me vonesë”.</p>
                    </div>
                <?php endif; ?>
                <?php if ($errors !== []): ?>
                    <div class="alert alert--danger submission-note" role="alert">
                        <?= icon('alert') ?>
                        <p class="alert__body">
                            Dorëzimi nuk u ruajt. Shikoni fushat e shënuara më poshtë.
                            <?php if ($filesLost): ?>Skedarët nuk u ruajtën: zgjidhini përsëri.<?php endif; ?>
                        </p>
                    </div>
                <?php endif; ?>

                <form class="form" method="post" action="<?= e(url('/nxenesi/detyrat/' . $id . '/dorezo')) ?>" enctype="multipart/form-data" novalidate>
                    <?= csrf_field() ?>
                    <div class="field">
                        <label class="field__label" for="body">Përgjigja juaj</label>
                        <textarea class="textarea" id="body" name="body" rows="6" maxlength="<?= e(Submissions::TEXT_MAX) ?>"
                                  placeholder="Shkruani përgjigjen ose një shënim për mësimdhënësin…"
                                  <?= field_invalid($errors, 'body', 'body-hint') ?: ' aria-describedby="body-hint"' ?>><?= e($posted['body'] ?? (string) ($submission['body'] ?? '')) ?></textarea>
                        <p class="field__hint" id="body-hint">Mund të shkruani përgjigjen këtu, të bashkëngjitni skedarë, ose të dyja.</p>
                        <?= field_error($errors, 'body') ?>
                    </div>

                    <?php if ($handedIn !== []): ?>
                        <ul class="file-list" role="list">
                            <?php foreach ($handedIn as $file): ?>
                                <li>
                                    <div class="file-list__item">
                                        <?= icon('file') ?>
                                        <a class="file-list__name" href="<?= e(url('/skedari/dorezim/' . $file['id'])) ?>" download><?= e($file['original_name']) ?></a>
                                        <span class="file-list__meta"><?= e(Format::fileSize((int) $file['size_bytes'])) ?></span>
                                        <label class="check"><input type="checkbox" name="remove_files[]" value="<?= e($file['id']) ?>"<?= in_array((int) $file['id'], $removing, true) ? ' checked' : '' ?>> Hiq<span class="visually-hidden"> skedarin <?= e($file['original_name']) ?></span></label>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?= partial('partials/file-picker', [
                        'id'       => 'files',
                        'name'     => 'files[]',
                        'maxFiles' => max(0, FileStorage::MAX_FILES - count($handedIn) + count($removing)),
                        'errors'   => $errors,
                    ]) ?>

                    <div class="form-actions">
                        <button class="btn btn--primary" type="submit"><?= icon('upload') ?><?= $submission === null ? 'Dorëzo detyrën' : 'Dorëzo përsëri' ?></button>
                        <?php if ($submission !== null && $submission['status'] !== 'returned'): ?>
                            <a class="btn btn--quiet" href="<?= e(url('/nxenesi/detyrat/' . $id)) ?>#dorezimi">Anulo</a>
                        <?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </div>

    <aside class="detail-side">
        <section class="card" aria-labelledby="due-title">
            <h2 class="kicker kicker--muted" id="due-title">Afati</h2>
            <div class="due">
                <p class="due__date"><?= e(Format::ucfirst(sq_date($due, 'long'))) ?>, <?= e(sq_date($due, 'time')) ?></p>
                <?php if ($left !== ''): ?><p class="due__left"><?= e($left) ?></p><?php endif; ?>
            </div>
            <dl class="details">
                <div><dt>Gjendja</dt><dd><?= AssignmentState::badge($state) ?></dd></div>
                <div><dt>Pas afatit</dt><dd><?= (int) $assignment['allow_late'] === 1 ? 'Pranohet, si “Me vonesë”' : 'Nuk pranohet' ?></dd></div>
                <?php if ($assignment['max_points'] !== null): ?>
                    <div><dt>Pikët</dt><dd><?= e(AssignmentForm::pointsText((string) $assignment['max_points'])) ?></dd></div>
                <?php endif; ?>
                <div><dt>Publikuar</dt><dd><?= e(sq_date($assignment['published_at'], 'datetime')) ?></dd></div>
            </dl>
        </section>
    </aside>
</div>
