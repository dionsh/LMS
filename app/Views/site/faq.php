<?php
/**
 * Pyetje të shpeshta: the questions the school answers most often, in its
 * order, each opening to its answer (works without JavaScript).
 *
 * @var list<array> $faqs  Faq::published()
 */

use App\Support\PlainText;
?>
<section class="page-intro">
    <div class="container">
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/')) ?>">Ballina</a></li>
                <li aria-current="page">Pyetje të shpeshta</li>
            </ol>
        </nav>
        <h1 class="page-intro__title">Pyetje të shpeshta</h1>
        <p class="lead">Përgjigje për pyetjet që na bëjnë më shpesh nxënësit dhe prindërit.</p>
    </div>
</section>

<section class="section section--follow">
    <div class="container container--narrow">
        <?php if ($faqs === []): ?>
            <div class="empty">
                <div class="empty__mark motif" aria-hidden="true"></div>
                <h2 class="empty__title">Ende nuk ka pyetje të publikuara.</h2>
                <p class="empty__text">Për çdo pyetje, na shkruani: administrata e shkollës ju përgjigjet.</p>
                <a class="link-arrow" href="<?= e(url('/kontakti')) ?>">Na shkruani <?= icon('arrow-right') ?></a>
            </div>
        <?php else: ?>
            <h2 class="visually-hidden">Pyetjet</h2>
            <div class="faq">
                <?php foreach ($faqs as $faq): ?>
                    <details class="faq__item" id="pyetja-<?= e($faq['id']) ?>">
                        <summary class="faq__question"><?= e($faq['question']) ?></summary>
                        <div class="faq__answer text-body"><?= PlainText::toHtml($faq['answer']) ?></div>
                    </details>
                <?php endforeach; ?>
            </div>
            <p class="faq__more">Nuk e gjetët përgjigjen? <a href="<?= e(url('/kontakti')) ?>">Na shkruani</a>.</p>
        <?php endif; ?>
    </div>
</section>
