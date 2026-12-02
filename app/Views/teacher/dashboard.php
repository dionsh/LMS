<?php
/**
 * The teacher's dashboard (Paneli, ARCHITECTURE §11.7): the greeting, the
 * day's duty when they have it, then five modules — the day (the lesson now
 * and next, today's lessons across both shifts), what waits for their
 * marking, the assessments ahead, the assignments of the moment with how many
 * handed them in, and the announcements. Each one says so in a sentence when
 * it has nothing to show.
 *
 * @var array $user
 * @var DateTimeImmutable $now
 * @var string|null $teacherTitle  the teacher's title ("Prof."): the greeting then uses it with the surname
 * @var int         $teaching  class-subjects they teach this year
 * @var array       $view      TimetableView::forTeacher()
 * @var list<array{kind: 'assignment'|'assessment', since: string, item: array}> $review  waiting longest first
 * @var int         $reviewCount
 * @var list<array> $recent    Assignment::forTeacher(): open ones, then the latest past ones
 * @var array{all: int, active: int, draft: int, past: int} $counts
 * @var list<array> $tests     Assessment::upcomingForTeacher()
 * @var list<array> $announcements
 * @var int         $announcementCount
 */

use App\Services\Assessments;
use App\Support\AssignmentState;
use App\Support\Format;
use App\Support\Labels;

$today = $now->format('Y-m-d');
$name = $teacherTitle !== null ? $teacherTitle . ' ' . $user['last_name'] : $user['first_name'];
$count = static fn (int $n): string => $n > 0 ? ' <span class="card__count">' . e($n) . '</span>' : '';
$where = static fn (array $row): string => Format::classLabel((int) $row['grade_level'], (int) $row['section']) . ' · ' . $row['subject_name'];
// "sot", "dje" or "nga 28 nëntor": since when something has waited
$since = static function (string $moment) use ($now): string {
    $day = substr($moment, 0, 10);

    return match ($day) {
        $now->format('Y-m-d')                    => 'sot',
        $now->modify('-1 day')->format('Y-m-d')  => 'dje',
        default                                  => 'nga ' . Format::date($day, 'day_month'),
    };
};
$dutyToday = array_values(array_filter($view['duty'], static fn (array $d): bool => $view['schoolDay'] && (int) $d['day'] === $view['day']));
?>
<header class="page-header">
    <div>
        <p class="kicker"><?= e(Format::ucfirst(sq_date($now, 'long'))) ?></p>
        <h1 class="page-header__title"><?= e(Format::greeting($now)) ?>, <?= e($name) ?>.</h1>
        <p class="lead">
            <?= $view['lessons'] > 0
                ? e($view['lessons']) . ' orë në javë · ' . e($view['classes']) . ' ' . ($view['classes'] === 1 ? 'klasë' : 'klasa')
                : 'Portali i mësimdhënësit.' ?>
        </p>
    </div>
    <?php if ($view['lessons'] > 0): ?>
        <a class="btn btn--secondary" href="<?= e(url('/mesimdhenesi/orari')) ?>"><?= icon('calendar') ?>Orari javor</a>
    <?php endif; ?>
</header>

<?php if ($dutyToday !== []): ?>
    <div class="callout" role="status">
        <div>
            <strong>Sot keni kujdestarinë e ditës: <?= e($dutyToday[0]['post']) ?>.</strong>
            <p class="meta">Ndërrimi i <?= e(Labels::SHIFTS_OF[(int) $dutyToday[0]['shift']]) ?>.</p>
        </div>
    </div>
<?php endif; ?>

