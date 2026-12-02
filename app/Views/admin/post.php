<?php
/**
 * One news post as it will read on the school's site, with where it stands
 * (a draft, published, in "Në fokus") and what can be done with it.
 *
 * @var array $post  Post::find()
 */

use App\Support\Format;

$id = (int) $post['id'];
$published = $post['status'] === 'published';
$featured = (int) $post['is_featured'] === 1;
?>
<header class="page-header page-header--tight">
    <nav class="breadcrumbs" aria-label="Gjurma">
        <ol>
            <li><a href="<?= e(url('/admin/lajmet')) ?>">Lajmet</a></li>
            <li aria-current="page"><?= $published ? 'Lajmi' : 'Skica' ?></li>
        </ol>
    </nav>
</header>

<div class="detail-layout">
    <div class="detail-main">
        <div class="card post-preview">
            <p class="post-preview__note">
                <?= icon('eye', 'icon--sm') ?>
                <?= $published ? 'Kështu shfaqet lajmi në faqen e shkollës.' : 'Parapamja: kështu do të shfaqet lajmi sapo ta publikoni.' ?>
            </p>
            <?= partial('partials/article', ['post' => $post]) ?>
        </div>
    </div>

    <aside class="detail-side">
        <section class="card" aria-labelledby="state-title">
            <h2 class="card__title" id="state-title">Gjendja</h2>
            <p class="cluster cluster--tight post-state">
                <?php if ($published): ?>
                    <span class="badge badge--success">E publikuar</span>
                <?php else: ?>
                    <span class="badge badge--warning">Skicë</span>
                <?php endif; ?>
                <?php if ($featured): ?><span class="badge badge--info">Në fokus</span><?php endif; ?>
            </p>
            <dl class="details">
                <?php if ($post['published_at'] !== null): ?>
                    <div><dt><?= $published ? 'Publikuar' : 'Publikuar më parë' ?></dt><dd><?= e(Format::date($post['published_at'], 'datetime')) ?></dd></div>
                <?php endif; ?>
                <div><dt>Shkruar</dt><dd><?= e(Format::date($post['created_at'], 'datetime')) ?><?= $post['author_first_name'] !== null ? ', nga ' . e($post['author_first_name'] . ' ' . $post['author_last_name']) : '' ?></dd></div>
                <?php if ($post['updated_at'] !== null): ?>
                    <div><dt>Ndryshuar</dt><dd><?= e(Format::date($post['updated_at'], 'datetime')) ?></dd></div>
                <?php endif; ?>
                <div><dt>Adresa</dt><dd class="post-address">/lajme/<?= e($post['slug']) ?></dd></div>
            </dl>
            <?php if (!$published): ?>
                <p class="meta detail-side__note post-state__note">
                    <?= $post['published_at'] === null
                        ? 'Nuk shfaqet në faqen e shkollës derisa ta publikoni. Adresa ndjek titullin deri atëherë.'
                        : 'Nuk shfaqet në faqen e shkollës. Kur ta publikoni përsëri, mban adresën dhe datën e parë.' ?>
                </p>
            <?php endif; ?>
            <div class="detail-actions">
                <?php if ($published): ?>
                    <a class="btn btn--secondary" href="<?= e(url('/admin/lajmet/' . $id . '/ndrysho')) ?>"><?= icon('pencil') ?>Ndrysho</a>
                    <form method="post" action="<?= e(url('/admin/lajmet/' . $id . '/skice')) ?>"
                          data-confirm="Të hiqet lajmi nga faqja e shkollës?"
                          data-confirm-text="Kthehet në skicë: nuk e sheh më askush jashtë administratës, derisa ta publikoni përsëri."
                          data-confirm-button="Kthe në skicë">
                        <?= csrf_field() ?>
                        <button class="btn btn--quiet" type="submit">Kthe në skicë</button>
                    </form>
                <?php else: ?>
                    <form method="post" action="<?= e(url('/admin/lajmet/' . $id . '/publiko')) ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn--primary" type="submit"><?= icon('check') ?>Publiko</button>
                    </form>
                    <a class="btn btn--secondary" href="<?= e(url('/admin/lajmet/' . $id . '/ndrysho')) ?>"><?= icon('pencil') ?>Ndrysho</a>
                <?php endif; ?>
            </div>
        </section>

        <section class="card" aria-labelledby="delete-title">
            <h2 class="card__title" id="delete-title">Fshij lajmin</h2>
            <p class="meta account-side__text">Lajmi dhe fotografia e tij fshihen përgjithmonë. <?= $published ? 'Nëse vetëm nuk duhet të shfaqet më, mjafton “Kthe në skicë”.' : '' ?></p>
            <form method="post" action="<?= e(url('/admin/lajmet/' . $id . '/fshij')) ?>"
                  data-confirm="Të fshihet lajmi “<?= e($post['title']) ?>”?"
                  data-confirm-text="Lajmi dhe fotografia e tij fshihen. Fshirja nuk kthehet mbrapsht."
                  data-confirm-button="Fshij lajmin">
                <?= csrf_field() ?>
                <button class="btn btn--quiet btn--block account-side__danger" type="submit"><?= icon('trash') ?>Fshij lajmin</button>
            </form>
        </section>
    </aside>
</div>
