<?php
/**
 * One student's marks in a class-subject, as their teacher sees them: every
 * term's marks with the average and the term grade, their homework, and a new
 * mark for them.
 *
 * @var array $classSubject  ClassSubject::find()
 * @var array $student       id, first_name, last_name
 * @var bool $inClass        false for a student who has left the class (read-only)
 * @var list<array> $terms
 * @var array<int, list<array>> $byTerm   term id => marks (Grade::forStudentInClassSubject)
 * @var array<int, array> $termGrades     term id => TermGrade row
 * @var list<array> $homework             Assignment::forStudent() for this class-subject
 * @var list<array> $gradeTypes @var array $markValues @var array $markErrors
 * @var string $today @var DateTimeImmutable $now @var string $label
 */

use App\Services\GradeBook;
use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\Labels;

$csId = (int) $classSubject['id'];
$base = '/mesimdhenesi/klasat/' . $csId;
$name = $student['first_name'] . ' ' . $student['last_name'];
$states = array_map(static fn (array $a): string => AssignmentState::forStudent($a['due_at'], $a['submission_status'], $a['submitted_at'], $now), $homework);
$handedIn = count(array_filter($states, static fn (string $s): bool => in_array($s, ['submitted', 'late', 'returned', 'reviewed'], true)));
$missed = count(array_filter($states, static fn (string $s): bool => $s === 'missed'));
?>
<header class="page-header">
    <div>
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/mesimdhenesi/klasat')) ?>">Klasat</a></li>
                <li><a href="<?= e(url($base)) ?>"><?= e($label) ?></a></li>
                <li><a href="<?= e(url($base . '/ditari')) ?>">Ditari i notave</a></li>
                <li aria-current="page"><?= e($name) ?></li>
            </ol>
        </nav>
        <h1 class="page-header__title"><?= e($name) ?></h1>
        <p class="lead"><?= e($label) ?></p>
    </div>
    <?php if ($inClass): ?>
        <div class="detail-actions">
            <a class="btn btn--primary" href="#nota-e-re"><?= icon('plus') ?>Notë e re</a>
        </div>
    <?php endif; ?>
</header>

<?php if (!$inClass): ?>
    <div class="alert admin-note" role="note">
        <?= icon('info') ?>
        <p class="alert__body">Nxënësi nuk është më në këtë klasë. Notat që mori këtu mbeten në ditar; nota e gjysmëvjetorit vendoset në klasën ku është tani.</p>
    </div>
<?php endif; ?>

<div class="detail-layout">
    <div class="detail-main">
        <?php foreach ($terms as $term): ?>
            <?php
            $termId = (int) $term['id'];
            $marks = $byTerm[$termId] ?? [];
            $average = GradeBook::average($marks);
            $termGrade = $termGrades[$termId] ?? null;
            $headingId = 'term-' . $term['sort_order'] . '-title';
            ?>
            <section class="card" aria-labelledby="<?= e($headingId) ?>">
                <header class="card__head">
                    <h2 class="card__title" id="<?= e($headingId) ?>"><?= e(Labels::term((int) $term['sort_order'])) ?></h2>
                    <p class="meta">
                        Mesatarja <?= e(Format::average($average)) ?>
                        · Nota e gjysmëvjetorit: <?php if ($termGrade !== null): ?><span class="grade grade--<?= e($termGrade['grade']) ?> grade--sm" title="<?= e(Labels::grade((int) $termGrade['grade'])) ?>"><?= e($termGrade['grade']) ?></span><?php else: ?>e pavendosur<?php endif; ?>
                    </p>
                </header>
                <?php if ($marks === []): ?>
                    <p class="meta">Pa nota në këtë gjysmëvjetor.</p>
                <?php else: ?>
                    <?= partial('partials/marks-table', [
                        'marks'   => $marks,
                        'caption' => 'Notat e ' . Labels::termOf((int) $term['sort_order']),
                        'teacher' => true,
                    ]) ?>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

        <?php if ($inClass): ?>
            <section class="card" id="nota-e-re" aria-labelledby="new-mark-title">
                <header class="card__head">
                    <h2 class="card__title" id="new-mark-title">Notë e re për <?= e($student['first_name']) ?></h2>
                </header>
                <?php if ($markErrors !== []): ?>
                    <div class="alert alert--danger submission-note" role="alert">
                        <?= icon('alert') ?>
                        <p class="alert__body">Nota nuk u ruajt. Shikoni fushat e shënuara më poshtë.</p>
                    </div>
                <?php endif; ?>
                <form class="form" method="post" action="<?= e(url($base . '/ditari/nota')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="student_id" value="<?= e($student['id']) ?>">
                    <input type="hidden" name="kthehu" value="nxenesi">
                    <?= partial('partials/manual-mark-form', [
                        'values'     => $markValues,
                        'errors'     => $markErrors,
                        'students'   => null,
                        'gradeTypes' => $gradeTypes,
                        'today'      => $today,
                        'prefix'     => 'mark',
                    ]) ?>
                    <div class="form-actions">
                        <button class="btn btn--primary" type="submit"><?= icon('plus') ?>Shto notën</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </div>

    <aside class="detail-side">
        <section class="card" aria-labelledby="homework-title">
            <h2 class="kicker kicker--muted" id="homework-title">Detyrat e shtëpisë</h2>
            <?php if ($homework === []): ?>
                <p class="meta">Nuk ka ende detyra të publikuara në këtë lëndë.</p>
            <?php else: ?>
                <p class="meta"><?= e($handedIn) ?> nga <?= e(count($homework)) ?> të dorëzuara<?= $missed > 0 ? ' · ' . e($missed) . ' pa dorëzuar pas afatit' : '' ?></p>
                <ul class="homework-list" role="list">
                    <?php foreach ($homework as $i => $assignment): ?>
                        <li class="homework-list__item">
                            <a class="table__link" href="<?= e(url($assignment['submission_id'] !== null ? '/mesimdhenesi/dorezimet/' . $assignment['submission_id'] : '/mesimdhenesi/detyrat/' . $assignment['id'])) ?>"><?= e($assignment['title']) ?></a>
                            <span class="homework-list__state">
                                <?= AssignmentState::rosterBadge($states[$i]) ?>
                                <?php if ($assignment['grade'] !== null): ?><span class="grade grade--<?= e($assignment['grade']) ?> grade--sm" title="<?= e(Labels::grade((int) $assignment['grade'])) ?>"><?= e($assignment['grade']) ?></span><?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </aside>
</div>
