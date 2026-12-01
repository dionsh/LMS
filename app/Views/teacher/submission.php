<?php
/**
 * What one student handed in, as the teacher sees it, and the teacher's review.
 *
 * @var array $submission  Submission::find()
 * @var list<array> $files
 * @var array|null $grade  Grade::forAssignment(): the mark given so far
 * @var string $state      AssignmentState::forStudent()
 * @var array $values @var array $errors  the review form (ReviewForm)
 * @var array $thresholds  GradeScale::thresholds()
 * @var int|null $previous @var int|null $next  the neighbouring submissions (by surname)
 * @var array{0: int, 1: int} $position
 * @var DateTimeImmutable $now
 */

use App\Services\AssignmentForm;
use App\Services\GradeScale;
use App\Services\ReviewForm;
use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\Labels;
use App\Support\PlainText;

$id = (int) $submission['id'];
$student = $submission['student_first_name'] . ' ' . $submission['student_last_name'];
$assignmentUrl = '/mesimdhenesi/detyrat/' . $submission['assignment_id'];
$due = new DateTimeImmutable($submission['due_at']);
$submittedAt = new DateTimeImmutable($submission['submitted_at']);
$late = $submittedAt > $due;
$maxPoints = $submission['max_points'] !== null ? (string) $submission['max_points'] : null;
$suggested = $maxPoints !== null && ReviewForm::points($values['points'], $maxPoints) !== null
    ? GradeScale::suggest((float) ReviewForm::points($values['points'], $maxPoints), (float) $maxPoints)
    : null;
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/mesimdhenesi/detyrat')) ?>">Detyrat</a></li>
                <li><a href="<?= e(url($assignmentUrl)) ?>"><?= e($submission['title']) ?></a></li>
                <li aria-current="page"><?= e($student) ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= e($student) ?></h1>
        <p class="lead"><?= e($submission['title']) ?> · <?= e(Format::classLabel((int) $submission['grade_level'], (int) $submission['section'])) ?> · <?= e($submission['subject_name']) ?></p>
    </div>
    <nav class="detail-actions" aria-label="Dorëzimet e tjera">
        <?php if ($previous !== null): ?>
            <a class="btn btn--secondary" href="<?= e(url('/mesimdhenesi/dorezimet/' . $previous)) ?>"><?= icon('arrow-left') ?>I mëparshmi</a>
        <?php endif; ?>
        <?php if ($next !== null): ?>
            <a class="btn btn--secondary" href="<?= e(url('/mesimdhenesi/dorezimet/' . $next)) ?>">Tjetri<?= icon('arrow-right') ?></a>
        <?php endif; ?>
    </nav>
</header>

