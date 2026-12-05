<?php
/**
 * Ballina (ARCHITECTURE §11.6), read like a magazine cover: the school's
 * statement over its photograph (always behind the dark overlay, §14.7), the
 * story "Në fokus", the latest news, the school in numbers, its programmes,
 * its achievements, the principal's word and the way into the portal. A part
 * with nothing to show is left out; nothing is invented.
 *
 * @var array|null  $featured     Post::featured()
 * @var list<array> $latest       the newest published posts (without the featured one)
 * @var list<array> $achievements the newest of Arritje not shown above
 * @var array|null  $achievementsCategory
 * @var list<array{0: string, 1: string}> $numbers  SchoolFacts::numbers()
 * @var list<array> $programmes   SchoolFacts::programmes()
 * @var string      $city
 */

use App\Core\Auth;
use App\Services\CoverImages;
use App\Services\PostFormatter;
use App\Support\Format;
use App\Support\PlainText;

$schoolName = setting('school_name', 'Gjimnazi “Kuvendi i Arbërit”');
$grades = array_column($programmes, 'label');
$gradeList = count($grades) > 1 ? implode(', ', array_slice($grades, 0, -1)) . ' dhe ' . end($grades) : implode('', $grades);
$shiftCount = count(array_unique(array_merge(...array_map(static fn (array $p): array => $p['shift'] !== null ? explode(' dhe ', $p['shift']) : [], $programmes ?: [['shift' => null]]))));
$tagline = setting('school_tagline');
// The principal's name is for the school's own users: a visitor reads the word without it
$principal = Auth::check() ? setting('principal_name') : '';
$message = setting('principal_message');
?>
<section class="hero">
    <div class="hero__media"><img src="<?= e(asset('img/school.jpg')) ?>" alt="" width="640" height="480"></div>
    <div class="hero__lines motif" aria-hidden="true"></div>
    <div class="container hero__content">
        <p class="kicker kicker--on-ink"><?= e($schoolName) ?><?= $city !== '' ? ' · ' . e($city) : '' ?></p>
        <h1 class="hero__title"><span class="visually-hidden"><?= e($schoolName) ?>: </span>Dija ndërtohet <span class="hero__accent">bashkë</span>.</h1>
        <p class="hero__lead">
            <?php if ($tagline !== ''): ?>
                <?= e($tagline) ?>
            <?php elseif ($gradeList !== ''): ?>
                Gjimnaz<?= $city !== '' ? ' në ' . e($city) : '' ?> me klasat <?= e($gradeList) ?><?= $shiftCount > 1 ? ', në dy ndërrime' : '' ?>.
            <?php endif; ?>
        </p>
        <div class="cluster">
            <a class="btn btn--primary btn--lg" href="<?= e(url('/lajme')) ?>">Lajmet e shkollës <?= icon('arrow-right') ?></a>
            <a class="btn btn--on-ink btn--lg" href="<?= e(url('/hyr')) ?>"><?= icon('user') ?>Portali mësimor</a>
        </div>
    </div>
</section>

<?php if ($featured !== null): ?>
    <?php
    $cover = CoverImages::url($featured['cover_image']);
    $quote = $featured['excerpt'] !== null && $featured['excerpt'] !== '' ? (string) $featured['excerpt'] : PostFormatter::excerpt($featured['body'], 220);
    $link = url('/lajme/' . $featured['slug']);
    ?>
    <section class="section feature" aria-labelledby="feature-title">
        <div class="container feature__inner" data-reveal>
            <div class="feature__media<?= $cover === null ? ' feature__media--placeholder' : '' ?>">
                <?php if ($cover !== null): ?><img src="<?= e($cover) ?>" alt="" loading="lazy"><?php endif; ?>
            </div>
            <div class="feature__body">
                <p class="kicker kicker--clay">Në fokus</p>
                <p class="meta feature__meta"><?= $featured['category_name'] !== null ? e($featured['category_name']) . ' · ' : '' ?><?= e(Format::date($featured['published_at'])) ?></p>
                <h2 class="feature__title" id="feature-title"><a href="<?= e($link) ?>"><?= e($featured['title']) ?></a></h2>
                <?php if ($quote !== ''): ?><p class="feature__quote"><?= e($quote) ?></p><?php endif; ?>
                <a class="link-arrow" href="<?= e($link) ?>">Lexo lajmin<span class="visually-hidden"> “<?= e($featured['title']) ?>”</span> <?= icon('arrow-right') ?></a>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($latest !== []): ?>
    <section class="section<?= $featured !== null ? ' section--follow' : '' ?>" aria-labelledby="latest-title">
        <div class="container">
            <header class="section-head">
                <h2 class="section-head__title" id="latest-title">Lajmet e fundit</h2>
                <a class="link-arrow" href="<?= e(url('/lajme')) ?>">Të gjitha lajmet <?= icon('arrow-right') ?></a>
            </header>
            <div class="stories">
                <?= partial('partials/story', ['post' => $latest[0], 'lead' => true]) ?>
                <?php if (count($latest) > 1): ?>
                    <div class="stories__side">
                        <?php foreach (array_slice($latest, 1) as $post): ?>
                            <?= partial('partials/story', ['post' => $post, 'summary' => false]) ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($numbers !== []): ?>
    <section class="section section--band" aria-labelledby="numbers-title">
        <div class="container">
            <header class="section-head section-head--plain">
                <h2 class="section-head__title" id="numbers-title">Shkolla në numra</h2>
                <a class="link-arrow" href="<?= e(url('/rreth-nesh')) ?>">Rreth nesh <?= icon('arrow-right') ?></a>
            </header>
            <dl class="numbers" data-reveal>
                <?php foreach ($numbers as [$label, $value]): ?>
                    <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </div>
    </section>
