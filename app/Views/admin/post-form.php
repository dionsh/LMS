<?php
/**
 * Writing a news post, or changing one (W6): title, section, summary, the
 * text in a small markup, the cover photo with its caption, "Në fokus".
 * A new post or a draft is saved as a draft or published at once; Enter in a
 * field only ever saves (it never publishes by accident).
 *
 * @var array|null $post        Post::find(), null when writing a new one
 * @var array $values @var array $errors
 * @var list<array> $categories PostCategory::all()
 * @var bool $coverLost         a photo was chosen but the form had errors: it has to be chosen again
 */

use App\Services\CoverImages;
use App\Services\PostForm;
use App\Services\Slugger;

$editing = $post !== null;
$published = $editing && $post['status'] === 'published';
$action = $editing ? '/admin/lajmet/' . $post['id'] . '/ndrysho' : '/admin/lajmet/shto';
$cover = $editing ? CoverImages::url($post['cover_image']) : null;
// The address: fixed once the post has been published, else it follows the title
$slugFixed = $editing && $post['published_at'] !== null;
$address = $slugFixed ? (string) $post['slug'] : (Slugger::slug($values['title']) ?: 'lajm');
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/admin/lajmet')) ?>">Lajmet</a></li>
                <?php if ($editing): ?><li><a href="<?= e(url('/admin/lajmet/' . $post['id'])) ?>"><?= $published ? 'Lajmi' : 'Skica' ?></a></li><?php endif; ?>
                <li aria-current="page"><?= $editing ? 'Ndrysho' : 'Lajm i ri' ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= $editing ? 'Ndrysho lajmin' : 'Lajm i ri' ?></h1>
        <p class="lead">
            <?= $published
                ? 'Ndryshimet shfaqen menjëherë në faqen e shkollës.'
                : 'Ruajeni si skicë sa të jetë gati; e shihni si do të duket para se ta publikoni.' ?>
        </p>
    </div>
</header>

<?php if ($errors !== []): ?>
    <div class="alert alert--danger admin-note" role="alert">
        <?= icon('alert') ?>
        <p class="alert__body">Formulari ka <?= e(count($errors)) ?> <?= count($errors) === 1 ? 'gabim' : 'gabime' ?>. Shikoni fushat e shënuara më poshtë.<?= $coverLost ? ' Fotografinë e zgjedhur duhet ta zgjidhni përsëri.' : '' ?></p>
    </div>
<?php endif; ?>

