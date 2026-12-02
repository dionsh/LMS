/*
 * Small progressive enhancements. Every page works without JavaScript;
 * this file only adds comfort. No dependencies, no inline scripts (CSP).
 */
(function () {
    'use strict';

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ------------------------------------------------------------------
     * Menus and drawers
     *   <button data-toggle="site-menu" aria-controls="site-menu" aria-expanded="false">
     *   <div id="site-menu" class="site-menu" data-overlay> … <button data-close="site-menu">
     * An element with [data-scrim="id"] is shown alongside the target.
     * ------------------------------------------------------------------ */
    function initToggles() {
        let openId = null;
        let lastTrigger = null;

        function setOpen(id, open, trigger) {
            const target = document.getElementById(id);
            if (!target) return;

            target.classList.toggle('is-open', open);
            document.querySelectorAll('[data-toggle="' + id + '"]').forEach(function (btn) {
                btn.setAttribute('aria-expanded', String(open));
            });
            document.querySelectorAll('[data-scrim="' + id + '"]').forEach(function (scrim) {
                scrim.classList.toggle('is-visible', open);
            });
            document.documentElement.classList.toggle('has-overlay', open);

            if (open) {
                openId = id;
                lastTrigger = trigger || null;
                const focusable = target.querySelector('a[href], button:not([disabled]), input, select, textarea');
                if (focusable) focusable.focus();
            } else {
                openId = null;
                if (lastTrigger) lastTrigger.focus();
            }
        }

        document.addEventListener('click', function (event) {
            const toggle = event.target.closest('[data-toggle]');
            if (toggle) {
                const id = toggle.getAttribute('data-toggle');
                setOpen(id, toggle.getAttribute('aria-expanded') !== 'true', toggle);
                return;
            }

            const close = event.target.closest('[data-close], [data-scrim]');
            if (close) {
                setOpen(close.getAttribute('data-close') || close.getAttribute('data-scrim'), false);
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && openId) setOpen(openId, false);
        });

        // Closing the drawer when the layout switches to desktop
        window.matchMedia('(min-width: 64rem)').addEventListener('change', function (mq) {
            if (mq.matches && openId) setOpen(openId, false);
        });
    }

    /* ------------------------------------------------------------------
     * <details class="menu"> dropdowns: close on outside click and on Esc
     * ------------------------------------------------------------------ */
    function initDropdowns() {
        document.addEventListener('click', function (event) {
            document.querySelectorAll('details.menu[open]').forEach(function (menu) {
                if (!menu.contains(event.target)) menu.removeAttribute('open');
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            document.querySelectorAll('details.menu[open]').forEach(function (menu) {
                menu.removeAttribute('open');
                menu.querySelector('summary').focus();
            });
        });
    }

    /* ------------------------------------------------------------------
     * Tabs (WAI-ARIA pattern): [role=tablist] > [role=tab][aria-controls]
     * ------------------------------------------------------------------ */
    function initTabs() {
        document.querySelectorAll('[role="tablist"]').forEach(function (list) {
            const tabs = Array.from(list.querySelectorAll('[role="tab"]'));

            function select(tab, focus) {
                tabs.forEach(function (other) {
                    const selected = other === tab;
                    other.setAttribute('aria-selected', String(selected));
                    other.tabIndex = selected ? 0 : -1;
                    const panel = document.getElementById(other.getAttribute('aria-controls'));
                    if (panel) panel.hidden = !selected;
                });
                if (focus) tab.focus();
            }

            tabs.forEach(function (tab, index) {
                tab.addEventListener('click', function () { select(tab, false); });
                tab.addEventListener('keydown', function (event) {
                    let next = null;
                    if (event.key === 'ArrowRight') next = tabs[(index + 1) % tabs.length];
                    if (event.key === 'ArrowLeft') next = tabs[(index - 1 + tabs.length) % tabs.length];
                    if (event.key === 'Home') next = tabs[0];
                    if (event.key === 'End') next = tabs[tabs.length - 1];
                    if (next) {
                        event.preventDefault();
                        select(next, true);
                    }
                });
            });
        });
    }

    /* ------------------------------------------------------------------
     * Dismissable messages: <button data-dismiss> inside .alert
     * ------------------------------------------------------------------ */
    function initDismiss() {
        document.addEventListener('click', function (event) {
            const button = event.target.closest('[data-dismiss]');
            if (!button) return;
            const alert = button.closest('.alert');
            if (alert) alert.remove();
        });
    }

    /* ------------------------------------------------------------------
     * Confirmation before destructive actions:
     *   <form method="post" data-confirm="Fshij këtë detyrë?" data-confirm-text="…" data-confirm-button="Fshij">
     * Uses <dialog id="confirm-dialog"> rendered by the layout.
     * ------------------------------------------------------------------ */
    function initConfirm() {
        const dialog = document.getElementById('confirm-dialog');
        if (!dialog || typeof dialog.showModal !== 'function') return;

        let pendingForm = null;

        document.addEventListener('submit', function (event) {
            const form = event.target;
            if (!form.hasAttribute('data-confirm') || form.dataset.confirmed === 'yes') return;

            event.preventDefault();
            pendingForm = form;
            dialog.querySelector('[data-confirm-title]').textContent = form.getAttribute('data-confirm');
            dialog.querySelector('[data-confirm-text]').textContent = form.getAttribute('data-confirm-text') || '';
            dialog.querySelector('[data-confirm-accept]').textContent = form.getAttribute('data-confirm-button') || 'Po, vazhdo';
            dialog.showModal();
        });

        dialog.addEventListener('close', function () {
            if (dialog.returnValue === 'accept' && pendingForm) {
                pendingForm.dataset.confirmed = 'yes';
                pendingForm.requestSubmit();
            }
            pendingForm = null;
            dialog.returnValue = '';
        });
    }

    /* ------------------------------------------------------------------
     * Submit buttons show a busy state (prevents double submissions)
     * ------------------------------------------------------------------ */
    function initBusyButtons() {
        document.addEventListener('submit', function (event) {
            if (event.defaultPrevented || event.target.method === 'dialog') return;
            const button = event.submitter;
            if (button && button.classList.contains('btn')) {
                window.setTimeout(function () { button.setAttribute('aria-busy', 'true'); }, 0);
            }
        });

        // Coming back with the browser's back button (page restored from cache)
        // must not leave buttons stuck in the busy state
        window.addEventListener('pageshow', function (event) {
            if (!event.persisted) return;
            document.querySelectorAll('.btn[aria-busy="true"]').forEach(function (btn) {
                btn.removeAttribute('aria-busy');
            });
        });
    }

    /* ------------------------------------------------------------------
     * Show/hide password: <button data-password-toggle aria-controls="password">
     * ------------------------------------------------------------------ */
    function initPasswordToggles() {
        document.addEventListener('click', function (event) {
            const button = event.target.closest('[data-password-toggle]');
            if (!button) return;
            const input = document.getElementById(button.getAttribute('aria-controls'));
            if (!input) return;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(show));
            button.setAttribute('aria-label', show ? 'Fshih fjalëkalimin' : 'Shfaq fjalëkalimin');
            const use = button.querySelector('use');
            if (use) {
                use.setAttribute('href', use.getAttribute('href').replace(/#.*$/, show ? '#eye-off' : '#eye'));
            }
        });
    }

    /* ------------------------------------------------------------------
     * Gentle reveal on scroll for [data-reveal] (below the fold only)
     * ------------------------------------------------------------------ */
    function initReveal() {
        const items = document.querySelectorAll('[data-reveal]');
        if (reduceMotion || !('IntersectionObserver' in window) || items.length === 0) return;

        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                entry.target.classList.remove('is-pending');
                entry.target.classList.add('is-revealed');
                observer.unobserve(entry.target);
            });
        }, { rootMargin: '0px 0px -8% 0px' });

        items.forEach(function (item) {
            if (item.getBoundingClientRect().top > window.innerHeight) {
                item.classList.add('is-pending');
                observer.observe(item);
            }
        });
    }

    /* ------------------------------------------------------------------
     * Masthead shadow once the page is scrolled
     * ------------------------------------------------------------------ */
    function initMasthead() {
        const masthead = document.querySelector('.masthead');
        if (!masthead) return;
        let ticking = false;
        window.addEventListener('scroll', function () {
            if (ticking) return;
            ticking = true;
            window.requestAnimationFrame(function () {
                masthead.classList.toggle('is-scrolled', window.scrollY > 8);
                ticking = false;
            });
        }, { passive: true });
    }

    /* ------------------------------------------------------------------
     * <button data-print> opens the browser's print dialog
     * ------------------------------------------------------------------ */
    function initPrint() {
        document.addEventListener('click', function (event) {
            if (event.target.closest('[data-print]')) window.print();
        });
    }

    /* ------------------------------------------------------------------
     * A grid of inputs typed like the printed timetable:
     *   <table data-sheet-grid> … <td><input></td> …
     * Up/Down (and Enter) go to the same period of the class above/below;
     * Left/Right at the edge of a number go to the cell beside it.
     * ------------------------------------------------------------------ */
    function initSheetGrids() {
        document.querySelectorAll('[data-sheet-grid]').forEach(function (table) {
            table.addEventListener('keydown', function (event) {
                const input = event.target.closest('input');
                if (!input || event.altKey || event.ctrlKey || event.metaKey) return;

                const cell = input.closest('td');
                const row = cell.parentElement;
                let target = null;

                if (event.key === 'ArrowUp' || event.key === 'ArrowDown' || event.key === 'Enter') {
                    const rows = Array.prototype.filter.call(table.querySelectorAll('tbody tr'), function (tr) {
                        return tr.querySelector('input') !== null;
                    });
                    const step = event.key === 'ArrowUp' || (event.key === 'Enter' && event.shiftKey) ? -1 : 1;
                    const next = rows[rows.indexOf(row) + step];
                    const column = Array.prototype.indexOf.call(row.children, cell);
                    target = next && next.children[column] ? next.children[column].querySelector('input') : null;
                    event.preventDefault();   // Enter never submits the whole sheet by accident
                } else if (event.key === 'ArrowRight' && input.selectionStart === input.value.length) {
                    target = cell.nextElementSibling ? cell.nextElementSibling.querySelector('input') : null;
                } else if (event.key === 'ArrowLeft' && input.selectionEnd === 0) {
                    target = cell.previousElementSibling ? cell.previousElementSibling.querySelector('input') : null;
                }

                if (target) {
                    event.preventDefault();
                    target.focus();
                    target.select();
                }
            });
        });
    }

    /* ------------------------------------------------------------------
     * File pickers: <label class="file-drop" data-file-drop> holding an
     * <input type="file" multiple data-max-files data-max-bytes>, followed by
     * <ul data-file-list>. Lists the chosen files (name and size), flags any
     * that are too large or too many — the server checks again — and accepts
     * files dropped onto the zone.
     * ------------------------------------------------------------------ */
    function initFilePickers() {
        function size(bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1048576) return Math.max(1, Math.round(bytes / 1024)) + ' KB';
            return (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB';
        }

        document.querySelectorAll('[data-file-drop]').forEach(function (zone) {
            const input = zone.querySelector('input[type="file"]');
            const list = zone.parentElement.querySelector('[data-file-list]');
            if (!input || !list) return;

            const maxBytes = Number(input.getAttribute('data-max-bytes')) || 0;
            const maxFiles = Number(input.getAttribute('data-max-files')) || 0;
            const hint = zone.querySelector('[data-drop-hint]');
            if (hint) hint.hidden = false;

            function render() {
                const files = Array.prototype.slice.call(input.files || []);
                list.textContent = '';

                files.forEach(function (file) {
                    const tooLarge = maxBytes > 0 && file.size > maxBytes;
                    const item = document.createElement('li');
                    const row = document.createElement('span');
                    const name = document.createElement('span');
                    const meta = document.createElement('span');
                    row.className = 'file-list__item' + (tooLarge ? ' is-invalid' : '');
                    name.className = 'file-list__name';
                    meta.className = 'file-list__meta';
                    name.textContent = file.name;
                    meta.textContent = size(file.size) + (tooLarge ? ' · shumë i madh' : '');
                    row.appendChild(name);
                    row.appendChild(meta);
                    item.appendChild(row);
                    list.appendChild(item);
                });

                if (maxFiles > 0 && files.length > maxFiles) {
                    const item = document.createElement('li');
                    const row = document.createElement('span');
                    row.className = 'file-list__item is-invalid';
                    row.textContent = 'Mund të shtoni edhe ' + maxFiles + (maxFiles === 1 ? ' skedar.' : ' skedarë.');
                    item.appendChild(row);
                    list.appendChild(item);
                }

                list.hidden = files.length === 0;
            }

            input.addEventListener('change', render);

            ['dragenter', 'dragover'].forEach(function (type) {
                zone.addEventListener(type, function (event) {
                    event.preventDefault();
                    zone.classList.add('is-dragover');
                });
            });
            ['dragleave', 'drop'].forEach(function (type) {
                zone.addEventListener(type, function () { zone.classList.remove('is-dragover'); });
            });
            zone.addEventListener('drop', function (event) {
                event.preventDefault();
                if (event.dataTransfer && event.dataTransfer.files.length > 0) {
                    input.files = event.dataTransfer.files;
                    render();
                }
            });
        });
    }

    /* The mark a share of the points suggests (GradeScale::suggest on the server):
     * thresholds are the minimum percentages for 2, 3, 4 and 5. */
    function suggestMark(percent, thresholds) {
        let mark = 1;
        thresholds.forEach(function (minimum, index) {
            if (percent >= minimum) mark = index + 2;
        });
        return mark;
    }

    /* ------------------------------------------------------------------
     * Points suggest a mark: <input data-points data-max="20"
     * data-thresholds="50,65,80,90"> in a form with radios name="grade" and an
     * element [data-grade-suggestion]. The suggestion is chosen for the
     * teacher until they pick a mark themselves; the server suggests the same.
     * ------------------------------------------------------------------ */
    function initGradeSuggestions() {
        document.querySelectorAll('[data-points]').forEach(function (input) {
            const form = input.form;
            const note = form ? form.querySelector('[data-grade-suggestion]') : null;
            if (!form || !note) return;

            const max = Number(input.getAttribute('data-max'));
            const thresholds = (input.getAttribute('data-thresholds') || '50,65,80,90').split(',').map(Number);
            const radios = Array.prototype.slice.call(form.querySelectorAll('input[name="grade"]'));
            const idle = note.getAttribute('data-idle') || note.textContent;
            let picked = radios.some(function (radio) { return radio.checked; });

            radios.forEach(function (radio) {
                radio.addEventListener('change', function () { picked = true; });
            });

            input.addEventListener('input', function () {
                const raw = input.value.trim().replace(',', '.');
                const points = Number(raw);
                if (raw === '' || isNaN(points) || max <= 0) {
                    note.textContent = idle;
                    return;
                }
                if (points < 0 || points > max) {
                    note.textContent = 'Pikët shkojnë nga 0 deri në ' + String(max).replace('.', ',') + '.';
                    return;
                }

                const percent = points / max * 100;
                const mark = suggestMark(percent, thresholds);

                const radio = radios.filter(function (r) { return r.value === String(mark); })[0];
                const word = radio ? radio.closest('label').querySelector('[data-grade-word]') : null;
                note.textContent = 'Sipas pikëve (' + Math.round(percent) + ' %): ' + mark + (word ? ' · ' + word.textContent : '');
                if (!picked && radio) radio.checked = true;
            });
        });
    }

    /* ------------------------------------------------------------------
     * The results of an assessment: <table data-results data-max="20"
     * data-thresholds="50,65,80,90">, a row [data-result-row] per student
     * with [data-result-points] and [data-result-grade]. While a mark is left
     * empty, its placeholder shows the mark the points suggest: the one the
     * server gives when the row is saved without a mark.
     * ------------------------------------------------------------------ */
    function initResultGrids() {
        document.querySelectorAll('[data-results][data-max]').forEach(function (table) {
            const max = Number(table.getAttribute('data-max'));
            const thresholds = (table.getAttribute('data-thresholds') || '50,65,80,90').split(',').map(Number);
            if (!(max > 0)) return;

            table.addEventListener('input', function (event) {
                const input = event.target.closest('[data-result-points]');
                const row = input ? input.closest('[data-result-row]') : null;
                const grade = row ? row.querySelector('[data-result-grade]') : null;
                if (!grade) return;

                const raw = input.value.trim().replace(',', '.');
                const points = Number(raw);
                grade.placeholder = raw === '' || isNaN(points) || points < 0 || points > max
                    ? '–'
                    : String(suggestMark(points / max * 100, thresholds));
            });
        });
    }

    /* ------------------------------------------------------------------
     * After a form comes back with errors, put the cursor in the first
     * field that needs attention
     * ------------------------------------------------------------------ */
    function initFocusFirstError() {
        const invalid = document.querySelector('main [aria-invalid="true"]');
        if (invalid && !document.querySelector('[autofocus]')) invalid.focus();
    }

    /* ------------------------------------------------------------------
     * A field needed for one choice only:
     *   <div class="field" data-shown-for="audience" data-shown-value="class">
     * is shown while the radio named "audience" with the value "class" is
     * checked. Without JavaScript it simply stays visible (the server
     * ignores it for the other choices).
     * ------------------------------------------------------------------ */
    function initShownFor() {
        document.querySelectorAll('[data-shown-for]').forEach(function (field) {
            const form = field.closest('form');
            if (!form) return;

            const name = field.getAttribute('data-shown-for');
            const value = field.getAttribute('data-shown-value');
            const radios = Array.prototype.filter.call(form.elements, function (element) {
                return element.type === 'radio' && element.name === name;
            });
            if (radios.length === 0) return;

            function update() {
                const checked = radios.filter(function (radio) { return radio.checked; })[0];
                field.hidden = !checked || checked.value !== value;
            }

            radios.forEach(function (radio) { radio.addEventListener('change', update); });
            update();
        });
    }

    initToggles();
    initPrint();
    initSheetGrids();
    initFilePickers();
    initGradeSuggestions();
    initResultGrids();
    initShownFor();
    initFocusFirstError();
    initDropdowns();
    initTabs();
    initDismiss();
    initConfirm();
    initBusyButtons();
    initPasswordToggles();
    initReveal();
    initMasthead();
})();
