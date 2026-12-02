<?php
/**
 * Every announcement, the teachers' too: find one by its text, for whom it
 * is, its class and whether it still shows; write, change or delete one.
 *
 * @var list<array> $announcements          Announcement::search()
 * @var App\Support\Paginator $paginator @var array $filters @var array $query
 * @var array<string, string> $audienceOptions ?per= value → label
 * @var array<string, string> $stateOptions    ?gjendja= value → label
 * @var string|null $per @var string|null $state
 * @var array|null $class @var array $classes  grouped options
 * @var string $now                          Y-m-d H:i:s
 */

use App\Services\Announcements;
use App\Support\Format;
use App\Support\Labels;

$filtered = $query !== [];
?>
<header class="page-header">
    <div>
        <p class="kicker">Komunikimi</p>
        <h1 class="page-header__title">Njoftimet</h1>
        <p class="lead"><?= e(sq_number($paginator->total)) ?> <?= $paginator->total === 1 ? 'njoftim' : 'njoftime' ?><?= $filtered ? ' sipas kërkimit' : '' ?></p>
    </div>
    <div class="cluster">
        <a class="btn btn--primary" href="<?= e(url('/admin/njoftimet/shto')) ?>"><?= icon('plus') ?>Njoftim i ri</a>
    </div>
</header>

<form class="filters" method="get" action="<?= e(url('/admin/njoftimet')) ?>" role="search">
    <div class="field filters__search">
        <label class="field__label" for="q">Kërko</label>
        <input class="input" id="q" name="q" type="search" value="<?= e($filters['q']) ?>" placeholder="Titulli ose teksti">
    </div>
    <div class="field">
        <label class="field__label" for="per">Për kë</label>
        <select class="select" id="per" name="per">
            <option value="">Të gjitha</option>
            <?php foreach ($audienceOptions as $value => $label): ?>
                <option value="<?= e($value) ?>"<?= $per === $value ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label class="field__label" for="klasa">Klasa</label>
        <select class="select" id="klasa" name="klasa">
            <option value="">Të gjitha klasat</option>
            <?php foreach ($classes as $grade => $options): ?>
                <optgroup label="Klasa <?= e($grade) ?>">
                    <?php foreach ($options as $option): ?>
                        <option value="<?= e($option['id']) ?>"<?= $class !== null && (int) $class['id'] === $option['id'] ? ' selected' : '' ?>><?= e($option['label']) ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label class="field__label" for="gjendja">Gjendja</label>
        <select class="select" id="gjendja" name="gjendja">
            <option value="">Të gjitha</option>
            <?php foreach ($stateOptions as $value => $label): ?>
                <option value="<?= e($value) ?>"<?= $state === $value ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filters__actions">
        <button class="btn btn--secondary" type="submit"><?= icon('search') ?>Kërko</button>
        <?php if ($filtered): ?><a class="btn btn--quiet" href="<?= e(url('/admin/njoftimet')) ?>">Pastro</a><?php endif; ?>
    </div>
</form>

<?php if ($announcements === []): ?>
    <div class="empty">
        <div class="empty__mark motif" aria-hidden="true"></div>
        <?php if ($filtered): ?>
            <h2 class="empty__title">Asnjë njoftim nuk përputhet me kërkimin.</h2>
            <p class="empty__text">Provoni fjalë të tjera ose pastroni filtrat.</p>
        <?php else: ?>
            <h2 class="empty__title">Ende nuk ka njoftime.</h2>
            <p class="empty__text">Shkruani një njoftim për të gjithë, për nxënësit, për mësimdhënësit ose për një klasë. Ata e shohin te faqja e tyre “Njoftimet”.</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <p class="list-summary meta">Po shfaqen <?= e($paginator->from()) ?>–<?= e($paginator->to()) ?> nga <?= e(sq_number($paginator->total)) ?>, të fiksuarat dhe më të rejat në krye</p>
    <div class="table-wrap">
        <table class="table table--stack">
            <thead>
                <tr>
                    <th scope="col">Njoftimi</th>
                    <th scope="col">Për kë</th>
                    <th scope="col">Shkruar nga</th>
                    <th scope="col">Publikuar</th>
                    <th scope="col"><span class="visually-hidden">Veprime</span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($announcements as $item): ?>
                    <?php
                    $edit = '/admin/njoftimet/' . $item['id'] . '/ndrysho';
                    $expired = Announcements::hasExpired($item, $now);
                    ?>
                    <tr>
                        <td data-label="Njoftimi">
                            <span>
                                <a class="table__primary table__link" href="<?= e(url($edit)) ?>"><?= e($item['title']) ?></a>
                                <span class="table__secondary"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string) $item['body']) ?? '', 0, 110, '…')) ?></span>
                                <?php if ((int) $item['is_pinned'] === 1 || $expired): ?>
                                    <span class="cluster cluster--tight table__badges">
                                        <?php if ((int) $item['is_pinned'] === 1): ?><span class="badge badge--plain badge--info"><?= icon('pin') ?>I fiksuar</span><?php endif; ?>
                                        <?php if ($expired): ?><span class="badge badge--warning">Ka skaduar</span><?php endif; ?>
                                    </span>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Për kë"><?= e(Labels::audience($item['audience'], $item['grade_level'] !== null ? (int) $item['grade_level'] : null, $item['section'] !== null ? (int) $item['section'] : null)) ?></td>
                        <td data-label="Shkruar nga">
                            <?php if ($item['author_first_name'] === null): ?>
                                <span class="meta">—</span>
                            <?php else: ?>
                                <span>
                                    <?= e($item['author_first_name'] . ' ' . $item['author_last_name']) ?>
                                    <span class="table__secondary"><?= e(Labels::role($item['author_role'])) ?></span>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Publikuar">
                            <span>
                                <?= e(Format::date($item['published_at'], 'datetime')) ?>
                                <?php if ($item['expires_at'] !== null): ?>
                                    <span class="table__secondary"><?= $expired ? 'U shfaq' : 'Shfaqet' ?> deri më <?= e(Format::date($item['expires_at'])) ?></span>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Veprime"><a class="btn btn--quiet btn--sm" href="<?= e(url($edit)) ?>">Ndrysho<span class="visually-hidden"> njoftimin “<?= e($item['title']) ?>”</span></a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= partial('partials/pagination', ['paginator' => $paginator, 'query' => $query]) ?>
<?php endif; ?>