<?php if ($categories === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <h2 class="empty__title">Ende nuk ka kategori lajmesh.</h2>
        <p class="empty__text">Çdo lajm i përket një kategorie (p.sh. Lajme, Arritje). Shtoni të paktën një.</p>
        <a class="btn btn--primary" href="<?= e(url('/admin/kategorite')) ?>"><?= icon('plus') ?>Shto kategori</a>
    </div>
<?php else: ?>
    <div class="account-layout">
        <form class="card form account-form" method="post" action="<?= e(url($action)) ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <?php // Enter in a field saves; it never publishes ?>
            <button class="visually-hidden" type="submit" name="veprimi" value="ruaj" tabindex="-1" aria-hidden="true">Ruaj</button>

            <fieldset class="form-section">
                <legend class="form-section__title">Lajmi</legend>
                <div class="field">
                    <label class="field__label" for="title">Titulli<span class="field__required" aria-hidden="true">*</span></label>
                    <input class="input" id="title" name="title" value="<?= e($values['title']) ?>" maxlength="<?= e(PostForm::TITLE_MAX) ?>" required autocomplete="off"
                           placeholder="P.sh. Dy nxënës fitojnë Hackathonin Kombëtar"
                           <?= field_invalid($errors, 'title', 'title-hint') ?: ' aria-describedby="title-hint"' ?>>
                    <p class="field__hint" id="title-hint">
                        <?php if (!$slugFixed && $values['title'] === ''): ?>
                            Adresa e lajmit në faqen e shkollës krijohet nga titulli, p.sh. <span class="post-address">/lajme/dy-nxenes-fitojne-hackathonin-kombetar</span>.
                        <?php else: ?>
                            Adresa e lajmit: <span class="post-address">/lajme/<?= e($address) ?></span><?= $slugFixed ? '' : ' — ndjek titullin derisa lajmi të publikohet.' ?>
                        <?php endif; ?>
                    </p>
                    <?= field_error($errors, 'title') ?>
                </div>
                <div class="field">
                    <label class="field__label" for="category_id">Kategoria<span class="field__required" aria-hidden="true">*</span></label>
                    <select class="select" id="category_id" name="category_id"<?= field_invalid($errors, 'category_id') ?>>
                        <option value="">Zgjidhni…</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= e($category['id']) ?>"<?= (string) $category['id'] === $values['category_id'] ? ' selected' : '' ?>><?= e($category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'category_id') ?>
                </div>
                <div class="field">
                    <label class="field__label" for="excerpt">Përmbledhja</label>
                    <textarea class="textarea textarea--short" id="excerpt" name="excerpt" rows="3" maxlength="<?= e(PostForm::EXCERPT_MAX) ?>"
                              <?= field_invalid($errors, 'excerpt', 'excerpt-hint') ?: ' aria-describedby="excerpt-hint"' ?>><?= e($values['excerpt']) ?></textarea>
                    <p class="field__hint" id="excerpt-hint">Një a dy fjali që shfaqen nën titull dhe në listat e lajmeve. Opsionale: pa të merret fillimi i tekstit.</p>
                    <?= field_error($errors, 'excerpt') ?>
                </div>
                <div class="field">
                    <label class="field__label" for="body">Teksti<span class="field__required" aria-hidden="true">*</span></label>
                    <textarea class="textarea post-body" id="body" name="body" rows="16" maxlength="<?= e(PostForm::BODY_MAX) ?>" required
                              <?= field_invalid($errors, 'body', 'body-hint') ?: ' aria-describedby="body-hint"' ?>><?= e($values['body']) ?></textarea>
                    <p class="field__hint" id="body-hint">Një rresht bosh fillon paragraf të ri. HTML nuk lejohet: shenjat shfaqen ashtu siç janë shkruar.</p>
                    <?= field_error($errors, 'body') ?>
                    <details class="markup-help">
                        <summary>Si shkruhet teksti</summary>
                        <dl class="markup-help__list">
                            <div><dt>Një rresht bosh</dt><dd>fillon paragraf të ri</dd></div>
                            <div><dt>## Nëntitull</dt><dd>nëntitull; ### për një më të vogël</dd></div>
                            <div><dt>**fjalë**</dt><dd><strong>e theksuar</strong></dd></div>
                            <div><dt>*fjalë*</dt><dd><em>e pjerrët</em></dd></div>
                            <div><dt>- pikë</dt><dd>listë me pika; 1. për listë me numra</dd></div>
                            <div><dt>&gt; citim</dt><dd>citim i veçuar</dd></div>
                            <div><dt>[teksti](https://…)</dt><dd>lidhje; edhe një adresë https://… e vetme bëhet lidhje</dd></div>
                        </dl>
                    </details>
                </div>
            </fieldset>

            <fieldset class="form-section">
                <legend class="form-section__title">Fotografia</legend>
                <?php if ($cover !== null): ?>
                    <figure class="post-cover-current">
                        <img src="<?= e($cover) ?>" alt="Fotografia e tanishme e lajmit" loading="lazy">
                        <figcaption class="meta">Fotografia e tanishme. Zgjidhni një tjetër për ta zëvendësuar.</figcaption>
                    </figure>
                    <label class="check"><input type="checkbox" name="remove_cover" value="1"<?= $values['remove_cover'] === '1' ? ' checked' : '' ?>> Hiqe fotografinë</label>
                <?php endif; ?>
                <div class="field">
                    <label class="file-drop" for="cover" data-file-drop>
                        <?= icon('upload') ?>
                        <strong><?= $cover !== null ? 'Zgjidhni një fotografi tjetër' : 'Zgjidhni fotografinë' ?></strong>
                        <span class="meta"><span data-drop-hint hidden>ose tërhiqeni këtu · </span>JPG, PNG ose WebP · deri në <?= e(CoverImages::MAX_MB) ?> MB · të paktën 400 piksel e gjerë</span>
                        <input class="visually-hidden" id="cover" name="cover" type="file" accept="<?= e(CoverImages::accept()) ?>"
                               data-max-files="1" data-max-bytes="<?= e(CoverImages::MAX_MB * 1024 * 1024) ?>"<?= field_invalid($errors, 'cover') ?>>
                    </label>
                    <ul class="file-list file-list--chosen" role="list" data-file-list aria-live="polite" hidden></ul>
                    <?= field_error($errors, 'cover') ?>
                </div>
                <div class="field">
                    <label class="field__label" for="cover_caption">Përshkrimi i fotografisë</label>
                    <input class="input" id="cover_caption" name="cover_caption" value="<?= e($values['cover_caption']) ?>" maxlength="<?= e(PostForm::CAPTION_MAX) ?>" autocomplete="off"
                           placeholder="P.sh. Ekipi i shkollës pas çmimit, Prishtinë"
                           <?= field_invalid($errors, 'cover_caption', 'caption-hint') ?: ' aria-describedby="caption-hint"' ?>>
                    <p class="field__hint" id="caption-hint">Shfaqet nën fotografi. Opsionale.</p>
                    <?= field_error($errors, 'cover_caption') ?>
                </div>
            </fieldset>

            <fieldset class="form-section">
                <legend class="form-section__title">Shfaqja</legend>
                <label class="check"><input type="checkbox" name="is_featured" value="1"<?= $values['is_featured'] === '1' ? ' checked' : '' ?>> Në fokus: në krye të faqes së parë të shkollës</label>
            </fieldset>

            <div class="form-actions">
                <?php if ($published): ?>
                    <button class="btn btn--primary" type="submit" name="veprimi" value="ruaj"><?= icon('check') ?>Ruaj ndryshimet</button>
                <?php else: ?>
                    <button class="btn btn--primary" type="submit" name="veprimi" value="publiko"><?= icon('check') ?>Publiko lajmin</button>
                    <button class="btn btn--secondary" type="submit" name="veprimi" value="ruaj"><?= $editing ? 'Ruaj skicën' : 'Ruaj si skicë' ?></button>
                <?php endif; ?>
                <a class="btn btn--quiet" href="<?= e(url($editing ? '/admin/lajmet/' . $post['id'] : '/admin/lajmet')) ?>">Anulo</a>
            </div>
        </form>

        <aside class="account-side">
            <section class="card" aria-labelledby="about-title">
                <h2 class="card__title" id="about-title"><?= $published ? 'I publikuar' : ($editing ? 'Skicë' : 'Para se ta publikoni') ?></h2>
                <p class="meta account-side__text">
                    <?php if ($published): ?>
                        Lajmi është në faqen e shkollës. Adresa e tij mbetet e njëjtë edhe kur ndryshoni titullin, që lidhjet drejt tij të mos prishen.
                    <?php else: ?>
                        Skicat i shihni vetëm ju dhe administratorët e tjerë. Pas ruajtjes e shihni lajmin ashtu siç do të shfaqet, dhe e publikoni kur të jetë gati.
                    <?php endif; ?>
                </p>
                <p class="meta account-side__text">Një fotografi e gjerë (p.sh. 1600 × 900) duket më mirë si kopertinë. Fotografia shfaqet publikisht sapo lajmi të publikohet.</p>
            </section>
        </aside>
    </div>
<?php endif; ?>
