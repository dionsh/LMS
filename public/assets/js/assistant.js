/*
 * Asistenti (T25): opens the panel in the corner, sends a question to
 * /asistenti and shows the answer, always as text (textContent), never as
 * markup. What the panel shows is kept for this tab in sessionStorage, so the
 * conversation stays when the reader moves between pages; the server keeps
 * its own copy for the model. No dependencies, no inline scripts (CSP).
 */
(function () {
    'use strict';

    const root = document.querySelector('[data-assistant]');
    if (!root || !window.fetch) return;

    const toggle = root.querySelector('[data-assistant-toggle]');
    const panel = root.querySelector('#assistant-panel');
    const log = root.querySelector('[data-assistant-log]');
    const chips = root.querySelector('[data-assistant-chips]');
    const form = root.querySelector('[data-assistant-form]');
    const input = form.querySelector('textarea');
    const send = form.querySelector('button[type="submit"]');
    const restart = root.querySelector('[data-assistant-restart]');
    const token = form.querySelector('input[name="_token"]').value;
    const greeting = log.firstElementChild;
    const store = 'kai-assistant';
    let busy = false;

    root.hidden = false;

    function remember() {
        const items = Array.prototype.map.call(log.querySelectorAll('[data-who]'), function (item) {
            return { who: item.getAttribute('data-who'), text: item.textContent };
        });
        try {
            sessionStorage.setItem(store, JSON.stringify({ open: !panel.hidden, items: items.slice(-40) }));
        } catch (e) { /* storage full or off: the panel still works */ }
    }

    function add(text, who) {
        const item = document.createElement('li');
        item.className = 'assistant__msg assistant__msg--' + who;
        item.setAttribute('data-who', who);
        item.textContent = text;
        log.appendChild(item);
        log.scrollTop = log.scrollHeight;
        return item;
    }

    function open(focus) {
        panel.hidden = false;
        root.classList.add('is-open');
        toggle.setAttribute('aria-expanded', 'true');
        log.scrollTop = log.scrollHeight;
        if (focus !== false) input.focus();
        remember();
    }

    function close() {
        panel.hidden = true;
        root.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.focus();
        remember();
    }

    function post(url, data) {
        const body = new FormData();
        body.append('_token', token);
        Object.keys(data).forEach(function (key) { body.append(key, data[key]); });
        return fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
    }

    function ask(question) {
        question = question.trim();
        if (busy || question === '') return;
        busy = true;
        send.disabled = true;
        chips.hidden = true;
        add(question, 'me');
        input.value = '';
        const pending = add('Asistenti po shkruan…', 'pending');
        pending.removeAttribute('data-who');
        log.setAttribute('aria-busy', 'true');
        remember();

        post(form.action, { question: question })
            .then(function (response) {
                const type = response.headers.get('Content-Type') || '';
                if (type.indexOf('application/json') === -1) {
                    // The form's token no longer holds (the session ran out): the router answered with a page
                    return { error: 'Sesioni ka skaduar. Rifreskoni faqen dhe provoni përsëri.' };
                }
                return response.json();
            })
            .catch(function () {
                return { error: 'Nuk u lidh dot me portalin. Kontrolloni internetin dhe provoni përsëri.' };
            })
            .then(function (data) {
                pending.remove();
                if (data && typeof data.reply === 'string') {
                    add(data.reply, 'bot');
                } else {
                    add((data && data.error) || 'Asistenti nuk është i disponueshëm tani.', 'error');
                }
                log.removeAttribute('aria-busy');
                busy = false;
                send.disabled = false;
                remember();
                input.focus();
            });
    }

    toggle.addEventListener('click', function () {
        if (panel.hidden) open(); else close();
    });
    root.querySelector('[data-assistant-close]').addEventListener('click', close);
    panel.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') close();
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        ask(input.value);
    });
    // Enter sends, Shift+Enter starts a new line
    input.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            ask(input.value);
        }
    });
    root.querySelectorAll('[data-assistant-suggest]').forEach(function (chip) {
        chip.addEventListener('click', function () { ask(chip.textContent); });
    });

    restart.addEventListener('click', function () {
        if (busy) return;
        post(restart.getAttribute('data-action'), {}).catch(function () { /* the next question starts over anyway */ });
        log.replaceChildren(greeting);
        chips.hidden = false;
        remember();
        input.focus();
    });

    // The conversation of this tab, as it was on the previous page
    let saved = null;
    try {
        saved = JSON.parse(sessionStorage.getItem(store) || 'null');
    } catch (e) { saved = null; }
    if (saved && Array.isArray(saved.items)) {
        saved.items.forEach(function (item) {
            if (item && ['me', 'bot', 'error'].indexOf(item.who) !== -1 && typeof item.text === 'string') add(item.text, item.who);
        });
        if (saved.items.length > 0) chips.hidden = true;
        // Open again as it was, but not on a phone, where the panel would cover the new page
        if (saved.open && window.matchMedia('(min-width: 48rem)').matches) open(false);
    }
})();
