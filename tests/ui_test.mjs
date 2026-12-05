// Responsive and accessibility checks in a real browser (T22).
//
// Drives Chrome headless through the DevTools protocol (Node's own WebSocket,
// no packages) and opens every page of every role — the public site, the
// student's, the teacher's and the administrator's — at a phone (375 px), a
// tablet (768 px) and a desktop (1280 px). On each it checks:
//   - nothing makes the page scroll sideways;
//   - on a phone, buttons, fields and menu entries are at least 44 px tall
//     (links inside sentences are exempt, as WCAG allows);
//   - every field, button and link has a name a screen reader can say,
//     images have alt text, IDs are unique and every aria reference exists;
//   - one <h1>, headings that never skip a level, lang="sq", a title, one
//     <main>, and a skip link as the first stop of the keyboard, which takes
//     the focus to the content; the focus is always visible;
// and, with reduced motion asked for, nothing waits to fade in and
// transitions are cut short. The assistant (T25): its button is big enough,
// it opens with the focus in the question, Escape closes it, and a
// conversation kept for the tab comes back on the next page as text.
//
// Needs Node 22+ and Chrome (or Edge). Development database only; it reads,
// it does not change anything (signing in updates "last sign-in").
//
//   node tests/ui_test.mjs
import { spawn, spawnSync } from 'node:child_process';
import { mkdtempSync, rmSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const BASE = process.env.BASE_URL ?? 'http://localhost/lms-system';
const MYSQL = process.env.MYSQL_BIN ?? 'C:/xampp_ick/mysql/bin/mysql.exe';
const BROWSERS = [process.env.CHROME_BIN, 'C:/Program Files/Google/Chrome/Application/chrome.exe',
  'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'].filter(Boolean);
const PORT = 9333 + Math.floor(Math.random() * 500);
// 320 px is the width WCAG 1.4.10 (reflow) asks a page to fit; 375 a common phone; 768 a tablet
const WIDTHS = [[320, 640, true], [375, 812, true], [768, 1024, true], [1280, 800, false]];

let pass = 0, fail = 0;
const ok = (label, detail = '') => { pass++; console.log(`PASS  ${label.padEnd(62)} ${detail}`); };
const bad = (label, detail) => { fail++; console.log(`FAIL  ${label.padEnd(62)} ${detail}`); };
const sql = (query) => spawnSync(MYSQL, ['-u', 'root', '-N', '--default-character-set=utf8mb4', 'kuvendi_lms', '-e', query], { encoding: 'utf8' })
  .stdout.trim().replace(/\r/g, '');

// ------------------------------------------------------------------ the browser
const chrome = BROWSERS.find((path) => existsSync(path));
if (!chrome) { console.log('Chrome or Edge is needed for this test.'); process.exit(1); }
const profile = mkdtempSync(join(tmpdir(), 'lms-ui-'));
const proc = spawn(chrome, ['--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${profile}`, '--no-first-run',
  '--no-default-browser-check', '--disable-gpu', '--hide-scrollbars', 'about:blank'], { stdio: 'ignore' });

let wsUrl = null;
for (let i = 0; i < 60 && !wsUrl; i++) {
  await new Promise((r) => setTimeout(r, 250));
  try { wsUrl = (await (await fetch(`http://127.0.0.1:${PORT}/json/version`)).json()).webSocketDebuggerUrl; } catch { /* not up yet */ }
}
if (!wsUrl) { console.log('The browser did not start.'); proc.kill(); process.exit(1); }

const ws = new WebSocket(wsUrl);
await new Promise((resolve) => ws.addEventListener('open', resolve, { once: true }));
let nextId = 0;
const pending = new Map();
const listeners = new Set();
ws.addEventListener('message', (event) => {
  const msg = JSON.parse(event.data);
  if (msg.id && pending.has(msg.id)) {
    const { resolve, reject } = pending.get(msg.id);
    pending.delete(msg.id);
    msg.error ? reject(new Error(msg.error.message)) : resolve(msg.result);
  } else {
    for (const listener of listeners) listener(msg);
  }
});
const send = (method, params = {}, sessionId) => new Promise((resolve, reject) => {
  const id = ++nextId;
  pending.set(id, { resolve, reject });
  ws.send(JSON.stringify({ id, method, params, sessionId }));
});
const waitFor = (method, sessionId, timeout = 20000) => new Promise((resolve, reject) => {
  const listener = (msg) => { if (msg.method === method && msg.sessionId === sessionId) { done(); resolve(msg.params); } };
  const timer = setTimeout(() => { done(); reject(new Error(`no ${method}`)); }, timeout);
  const done = () => { clearTimeout(timer); listeners.delete(listener); };
  listeners.add(listener);
});

/** A tab with its own cookies (one person). */
async function tab() {
  const { browserContextId } = await send('Target.createBrowserContext');
  const { targetId } = await send('Target.createTarget', { url: 'about:blank', browserContextId });
  const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });
  await send('Page.enable', {}, sessionId);
  await send('Runtime.enable', {}, sessionId);
  const page = {
    async go(path) {
      const loaded = waitFor('Page.loadEventFired', sessionId);
      const result = await send('Page.navigate', { url: BASE + path }, sessionId);
      if (result.errorText) throw new Error(result.errorText);
      await loaded;
    },
    async run(expression) {
      const { result, exceptionDetails } = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }, sessionId);
      if (exceptionDetails) throw new Error(exceptionDetails.exception?.description ?? exceptionDetails.text);
      return result.value;
    },
    async size(width, height, mobile) {
      await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile }, sessionId);
    },
    async key(key, code, keyCode, shift = false) {
      const base = { key, code, windowsVirtualKeyCode: keyCode, modifiers: shift ? 8 : 0 };
      await send('Input.dispatchKeyEvent', { type: 'rawKeyDown', ...base }, sessionId);
      await send('Input.dispatchKeyEvent', { type: 'keyUp', ...base }, sessionId);
    },
    async media(features) { await send('Emulation.setEmulatedMedia', { features }, sessionId); },
    /** Runs something that loads another page (a form sent), and waits for it. */
    async navigateBy(expression) {
      const loaded = waitFor('Page.loadEventFired', sessionId);
      await this.run(expression);
      await loaded;
    },
  };
  return page;
}

