<?php
/**
 * A new assignment, or editing one.
 *
 * @var array|null $assignment  Assignment::find(), null when adding
 * @var array $values @var array $errors
 * @var array<int, array> $teaching  the teacher's class-subjects this year, keyed by id
 * @var list<array> $gradeTypes      GradeType::forAssignments()
 * @var list<array> $files           the assignment's files (editing)
 * @var list<int> $removing          files ticked for removal before an error
 * @var bool $filesLost              files were chosen, but the form had errors
 */

use App\Services\AssignmentForm;
use App\Services\Assignments;
use App\Services\FileStorage;
use App\Support\Format;

$editing = $assignment !== null;
$published = $editing && $assignment['status'] === 'published';
$action = $editing ? '/mesimdhenesi/detyrat/' . $assignment['id'] . '/ndrysho' : '/mesimdhenesi/detyrat/krijo';
$back = $editing ? '/mesimdhenesi/detyrat/' . $assignment['id'] : '/mesimdhenesi/detyrat';
$label = static fn (array $cs): string => Format::classLabel((int) $cs['grade_level'], (int) $cs['section']) . ' · ' . $cs['subject_name'];
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/mesimdhenesi/detyrat')) ?>">Detyrat</a></li>
                <?php if ($editing): ?><li><a href="<?= e(url($back)) ?>"><?= e($assignment['title']) ?></a></li><?php endif; ?>
                <li aria-current="page"><?= $editing ? 'Ndrysho' : 'Detyrë e re' ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= $editing ? 'Ndrysho detyrën' : 'Detyrë e re' ?></h1>
        <p class="lead">
            <?= $published
                ? 'Detyra është e publikuar: nxënësit e shohin çdo ndryshim menjëherë.'
                : 'Ruajeni si skicë për ta përfunduar më vonë, ose publikojeni që ta shohin nxënësit e klasës.' ?>
        </p>
    </div>
</header>

<?php if ($teaching === [] && !$editing): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk ju është caktuar asnjë klasë.</h2>
        <p class="empty__text">Detyrat u jepen klasave ku jepni mësim. Ato shfaqen sapo administrata t’jua caktojë.</p>
    </div>
