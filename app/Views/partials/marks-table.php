<?php
/**
 * A table of marks in one subject and term: the day, the mark, what it was
 * for (with points and the teacher's comment) and its category.
 * For the teacher each row leads to where the mark is changed; for the
 * student each row is an anchor (#nota-{id}) that the chips on Notat open.
 *
 * @var list<array> $marks   Grade::forStudentInClassSubject() rows of one term
 * @var string $caption      for screen readers
 * @var bool $teacher        true on the teacher's pages
 */

use App\Services\GradeBook;
use App\Support\Format;
use App\Support\Labels;

$teacher ??= false;
?>
<div class="table-wrap">
    <table class="table table--stack marks-table">
        <caption class="visually-hidden"><?= e($caption) ?></caption>
        <thead>
            <tr>
                <th scope="col">Data</th>
                <th scope="col">Nota</th>
                <th scope="col">Për çfarë</th>
                <th scope="col">Lloji</th>
                <?php if ($teacher): ?><th scope="col"><span class="visually-hidden">Veprime</span></th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($marks as $mark): ?>
                <?php
                $title = GradeBook::title($mark);
                $source = match (true) {
                    $mark['assignment_id'] !== null => 'Detyrë shtëpie',
                    $mark['assessment_id'] !== null => 'Vlerësim',
                    default                         => null,
                };
                $day = Format::date($mark['graded_on'], 'day_month');
                ?>
                <tr<?= $teacher ? '' : ' id="nota-' . e($mark['id']) . '"' ?>>
                    <td data-label="Data"><?= e($day) ?></td>
                    <td data-label="Nota"><span class="grade grade--<?= e($mark['grade']) ?>"><?= e($mark['grade']) ?></span><span class="visually-hidden"> · <?= e(Labels::grade((int) $mark['grade'])) ?></span></td>
                    <td data-label="Për çfarë">
                        <span>
                            <span class="table__primary"><?= e($title ?? $mark['type_name']) ?></span>
                            <?php if ($mark['points'] !== null && $mark['max_points'] !== null): ?>
                                <span class="table__secondary"><?= e(Format::points((string) $mark['points'])) ?> nga <?= e(Format::points((string) $mark['max_points'])) ?> pikë</span>
                            <?php endif; ?>
                            <?php if ($mark['comment'] !== null && $mark['comment'] !== ''): ?>
                                <span class="table__secondary marks-table__comment"><?= e($mark['comment']) ?></span>
                            <?php endif; ?>
                        </span>
                    </td>
                    <td data-label="Lloji"><span><?= e($mark['type_name']) ?><?php if ($source !== null): ?><span class="table__secondary"><?= e($source) ?></span><?php endif; ?></span></td>
                    <?php if ($teacher): ?>
                        <td data-label="Veprime">
                            <a class="btn btn--quiet btn--sm" href="<?= e(url(GradeBook::teacherUrl($mark))) ?>"><?= $source === null ? 'Ndrysho' : 'Hap' ?><span class="visually-hidden"> notën <?= e($mark['grade']) ?> të <?= e($day) ?></span></a>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