<div class="detail-layout">
    <div class="detail-main">
        <article class="card">
            <section class="detail-block" aria-labelledby="answer-title">
                <h2 class="kicker kicker--muted" id="answer-title">Përgjigja</h2>
                <?php if ($submission['body'] !== null && trim($submission['body']) !== ''): ?>
                    <div class="text-body"><?= PlainText::toHtml($submission['body']) ?></div>
                <?php else: ?>
                    <p class="meta">Nxënësi nuk shkroi tekst; shikoni skedarët.</p>
                <?php endif; ?>
            </section>

            <?php if ($files !== []): ?>
                <section class="detail-block" aria-labelledby="files-title">
                    <h2 class="kicker kicker--muted" id="files-title">Skedarët</h2>
                    <?= partial('partials/file-list', ['files' => $files, 'type' => 'dorezim']) ?>
                </section>
            <?php endif; ?>
        </article>

        <section class="card" id="vleresimi" aria-labelledby="review-title">
            <header class="card__head">
                <h2 class="card__title" id="review-title">Vlerësimi</h2>
                <?php if ($submission['status'] === 'returned'): ?>
                    <span class="meta">Pret që nxënësi ta dorëzojë përsëri.</span>
                <?php endif; ?>
            </header>

            <?php if ($errors !== []): ?>
                <div class="alert alert--danger submission-note" role="alert">
                    <?= icon('alert') ?>
                    <p class="alert__body">Vlerësimi nuk u ruajt. Shikoni fushat e shënuara më poshtë.</p>
                </div>
            <?php endif; ?>

            <form class="form" method="post" action="<?= e(url('/mesimdhenesi/dorezimet/' . $id . '/vlereso')) ?>" novalidate>
                <?= csrf_field() ?>

                <?php if ($maxPoints !== null): ?>
                    <div class="field">
                        <label class="field__label" for="points">Pikët</label>
                        <div class="cluster cluster--tight">
                            <input class="input input--short num" id="points" name="points" value="<?= e($values['points']) ?>" inputmode="decimal" maxlength="7" autocomplete="off"
                                   data-points data-max="<?= e((float) $maxPoints) ?>" data-thresholds="<?= e(implode(',', $thresholds)) ?>"
                                   <?= field_invalid($errors, 'points', 'points-hint') ?: ' aria-describedby="points-hint"' ?>>
                            <span class="meta">nga <?= e(AssignmentForm::pointsText($maxPoints)) ?></span>
                        </div>
                        <p class="field__hint" id="points-hint" data-grade-suggestion data-idle="Pikët sugjerojnë notën; nota është vendimi juaj." aria-live="polite"><?= $suggested !== null
                            ? 'Sipas pikëve: ' . e(GradeScale::label($suggested))
                            : 'Pikët sugjerojnë notën; nota është vendimi juaj.' ?></p>
                        <?= field_error($errors, 'points') ?>
                    </div>
                <?php endif; ?>

                <fieldset class="field">
                    <legend class="field__label">Nota</legend>
                    <div class="grade-picker">
                        <?php foreach (Labels::GRADES as $value => $word): ?>
                            <label class="grade-option">
                                <input type="radio" name="grade" value="<?= e($value) ?>"<?= (string) $value === $values['grade'] ? ' checked' : '' ?><?= field_invalid($errors, 'grade') ?>>
                                <span class="grade grade--<?= e($value) ?>"><?= e($value) ?></span>
                                <span data-grade-word><?= e($word) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?= field_error($errors, 'grade') ?>
                </fieldset>

                <div class="field">
                    <label class="field__label" for="feedback">Komenti i mësimdhënësit</label>
                    <textarea class="textarea" id="feedback" name="feedback" rows="5" maxlength="<?= e(ReviewForm::FEEDBACK_MAX) ?>"
                              <?= field_invalid($errors, 'feedback', 'feedback-hint') ?: ' aria-describedby="feedback-hint"' ?>><?= e($values['feedback']) ?></textarea>
                    <p class="field__hint" id="feedback-hint">Nxënësi e sheh bashkë me notën. Kur e ktheni për përmirësim, shkruani çfarë duhet të ndryshojë.</p>
                    <?= field_error($errors, 'feedback') ?>
                </div>

                <div class="form-actions">
                    <button class="btn btn--primary" type="submit" name="veprimi" value="vlereso"><?= icon('check') ?><?= $grade !== null ? 'Ruaj vlerësimin' : 'Vlerëso' ?></button>
                    <?php if ($submission['status'] !== 'returned'): ?>
                        <button class="btn btn--secondary" type="submit" name="veprimi" value="kthe"><?= icon('arrow-left') ?>Kthe për përmirësim</button>
                    <?php endif; ?>
                </div>
            </form>
        </section>
    </div>

    <aside class="detail-side">
        <section class="card" aria-labelledby="handed-title">
            <h2 class="kicker kicker--muted" id="handed-title">Dorëzimi</h2>
            <div class="due">
                <p class="due__date"><?= e(Format::ucfirst(sq_date($submittedAt, 'long'))) ?>, <?= e(sq_date($submittedAt, 'time')) ?></p>
                <?php if ($late): ?><p class="due__left">Pas afatit</p><?php endif; ?>
            </div>
            <dl class="details">
                <div><dt>Gjendja</dt><dd><?= AssignmentState::rosterBadge($state) ?></dd></div>
                <?php if ($grade !== null): ?>
                    <div><dt>Nota</dt><dd><span class="grade grade--<?= e($grade['grade']) ?>"><?= e($grade['grade']) ?></span> <?= e(Labels::grade((int) $grade['grade'])) ?></dd></div>
                    <?php if ($grade['points'] !== null && $maxPoints !== null): ?>
                        <div><dt>Pikët</dt><dd><?= e(AssignmentForm::pointsText((string) $grade['points'])) ?> nga <?= e(AssignmentForm::pointsText($maxPoints)) ?></dd></div>
                    <?php endif; ?>
                <?php endif; ?>
                <div><dt>Afati</dt><dd><?= e(sq_date($due, 'deadline')) ?></dd></div>
                <div><dt>Në listë</dt><dd><?= e($position[0]) ?> nga <?= e($position[1]) ?> dorëzime</dd></div>
            </dl>
        </section>
    </aside>
</div>
