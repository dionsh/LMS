<?php
/**
 * Programet: the curriculum (plani mësimor) of each grade as the school keeps
 * it — its subjects and lessons a week, its classes and shift, and the
 * electives its classes take in place of a subject.
 *
 * @var array|null  $year
 * @var list<array> $programmes  SchoolFacts::programmes()
 */

$hours = array_unique(array_column($programmes, 'hours'));
?>
<section class="page-intro">
    <div class="container">
        <nav class="breadcrumbs" aria-label="Gjurma">
            <ol>
                <li><a href="<?= e(url('/')) ?>">Ballina</a></li>
                <li aria-current="page">Programet</li>
            </ol>
        </nav>
        <h1 class="page-intro__title">Programet</h1>
        <p class="lead">
            Plani mësimor i çdo klase: lëndët dhe sa orë në javë mësohet secila<?= count($hours) === 1 && (int) reset($hours) > 0 ? ', ' . e(reset($hours)) . ' orë mësimi në javë gjithsej' : '' ?>.
        </p>
    </div>
</section>

<section class="section section--follow">
    <div class="container">
        <?php if ($programmes === []): ?>
            <div class="empty">
                <div class="empty__mark motif" aria-hidden="true"></div>
                <h2 class="empty__title">Plani mësimor ende nuk është publikuar.</h2>
            </div>
        <?php else: ?>
            <div class="curricula">
                <?php foreach ($programmes as $programme): ?>
                    <section class="curriculum" aria-labelledby="klasa-<?= e($programme['level']) ?>" data-reveal>
                        <header class="curriculum__head">
                            <h2 class="curriculum__title" id="klasa-<?= e($programme['level']) ?>">Klasa <span><?= e($programme['label']) ?></span></h2>
                            <p class="meta">
                                <?= e(implode(' · ', array_filter([
                                    $programme['classes'] > 0 ? $programme['classes'] . ' ' . ($programme['classes'] === 1 ? 'klasë' : 'klasa') : null,
                                    $programme['shift'],
                                    count($programme['subjects']) . ' lëndë',
                                ]))) ?>
                            </p>
                        </header>
                        <?php if ($programme['subjects'] === []): ?>
                            <p class="meta">Lëndët e kësaj klase ende nuk janë caktuar.</p>
                        <?php else: ?>
                            <table class="curriculum__table">
                                <caption class="visually-hidden">Lëndët e klasës <?= e($programme['label']) ?> dhe orët e tyre në javë</caption>
                                <thead>
                                    <tr><th scope="col">Lënda</th><th scope="col" class="num">Orë në javë</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($programme['subjects'] as $subject): ?>
                                        <tr>
                                            <th scope="row"><?= e($subject['name']) ?></th>
                                            <td class="num"><?= $subject['weekly_hours'] !== null ? e($subject['weekly_hours']) : '—' ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr><th scope="row">Gjithsej</th><td class="num"><?= e($programme['hours']) ?></td></tr>
                                </tfoot>
                            </table>
                            <?php if ($programme['electives'] !== []): ?>
                                <ul class="curriculum__electives" role="list">
                                    <?php foreach ($programme['electives'] as $elective): ?>
                                        <li>
                                            <strong><?= e($elective['name']) ?></strong>, lëndë zgjedhore në vend të “<?= e($elective['fills_name']) ?>”,
                                            në <?= e($elective['classes']) ?> <?= (int) $elective['classes'] === 1 ? 'klasë' : 'klasa' ?>.
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
