<?php
/**
 * One assignment, read-only (oversight): what it asks, its materials, its
 * deadline and teacher, and the class's table — each student's state, mark
 * and work handed in.
 *
 * @var array $assignment  Assignment::find()
 * @var list<array> $files AssignmentFile::forAssignment()
 * @var list<array> $roster Submission::roster() with each row's 'state'
 * @var DateTimeImmutable $now
 */

use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\Labels;
use App\Support\PlainText;

$state = AssignmentState::forTeacher($assignment['status'], $assignment['due_at'], $now);
$teacher = $assignment['teacher_first_name'] !== null
    ? Format::personName($assignment['teacher_title'], $assignment['teacher_first_name'], $assignment['teacher_last_name'])
    : null;
$handed = count(array_filter($roster, static fn (array $row): bool => $row['submission_id'] !== null));
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/admin/detyrat')) ?>">Detyrat</a></li>
                <li aria-current="page"><?= e(Format::classSubject($assignment)) ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= e($assignment['title']) ?></h1>
        <p class="lead"><?= e(Format::classSubject($assignment)) ?><?= $teacher !== null ? ' · ' . e($teacher) : '' ?></p>
    </div>
    <?= AssignmentState::badge($state, true) ?>
</header>

<div class="detail-layout">
    <div class="card detail-main">
        <section class="detail-block" aria-labelledby="description-title">
            <h2 class="kicker kicker--muted" id="description-title">Përshkrimi</h2>
            <div class="text-body"><?= PlainText::toHtml($assignment['description']) ?></div>
        </section>
        <?php if ($assignment['instructions'] !== null && trim((string) $assignment['instructions']) !== ''): ?>
            <section class="detail-block" aria-labelledby="instructions-title">
                <h2 class="kicker kicker--muted" id="instructions-title">Udhëzimet</h2>
                <div class="text-body"><?= PlainText::toHtml($assignment['instructions']) ?></div>
            </section>
        <?php endif; ?>
        <?php if ($files !== []): ?>
            <section class="detail-block" aria-labelledby="files-title">
                <h2 class="kicker kicker--muted" id="files-title">Materialet</h2>
                <?= partial('partials/file-list', ['files' => $files, 'type' => 'detyre']) ?>
            </section>
        <?php endif; ?>
    </div>

    <aside class="detail-side">
        <section class="card" aria-labelledby="facts-title">
            <h2 class="card__title" id="facts-title">Detyra</h2>
            <dl class="details">
                <div><dt>Afati</dt><dd><?= e(sq_date($assignment['due_at'], 'deadline')) ?></dd></div>
                <div><dt>Lloji</dt><dd><?= e($assignment['type_name']) ?><?= $assignment['max_points'] !== null ? ' · ' . e(Format::points((string) $assignment['max_points'])) . ' pikë' : '' ?></dd></div>
                <div><dt>Me vonesë</dt><dd><?= (int) $assignment['allow_late'] === 1 ? 'Pranohet' : 'Nuk pranohet' ?></dd></div>
                <div><dt>Publikuar</dt><dd><?= $assignment['published_at'] !== null ? e(Format::date($assignment['published_at'], 'datetime')) : '<span class="meta">Skicë</span>' ?></dd></div>
            </dl>
            <p class="meta detail-side__note">Detyrën e menaxhon mësimdhënësi i lëndës. Notat korrigjohen te <a href="<?= e(url('/admin/notat')) ?>">Notat</a>, me arsye.</p>
        </section>
    </aside>
</div>

<section class="portal-section" aria-labelledby="submissions-title">
    <header class="section-head">
        <h2 class="section-head__title" id="submissions-title">Dorëzimet</h2>
        <?php if ($assignment['status'] === 'published' && $roster !== []): ?><span class="meta"><?= e($handed) ?> nga <?= e(count($roster)) ?> e kanë dorëzuar</span><?php endif; ?>
    </header>
    <?php if ($assignment['status'] !== 'published'): ?>
        <p class="meta">Detyra është ende skicë: nxënësit nuk e shohin.</p>
    <?php elseif ($roster === []): ?>
        <p class="meta">Klasa nuk ka ende nxënës.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--stack">
                <thead>
                    <tr>
                        <th scope="col">Nxënësi</th>
                        <th scope="col">Gjendja</th>
                        <th scope="col">Dorëzuar</th>
                        <th scope="col">Nota</th>
                        <th scope="col"><span class="visually-hidden">Veprime</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($roster as $row): ?>
                        <tr>
                            <td data-label="Nxënësi">
                                <span>
                                    <span class="table__primary"><?= e($row['first_name'] . ' ' . $row['last_name']) ?></span>
                                    <?php if ((int) $row['in_class'] === 0): ?><span class="table__secondary">Nuk është më në klasë</span><?php endif; ?>
                                </span>
                            </td>
                            <td data-label="Gjendja"><?= AssignmentState::rosterBadge($row['state']) ?></td>
                            <td data-label="Dorëzuar"><?= $row['submitted_at'] !== null ? e(sq_date($row['submitted_at'], 'datetime')) : '<span class="meta">—</span>' ?></td>
                            <td data-label="Nota"><?= $row['grade'] !== null ? '<span class="grade grade--' . e($row['grade']) . '" title="' . e(Labels::grade((int) $row['grade'])) . '">' . e($row['grade']) . '</span>' : '<span class="meta">—</span>' ?></td>
                            <td data-label="Veprime">
                                <?php if ($row['submission_id'] !== null): ?>
                                    <a class="btn btn--quiet btn--sm" href="<?= e(url('/admin/dorezimet/' . $row['submission_id'])) ?>">Hap<span class="visually-hidden"> dorëzimin e <?= e($row['first_name'] . ' ' . $row['last_name']) ?></span></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
