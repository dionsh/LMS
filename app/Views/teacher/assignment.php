<?php
/**
 * One assignment, as its teacher sees it, with every student of the class.
 *
 * @var array $assignment  Assignment::find()
 * @var list<array> $files
 * @var list<array> $roster        Submission::roster(), each with its 'state'
 * @var array<string, int> $tally  how many students are in each state
 * @var DateTimeImmutable $now
 */

use App\Services\AssignmentForm;
use App\Services\Assignments;
use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\Labels;
use App\Support\PlainText;

$id = (int) $assignment['id'];
$base = '/mesimdhenesi/detyrat/' . $id;
$state = AssignmentState::forTeacher($assignment['status'], $assignment['due_at'], $now);
$due = new DateTimeImmutable($assignment['due_at']);
$left = AssignmentState::remaining($due, $now);
$published = $assignment['status'] === 'published';
$handedIn = (int) $assignment['submissions'] > 0 || (int) $assignment['grades'] > 0;
$classLabel = Format::classLabel((int) $assignment['grade_level'], (int) $assignment['section']);
$total = count($roster);
$handed = count(array_filter($roster, static fn (array $row): bool => $row['submission_id'] !== null));
$summary = [$handed . ' nga ' . $total . ' nxënës e kanë dorëzuar'];
if (($tally['late'] ?? 0) > 0) {
    $summary[] = $tally['late'] . ' me vonesë';
}
if (($tally['returned'] ?? 0) > 0) {
    $summary[] = $tally['returned'] . ' të kthyer për përmirësim';
}
if (($tally['missed'] ?? 0) > 0) {
    $summary[] = $tally['missed'] . ($tally['missed'] === 1 ? ' mungon' : ' mungojnë');
}
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol><li><a href="<?= e(url('/mesimdhenesi/detyrat')) ?>">Detyrat</a></li><li aria-current="page"><?= e($assignment['title']) ?></li></ol>
        </nav>
        <h1 class="page-header__title"><?= e($assignment['title']) ?></h1>
        <p class="lead"><?= e(Assignments::where($assignment)) ?> · <?= e($assignment['type_name']) ?></p>
    </div>
    <div class="detail-actions">
        <a class="btn btn--secondary" href="<?= e(url($base . '/ndrysho')) ?>"><?= icon('pencil') ?>Ndrysho</a>
        <?php if (!$published): ?>
            <form method="post" action="<?= e(url($base . '/publiko')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn--primary" type="submit"><?= icon('check') ?>Publiko</button>
            </form>
        <?php endif; ?>
    </div>
</header>

<?php if (!$published): ?>
    <div class="callout" role="status">
        <div>
            <strong>Kjo detyrë është skicë: nxënësit nuk e shohin.</strong>
            <p class="meta">Kur ta publikoni, nxënësit e klasës <?= e($classLabel) ?> e shohin te Detyrat dhe njoftohen.</p>
        </div>
    </div>
<?php endif; ?>

