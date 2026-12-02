<?php
/**
 * The fields of a mark entered by hand (an oral answer, work in class …),
 * inside a form the caller opens. Used on the grade book (any student of the
 * class) and on one student's page (that student, fixed).
 *
 * @var array $values @var array $errors        ManualMarkForm values and errors
 * @var list<array>|null $students              the class's students; null when the student is fixed
 * @var list<array> $gradeTypes                 GradeType::all()
 * @var string $today                           Y-m-d (the latest day a mark can be given on)
 * @var string $prefix                          id prefix, so two forms can share a page
 */

use App\Services\ManualMarkForm;
use App\Support\Labels;

$prefix ??= 'mark';
$id = static fn (string $field): string => $prefix . '-' . $field;
$invalid = static function (string $field) use ($errors, $id): string {
    return isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="' . e($id($field)) . '-error"' : '';
};
$error = static function (string $field) use ($errors, $id): string {
    return isset($errors[$field])
        ? '<p class="field__error" id="' . e($id($field)) . '-error">' . icon('alert', 'icon--sm') . e($errors[$field]) . '</p>'
        : '';
};
?>
<div class="form-grid form-grid--2">
    <?php if ($students !== null): ?>
        <div class="field">
            <label class="field__label" for="<?= e($id('student')) ?>">Nxënësi<span class="field__required" aria-hidden="true">*</span></label>
            <select class="select" id="<?= e($id('student')) ?>" name="student_id" required<?= $invalid('student_id') ?>>
                <option value="">Zgjidhni…</option>
                <?php foreach ($students as $student): ?>
                    <option value="<?= e($student['id']) ?>"<?= (string) $student['id'] === $values['student_id'] ? ' selected' : '' ?>><?= e($student['last_name'] . ' ' . $student['first_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $error('student_id') ?>
        </div>
    <?php endif; ?>
    <div class="field">
        <label class="field__label" for="<?= e($id('grade')) ?>">Nota<span class="field__required" aria-hidden="true">*</span></label>
        <select class="select" id="<?= e($id('grade')) ?>" name="grade" required<?= $invalid('grade') ?>>
            <option value="">Zgjidhni…</option>
            <?php foreach (Labels::GRADES as $value => $word): ?>
                <option value="<?= e($value) ?>"<?= (string) $value === $values['grade'] ? ' selected' : '' ?>><?= e($value . ' · ' . $word) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $error('grade') ?>
    </div>
    <div class="field">
        <label class="field__label" for="<?= e($id('type')) ?>">Lloji</label>
        <select class="select" id="<?= e($id('type')) ?>" name="grade_type_id"<?= $invalid('grade_type_id') ?>>
            <?php foreach ($gradeTypes as $type): ?>
                <option value="<?= e($type['id']) ?>"<?= (string) $type['id'] === $values['grade_type_id'] ? ' selected' : '' ?>><?= e($type['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $error('grade_type_id') ?>
    </div>
    <div class="field">
        <label class="field__label" for="<?= e($id('date')) ?>">Data<span class="field__required" aria-hidden="true">*</span></label>
        <input class="input" id="<?= e($id('date')) ?>" name="graded_on" type="date" value="<?= e($values['graded_on']) ?>" max="<?= e($today) ?>" required<?= $invalid('graded_on') ?>>
        <?= $error('graded_on') ?>
    </div>
    <div class="field">
        <label class="field__label" for="<?= e($id('title')) ?>">Për çfarë</label>
        <input class="input" id="<?= e($id('title')) ?>" name="title" value="<?= e($values['title']) ?>" maxlength="<?= e(ManualMarkForm::TITLE_MAX) ?>" autocomplete="off"
               placeholder="P.sh. Ekuacionet kuadratike"<?= $invalid('title') ?>>
        <?= $error('title') ?>
    </div>
</div>
<div class="field">
    <label class="field__label" for="<?= e($id('comment')) ?>">Komenti</label>
    <textarea class="textarea textarea--short" id="<?= e($id('comment')) ?>" name="comment" rows="2" maxlength="<?= e(ManualMarkForm::COMMENT_MAX) ?>"<?= $invalid('comment') ?>><?= e($values['comment']) ?></textarea>
    <?= $error('comment') ?>
</div>