async function signIn(page, login, password) {
  await page.go('/hyr');
  await page.navigateBy(`(() => {
    document.querySelector('input[name="login"]').value = ${JSON.stringify(login)};
    document.querySelector('input[name="password"]').value = ${JSON.stringify(password)};
    document.querySelector('input[name="login"]').form.submit(); return true; })()`);
  return page.run('location.pathname.replace(/^\\/lms-system/, "")');
}

// ------------------------------------------------------------------ the checks, run in the page
const LAYOUT = `(() => {
  const width = document.documentElement.clientWidth;
  const problems = [];
  if (document.documentElement.scrollWidth > width + 1) {
    const wide = [...document.querySelectorAll('body *')].filter((el) => {
      const r = el.getBoundingClientRect();
      if (r.width === 0 || r.right <= width + 1) return false;
      for (let p = el.parentElement; p; p = p.parentElement) {
        const o = getComputedStyle(p).overflowX;
        if (o === 'auto' || o === 'scroll' || o === 'hidden' || o === 'clip') return false;
      }
      return true;
    }).slice(0, 3).map((el) => el.tagName.toLowerCase() + '.' + [...el.classList].join('.'));
    problems.push('scrolls sideways by ' + (document.documentElement.scrollWidth - width) + ' px: ' + wide.join(', '));
  }
  return problems;
})()`;

const TARGETS = `(() => {
  const small = [];
  const controls = document.querySelectorAll('button, input:not([type=hidden]):not([type=checkbox]):not([type=radio]), select, textarea, summary, a.btn, .sidebar__link, .tabbar__item, .segmented__item, .pagination a, .pill, .site-nav a, .site-menu__links a');
  for (const el of controls) {
    const r = el.getBoundingClientRect();
    if (r.width <= 2 || r.height <= 2) continue;                    // not shown, or a file field used through its label
    const s = getComputedStyle(el);
    if (s.visibility === 'hidden' || el.closest('[hidden], dialog:not([open]), [aria-hidden="true"]')) continue;
    if (el.getAttribute('tabindex') === '-1') continue;             // not for people (a trap for robots, a default button)
    // The timetable in numbers mirrors the printed sheet and is typed at a desk: WCAG's 24 px there
    const least = el.closest('.sheet') ? 24 : 44;
    if (r.height < least - 0.5) small.push((el.getAttribute('aria-label') || el.innerText || el.name || el.className).trim().slice(0, 30) + ' ' + Math.round(r.height) + 'px');
  }
  return small;
})()`;

