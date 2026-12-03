<?php
/**
 * One message from the contact form: who wrote it, when, the text; answer it
 * by e-mail, mark it as unread again, or delete it.
 *
 * @var array $message  ContactMessage::find()
 */

use App\Support\Format;
use App\Support\PlainText;

$reply = 'mailto:' . str_replace('%40', '@', rawurlencode((string) $message['email'])) . '?subject=' . rawurlencode('Re: ' . $message['subject']);
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/admin/mesazhet')) ?>">Mesazhet</a></li>
                <li aria-current="page">Mesazhi</li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= e($message['subject']) ?></h1>
        <p class="lead"><?= e($message['name']) ?> · <?= e(Format::date($message['created_at'], 'datetime')) ?></p>
    </div>
</header>

<div class="detail-layout">
    <article class="card detail-main" aria-label="Teksti i mesazhit">
        <div class="text-body"><?= PlainText::toHtml($message['message']) ?></div>
    </article>

    <aside class="detail-side">
        <section class="card" aria-labelledby="sender-title">
            <h2 class="card__title" id="sender-title">Dërguesi</h2>
            <dl class="details details--stacked">
                <div><dt>Emri</dt><dd><?= e($message['name']) ?></dd></div>
                <div><dt>Email-i</dt><dd><?= e($message['email']) ?></dd></div>
                <div><dt>Dërguar</dt><dd><?= e(Format::date($message['created_at'], 'datetime')) ?></dd></div>
                <?php if ($message['read_at'] !== null): ?><div><dt>Lexuar</dt><dd><?= e(Format::date($message['read_at'], 'datetime')) ?></dd></div><?php endif; ?>
            </dl>
            <div class="detail-actions message-actions">
                <a class="btn btn--primary" href="<?= e($reply) ?>"><?= icon('mail') ?>Përgjigju me email</a>
                <form method="post" action="<?= e(url('/admin/mesazhet/' . $message['id'] . '/palexuar')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn--quiet" type="submit">Shëno si të palexuar</button>
                </form>
            </div>
        </section>

        <section class="card" aria-labelledby="delete-title">
            <h2 class="card__title" id="delete-title">Fshij mesazhin</h2>
            <p class="meta account-side__text">Mesazhi fshihet përgjithmonë nga kutia.</p>
            <form method="post" action="<?= e(url('/admin/mesazhet/' . $message['id'] . '/fshij')) ?>"
                  data-confirm="Të fshihet mesazhi “<?= e($message['subject']) ?>”?" data-confirm-text="Fshirja nuk kthehet mbrapsht." data-confirm-button="Fshij mesazhin">
                <?= csrf_field() ?>
                <button class="btn btn--quiet btn--block account-side__danger" type="submit"><?= icon('trash') ?>Fshij mesazhin</button>
            </form>
        </section>
    </aside>
</div>