<div class="dashboard">
    <?php if ($teaching === 0): ?>
        <div class="empty span-12">
            <div class="empty__mark motif" aria-hidden="true"></div>
            <h2 class="empty__title">Ende nuk ju është caktuar asnjë klasë.</h2>
            <p class="empty__text">Klasat, orari, detyrat dhe vlerësimet tuaja shfaqen këtu sapo administrata t’jua caktojë.</p>
        </div>
    <?php else: ?>
        <?php if ($view['lessons'] > 0): ?>
            <?php // A day without lessons is said once, by the note; the list of today's lessons comes only when there are some ?>
            <div class="<?= $view['today'] !== [] ? 'span-7' : 'span-12' ?>">
                <?= partial('partials/schedule-now', [
                    'state'      => $view['state'],
                    'schoolDay'  => $view['schoolDay'],
                    'hasLessons' => $view['today'] !== [],
                    'day'        => $view['day'],
                ]) ?>
            </div>
            <?php if ($view['today'] !== []): ?>
                <section class="card span-5" aria-labelledby="today-title">
                    <header class="card__head">
                        <h2 class="card__title" id="today-title">Orët e sotme</h2>
                        <a class="link-arrow" href="<?= e(url('/mesimdhenesi/orari')) ?>">Java <?= icon('arrow-right') ?></a>
                    </header>
                    <ol class="lessons" role="list">
                        <?php foreach ($view['today'] as $item): ?>
                            <?php $isNow = $view['state']['current'] !== null && $view['state']['current']['starts_at'] === $item['starts_at']; ?>
                            <li class="lesson<?= $isNow ? ' is-current' : '' ?>"<?= $isNow ? ' aria-current="time"' : '' ?>>
                                <span class="lesson__time"><?= e($item['starts_at']) ?><span><?= e($item['ends_at']) ?></span></span>
                                <span>
                                    <span class="lesson__period">Ora <?= e($item['period']) ?></span>
                                    <span class="lesson__subject"><?= e($item['lesson']['subject']) ?></span>
                                    <span class="lesson__meta"><?= e(implode(' · ', $item['lesson']['meta'])) ?></span>
                                </span>
                                <?php if ($isNow): ?><span class="badge badge--info">Tani</span><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>
        <?php else: ?>
            <section class="card span-12" aria-labelledby="today-title">
                <header class="card__head"><h2 class="card__title" id="today-title">Orët e sotme</h2></header>
                <?= partial('partials/module-empty', [
                    'icon'  => 'calendar',
                    'title' => 'Orët tuaja ende nuk janë në orar.',
                    'text'  => 'Sapo administrata ta plotësojë orarin, këtu shfaqen ora që po zhvillohet dhe orët e ditës.',
                ]) ?>
            </section>
        <?php endif; ?>

        <section class="card span-7" aria-labelledby="review-title">
            <header class="card__head">
                <h2 class="card__title" id="review-title">Për t’u vlerësuar<?= $count($reviewCount) ?></h2>
            </header>
            <?php if ($review === []): ?>
                <?= partial('partials/module-empty', [
                    'title' => 'Asgjë nuk pret vlerësimin tuaj.',
                    'text'  => 'Detyrat që dorëzojnë nxënësit dhe testet që presin rezultatet shfaqen këtu.',
                ]) ?>
            <?php else: ?>
                <ul class="item-list" role="list">
                    <?php foreach ($review as ['kind' => $kind, 'item' => $item]): ?>
                        <?php if ($kind === 'assignment'): ?>
                            <?php $waiting = (int) $item['waiting']; $late = (int) $item['late']; ?>
                            <li>
                                <div>
                                    <span class="item__kicker"><?= e($where($item)) ?></span>
                                    <a class="item__title" href="<?= e(url('/mesimdhenesi/detyrat/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                                    <span class="item__meta">Në pritje që <?= e($since((string) $item['since'])) ?><?= $late > 0 ? ' · ' . e($late) . ' me vonesë' : '' ?></span>
                                </div>
                                <span class="badge badge--info"><?= e($waiting) ?> <?= $waiting === 1 ? 'dorëzim' : 'dorëzime' ?></span>
                            </li>
                        <?php else: ?>
                            <li>
                                <div>
                                    <span class="item__kicker"><?= e($where($item)) ?> · <?= e($item['type_name']) ?></span>
                                    <a class="item__title" href="<?= e(url('/mesimdhenesi/vleresimet/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                                    <span class="item__meta">U mbajt <?= e(Labels::DAYS_ON[(int) date('N', strtotime((string) $item['scheduled_on']))] . ', ' . Format::date($item['scheduled_on'], 'day_month')) ?></span>
                                </div>
                                <span class="badge badge--warning">Pa rezultate</span>
                            </li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
                <?php if ($reviewCount > count($review)): ?>
                    <?php $more = $reviewCount - count($review); ?>
                    <p class="module-note">
                        <span><?= $more === 1 ? 'Edhe 1 tjetër' : 'Edhe ' . e($more) . ' të tjera' ?> te
                        <a href="<?= e(url('/mesimdhenesi/detyrat')) ?>">Detyrat</a> dhe <a href="<?= e(url('/mesimdhenesi/vleresimet')) ?>">Vlerësimet</a>.</span>
                    </p>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <section class="card span-5" aria-labelledby="tests-title">
            <header class="card__head">
                <h2 class="card__title" id="tests-title">Vlerësimet e ardhshme</h2>
                <a class="link-arrow" href="<?= e(url('/mesimdhenesi/vleresimet')) ?>">Të gjitha<span class="visually-hidden"> vlerësimet</span> <?= icon('arrow-right') ?></a>
            </header>
            <?php if ($tests === []): ?>
                <?= partial('partials/module-empty', [
                    'icon'   => 'calendar',
                    'title'  => 'Nuk keni teste të caktuara përpara.',
                    'text'   => 'Testet dhe provimet që caktoni shfaqen këtu me datën e tyre.',
                    'action' => ['Vlerësim i ri', '/mesimdhenesi/vleresimet/krijo'],
                ]) ?>
            <?php else: ?>
                <ul class="item-list" role="list">
                    <?php foreach ($tests as $test): ?>
                        <?php $soon = Assessments::soon((string) $test['scheduled_on'], $today); ?>
                        <li>
                            <div>
                                <span class="item__kicker"><?= e($where($test)) ?> · <?= e($test['type_name']) ?></span>
                                <a class="item__title" href="<?= e(url('/mesimdhenesi/vleresimet/' . $test['id'])) ?>"><?= e($test['title']) ?></a>
                                <span class="item__meta">
                                    <?= e(Format::ucfirst(sq_date($test['scheduled_on'], 'day'))) ?><?= $test['max_points'] !== null ? ' · ' . e(Format::points((string) $test['max_points'])) . ' pikë' : '' ?>
                                </span>
                            </div>
                            <?php if ($soon !== ''): ?>
                                <span class="badge badge--<?= in_array($soon, ['Sot', 'Nesër'], true) ? 'warning' : 'info' ?>"><?= e($soon) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card span-7" aria-labelledby="assignments-title">
            <header class="card__head">
                <h2 class="card__title" id="assignments-title">Detyrat e fundit</h2>
                <a class="link-arrow" href="<?= e(url('/mesimdhenesi/detyrat')) ?>">Të gjitha<span class="visually-hidden"> detyrat</span> <?= icon('arrow-right') ?></a>
            </header>
            <?php if ($recent === []): ?>
                <?= partial('partials/module-empty', [
                    'icon'   => 'clipboard',
                    'title'  => 'Ende nuk keni publikuar asnjë detyrë.',
                    'text'   => 'Detyrat që publikoni shfaqen këtu, me sa nxënës i kanë dorëzuar.',
                    'action' => ['Detyrë e re', '/mesimdhenesi/detyrat/krijo'],
                ]) ?>
            <?php else: ?>
                <ul class="item-list" role="list">
                    <?php foreach ($recent as $item): ?>
                        <?php
                        $state = AssignmentState::forTeacher($item['status'], $item['due_at'], $now);
                        $left = $state === 'active' ? AssignmentState::remaining(new DateTimeImmutable($item['due_at']), $now) : '';
                        $handedIn = (int) $item['submissions'];
                        $students = (int) $item['students'];
                        ?>
                        <li>
                            <div class="handin">
                                <span class="item__kicker"><?= e($where($item)) ?></span>
                                <a class="item__title" href="<?= e(url('/mesimdhenesi/detyrat/' . $item['id'])) ?>"><?= e($item['title']) ?></a>
                                <span class="item__meta">Afati: <?= e(sq_date($item['due_at'], 'deadline')) ?><?= $left !== '' ? ' · ' . e($left) : '' ?></span>
                                <?php if ($students > 0): ?>
                                    <span class="handin__bar">
                                        <progress class="progress" value="<?= e(min($handedIn, $students)) ?>" max="<?= e($students) ?>" aria-hidden="true"></progress>
                                        <span class="handin__count"><?= e($handedIn) ?> nga <?= e($students) ?> e kanë dorëzuar</span>
                                    </span>
                                <?php else: ?>
                                    <span class="item__meta">Klasa nuk ka ende nxënës.</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($state === 'past'): ?><?= AssignmentState::badge($state, true) ?><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($counts['draft'] > 0): ?>
                <p class="module-note">
                    <?= icon('info', 'icon--sm') ?>
                    <span><?= $counts['draft'] === 1 ? 'Keni 1 skicë të papublikuar' : 'Keni ' . e($counts['draft']) . ' skica të papublikuara' ?>: nxënësit nuk e shohin derisa ta publikoni.
                    <a href="<?= e(url('/mesimdhenesi/detyrat', ['gjendja' => 'skicat'])) ?>">Skicat</a></span>
                </p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="card <?= $teaching === 0 ? 'span-12' : 'span-5' ?>" aria-labelledby="news-title">
        <header class="card__head">
            <h2 class="card__title" id="news-title">Njoftimet<?= $count($announcementCount) ?></h2>
            <a class="link-arrow" href="<?= e(url('/mesimdhenesi/njoftimet')) ?>">Të gjitha<span class="visually-hidden"> njoftimet</span> <?= icon('arrow-right') ?></a>
        </header>
        <?php if ($announcements === []): ?>
            <?= partial('partials/module-empty', [
                'icon'  => 'megaphone',
                'title' => 'Nuk ka njoftime për ju.',
                'text'  => 'Njoftimet e shkollës për mësimdhënësit dhe për klasat tuaja shfaqen këtu.',
            ]) ?>
        <?php else: ?>
            <?= partial('partials/announcement-brief', ['announcements' => $announcements, 'listPath' => '/mesimdhenesi/njoftimet', 'now' => $now]) ?>
        <?php endif; ?>
    </section>
</div>