<div class="detail-layout">
    <article class="card">
        <section class="detail-block" aria-labelledby="description-title">
            <h2 class="kicker kicker--muted" id="description-title">Përshkrimi</h2>
            <div class="text-body"><?= PlainText::toHtml($assignment['description']) ?></div>
        </section>

        <?php if ($assignment['instructions'] !== null && trim($assignment['instructions']) !== ''): ?>
            <section class="detail-block" aria-labelledby="instructions-title">
                <h2 class="kicker kicker--muted" id="instructions-title">Udhëzimet</h2>
                <div class="text-body"><?= PlainText::toHtml($assignment['instructions']) ?></div>
            </section>
        <?php endif; ?>

        <section class="detail-block" aria-labelledby="files-title">
            <h2 class="kicker kicker--muted" id="files-title">Materialet</h2>
            <?php if ($files === []): ?>
                <p class="meta">Detyra nuk ka materiale të bashkëngjitura.</p>
            <?php else: ?>
                <?= partial('partials/file-list', ['files' => $files, 'type' => 'detyre']) ?>
            <?php endif; ?>
        </section>
    </article>

    <aside class="detail-side">
        <section class="card" aria-labelledby="due-title">
            <h2 class="kicker kicker--muted" id="due-title">Afati</h2>
            <div class="due">
                <p class="due__date"><?= e(Format::ucfirst(sq_date($due, 'long'))) ?>, <?= e(sq_date($due, 'time')) ?></p>
                <?php if ($published && $left !== ''): ?><p class="due__left"><?= e($left) ?></p><?php endif; ?>
            </div>
            <dl class="details">
                <div><dt>Gjendja</dt><dd><?= AssignmentState::badge($state, true) ?></dd></div>
                <div><dt>Pas afatit</dt><dd><?= (int) $assignment['allow_late'] === 1 ? 'Pranohet, si “Me vonesë”' : 'Nuk pranohet' ?></dd></div>
                <?php if ($assignment['max_points'] !== null): ?>
                    <div><dt>Pikët</dt><dd><?= e(AssignmentForm::pointsText((string) $assignment['max_points'])) ?></dd></div>
                <?php endif; ?>
                <?php if ($published): ?>
                    <div><dt>Publikuar</dt><dd><?= e(sq_date($assignment['published_at'], 'datetime')) ?></dd></div>
                <?php endif; ?>
                <div><dt>Klasa</dt><dd><?= e($classLabel) ?> · <?= e($assignment['students']) ?> nxënës</dd></div>
            </dl>
        </section>

        <section class="card" aria-labelledby="manage-title">
            <h2 class="kicker kicker--muted" id="manage-title">Veprime</h2>
            <?php if ($handedIn): ?>
                <p class="meta">Detyra ka dorëzime ose nota, prandaj nuk mund të kthehet në skicë ose të fshihet.</p>
            <?php else: ?>
                <p class="meta detail-side__note">
                    <?= $published ? 'Pa dorëzime ende: mund ta ktheni në skicë ose ta fshini.' : 'Një skicë mund të fshihet në çdo kohë.' ?>
                </p>
                <div class="stack--sm">
                    <?php if ($published): ?>
                        <form method="post" action="<?= e(url($base . '/skice')) ?>"
                              data-confirm="Të kthehet detyra në skicë?"
                              data-confirm-text="Nxënësit nuk do ta shohin më, derisa ta publikoni përsëri."
                              data-confirm-button="Kthe në skicë">
                            <?= csrf_field() ?>
                            <button class="btn btn--quiet btn--block" type="submit"><?= icon('eye-off') ?>Kthe në skicë</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="<?= e(url($base . '/fshij')) ?>"
                          data-confirm="Të fshihet detyra “<?= e($assignment['title']) ?>”?"
                          data-confirm-text="Detyra dhe materialet e saj fshihen përgjithmonë."
                          data-confirm-button="Fshij detyrën">
                        <?= csrf_field() ?>
                        <button class="btn btn--quiet btn--block account-side__danger" type="submit"><?= icon('trash') ?>Fshij detyrën</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>
    </aside>
</div>

<section class="portal-section" aria-labelledby="submissions-title">
    <header class="section-head">
        <h2 class="section-head__title" id="submissions-title">Dorëzimet</h2>
        <?php if ($published && $total > 0): ?><span class="meta"><?= e(implode(' · ', $summary)) ?></span><?php endif; ?>
    </header>

    <?php if (!$published): ?>
        <p class="meta">Pasi ta publikoni, këtu shfaqen të gjithë nxënësit e klasës dhe çfarë ka dorëzuar secili.</p>
    <?php elseif ($roster === []): ?>
        <p class="meta">Klasa <?= e($classLabel) ?> nuk ka ende nxënës.</p>
    <?php else: ?>
        <progress class="progress submissions-progress" value="<?= e($handed) ?>" max="<?= e($total) ?>"><?= e($handed) ?> nga <?= e($total) ?></progress>
        <div class="table-wrap">
            <table class="table table--stack">
                <thead>
                    <tr>
                        <th scope="col">Nxënësi</th>
                        <th scope="col">Gjendja</th>
                        <th scope="col">Dorëzuar</th>
                        <th scope="col" class="num">Skedarë</th>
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
                            <td data-label="Skedarë" class="num"><?= $row['submission_id'] !== null ? e($row['files']) : '<span class="meta">—</span>' ?></td>
                            <td data-label="Nota">
                                <?= $row['grade'] !== null
                                    ? '<span class="grade grade--' . e($row['grade']) . '" title="' . e(Labels::grade((int) $row['grade'])) . '">' . e($row['grade']) . '</span>'
                                    : '<span class="meta">—</span>' ?>
                            </td>
                            <td data-label="Veprime">
                                <?php if ($row['submission_id'] !== null): ?>
                                    <a class="btn btn--quiet btn--sm" href="<?= e(url('/mesimdhenesi/dorezimet/' . $row['submission_id'])) ?>"><?= in_array($row['state'], ['submitted', 'late'], true) ? 'Vlerëso' : 'Hap' ?><span class="visually-hidden"> dorëzimin e <?= e($row['first_name'] . ' ' . $row['last_name']) ?></span></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