<?php else: ?>
    <?php if ($errors !== []): ?>
        <div class="alert alert--danger admin-note" role="alert">
            <?= icon('alert') ?>
            <p class="alert__body">
                Formulari ka <?= e(count($errors)) ?> <?= count($errors) === 1 ? 'gabim' : 'gabime' ?>. Shikoni fushat e shënuara më poshtë.
                <?php if ($filesLost): ?>Skedarët nuk u ruajtën: zgjidhini përsëri para se ta dërgoni.<?php endif; ?>
            </p>
        </div>
    <?php endif; ?>

    <form class="card form account-form" method="post" action="<?= e(url($action)) ?>" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <?php /* Enter in a field saves; it never publishes by accident (the first submit button is the default one) */ ?>
        <button class="visually-hidden" type="submit" name="veprimi" value="<?= $published ? 'ruaj' : 'skice' ?>" tabindex="-1" aria-hidden="true">Ruaj</button>

        <fieldset class="form-section">
            <legend class="form-section__title">Detyra</legend>
            <div class="form-grid form-grid--2">
                <div class="field">
                    <?php if ($published): ?>
                        <span class="field__label">Klasa dhe lënda</span>
                        <input class="input" value="<?= e(Assignments::where($assignment)) ?>" readonly aria-label="Klasa dhe lënda" aria-describedby="class-hint">
                        <p class="field__hint" id="class-hint">Një detyrë e publikuar mbetet te klasa e saj.</p>
                    <?php else: ?>
                        <label class="field__label" for="class_subject_id">Klasa dhe lënda<span class="field__required" aria-hidden="true">*</span></label>
                        <select class="select" id="class_subject_id" name="class_subject_id" required<?= field_invalid($errors, 'class_subject_id') ?>>
                            <option value="">Zgjidhni…</option>
                            <?php foreach ($teaching as $item): ?>
                                <option value="<?= e($item['id']) ?>"<?= (string) $item['id'] === $values['class_subject_id'] ? ' selected' : '' ?>><?= e($label($item)) ?></option>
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
            </div>

            <div class="field">
                <label class="field__label" for="title">Titulli<span class="field__required" aria-hidden="true">*</span></label>
                <input class="input" id="title" name="title" value="<?= e($values['title']) ?>" maxlength="200" required autocomplete="off"
                       <?= field_invalid($errors, 'title') ?>>
                <?= field_error($errors, 'title') ?>
            </div>

            <div class="field">
                <label class="field__label" for="description">Përshkrimi<span class="field__required" aria-hidden="true">*</span></label>
                <textarea class="textarea" id="description" name="description" rows="7" maxlength="<?= e(AssignmentForm::TEXT_MAX) ?>" required
                          <?= field_invalid($errors, 'description', 'description-hint') ?: ' aria-describedby="description-hint"' ?>><?= e($values['description']) ?></textarea>
                <p class="field__hint" id="description-hint">Çfarë duhet të bëjnë nxënësit. Një rresht bosh fillon paragraf të ri; adresat https://… bëhen lidhje.</p>
                <?= field_error($errors, 'description') ?>
            </div>

            <div class="field">
                <label class="field__label" for="instructions">Udhëzimet</label>
                <textarea class="textarea" id="instructions" name="instructions" rows="4" maxlength="<?= e(AssignmentForm::TEXT_MAX) ?>"
                          <?= field_invalid($errors, 'instructions', 'instructions-hint') ?: ' aria-describedby="instructions-hint"' ?>><?= e($values['instructions']) ?></textarea>
                <p class="field__hint" id="instructions-hint">P.sh. si ta dorëzojnë, sa faqe, në çfarë formati. Opsionale.</p>
                <?= field_error($errors, 'instructions') ?>
            </div>
        </fieldset>

        <fieldset class="form-section">
            <legend class="form-section__title">Afati dhe vlerësimi</legend>
            <div class="form-grid form-grid--3">
                <div class="field">
                    <label class="field__label" for="due_date">Afati<span class="field__required" aria-hidden="true">*</span></label>
                    <input class="input" id="due_date" name="due_date" type="date" value="<?= e($values['due_date']) ?>" required
                           <?= field_invalid($errors, 'due_date') ?>>
                    <?= field_error($errors, 'due_date') ?>
                </div>
                <div class="field">
                    <label class="field__label" for="due_time">Ora<span class="field__required" aria-hidden="true">*</span></label>
                    <input class="input input--short num" id="due_time" name="due_time" value="<?= e($values['due_time']) ?>" required
                           inputmode="numeric" maxlength="5" placeholder="23:59" autocomplete="off"
                           <?= field_invalid($errors, 'due_time', 'due_time-hint') ?: ' aria-describedby="due_time-hint"' ?>>
                    <p class="field__hint" id="due_time-hint">Në formatin 24-orësh, zakonisht 23:59.</p>
                    <?= field_error($errors, 'due_time') ?>
                </div>
                <div class="field">
                    <label class="field__label" for="max_points">Pikët</label>
                    <input class="input input--short" id="max_points" name="max_points" value="<?= e($values['max_points']) ?>" inputmode="decimal" maxlength="7" autocomplete="off"
                           <?= field_invalid($errors, 'max_points', 'max_points-hint') ?: ' aria-describedby="max_points-hint"' ?>>
                    <p class="field__hint" id="max_points-hint">Nëse e vlerësoni me pikë, p.sh. 20. Nota mbetet 1–5.</p>
                    <?= field_error($errors, 'max_points') ?>
                </div>
            </div>
            <div>
                <label class="check"><input type="checkbox" name="allow_late" value="1"<?= $values['allow_late'] === '1' ? ' checked' : '' ?> aria-describedby="allow_late-hint"> Prano dorëzime edhe pas afatit</label>
                <p class="field__hint" id="allow_late-hint">Dorëzimet pas afatit shënohen “Me vonesë”.</p>
            </div>
        </fieldset>

        <fieldset class="form-section">
            <legend class="form-section__title">Materialet</legend>
            <?php if ($files !== []): ?>
                <ul class="file-list" role="list">
                    <?php foreach ($files as $file): ?>
                        <li>
                            <div class="file-list__item">
                                <?= icon('file') ?>
                                <a class="file-list__name" href="<?= e(url('/skedari/detyre/' . $file['id'])) ?>" download><?= e($file['original_name']) ?></a>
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
                'maxFiles' => max(0, FileStorage::MAX_FILES - count($files) + count($removing)),
                'errors'   => $errors,
            ]) ?>
        </fieldset>

        <div class="form-actions">
            <?php if ($published): ?>
                <button class="btn btn--primary" type="submit" name="veprimi" value="ruaj">Ruaj ndryshimet</button>
            <?php else: ?>
                <button class="btn btn--primary" type="submit" name="veprimi" value="publiko"><?= icon('check') ?>Publiko detyrën</button>
                <button class="btn btn--secondary" type="submit" name="veprimi" value="skice">Ruaj si skicë</button>
            <?php endif; ?>
            <a class="btn btn--quiet" href="<?= e(url($back)) ?>">Anulo</a>
        </div>
    </form>
<?php endif; ?>
