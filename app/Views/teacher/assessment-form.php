<?php
/**
 * A new test, exam, oral answer …, or editing one.
 *
 * @var array|null $assessment       Assessment::find(), null when adding
 * @var array $values @var array $errors
 * @var array<int, array> $teaching  the teacher's class-subjects this year, keyed by id
 * @var list<array> $gradeTypes      GradeType::forAssessments()
 * @var array|null $year             the current school year
 */

use App\Services\AssessmentForm;
use App\Support\Format;

$editing = $assessment !== null;
$locked = AssessmentForm::hasResults($assessment);
$action = $editing ? '/mesimdhenesi/vleresimet/' . $assessment['id'] . '/ndrysho' : '/mesimdhenesi/vleresimet/krijo';
$back = $editing ? '/mesimdhenesi/vleresimet/' . $assessment['id'] : '/mesimdhenesi/vleresimet';
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/mesimdhenesi/vleresimet')) ?>">Vlerësimet</a></li>
                <?php if ($editing): ?><li><a href="<?= e(url($back)) ?>"><?= e($assessment['title']) ?></a></li><?php endif; ?>
                <li aria-current="page"><?= $editing ? 'Ndrysho' : 'Vlerësim i ri' ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= $editing ? 'Ndrysho vlerësimin' : 'Vlerësim i ri' ?></h1>
        <p class="lead">
            <?= $editing
                ? 'Nxënësit e shohin çdo ndryshim menjëherë.'
                : 'Një test, provim, përgjigje me gojë… Caktojeni paraprakisht që ta shohin nxënësit, ose me datën kur u mbajt, për të shënuar rezultatet.' ?>
        </p>
    </div>
</header>

<?php if ($teaching === [] && !$editing): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk ju është caktuar asnjë klasë.</h2>
        <p class="empty__text">Vlerësimet u caktohen klasave ku jepni mësim. Ato shfaqen sapo administrata t’jua caktojë.</p>
    </div>
<?php else: ?>
    <?php if ($errors !== []): ?>
        <div class="alert alert--danger admin-note" role="alert">
            <?= icon('alert') ?>
            <p class="alert__body">Formulari ka <?= e(count($errors)) ?> <?= count($errors) === 1 ? 'gabim' : 'gabime' ?>. Shikoni fushat e shënuara më poshtë.</p>
        </div>
    <?php endif; ?>

    <form class="card form account-form" method="post" action="<?= e(url($action)) ?>" novalidate>
        <?= csrf_field() ?>

        <fieldset class="form-section">
            <legend class="form-section__title">Vlerësimi</legend>
            <div class="field">
                <?php if ($locked): ?>
                    <span class="field__label">Klasa dhe lënda</span>
                    <input class="input" value="<?= e(Format::classSubject($assessment)) ?>" readonly aria-label="Klasa dhe lënda" aria-describedby="class-hint">
                    <p class="field__hint" id="class-hint">Vlerësimi ka rezultate, prandaj mbetet te klasa e tij.</p>
                <?php else: ?>
                    <label class="field__label" for="class_subject_id">Klasa dhe lënda<span class="field__required" aria-hidden="true">*</span></label>
                    <select class="select" id="class_subject_id" name="class_subject_id" required<?= field_invalid($errors, 'class_subject_id') ?>>
                        <option value="">Zgjidhni…</option>
                        <?php foreach ($teaching as $item): ?>
                            <option value="<?= e($item['id']) ?>"<?= (string) $item['id'] === $values['class_subject_id'] ? ' selected' : '' ?>><?= e(Format::classSubject($item)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'class_subject_id') ?>
                <?php endif; ?>
            </div>

            <fieldset class="field">
                <legend class="field__label">Lloji</legend>
                <div class="cluster">
                    <?php foreach ($gradeTypes as $type): ?>
                        <label class="check"><input type="radio" name="grade_type_id" value="<?= e($type['id']) ?>"<?= (string) $type['id'] === $values['grade_type_id'] ? ' checked' : '' ?>> <?= e($type['name']) ?></label>
                    <?php endforeach; ?>
                </div>
                <?= field_error($errors, 'grade_type_id') ?>
            </fieldset>

            <div class="field">
                <label class="field__label" for="title">Titulli<span class="field__required" aria-hidden="true">*</span></label>
                <input class="input" id="title" name="title" value="<?= e($values['title']) ?>" maxlength="<?= e(AssessmentForm::TITLE_MAX) ?>" required autocomplete="off"
                       placeholder="P.sh. Testi i kapitullit 3"<?= field_invalid($errors, 'title') ?>>
                <?= field_error($errors, 'title') ?>
            </div>

            <div class="field">
                <label class="field__label" for="description">Çfarë përfshin</label>
                <textarea class="textarea" id="description" name="description" rows="4" maxlength="<?= e(AssessmentForm::DESCRIPTION_MAX) ?>"
                          <?= field_invalid($errors, 'description', 'description-hint') ?: ' aria-describedby="description-hint"' ?>><?= e($values['description']) ?></textarea>
                <p class="field__hint" id="description-hint">Temat, faqet e librit, çfarë të sjellin. Nxënësit e lexojnë te Vlerësimet. Opsionale.</p>
                <?= field_error($errors, 'description') ?>
            </div>
        </fieldset>

        <fieldset class="form-section">
            <legend class="form-section__title">Data dhe pikët</legend>
            <div class="form-grid form-grid--2">
                <div class="field">
                    <label class="field__label" for="scheduled_on">Data<span class="field__required" aria-hidden="true">*</span></label>
                    <input class="input" id="scheduled_on" name="scheduled_on" type="date" value="<?= e($values['scheduled_on']) ?>" required
                           <?php if ($year !== null): ?>min="<?= e($year['starts_on']) ?>" max="<?= e($year['ends_on']) ?>"<?php endif; ?>
                           <?= field_invalid($errors, 'scheduled_on', 'scheduled_on-hint') ?: ' aria-describedby="scheduled_on-hint"' ?>>
                    <p class="field__hint" id="scheduled_on-hint">Rezultatet shënohen nga kjo ditë; data vendos edhe gjysmëvjetorin ku numërohen notat.</p>
                    <?= field_error($errors, 'scheduled_on') ?>
                </div>
                <div class="field">
                    <label class="field__label" for="max_points">Pikët</label>
                    <input class="input input--short" id="max_points" name="max_points" value="<?= e($values['max_points']) ?>" inputmode="decimal" maxlength="7" autocomplete="off"
                           <?= field_invalid($errors, 'max_points', 'max_points-hint') ?: ' aria-describedby="max_points-hint"' ?>>
                    <p class="field__hint" id="max_points-hint">Nëse e vlerësoni me pikë, p.sh. 30: pikët sugjerojnë notën. Nota mbetet 1–5.</p>
                    <?= field_error($errors, 'max_points') ?>
                </div>
            </div>
        </fieldset>

        <div class="form-actions">
            <button class="btn btn--primary" type="submit"><?= icon('check') ?><?= $editing ? 'Ruaj ndryshimet' : 'Ruaj vlerësimin' ?></button>
            <a class="btn btn--quiet" href="<?= e(url($back)) ?>">Anulo</a>
        </div>
    </form>
<?php endif; ?>