const A11Y = `(() => {
  const problems = [];
  const name = (el) => (el.getAttribute('aria-label') || '').trim()
    || (el.getAttribute('aria-labelledby') || '').split(/\\s+/).map((id) => document.getElementById(id)?.innerText || '').join(' ').trim()
    || (el.labels && [...el.labels].map((l) => l.innerText).join(' ').trim())
    || (el.innerText || '').trim()
    || [...el.querySelectorAll('img[alt]')].map((i) => i.alt).join(' ').trim()
    || (el.getAttribute('title') || '').trim()
    || (el.type === 'submit' || el.type === 'button' ? (el.value || '').trim() : '');
  // Rendered now (a closed menu's entries are not), and not hidden from screen readers
  // (a folded <details> keeps its content's boxes but does not render it: checkVisibility() knows)
  const shown = (el) => !el.closest('[hidden], [aria-hidden="true"], template')
    && (el.checkVisibility ? el.checkVisibility({ visibilityProperty: true }) : el.getClientRects().length > 0);
  for (const el of document.querySelectorAll('input:not([type=hidden]), select, textarea')) {
    if (shown(el) && !name(el)) problems.push('a field without a label: ' + (el.name || el.id || el.type));
  }
  for (const el of document.querySelectorAll('button, a[href], summary, [role=button]')) {
    if (shown(el) && !name(el)) problems.push('a ' + el.tagName.toLowerCase() + ' without a name: ' + (el.className || el.getAttribute('href')));
  }
  for (const img of document.querySelectorAll('img')) if (!img.hasAttribute('alt')) problems.push('an image without alt: ' + img.src.split('/').pop());
  const ids = {};
  for (const el of document.querySelectorAll('[id]')) ids[el.id] = (ids[el.id] || 0) + 1;
  for (const [id, n] of Object.entries(ids)) if (n > 1) problems.push('the id "' + id + '" is used ' + n + ' times');
  for (const el of document.querySelectorAll('[aria-describedby], [aria-labelledby], [aria-controls]')) {
    for (const attr of ['aria-describedby', 'aria-labelledby', 'aria-controls']) {
      for (const id of (el.getAttribute(attr) || '').split(/\\s+/).filter(Boolean)) if (!document.getElementById(id)) problems.push(attr + ' points to a missing "' + id + '"');
    }
  }
  const h1 = document.querySelectorAll('h1');
  if (h1.length !== 1) problems.push(h1.length + ' h1 headings');
  let level = 0;
  for (const h of document.querySelectorAll('h1, h2, h3, h4, h5, h6')) {
    if (!shown(h) && !h.classList.contains('visually-hidden')) continue;
    const l = Number(h.tagName[1]);
    if (level && l > level + 1) problems.push('a heading skips from h' + level + ' to h' + l + ': ' + h.innerText.trim().slice(0, 30));
    level = l;
  }
  if (document.documentElement.lang !== 'sq') problems.push('lang is "' + document.documentElement.lang + '"');
  if (!document.title.trim()) problems.push('no title');
  if (document.querySelectorAll('main').length !== 1) problems.push(document.querySelectorAll('main').length + ' main landmarks');
  for (const el of document.querySelectorAll('[tabindex]')) if (Number(el.getAttribute('tabindex')) > 0) problems.push('a positive tabindex');
  return problems;
})()`;