<?php endif; ?>

<?php if ($programmes !== []): ?>
    <section class="section" aria-labelledby="programmes-title">
        <div class="container">
            <header class="section-head section-head--plain">
                <h2 class="section-head__title" id="programmes-title">Programet</h2>
                <a class="link-arrow" href="<?= e(url('/programet')) ?>">Plani mësimor <?= icon('arrow-right') ?></a>
            </header>
            <ul class="programmes" role="list">
                <?php foreach ($programmes as $programme): ?>
                    <li class="programme" data-reveal>
                        <p class="programme__grade">Klasa <span><?= e($programme['label']) ?></span></p>
                        <p class="programme__meta">
                            <?= $programme['classes'] > 0 ? e($programme['classes']) . ' ' . ($programme['classes'] === 1 ? 'klasë' : 'klasa') . ($programme['shift'] !== null ? ', ' . e($programme['shift']) : '') : '' ?>
                        </p>
                        <p class="programme__hours"><?= e(count($programme['subjects'])) ?> lëndë · <?= e($programme['hours']) ?> orë në javë</p>
                        <p class="programme__subjects"><?= e(implode(' · ', array_column($programme['subjects'], 'name'))) ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>
<?php endif; ?>

<?php if ($achievements !== []): ?>
    <section class="section section--band" aria-labelledby="achievements-title">
        <div class="container">
            <header class="section-head">
                <h2 class="section-head__title" id="achievements-title">Arritjet</h2>
                <a class="link-arrow" href="<?= e(url('/lajme/kategoria/' . $achievementsCategory['slug'])) ?>">Të gjitha arritjet <?= icon('arrow-right') ?></a>
            </header>
            <div class="story-grid">
                <?php foreach ($achievements as $post): ?>
                    <?= partial('partials/story', ['post' => $post]) ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($message !== ''): ?>
    <section class="section" aria-labelledby="principal-title">
        <div class="container">
            <h2 class="visually-hidden" id="principal-title">Fjala e drejtorit</h2>
            <figure class="pull-quote" data-reveal>
                <blockquote class="pull-quote__text"><?= e(PlainText::excerpt($message, 320)) ?></blockquote>
                <figcaption class="pull-quote__by"><?= $principal !== '' ? e($principal) . ', drejtor i shkollës' : 'Drejtori i shkollës' ?></figcaption>
                <a class="link-arrow" href="<?= e(url('/rreth-nesh') . '#drejtori') ?>">Fjala e plotë <?= icon('arrow-right') ?></a>
            </figure>
        </div>
    </section>
<?php endif; ?>

<section class="portal-band" aria-labelledby="portal-title">
    <div class="portal-band__lines motif" aria-hidden="true"></div>
    <div class="container portal-band__inner" data-reveal>
        <div>
            <p class="kicker kicker--on-ink">Portali mësimor</p>
            <h2 class="portal-band__title" id="portal-title">Orari, detyrat, notat dhe njoftimet, në një vend.</h2>
            <p class="portal-band__text">Nxënësit dhe mësimdhënësit hyjnë me llogarinë që ua jep shkolla.</p>
        </div>
        <a class="btn btn--on-ink btn--lg" href="<?= e(url('/hyr')) ?>">Hyr në portal <?= icon('arrow-right') ?></a>
    </div>
</section>
