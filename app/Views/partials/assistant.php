<?php
/**
 * Asistenti (T25): a button in the page's corner opens a small panel to ask
 * about the school, a class's timetable or the portal. Shown only when the
 * assistant is set up (Assistant::enabled()), and only with JavaScript: the
 * whole thing stays hidden until assistant.js shows it, since the answers
 * come through the script. Answers are put on the page as text, never as markup.
 *
 * @var bool $raised  sits above the phone's tab bar (the portal of students and teachers)
 */

use App\Core\Auth;
use App\Services\Assistant\Assistant;

if (!Assistant::enabled()) {
    return;
}

$role = Auth::user()['role'] ?? null;
$suggestions = match ($role) {
    'student' => ['Çfarë kam orën e dytë të premten?', 'Cilat detyra më presin?', 'Si dorëzohet një detyrë?'],
    'teacher' => ['Ku kam orë nesër?', 'Si publikohet një detyrë?', 'Si hyjnë rezultatet e një testi?'],
    'admin'   => ['Si krijohen fletët e hyrjes?', 'Si ndryshohet orari i një klase?'],
    default   => ['Çfarë ka XII-2 orën e dytë të premten?', 'Kur fillon mësimi paradite?', 'Si hyj në portal?'],
};
?>
<div class="assistant<?= !empty($raised) ? ' assistant--raised' : '' ?>" data-assistant hidden>
    <section class="assistant__panel" id="assistant-panel" role="dialog" aria-modal="false" aria-labelledby="assistant-title" hidden>
        <header class="assistant__head">
            <span class="assistant__mark" aria-hidden="true"><?= icon('message') ?></span>
            <div>
                <h2 class="assistant__title" id="assistant-title">Asistenti</h2>
                <p class="assistant__sub">Shkolla, orari dhe portali</p>
            </div>
            <button class="icon-btn assistant__close" type="button" data-assistant-close aria-label="Mbyll asistentin"><?= icon('close') ?></button>
        </header>

        <ol class="assistant__log" data-assistant-log aria-live="polite" aria-label="Biseda me asistentin">
            <li class="assistant__msg assistant__msg--bot">Përshëndetje. Pyetni për shkollën, për orarin e një klase ose si punon portali.</li>
        </ol>

        <div class="assistant__chips" data-assistant-chips>
            <?php foreach ($suggestions as $suggestion): ?>
                <button class="assistant__chip" type="button" data-assistant-suggest><?= e($suggestion) ?></button>
            <?php endforeach; ?>
        </div>

        <form class="assistant__form" method="post" action="<?= e(url('/asistenti')) ?>" data-assistant-form novalidate>
            <?= csrf_field() ?>
            <label class="visually-hidden" for="assistant-question">Pyetja juaj</label>
            <textarea class="textarea assistant__input" id="assistant-question" name="question" rows="2" maxlength="<?= e(Assistant::MAX_CHARACTERS) ?>" placeholder="Shkruani pyetjen tuaj"></textarea>
            <button class="btn btn--primary assistant__send" type="submit"><?= icon('arrow-up') ?><span class="visually-hidden">Dërgo pyetjen</span></button>
        </form>

        <div class="assistant__foot">
            <p class="assistant__note">Përgjigjet i jep inteligjenca artificiale (<?= e(Assistant::provider()->label()) ?>) dhe mund të kenë gabime. Mos shkruani të dhëna personale.</p>
            <button class="assistant__restart" type="button" data-assistant-restart data-action="<?= e(url('/asistenti/rifillo')) ?>">Fillo bisedë të re</button>
        </div>
    </section>

    <button class="assistant__toggle" type="button" data-assistant-toggle aria-controls="assistant-panel" aria-expanded="false">
        <?= icon('message') ?><span class="assistant__toggle-label">Pyet asistentin</span>
    </button>
</div>
