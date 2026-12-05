/*
 * Asistenti (T25, T28): opens the panel in the corner, sends a question to
 * /asistenti and shows the answer, always as text (textContent), never as
 * markup. With an answer come questions to try next (chips) and, at times, a
 * link to the portal's page that shows more; the link is kept only when it
 * is a path of this site. What the panel shows is kept for this tab in
 * sessionStorage, so the conversation stays when the reader moves between
 * pages; the server keeps its own copy for the model. No dependencies, no
 * inline scripts (CSP).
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
    const suggestions = Array.prototype.map.call(chips.querySelectorAll('[data-assistant-suggest]'), function (chip) { return chip.textContent; });
    // The icons' sprite, as the page's own icons use it: the arrow of a link comes from the same file
    const sprite = (root.querySelector('use') || { getAttribute: function () { return ''; } }).getAttribute('href').split('#')[0];
    const store = 'kai-assistant';
    // Whose conversation this is: a student's answers must not reappear for the next person on a shared computer
    const scope = root.getAttribute('data-scope') || 'guest';
    let busy = false;

    root.hidden = false;

    /** A link from the server, kept only when it leads to a page of this site. */
    function safeLink(link) {
        return link && typeof link.url === 'string' && typeof link.label === 'string' && /^\/(?!\/)/.test(link.url) && link.label.length <= 60
            ? { url: link.url, label: link.label } : null;
    }

    function remember() {
        const items = Array.prototype.map.call(log.querySelectorAll('[data-who]'), function (item) {
            const link = item.querySelector('a');
            return { who: item.getAttribute('data-who'), text: item.firstChild ? item.firstChild.textContent : '',
                     link: link ? { url: link.getAttribute('href'), label: link.textContent } : null };
        });
        const asks = chips.hidden ? [] : Array.prototype.map.call(chips.querySelectorAll('button'), function (chip) { return chip.textContent; });
        try {
            sessionStorage.setItem(store, JSON.stringify({ scope: scope, open: !panel.hidden, items: items.slice(-40), chips: asks }));
        } catch (e) { /* storage full or off: the panel still works */ }
    }

    function add(text, who, link) {
        const item = document.createElement('li');
        item.className = 'assistant__msg assistant__msg--' + who;
        item.setAttribute('data-who', who);
        item.appendChild(document.createTextNode(text));
        link = safeLink(link);
        if (link) {
            const a = document.createElement('a');
            a.className = 'link-arrow assistant__link';
            a.href = link.url;
            a.textContent = link.label;
            if (sprite) {
                const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                svg.setAttribute('class', 'icon');
                svg.setAttribute('aria-hidden', 'true');
                svg.setAttribute('focusable', 'false');
                const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
                use.setAttribute('href', sprite + '#arrow-right');
                svg.appendChild(use);
                a.appendChild(svg);
            }
            item.appendChild(a);
        }
        log.appendChild(item);
        log.scrollTop = log.scrollHeight;
        return item;
    }

    /** The questions to try next: buttons that ask them. */
    function offer(questions) {
        chips.replaceChildren();
        (Array.isArray(questions) ? questions : []).slice(0, 3).forEach(function (question) {
            if (typeof question !== 'string' || question === '') return;
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'assistant__chip';
            chip.textContent = question;
            chips.appendChild(chip);
        });
        chips.hidden = chips.children.length === 0;
        // The chips take room from the conversation: keep its newest message in view
        log.scrollTop = log.scrollHeight;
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
                    add(data.reply, 'bot', data.link);
                } else {
                    add((data && data.error) || 'Asistenti nuk është i disponueshëm tani.', 'error');
                }
                offer(data && data.follow_ups);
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
    // A chip asks its question: the first suggestions and every follow-up
    chips.addEventListener('click', function (event) {
        const chip = event.target.closest('button');
        if (chip && chips.contains(chip)) ask(chip.textContent);
    });

    restart.addEventListener('click', function () {
        if (busy) return;
        post(restart.getAttribute('data-action'), {}).catch(function () { /* the next question starts over anyway */ });
        log.replaceChildren(greeting);
        offer(suggestions);
        remember();
        input.focus();
    });

    // The conversation of this tab, as it was on the previous page: only the same reader's,
    // so one kept before signing in or out, or for another account, is dropped
    let saved = null;
    try {
        saved = JSON.parse(sessionStorage.getItem(store) || 'null');
        if (saved && saved.scope !== scope) {
            sessionStorage.removeItem(store);
            saved = null;
        }
    } catch (e) { saved = null; }
    if (saved && Array.isArray(saved.items)) {
        saved.items.forEach(function (item) {
            if (item && ['me', 'bot', 'error'].indexOf(item.who) !== -1 && typeof item.text === 'string') add(item.text, item.who, item.who === 'bot' ? item.link : null);
        });
        if (saved.items.length > 0) offer(saved.chips);
        // Open again as it was, but not on a phone, where the panel would cover the new page
        if (saved.open && window.matchMedia('(min-width: 48rem)').matches) open(false);
    }
})();