const FOCUS = `(() => {
  const el = document.activeElement;
  if (!el || el === document.body) return { first: 'nothing', visible: false };
  // Read the ring as it settles: a background tab draws no frames, so running transitions are finished here
  el.getAnimations({ subtree: true }).forEach((a) => a.finish());
  const s = getComputedStyle(el);
  return { first: (el.innerText || el.getAttribute('aria-label') || '').trim()
                  || el.tagName.toLowerCase() + (el.type ? '[' + el.type + ']' : '') + (el.name ? ' ' + el.name : ''),
           href: el.getAttribute('href'),
           // a ring on the element, or on a pseudo-element drawn over its card (a "stretched" link)
           visible: [s, getComputedStyle(el, '::after'), getComputedStyle(el, '::before')]
             .some((c) => (c.outlineStyle !== 'none' && parseFloat(c.outlineWidth) > 0)
               || (c.boxShadow && c.boxShadow !== 'none' && !/^rgba\\(0, 0, 0, 0\\) 0px 0px 0px 0px$/.test(c.boxShadow))) };
})()`;

// ------------------------------------------------------------------ the pages
const year = sql('SELECT id FROM academic_years WHERE is_current = 1');
const teacher = sql("SELECT id FROM users WHERE username = 'prove.mesimdhenes'");
const ariana = sql("SELECT id FROM users WHERE username = 'ariana.gashi'");
const cls = sql(`SELECT class_id FROM enrollments WHERE student_id = ${ariana} AND academic_year_id = ${year}`);
const cs = sql(`SELECT id FROM class_subjects WHERE class_id = ${cls} AND teacher_id = ${teacher} LIMIT 1`);
const hw = sql(`SELECT id FROM assignments WHERE class_subject_id = ${cs} AND status = 'published' ORDER BY id LIMIT 1`);
const sub = sql(`SELECT id FROM submissions WHERE assignment_id = ${hw || 0} ORDER BY id LIMIT 1`);
const test = sql(`SELECT id FROM assessments WHERE class_subject_id = ${cs} ORDER BY id LIMIT 1`);
const post = sql("SELECT id FROM posts WHERE status = 'published' ORDER BY id LIMIT 1");
const slug = sql(`SELECT slug FROM posts WHERE id = ${post || 0}`);
const subject = sql(`SELECT subject_id FROM class_subjects WHERE id = ${cs}`);

const people = [
  ['a visitor', null, null, ['/', '/lajme', ...(slug ? [`/lajme/${slug}`] : []), '/rreth-nesh', '/programet', '/pyetje-te-shpeshta',
    '/kontakti', '/hyr', '/nuk-ekziston']],
  ['a student', 'ariana.gashi', 'Nxenes-Demo-2026', ['/stafi', '/nxenesi', '/nxenesi/orari', '/nxenesi/lendet', `/nxenesi/lendet/${cs}`, '/nxenesi/detyrat',
    ...(hw ? [`/nxenesi/detyrat/${hw}`] : []), '/nxenesi/vleresimet', '/nxenesi/notat', '/nxenesi/njoftimet', '/lajmerimet', '/profili']],
  ['a teacher', 'prove.mesimdhenes', 'Prove-Mesimdhenes-2026', ['/mesimdhenesi', '/mesimdhenesi/orari', '/mesimdhenesi/klasat',
    `/mesimdhenesi/klasat/${cs}`, '/mesimdhenesi/detyrat', '/mesimdhenesi/detyrat/krijo', ...(hw ? [`/mesimdhenesi/detyrat/${hw}`] : []),
    ...(sub ? [`/mesimdhenesi/dorezimet/${sub}`] : []), '/mesimdhenesi/vleresimet', '/mesimdhenesi/vleresimet/krijo',
    ...(test ? [`/mesimdhenesi/vleresimet/${test}`] : []), `/mesimdhenesi/klasat/${cs}/ditari`, `/mesimdhenesi/klasat/${cs}/nxenesit/${ariana}`,
    '/mesimdhenesi/njoftimet', '/mesimdhenesi/njoftimet/krijo', '/profili']],
  ['an administrator', 'prove.admin', 'Prove-Admin-2026', ['/admin', '/admin/nxenesit', '/admin/nxenesit/shto', '/admin/mesimdhenesit',
    '/admin/perdoruesit', `/admin/perdoruesit/${ariana}/ndrysho`, '/admin/klasat', '/admin/klasat/shto', `/admin/klasat/${cls}`,
    '/admin/orari', `/admin/orari/klasa/${cls}`, `/admin/orari/mesimdhenesi/${teacher}`, '/admin/orari/numrat', '/admin/orari/oret',
    '/admin/kujdestaria', '/admin/plani-mesimor', '/admin/plani-mesimor/12', '/admin/lendet', `/admin/lendet/${subject}/ndrysho`,
    '/admin/sallat', '/admin/vitet-shkollore', '/admin/notat', '/admin/njoftimet', '/admin/njoftimet/shto', '/admin/lajmet',
    '/admin/lajmet/shto', ...(post ? [`/admin/lajmet/${post}`] : []), '/admin/kategorite', '/admin/detyrat', ...(hw ? [`/admin/detyrat/${hw}`] : []),
    '/admin/mesazhet', '/admin/faqja', '/admin/faqja/pyetjet', '/admin/faqja/lidhjet', '/admin/cilesimet', '/admin/statistikat', '/admin/aktiviteti']],
];

