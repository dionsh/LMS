<?php
/**
 * Rreth nesh: what the school has written about itself (when it has), then
 * the school today from its own data — its numbers, its two shifts — its
 * principal and how to reach it. A text the school has not written yet is
 * not shown, and nothing is put in its place.
 *
 * @var array|null  $year
 * @var list<array{0: string, 1: string}> $numbers  SchoolFacts::numbers()
 * @var list<array> $shifts   SchoolFacts::shifts()
 * @var string      $city
 */

use App\Core\Auth;
use App\Support\PlainText;

$schoolName = setting('school_name', 'Gjimnazi “Kuvendi i Arbërit”');
$intro = setting('about_intro');
$body = setting('about_body');
// The principal's name is shown only to the school's own users (signed in)
$principal = Auth::check() ? setting('principal_name') : '';
$message = setting('principal_message');
$founded = setting('school_founded_year');
?>
<section class="page-intro">
    <div class="container">
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/')) ?>">Ballina</a></li>
                <li aria-current="page">Rreth nesh</li>
            </ol>
        </nav>
        <h1 class="page-intro__title"><?= e($schoolName) ?></h1>
        <?php if ($intro !== ''): ?>
            <p class="lead"><?= e($intro) ?></p>
        <?php else: ?>
            <p class="lead">Gjimnaz<?= $city !== '' ? ' në ' . e($city) : '' ?><?= $founded !== '' ? ', i themeluar më ' . e($founded) : '' ?><?= $shifts !== [] ? ', me ' . e(array_sum(array_column($shifts, 'classes'))) . ' klasa në ' . (count($shifts) > 1 ? 'dy ndërrime' : 'një ndërrim') : '' ?>.</p>
        <?php endif; ?>
    </div>
</section>

<section class="section section--follow">
    <div class="container about">
        <div class="about__main">
            <?php if ($body !== ''): ?>
                <div class="prose about__text"><?= PlainText::toHtml($body) ?></div>
            <?php endif; ?>

            <?php if ($numbers !== []): ?>
                <section class="about__block" aria-labelledby="today-title" data-reveal>
                    <h2 class="about__heading" id="today-title">Shkolla sot<?= $year !== null ? ' <span class="about__year">· Viti shkollor ' . e($year['name']) . '</span>' : '' ?></h2>
                    <dl class="numbers">
                        <?php foreach ($numbers as [$label, $value]): ?>
                            <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                </section>
            <?php endif; ?>

            <?php if ($shifts !== []): ?>
                <section class="about__block" aria-labelledby="shifts-title" data-reveal>
                    <h2 class="about__heading" id="shifts-title">Mësimi</h2>
                    <ul class="shifts" role="list">
                        <?php foreach ($shifts as $shift): ?>
                            <li class="shift">
                                <p class="shift__name"><?= e($shift['label']) ?></p>
                                <p class="shift__time"><?= e($shift['from']) ?>–<?= e($shift['to']) ?></p>
                                <p class="shift__grades">
                                    <?= e(implode(' dhe ', array_map(static fn (array $g): string => 'klasat ' . $g['label'] . ' (' . $g['classes'] . ')', $shift['grades']))) ?>
                                </p>
                                <p class="meta"><?= e($shift['lessons']) ?> orë mësimi në ditë, nga e hëna në të premten</p>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="about__note">Çdo klasë e ka sallën e vet, ku mësimdhënësit vijnë për mësim. Plani mësimor i çdo klase është te <a href="<?= e(url('/programet')) ?>">Programet</a>.</p>
                </section>
            <?php endif; ?>

            <?php if ($principal !== '' || $message !== ''): ?>
                <section class="about__block" aria-labelledby="drejtori" data-reveal>
                    <h2 class="about__heading" id="drejtori">Drejtoria</h2>
                    <?php if ($principal !== ''): ?><p class="about__principal">Drejtor i shkollës: <strong><?= e($principal) ?></strong></p><?php endif; ?>
                    <?php if ($message !== ''): ?>
                        <div class="prose about__message"><?= PlainText::toHtml($message) ?></div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>

        <aside class="about__side" aria-labelledby="reach-title">
            <?= partial('partials/contact-card', ['headingId' => 'reach-title']) ?>
        </aside>
    </div>
</section>
