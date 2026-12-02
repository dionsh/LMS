<?php
/**
 * Writing an announcement, or changing one — the administrator's and the
 * teacher's form. The administrator chooses for whom it is; a teacher writes
 * to one of their classes.
 *
 * @var array|null $announcement Announcement::find(), null when writing a new one
 * @var array $values @var array $errors
 * @var string $base             '/admin/njoftimet' or '/mesimdhenesi/njoftimet'
 * @var string $createPath       where a new one is posted
 * @var list<string> $audiences  who this author may write to (a teacher: ['class'])
 * @var array $classes           grouped options: ['X' => [['id' => 7, 'label' => 'X-1'], …], …]
 */

use App\Services\AnnouncementForm;
use App\Services\Announcements;
use App\Support\Clock;
use App\Support\Format;
use App\Support\Labels;

$editing = $announcement !== null;
$action = $editing ? $base . '/' . $announcement['id'] . '/ndrysho' : $createPath;
$chooses = count($audiences) > 1;
$now = Clock::now();
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url($base)) ?>">Njoftimet</a></li>
                <li aria-current="page"><?= $editing ? 'Ndrysho' : 'Njoftim i ri' ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= $editing ? 'Ndrysho njoftimin' : 'Njoftim i ri' ?></h1>
        <p class="lead">
            <?php if ($editing): ?>
                Ndryshimet shfaqen menjëherë te të gjithë ata për të cilët është njoftimi.
            <?php elseif ($chooses): ?>
                Njoftimi shfaqet menjëherë te faqja “Njoftimet” e atyre për të cilët është.
            <?php else: ?>
                Nxënësit e klasës e shohin menjëherë te faqja e tyre “Njoftimet”.
            <?php endif; ?>
        </p>
    </div>
</header>

