<?php
/**
 * Stafi: the school's teachers as the public site shows them (only those
 * whose profile allows it), by surname, each with the subjects they teach and
 * the class they lead this year. No contact details of any teacher.
 *
 * @var list<array> $teachers  TeacherProfile::forWebsite()
 */

use App\Support\Format;
use App\Support\PlainText;

$principal = setting('principal_name');
$byLetter = [];
foreach ($teachers as $teacher) {
    $byLetter[mb_strtoupper(mb_substr(trim((string) $teacher['last_name']), 0, 1))][] = $teacher;
}
?>
<section class="page-intro">
    <div class="container">
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/')) ?>">Ballina</a></li>
                <li aria-current="page">Stafi</li>
            </ol>
        </nav>
        <h1 class="page-intro__title">Stafi</h1>
        <p class="lead">
            <?= $teachers !== [] ? 'Mësimdhënësit e shkollës, ' . e(count($teachers)) . ' gjithsej, sipas mbiemrit.' : 'Mësimdhënësit e shkollës.' ?>
        </p>
        <?php if ($principal !== ''): ?>
            <p class="staff-principal"><?= icon('award') ?><span>Drejtor i shkollës: <strong><?= e($principal) ?></strong></span></p>
        <?php endif; ?>
    </div>
</section>

<section class="section section--follow">
    <div class="container">
        <?php if ($teachers === []): ?>
            <div class="empty">
                <div class="empty__mark motif" aria-hidden="true"></div>
                <h2 class="empty__title">Lista e stafit ende nuk është publikuar.</h2>
            </div>
        <?php else: ?>
            <h2 class="visually-hidden">Mësimdhënësit</h2>
            <?php if (count($byLetter) > 1): ?>
                <nav class="letters" aria-label="Sipas shkronjës së mbiemrit">
                    <?php foreach (array_keys($byLetter) as $letter): ?>
                        <a href="#shkronja-<?= e(rawurlencode((string) $letter)) ?>"><?= e($letter) ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <?php foreach ($byLetter as $letter => $people): ?>
                <section class="staff-group" aria-labelledby="shkronja-<?= e(rawurlencode((string) $letter)) ?>" data-reveal>
                    <h3 class="staff-group__letter" id="shkronja-<?= e(rawurlencode((string) $letter)) ?>"><?= e($letter) ?></h3>
                    <ul class="staff" role="list">
                        <?php foreach ($people as $teacher): ?>
                            <?php $subjects = $teacher['subjects'] !== null ? explode('|', (string) $teacher['subjects']) : []; ?>
                            <li class="person">
                                <span class="person__mark" aria-hidden="true"><?= e(Format::initials($teacher['first_name'], $teacher['last_name'])) ?></span>
                                <div class="person__body">
                                    <p class="person__name"><?= e(Format::personName($teacher['title'], $teacher['first_name'], $teacher['last_name'])) ?></p>
                                    <?php if ($subjects !== []): ?><p class="person__subjects"><?= e(implode(' · ', $subjects)) ?></p><?php endif; ?>
                                    <?php if ($teacher['specialization'] !== null && $teacher['specialization'] !== ''): ?><p class="meta"><?= e($teacher['specialization']) ?></p><?php endif; ?>
                                    <?php if ($teacher['homeroom_grade'] !== null): ?>
                                        <p class="meta">Klasa kujdestare: <?= e(Format::classLabel((int) $teacher['homeroom_grade'], (int) $teacher['homeroom_section'])) ?></p>
                                    <?php endif; ?>
                                    <?php if ($teacher['bio'] !== null && trim((string) $teacher['bio']) !== ''): ?>
                                        <div class="person__bio"><?= PlainText::toHtml($teacher['bio']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