// ------------------------------------------------------------------ run
try {
  for (const [who, login, password, pages] of people) {
    console.log(`== ${who} ==`);
    const page = await tab();
    if (login) {
      const landed = await signIn(page, login, password);
      if (landed === '/hyr') { bad(`${who} signs in`, 'still on /hyr'); continue; }
    }
    for (const path of pages) {
      const issues = [];
      for (const [width, height, mobile] of WIDTHS) {
        await page.size(width, height, mobile);
        await page.go(path);
        for (const p of await page.run(LAYOUT)) issues.push(`${width}px: ${p}`);
        if (width === 375) {
          const small = await page.run(TARGETS);
          if (small.length) issues.push(`375px: under 44 px: ${small.slice(0, 4).join('; ')}${small.length > 4 ? ` (+${small.length - 4})` : ''}`);
        }
      }
      for (const p of await page.run(A11Y)) issues.push(p);
      // The keyboard: the first Tab reaches the skip link, which takes the focus to the content
      // The keyboard, with transitions cut short so each stop's ring is read as it settles
      await page.media([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
      // Start from the top of the page, as a fresh visit does (also past a field that took the focus itself)
      await page.run(`(() => { window.scrollTo(0, 0); const b = document.body; b.setAttribute('tabindex', '-1'); b.focus(); b.removeAttribute('tabindex'); return true; })()`);
      await page.key('Tab', 'Tab', 9);
      const first = await page.run(FOCUS);
      if (!/Kalo te përmbajtja/.test(first.first)) issues.push(`the first Tab stops on "${first.first}", not the skip link`);
      else if (!first.visible) issues.push('the skip link is focused without a visible focus');
      else {
        await page.key('Enter', 'Enter', 13);
        await new Promise((r) => setTimeout(r, 150));
        const target = await page.run(`(() => { const t = document.querySelector(${JSON.stringify(first.href || '#main')}); return !!t && (document.activeElement === t || t.contains(document.activeElement) || location.hash === ${JSON.stringify(first.href || '#main')}); })()`);
        if (!target) issues.push('the skip link does not lead to the content');
      }
      // The next stops of the keyboard: each one shows where the focus is
      const unseen = [];
      for (let stop = 0; stop < 25; stop++) {
        await page.key('Tab', 'Tab', 9);
        const now = await page.run(FOCUS);
        if (now.first === 'nothing') break;
        if (!now.visible) unseen.push(now.first.slice(0, 25) || now.href || '?');
      }
      if (unseen.length) issues.push(`focus not visible on: ${[...new Set(unseen)].slice(0, 4).join('; ')}`);
      await page.media([]);
      issues.length ? bad(path, issues.join(' | ')) : ok(path, 'phone, tablet, desktop; labels, headings, keyboard');
    }
  }

  console.log('== reduced motion ==');
  const page = await tab();
  await page.media([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
  await page.size(1280, 800, false);
  await page.go('/');
  const waiting = await page.run('document.querySelectorAll("[data-reveal].is-pending").length');
  waiting === 0 ? ok('with reduced motion nothing waits to fade in', '0') : bad('with reduced motion nothing waits to fade in', `${waiting} waiting`);
  const duration = await page.run('parseFloat(getComputedStyle(document.querySelector(".btn")).transitionDuration)');
  duration <= 0.01 ? ok('  and transitions are cut short', `${duration}s`) : bad('  and transitions are cut short', `${duration}s`);
  const normal = await tab();
  await normal.size(1280, 800, false);
  await normal.go('/');
  const hidden = await normal.run('document.querySelectorAll("[data-reveal].is-pending").length');
  hidden > 0 ? ok('without it, what is below the fold waits to fade in', String(hidden)) : bad('without it, what is below the fold waits to fade in', '0');

  // The assistant (T25): its button, the panel, the keyboard, and answers kept as text
  console.log('== the assistant ==');
  const chat = await tab();
  await chat.size(375, 812, true);
  await chat.go('/');
  const shown = await chat.run(`(() => { const a = document.querySelector('[data-assistant]'); return !!a && !a.hidden; })()`);
  if (!shown) {
    bad('the assistant', 'not on the page: set ai.key in config/config.local.php (see tests/assistant_test.sh)');
  } else {
    ok('its button shows once its script runs', 'phone');
    const opened = await chat.run(`(() => {
      const toggle = document.querySelector('[data-assistant-toggle]');
      const size = toggle.getBoundingClientRect();
      toggle.click();
      const panel = document.getElementById('assistant-panel').getBoundingClientRect();
      return { height: Math.round(size.height), width: Math.round(size.width), name: toggle.textContent.trim(),
               expanded: toggle.getAttribute('aria-expanded'), open: !document.getElementById('assistant-panel').hidden,
               focus: document.activeElement === document.getElementById('assistant-question'),
               inside: panel.left >= 0 && panel.right <= document.documentElement.clientWidth && panel.top >= 0 }; })()`);
    opened.height >= 44 && opened.width >= 44 ? ok('  the button is big enough to tap', `${opened.width}×${opened.height}`) : bad('  the button is big enough to tap', `${opened.width}×${opened.height}`);
    opened.name === 'Pyet asistentin' ? ok('  it has a name for screen readers', opened.name) : bad('  it has a name for screen readers', opened.name);
    opened.open && opened.expanded === 'true' && opened.focus ? ok('  it opens the panel, the focus in the question', 'aria-expanded') : bad('  it opens the panel, the focus in the question', JSON.stringify(opened));
    opened.inside ? ok('  the panel fits the phone\'s screen', '375 px') : bad('  the panel fits the phone\'s screen', 'outside');
    await chat.key('Escape', 'Escape', 27);
    const closed = await chat.run(`(() => ({ open: !document.getElementById('assistant-panel').hidden,
      focus: document.activeElement === document.querySelector('[data-assistant-toggle]') }))()`);
    !closed.open && closed.focus ? ok('  Escape closes it, back on the button', 'focus') : bad('  Escape closes it, back on the button', JSON.stringify(closed));
    // An answer with markup in it, kept for the tab, comes back as text on the next page. The panel
    // opens again as it was on a wide screen, but not on a phone, where it would cover the new page
    await chat.run(`sessionStorage.setItem('kai-assistant', JSON.stringify({ scope: 'guest', open: true, items: [{ who: 'bot', text: '<img src=x><b>T25</b>' }] })); true`);
    const kept = {};
    for (const [label, width, height, mobile] of [['phone', 375, 812, true], ['desktop', 1280, 800, false]]) {
      await chat.size(width, height, mobile);
      await chat.go('/lajme');
      kept[label] = await chat.run(`(() => { const log = document.querySelector('[data-assistant-log]');
        return { text: log.textContent.includes('<img src=x><b>T25</b>'), markup: !!log.querySelector('img, b'),
                 open: !document.getElementById('assistant-panel').hidden }; })()`);
    }
    kept.phone.text && !kept.phone.markup && kept.desktop.text && !kept.desktop.markup
      ? ok('  the conversation follows to the next page, as text', 'no markup') : bad('  the conversation follows to the next page, as text', JSON.stringify(kept));
    !kept.phone.open && kept.desktop.open
      ? ok('  the panel opens again on a wide screen, not on a phone', 'desktop open, phone closed') : bad('  the panel opens again on a wide screen, not on a phone', JSON.stringify(kept));

    // T28: a question the portal answers by itself (no model needed), then questions to try next as chips
    await chat.run(`sessionStorage.removeItem('kai-assistant'); true`);
    await chat.go('/lajme');
    const asked = await chat.run(`(async () => {
      if (document.getElementById('assistant-panel').hidden) document.querySelector('[data-assistant-toggle]').click();
      document.getElementById('assistant-question').value = 'Kur fillon mësimi?';
      document.querySelector('[data-assistant-form]').requestSubmit();
      const log = document.querySelector('[data-assistant-log]');
      for (let i = 0; i < 80; i++) {
        const who = log.lastElementChild && log.lastElementChild.getAttribute('data-who');
        if (who === 'bot' || who === 'error') break;
        await new Promise((r) => setTimeout(r, 250));
      }
      const last = log.lastElementChild;
      const chips = document.querySelector('[data-assistant-chips]');
      return { who: last.getAttribute('data-who'), text: last.textContent, shown: !chips.hidden,
               chips: Array.from(chips.querySelectorAll('button')).map((b) => b.textContent),
               tall: Array.from(chips.querySelectorAll('button')).every((b) => b.getBoundingClientRect().height >= 44) }; })()`);
    asked.who === 'bot' && asked.text.includes('Paradite (08:00')
      ? ok('  a question the portal answers by itself', 'the bell times') : bad('  a question the portal answers by itself', JSON.stringify(asked));
    asked.shown && asked.chips.length === 3 && asked.tall
      ? ok('  then questions to try next, big enough to tap', asked.chips.join(' | ')) : bad('  then questions to try next, big enough to tap', JSON.stringify(asked));
    // A link kept for the tab comes back only when it leads to a page of this site
    await chat.run(`sessionStorage.setItem('kai-assistant', JSON.stringify({ scope: 'guest', open: true, chips: ['Po nesër?'], items: [
      { who: 'bot', text: 'Një', link: { url: 'javascript:alert(1)', label: 'X' } },
      { who: 'bot', text: 'Dy', link: { url: '//example.org/x', label: 'Y' } },
      { who: 'me', text: 'Tre', link: { url: '/lms-system/kontakti', label: 'Z' } },
      { who: 'bot', text: 'Katër', link: { url: '/lms-system/kontakti', label: 'Hap Kontaktin' } }] })); true`);
    await chat.go('/lajme');
    const links = await chat.run(`Array.from(document.querySelectorAll('[data-assistant-log] a')).map((a) => a.getAttribute('href') + ' ' + a.textContent.trim())`);
    links.length === 1 && links[0] === '/lms-system/kontakti Hap Kontaktin'
      ? ok('  a link only to a page of this site, only in an answer', links[0]) : bad('  a link only to a page of this site, only in an answer', JSON.stringify(links));
    const chipsKept = await chat.run(`Array.from(document.querySelectorAll('[data-assistant-chips] button')).map((b) => b.textContent).join(' | ')`);
    chipsKept === 'Po nesër?' ? ok('  the questions to try next follow to the next page', chipsKept) : bad('  the questions to try next follow to the next page', chipsKept);
    // A conversation kept for someone else (signed in before, on a shared computer) is not shown to the next reader
    await chat.run(`sessionStorage.setItem('kai-assistant', JSON.stringify({ scope: 'u0123456789ab', open: true, items: [{ who: 'bot', text: 'Notat e dikujt tjetër' }] })); true`);
    await chat.go('/lajme');
    const other = await chat.run(`({ shown: document.querySelector('[data-assistant-log]').textContent.includes('Notat e dikujt tjetër'), kept: sessionStorage.getItem('kai-assistant') !== null && sessionStorage.getItem('kai-assistant').includes('dikujt') })`);
    !other.shown && !other.kept ? ok('  someone else’s conversation is dropped, not shown', 'another account') : bad('  someone else’s conversation is dropped, not shown', JSON.stringify(other));
    await chat.run(`sessionStorage.removeItem('kai-assistant'); true`);
  }
} catch (error) {
  bad('the run', error.message);
} finally {
  ws.close();
  proc.kill();
  await new Promise((r) => setTimeout(r, 500));
  try { rmSync(profile, { recursive: true, force: true }); } catch { /* the browser may still hold it */ }
}

console.log(`\nPassed: ${pass}  Failed: ${fail}`);
process.exit(fail === 0 ? 0 : 1);