<?php if (!$chooses && $classes === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk ju është caktuar asnjë klasë.</h2>
        <p class="empty__text">Njoftimet u shkruhen klasave ku jepni mësim ose ku jeni kujdestar. Mund t’i shkruani sapo administrata t’jua caktojë.</p>
    </div>
<?php else: ?>
    <?php if ($errors !== []): ?>
        <div class="alert alert--danger admin-note" role="alert">
            <?= icon('alert') ?>
            <p class="alert__body">Formulari ka <?= e(count($errors)) ?> <?= count($errors) === 1 ? 'gabim' : 'gabime' ?>. Shikoni fushat e shënuara më poshtë.</p>
        </div>
    <?php endif; ?>

    <div class="account-layout">
        <form class="card form account-form" method="post" action="<?= e(url($action)) ?>" novalidate>
            <?= csrf_field() ?>

            <fieldset class="form-section">
                <legend class="form-section__title">Njoftimi</legend>
                <div class="field">
                    <label class="field__label" for="title">Titulli<span class="field__required" aria-hidden="true">*</span></label>
                    <input class="input" id="title" name="title" value="<?= e($values['title']) ?>" maxlength="<?= e(AnnouncementForm::TITLE_MAX) ?>" required autocomplete="off"
                           placeholder="P.sh. Mbledhja e prindërve të enjten"<?= field_invalid($errors, 'title') ?>>
                    <?= field_error($errors, 'title') ?>
                </div>
                <div class="field">
                    <label class="field__label" for="body">Teksti<span class="field__required" aria-hidden="true">*</span></label>
                    <textarea class="textarea" id="body" name="body" rows="8" maxlength="<?= e(AnnouncementForm::BODY_MAX) ?>" required
                              <?= field_invalid($errors, 'body', 'body-hint') ?: ' aria-describedby="body-hint"' ?>><?= e($values['body']) ?></textarea>
                    <p class="field__hint" id="body-hint">Një rresht bosh fillon paragraf të ri. Adresat e internetit (https://…) bëhen lidhje.</p>
                    <?= field_error($errors, 'body') ?>
                </div>
            </fieldset>

            <fieldset class="form-section">
                <legend class="form-section__title">Për kë është</legend>
                <?php if ($chooses): ?>
                    <fieldset class="field">
                        <legend class="visually-hidden">Për kë është njoftimi</legend>
                        <div class="cluster">
                            <?php foreach ($audiences as $audience): ?>
                                <label class="check"><input type="radio" name="audience" value="<?= e($audience) ?>"<?= $values['audience'] === $audience ? ' checked' : '' ?>> <?= e(Labels::AUDIENCES[$audience]) ?></label>
                            <?php endforeach; ?>
                        </div>
                        <?= field_error($errors, 'audience') ?>
                    </fieldset>
                <?php else: ?>
                    <input type="hidden" name="audience" value="class">
                <?php endif; ?>

                <div class="field"<?= $chooses ? ' data-shown-for="audience" data-shown-value="class"' : '' ?>>
                    <label class="field__label" for="class_id">Klasa<span class="field__required" aria-hidden="true">*</span></label>
                    <select class="select" id="class_id" name="class_id"
                            <?= field_invalid($errors, 'class_id', 'class_id-hint') ?: ' aria-describedby="class_id-hint"' ?>>
                        <option value="">Zgjidhni…</option>
                        <?php foreach ($classes as $group => $options): ?>
                            <optgroup label="<?= e($group === 'Më parë' ? $group : 'Klasa ' . $group) ?>">
                                <?php foreach ($options as $option): ?>
                                    <option value="<?= e($option['id']) ?>"<?= (string) $option['id'] === $values['class_id'] ? ' selected' : '' ?>><?= e($option['label']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <p class="field__hint" id="class_id-hint">
                        <?= $chooses ? 'Vetëm kur njoftimi është për një klasë: e shohin nxënësit e saj dhe mësimdhënësit që japin mësim aty.'
                                     : 'E shohin nxënësit e klasës dhe mësimdhënësit e tjerë që japin mësim aty.' ?>
                    </p>
                    <?= field_error($errors, 'class_id') ?>
                </div>
            </fieldset>

            <fieldset class="form-section">
                <legend class="form-section__title">Shfaqja</legend>
                <div class="field">
                    <label class="field__label" for="expires_on">Shfaqet deri më</label>
                    <input class="input" id="expires_on" name="expires_on" type="date" value="<?= e($values['expires_on']) ?>" min="<?= e($now->format('Y-m-d')) ?>"
                           <?= field_invalid($errors, 'expires_on', 'expires_on-hint') ?: ' aria-describedby="expires_on-hint"' ?>>
                    <p class="field__hint" id="expires_on-hint">Pas kësaj dite njoftimi nuk shfaqet më. Lëreni bosh që të shfaqet derisa ta fshini. Opsionale.</p>
                    <?= field_error($errors, 'expires_on') ?>
                </div>
                <label class="check"><input type="checkbox" name="is_pinned" value="1"<?= $values['is_pinned'] === '1' ? ' checked' : '' ?>> Fiksoje në krye të njoftimeve</label>
            </fieldset>

            <div class="form-actions">
                <button class="btn btn--primary" type="submit"><?= $editing ? icon('check') . 'Ruaj ndryshimet' : icon('megaphone') . 'Publiko njoftimin' ?></button>
                <a class="btn btn--quiet" href="<?= e(url($base)) ?>"><?= $editing ? 'Kthehu te lista' : 'Anulo' ?></a>
            </div>
        </form>

        <?php if ($editing): ?>
            <aside class="account-side">
                <section class="card" aria-labelledby="about-title">
                    <h2 class="card__title" id="about-title">Publikuar</h2>
                    <p class="meta account-side__text">
                        <?= e(Format::date($announcement['published_at'], 'datetime')) ?><?php if ($announcement['author_first_name'] !== null): ?>,
                            nga <?= e(Format::personName($announcement['author_role'] === 'teacher' ? $announcement['author_title'] : null, $announcement['author_first_name'], $announcement['author_last_name'])) ?><?php endif; ?>.
                    </p>
                    <?php if ($announcement['updated_at'] !== null): ?>
                        <p class="meta account-side__text">Ndryshuar së fundi: <?= e(Format::date($announcement['updated_at'], 'datetime')) ?>.</p>
                    <?php endif; ?>
                    <?php if (Announcements::hasExpired($announcement, $now->format('Y-m-d H:i:s'))): ?>
                        <p class="meta account-side__text"><span class="badge badge--warning">Ka skaduar</span> Nuk shfaqet më. Zgjidhni një ditë tjetër, ose lëreni bosh, që të shfaqet përsëri.</p>
                    <?php endif; ?>
                </section>

                <section class="card" aria-labelledby="delete-title">
                    <h2 class="card__title" id="delete-title">Fshij njoftimin</h2>
                    <p class="meta account-side__text">Askush nuk do ta shohë më. Nëse vetëm nuk duhet të shfaqet më, mjafton një ditë te “Shfaqet deri më”.</p>
                    <form method="post" action="<?= e(url($base . '/' . $announcement['id'] . '/fshij')) ?>"
                          data-confirm="Të fshihet njoftimi “<?= e($announcement['title']) ?>”?"
                          data-confirm-text="Askush nuk do ta shohë më. Fshirja nuk kthehet mbrapsht."
                          data-confirm-button="Fshij njoftimin">
                        <?= csrf_field() ?>
                        <button class="btn btn--quiet btn--block account-side__danger" type="submit"><?= icon('trash') ?>Fshij njoftimin</button>
                    </form>
                </section>
            </aside>
        <?php endif; ?>
    </div>
<?php endif; ?>
