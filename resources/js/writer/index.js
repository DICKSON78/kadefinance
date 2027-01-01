/** The place where papers are written. It works on the page itself; the server cleans and keeps what comes from it. */
import { Page } from './page.js';
import * as dress from './dress.js';
import * as table from './table.js';
import { clean } from './paste.js';
import { blocks, put, rangeOf, show, look } from './words.js';

const root = document.getElementById('writer');
const setup = JSON.parse(document.getElementById('writer-setup').textContent);
const one = (what, where = document) => where.querySelector(what);
const all = (what, where = document) => [...where.querySelectorAll(what)];
const make = (tag, name = '', text = '') => Object.assign(document.createElement(tag), { className: name, textContent: text });
const icon = name => make('i', `ph ${name}`);
const tell = words => window.showToast(words, 'error');
const MM = 96 / 25.4;
const words = one('[data-words]');
const paper = one('[data-paper]');
const desk = one('[data-desk]');
const saved = one('[data-saved]');
const look0 = { ...setup.look };
let version = setup.version;
let dirty = false;
let saving = null;
let timer = null;
let isStopped = false;
let isLeaving = false;
let chosen = null;
let brush = null;
let zoom = 1;

document.execCommand('defaultParagraphSeparator', false, 'p');
document.execCommand('enableObjectResizing', false, false);
document.execCommand('enableInlineTableEditing', false, false);

const page = new Page(words, () => { touch(); soon(); });

// ---- Talking to the server ------------------------------------------------------------------------------------------

async function ask(address, method = 'GET', body = null) {
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': one('meta[name="csrf-token"]')?.content ?? '' };
    if (body && ! (body instanceof FormData)) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
    const answer = await fetch(address, { method, headers, body, credentials: 'same-origin' });
    const data = await answer.json().catch(() => ({}));
    if (! answer.ok) {
        const message = answer.status === 413 ? 'This file is too large.' : answer.status === 419 || answer.status === 401 ? 'You are signed out. Sign in again in another tab, then press save here.' : Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? 'That did not work. Try again.';
        throw Object.assign(new Error(message), { status: answer.status });
    }
    if (data.seen) { const seen = one('[data-seen]'); if (seen) { seen.value = data.seen; } }

    return data;
}

const html = () => page.html().replace(/\u200B/g, '').replace(/<(span|b|i|u|strong|em)\b[^>]*><\/\1>/g, '');

function touch() {
    dirty = true;
    if (isStopped) { return; }
    saved.textContent = 'Not saved yet';
    clearTimeout(timer);
    timer = setTimeout(() => save().catch(() => {}), 1500);
}

/** Saves until nothing is left. Whoever calls it goes on only when the words are safe. */
async function save() {
    clearTimeout(timer);
    while (saving) { await saving.catch(() => {}); }
    if (! dirty) { return; }
    saving = (async () => {
        dirty = false;
        saved.textContent = 'Saving…';
        try {
            const answer = await ask(setup.save, 'PUT', { version, title: one('[data-title]').value.trim() || 'Without a name', html: html(), settings: setup.look });
            version = answer.version;
            isStopped = false;
            saved.textContent = dirty ? 'Not saved yet' : `Saved ${answer.saved}`;
            saved.classList.remove('is-bad');
        } catch (problem) {
            dirty = true;
            saved.classList.add('is-bad');
            saved.textContent = problem.status ? 'Not saved' : 'No connection, it tries again';
            if (problem.status === 409) { isStopped = true; one('[data-other]').textContent = problem.message; openModal('wr-other'); } else if (problem.status === 423) { isStopped = true; openModal('wr-locked'); } else if (! problem.status) { clearTimeout(timer); timer = setTimeout(() => save().catch(() => {}), 6000); } else { isStopped = true; tell(problem.message); }
            throw problem;
        }
    })();
    try { await saving; } finally { saving = null; }
    if (dirty && ! isStopped) { await save(); }
}

addEventListener('beforeunload', event => { if (dirty && ! isLeaving) { event.preventDefault(); } });
addEventListener('online', () => { if (dirty && ! isStopped) { save().catch(() => {}); } });
document.addEventListener('visibilitychange', () => { if (document.hidden && dirty && ! isStopped) { save().catch(() => {}); } });

// Any form that leaves the page waits until the words are safe.
document.addEventListener('submit', event => {
    const form = event.target;
    if (form.matches('[data-link-form],[data-unlock]') || form.dataset.isReady) { return; }
    const isSend = form.matches('[data-send]');
    if (! dirty && ! saving && ! isSend) { isLeaving = true; return; }
    event.preventDefault();
    event.stopImmediatePropagation();
    const button = event.submitter;
    save().then(() => {
        if (isSend) {
            all('[name="people[]"]', form).forEach(field => field.remove());
            way.forEach(step => form.append(Object.assign(document.createElement('input'), { type: 'hidden', name: 'people[]', value: step.id })));
        }
        form.dataset.isReady = '1';
        isLeaving = true;
        form.requestSubmit(button?.form === form ? button : undefined);
        delete form.dataset.isReady;
    }).catch(() => {});
}, true);

// ---- How the page stands ----------------------------------------------------------------------------------------------

function dressPage() {
    const look = setup.look;
    let [wide, high] = setup.sizes[look.size];
    if (look.orientation === 'landscape') { [wide, high] = [high, wide]; }
    const set = (name, value) => paper.style.setProperty(name, value);
    set('--wide', `${wide}mm`);
    set('--high', `${high}mm`);
    ['top', 'right', 'bottom', 'left'].forEach(side => set(`--${side}`, `${look[side]}mm`));
    words.style.fontFamily = `"${look.font}",sans-serif`;
    words.style.fontSize = `${look.points}pt`;
    words.style.lineHeight = look.spacing;
    words.lang = look.language === 'sw' ? 'sw' : 'en-GB';
    one('[data-letterhead]').hidden = ! look.letterhead;
    soon();
}

/** Where each page ends, as near as the screen can tell. The PDF is the one that counts. */
function ends() {
    const look = setup.look;
    const high = setup.sizes[look.size][look.orientation === 'landscape' ? 0 : 1] * MM;
    const top = look.top * MM;
    const room = high - top - look.bottom * MM;
    const bottom = words.offsetTop + words.offsetHeight;
    const breaks = all('.page-break', words).map(line => offset(line) + line.offsetHeight / 2);
    const marks = [];
    let from = top;
    while (marks.length < 400) {
        const next = breaks.find(line => line > from && line <= from + room);
        if (next) { from = next; marks.push(null); continue; }
        if (from + room >= bottom) { break; }
        from += room;
        marks.push(from);
    }
    const box = one('[data-ends]');
    box.replaceChildren(...marks.map((at, number) => { if (at === null) { return null; } const line = make('i', '', `Page ${number + 1} ends here`); line.style.top = `${at}px`; return line; }).filter(Boolean));
    one('[data-pages]').textContent = paper.classList.contains('is-flow') ? '' : `${marks.length + 1} ${marks.length ? 'pages' : 'page'}`;

    return marks.length + 1;
}

function offset(line) { let top = 0; for (let at = line; at && at !== paper; at = at.offsetParent) { top += at.offsetTop; } return top; }

const counted = () => { const text = page.text().replace(/\u200B/g, ''); return { text, words: (text.match(/[\p{L}\p{N}]+(?:['’.\-][\p{L}\p{N}]+)*/gu) ?? []).length }; };

let soonTimer = null;
function soon() {
    clearTimeout(soonTimer);
    soonTimer = setTimeout(() => { ends(); one('[data-count]').textContent = `${counted().words.toLocaleString('en')} words`; stand(); inkButton(); }, 250);
}

const signer = () => `${setup.ink?.name ?? ''}${setup.ink?.title ?? ''}`.trim();

/** The button says what it does now: put the signature on the letter, or take it off. */
function inkButton() {
    const button = one('[data-ink-button]');
    if (! button) { return; }
    const isThere = !! one('img.w-ink', words);
    one('span', button).textContent = isThere ? 'Take it off the letter' : 'Add to the letter';
    one('i', button).className = `ph ${isThere ? 'ph-minus' : 'ph-plus'}`;
}

function setZoom(size) {
    zoom = Math.min(3, Math.max(.3, size));
    paper.style.zoom = zoom;
    all('[data-zoom]').forEach(label => { label.textContent = `${Math.round(zoom * 100)}%`; });
    stand();
}

const flow = isOn => { paper.classList.toggle('is-flow', isOn); setZoom(1); soon(); };
const fit = () => setZoom((desk.clientWidth - (innerWidth < 640 ? 16 : 64)) / (paper.offsetWidth || 1));

// ---- The tools --------------------------------------------------------------------------------------------------------

const showTab = name => {
    all('[data-tab]').forEach(tab => tab.setAttribute('aria-selected', String(tab.dataset.tab === name)));
    all('[data-pane]').forEach(pane => { pane.hidden = pane.dataset.pane !== name; });
};
const tabNow = () => one('[data-tab][aria-selected="true"]')?.dataset.tab;

function moreTab(name, isThere) {
    const tab = one(`[data-tab="${name}"]`);
    if (tab.hidden === ! isThere) { return; }
    tab.hidden = ! isThere;
    if (isThere && name === 'picture') { showTab(name); } else if (! isThere && tabNow() === name) { showTab('home'); }
}

/** The tools show how the words are where somebody stands. */
function stand() {
    const range = page.live();
    if (range) {
        ['bold', 'italic', 'underline', 'strikeThrough', 'subscript', 'superscript', 'insertUnorderedList', 'insertOrderedList'].forEach(name => press(name, document.queryCommandState(name)));
        const line = page.here('p,h1,h2,h3,h4,li,td,th');
        const where = line ? getComputedStyle(line).textAlign : 'left';
        all('[data-do="align"]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.value === (/^(start|-webkit-auto)$/.test(where) ? 'left' : where))));
        const block = page.here('h1,h2,h3,.w-title,.w-subtitle,.w-quote');
        const style = block ? (/^H/.test(block.nodeName) ? block.nodeName.toLowerCase() : `p.${['w-title', 'w-subtitle', 'w-quote'].find(name => block.classList.contains(name))}`) : 'p';
        all('[data-do="style"]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.value === style)));
        const now = dress.lookHere(page);
        const size = one('[data-set="size"]');
        if (document.activeElement !== size) { size.value = now.points; }
        one('[data-set="font"]').value = [...one('[data-set="font"]').options].some(font => font.text === now.font) ? now.font : '';
        moreTab('table', !! page.here('td,th'));
    }
    moreTab('picture', !! chosen);
    const handle = one('[data-handle]');
    handle.hidden = ! chosen;
    if (chosen) {
        const [at, box] = [chosen.getBoundingClientRect(), paper.getBoundingClientRect()];
        handle.style.left = `${(at.right - box.left) / zoom - 7}px`;
        handle.style.top = `${(at.bottom - box.top) / zoom - 7}px`;
    }
}

const press = (name, isOn) => all(`[data-do="${name}"]`).forEach(button => button.setAttribute('aria-pressed', String(isOn)));

function choose(picture) {
    chosen?.classList.remove('is-chosen');
    chosen = picture;
    chosen?.classList.add('is-chosen');
    page.last.html = words.innerHTML;
    if (chosen) { one('[data-set="pictureWidth"]').value = parseInt(chosen.style.width, 10) || ''; one('[data-set="pictureWords"]').value = chosen.alt; }
    stand();
}

const closeMenus = except => all('[data-menu]').forEach(menu => { if (menu !== except) { menu.hidden = true; } });

function side(name) {
    const panel = name ? one(`[data-panel="${name}"]`) : null;
    one('[data-side]').hidden = ! panel;
    all('[data-panel]').forEach(other => { other.hidden = other !== panel; });
    if (name !== 'find') { show('found', []); show('found-now', []); }
    if (name !== 'check') { ['spelling', 'grammar', 'punctuation', 'style'].forEach(kind => show(`fault-${kind}`, [])); } else { showFaults(); }
    if (! panel) { return; }
    one('[data-side-name]').textContent = panel.dataset.name;
    if (name === 'find') { const text = page.live()?.toString().trim(); if (text && text.length < 60) { one('[data-find]').value = text; } one('[data-find]').select(); find(); }
    if (name === 'versions') { olds(); }
    if (name === 'send') { sending(ask(setup.way)); }
    if (name === 'check' && ! faults.length) { check(); }
    if (innerWidth < 1024) { panel.scrollIntoView({ block: 'nearest' }); }
}

const nearest = [8, 9, 10, 11, 12, 14, 16, 18, 20, 24, 28, 36, 48, 72];
const place = piece => page.do(() => document.execCommand('insertHTML', false, piece));

/** A block of its own, after the line somebody stands in. */
function after(piece, isInNext = true) {
    page.do(() => {
        const mark = document.createElement('div');
        mark.innerHTML = piece;
        const block = mark.firstElementChild;
        let at = page.here('p,h1,h2,h3,h4,li,pre,blockquote,td,th,div');
        while (at && at.parentElement !== words) { at = at.parentElement; }
        at ? at.after(block) : words.append(block);
        if (at?.matches('p') && ! at.textContent.trim() && ! at.querySelector('img')) { at.remove(); }
        if (! block.nextElementSibling) { block.insertAdjacentHTML('afterend', '<p><br></p>'); }
        page.at(isInNext ? block.nextElementSibling : block);
    });
}

const doing = {
    save: () => { dirty = true; isStopped = false; save().catch(() => {}); },
    async pdf() { await save(); const mark = document.createElement('button'); Object.assign(mark.dataset, { look: 'pdf', lookUrl: `${setup.pdf}?v=${version}-${Date.now() % 1e6}`, lookName: one('[data-title]').value }); mark.hidden = true; document.body.append(mark); mark.click(); mark.remove(); },
    async word() { await save(); isLeaving = true; location.href = setup.word; setTimeout(() => { isLeaving = false; }, 1500); },
    async print() {
        await save();
        one('#wr-print')?.remove();
        const frame = Object.assign(document.createElement('iframe'), { id: 'wr-print', className: 'sr-only', src: `${setup.pdf}?v=${version}`, title: 'Print' });
        frame.onload = () => { try { frame.contentWindow.focus(); frame.contentWindow.print(); } catch { doing.pdf(); } };
        document.body.append(frame);
    },
    modal: name => openModal(name),
    side: name => side(name),
    undo: () => page.undo(),
    redo: () => page.redo(),
    painter: () => { brush = brush ? null : dress.lookHere(page); press('painter', !! brush); words.classList.toggle('is-painting', !! brush); },
    clear: () => dress.clear(page),
    grow: () => { const now = dress.pointsHere(page); dress.size(page, nearest.find(size => size > now + .2) ?? now + 8); },
    shrink: () => { const now = dress.pointsHere(page); dress.size(page, [...nearest].reverse().find(size => size < now - .2) ?? Math.max(4, now - 1)); },
    menu: (name, button) => { const menu = one('[data-menu]', button.parentElement); const isOpen = ! menu.hidden; closeMenus(); menu.hidden = isOpen; if (! isOpen) { if (name === 'date') { dates(menu); } const at = button.getBoundingClientRect(); menu.style.top = `${at.bottom + 4}px`; menu.style.left = `${Math.max(8, Math.min(at.left, innerWidth - menu.offsetWidth - 8))}px`; } },
    case: how => dress.letters(page, how),
    ...Object.fromEntries(['bold', 'italic', 'underline', 'strikeThrough', 'subscript', 'superscript'].map(name => [name, () => { dress.plain(page, name); stand(); }])),
    ink: colour => dress.ink(page, colour),
    marker: colour => dress.marker(page, colour),
    insertUnorderedList: () => dress.list(page, 'insertUnorderedList'),
    insertOrderedList: () => dress.list(page, 'insertOrderedList'),
    listKind: value => dress.listKind(page, value),
    outdent: () => dress.shift(page, -1),
    indent: () => dress.shift(page, 1),
    space: times => dress.space(page, times),
    gap: where => dress.gap(page, where),
    align: where => { dress.align(page, where); stand(); },
    box: () => dress.box(page),
    style: name => { dress.style(page, name); stand(); },
    pageBreak: () => after('<div class="page-break" contenteditable="false"></div>'),
    contents() {
        const heads = all('h1,h2,h3', words).filter(head => head.textContent.trim());
        if (! heads.length) { tell('There is no heading yet. Mark the heads of your parts as Heading 1, 2 or 3 first.'); return; }
        const list = make('div', 'w-contents');
        heads.forEach(head => { const line = make('p', '', head.textContent.trim()); const deep = Number(head.nodeName[1]) - 1; if (deep) { line.style.marginLeft = `${deep * 16}pt`; } list.append(line); });
        const old = one('.w-contents', words);
        old ? page.do(() => old.replaceWith(list)) : after(list.outerHTML);
    },
    picture: () => one('[data-file="picture"]').click(),
    passport: () => one('[data-file="passport"]').click(),
    link() { const now = page.here('a'); one('#wr_link').value = now?.getAttribute('href') ?? ''; openModal('wr-link'); setTimeout(() => one('#wr_link').focus(), 80); },
    unlink() { closeModal('wr-link'); page.do(() => { const now = page.here('a'); if (now) { now.replaceWith(...now.childNodes); } else { document.execCommand('unlink'); } }); },
    line: () => after('<hr>'),
    /** The signature of the author goes under the last line, with the name; pressed again, it goes away. */
    async putInk() {
        const there = one('img.w-ink', words);
        if (there) {
            choose(null);
            page.do(() => { const line = there.closest('p'); const by = line?.nextElementSibling; there.remove(); if (by?.matches('p') && by.textContent.trim() === signer()) { by.remove(); } if (line && ! line.textContent.trim() && ! line.querySelector('img') && words.children.length > 1) { line.remove(); } });
            touch();

            return;
        }
        const ink = new Image();
        ink.src = setup.ink.src;
        try { await ink.decode(); } catch { tell('Your signature could not be read. Put it in again on your profile.'); return; }
        const room = words.clientWidth;
        const wide = Math.round(100 * Math.min(60 * MM, 18 * MM * ink.naturalWidth / ink.naturalHeight) / room);
        page.do(() => {
            while (words.children.length > 1 && words.lastElementChild.matches('p') && ! words.lastElementChild.textContent.trim() && ! words.lastElementChild.querySelector('img')) { words.lastElementChild.remove(); }
            const line = make('p');
            line.append(Object.assign(new Image(), { className: 'w-ink', alt: `Signature of ${setup.ink.name}` }));
            line.firstChild.setAttribute('src', setup.ink.src);
            line.firstChild.style.width = `${Math.min(100, Math.max(8, wide))}%`;
            const by = make('p');
            by.append(make('b', '', setup.ink.name));
            if (setup.ink.title) { by.append(make('br'), setup.ink.title); }
            by.querySelector('b').removeAttribute('class');
            line.removeAttribute('class'); by.removeAttribute('class'); by.querySelector('br')?.removeAttribute('class');
            words.append(line, by);
        });
        touch();
        one('img.w-ink', words)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    },
    signLine: () => after(`<p class="w-sign">${setup.look.language === 'sw' ? 'Sahihi na tarehe' : 'Signature and date'}</p>`),
    sign: letter => place(letter),
    date: text => place(text),
    count() {
        const { text, words: many } = counted();
        const rows = { Pages: ends(), Words: many, 'Letters with spaces': text.replace(/\n/g, '').length, 'Letters without spaces': text.replace(/\s/g, '').length, Paragraphs: blocks(page).filter(block => block.text.trim()).length, 'Minutes to read': Math.max(1, Math.round(many / 200)) };
        const part = page.kept?.toString().trim();
        if (part) { rows['Words you marked'] = part.split(/\s+/).length; }
        one('[data-counted]').replaceChildren(...Object.entries(rows).map(([name, value]) => { const row = make('div'); row.append(make('dt', '', name), make('dd', '', value.toLocaleString('en'))); return row; }));
        openModal('wr-count');
    },
    zoomOut: () => setZoom(zoom - .1),
    zoomIn: () => setZoom(zoom + .1),
    zoom: size => innerWidth < 640 ? flow(true) : setZoom(Number(size)),
    zoomFit: () => { if (innerWidth < 640) { flow(! paper.classList.contains('is-flow')); if (paper.classList.contains('is-flow')) { return; } } fit(); },
    guides: () => press('guides', ! paper.classList.toggle('has-no-ends')),
    full: () => document.fullscreenElement ? document.exitFullscreen() : root.requestFullscreen?.(),
    ...Object.fromEntries([...Object.keys(table.jobs), 'shade'].map(name => [name, value => table.work(page, name, value)])),
    pictureWide: wide => changePicture(picture => { picture.classList.remove('w-passport'); picture.style.height = ''; picture.style.width = `${wide}%`; one('[data-set="pictureWidth"]').value = wide; }),
    pictureAt: where => changePicture(picture => {
        picture.style.float = ['left', 'right'].includes(where) ? where : '';
        picture.style.marginRight = where === 'left' ? '10pt' : '';
        picture.style.marginLeft = where === 'right' ? '10pt' : '';
        picture.style.marginBottom = picture.style.float ? '4pt' : '';
        if (where === 'center') {
            let line = picture.closest('p,h1,h2,h3,li,td,th,div');
            if (line?.textContent.trim() && line.matches('p')) { const own = make('p'); line.after(own); own.append(picture); line = own; }
            if (line && line !== words) { line.style.textAlign = 'center'; }
        }
    }),
    pictureGone() { const gone = chosen; choose(null); page.do(() => { const line = gone.parentElement; gone.remove(); if (line?.matches('p') && ! line.childNodes.length) { line.innerHTML = '<br>'; } }); },
    findNext: by => go(Number(by)),
    replaceOne() { if (! spots[spot]) { return; } const at = spot; page.do(() => put(spots[at], one('[data-put]').value)); find(at); },
    replaceAll() { find(); const many = spots.length; if (! many) { return; } page.do(() => [...spots].reverse().forEach(range => put(range, one('[data-put]').value))); find(); one('[data-found]').textContent = `${many} ${many === 1 ? 'place' : 'places'} changed.`; },
    check: () => check(),
    attach: () => one('[data-file="attach"]').click(),
    async copyAll(value, button) {
        try { await navigator.clipboard.write([new ClipboardItem({ 'text/html': new Blob([html()], { type: 'text/html' }), 'text/plain': new Blob([page.text()], { type: 'text/plain' }) })]); } catch { getSelection().selectAllChildren(words); document.execCommand('copy'); }
        button.lastChild.textContent = ' Copied';
    },
    reload: () => { isLeaving = true; location.reload(); },
};

function changePicture(work) { if (! chosen) { return; } const picture = chosen; work(picture); picture.classList.remove('is-chosen'); page.note(); picture.classList.add('is-chosen'); page.last.html = words.innerHTML; stand(); }

function dates(menu) {
    const now = new Date();
    const two = number => String(number).padStart(2, '0');
    const months = { en: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'], sw: ['Januari', 'Februari', 'Machi', 'Aprili', 'Mei', 'Juni', 'Julai', 'Agosti', 'Septemba', 'Oktoba', 'Novemba', 'Desemba'] };
    const [day, month, year] = [now.getDate(), now.getMonth(), now.getFullYear()];
    menu.replaceChildren(...[`${day} ${months.en[month]} ${year}`, `${day} ${months.sw[month]} ${year}`, `${two(day)}/${two(month + 1)}/${year}`, `${year}-${two(month + 1)}-${two(day)}`].map(text => { const button = make('button', '', text); button.type = 'button'; Object.assign(button.dataset, { do: 'date', value: text }); return button; }));
}

// A press on a tool does not take the place away from the words.
root.addEventListener('mousedown', event => { if (event.target.closest('.wr-ribbon button,.wr-tabs button,.wr-status button,[data-grid]')) { event.preventDefault(); } });
document.addEventListener('click', event => {
    const tab = event.target.closest('[data-tab]');
    if (tab && root.contains(tab)) { closeMenus(); showTab(tab.dataset.tab); return; }
    const button = event.target.closest('[data-do]');
    if (! button || ! (root.contains(button) || button.closest('#wr-link,#wr-other'))) { if (! event.target.closest('[data-menu]')) { closeMenus(); } return; }
    const name = button.dataset.do;
    if (name !== 'menu') { closeMenus(); }
    Promise.resolve(doing[name]?.(button.dataset.value, button)).catch(problem => { if (! problem.status) { tell(problem.message); } });
});
one('.wr-ribbon').addEventListener('scroll', () => closeMenus());

const grid = one('[data-grid]');
const sizeAt = cell => { const at = [...grid.children].indexOf(cell); return at < 0 ? null : [Math.floor(at / 10) + 1, at % 10 + 1]; };
grid.addEventListener('pointerover', event => { const size = sizeAt(event.target); if (! size) { return; } [...grid.children].forEach((cell, at) => cell.classList.toggle('is-on', at % 10 < size[1] && Math.floor(at / 10) < size[0])); one('[data-grid-size]').textContent = `${size[0]} rows, ${size[1]} columns`; });
grid.addEventListener('click', event => { const size = sizeAt(event.target); if (size) { closeMenus(); table.make(page, ...size); } });

all('[data-set]').forEach(field => field.addEventListener('change', () => {
    const value = field.value.trim();
    ({
        font: () => value && dress.font(page, value),
        size: () => { const points = parseFloat(value.replace(',', '.')); if (points >= 4 && points <= 200) { dress.size(page, points); } stand(); },
        ink: () => { closeMenus(); dress.ink(page, value); },
        pictureWidth: () => doing.pictureWide(Math.min(100, Math.max(5, parseInt(value, 10) || 100))),
        pictureWords: () => changePicture(picture => { picture.alt = value; }),
    })[field.dataset.set]();
}));
one('[data-set="size"]').addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); event.target.dispatchEvent(new Event('change')); } });

const settle = () => all('[data-keep]').forEach(field => { const value = setup.look[field.dataset.keep]; field.type === 'checkbox' ? field.checked = !! value : field.value = value; });
all('[data-keep]').forEach(field => field.addEventListener('change', () => {
    const name = field.dataset.keep;
    let value = field.type === 'checkbox' ? field.checked : field.value;
    if (field.type === 'number') { value = Math.min(Number(field.max), Math.max(Number(field.min), Number(value) || look0[name])); }
    setup.look[name] = value;
    settle();
    dressPage();
    touch();
}));
one('[data-do-change="margins"]').addEventListener('change', event => {
    if (! event.target.value) { return; }
    const [top, right, bottom, left] = event.target.value.split(',').map(Number);
    Object.assign(setup.look, { top, right, bottom, left });
    event.target.value = '';
    settle();
    dressPage();
    touch();
});
one('[data-title]').addEventListener('input', touch);
one('[data-title]').addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); page.at(words.firstElementChild); } });

one('[data-link-form]').addEventListener('submit', event => {
    event.preventDefault();
    let address = one('#wr_link').value.trim();
    if (/^[^\s@/]+@[^\s@]+\.[^\s@]+$/.test(address)) { address = `mailto:${address}`; } else if (! /^(https?:\/\/|mailto:|tel:)/i.test(address)) { address = `https://${address}`; }
    closeModal('wr-link');
    page.do(() => {
        const now = page.here('a');
        if (now) { now.href = address; return; }
        if (page.range().collapsed) { const link = document.createElement('a'); link.href = address; link.textContent = address.replace(/^(https?:\/\/|mailto:|tel:)/, ''); page.range().insertNode(link); page.at(link, true); } else { document.execCommand('createLink', false, address); }
    });
});
one('[data-unlock]').addEventListener('submit', async event => {
    event.preventDefault();
    const [field, wrong] = [one('input', event.target), one('[data-unlock-error]')];
    wrong.hidden = true;
    try { await ask(setup.lock, 'POST', { code: field.value }); closeModal('wr-locked'); dirty = true; isStopped = false; await save(); } catch (problem) { wrong.textContent = problem.message; wrong.hidden = false; }
    field.value = '';
});

// ---- Writing ----------------------------------------------------------------------------------------------------------

words.addEventListener('beforeinput', event => {
    if (event.inputType === 'historyUndo' || event.inputType === 'historyRedo') { event.preventDefault(); event.inputType === 'historyUndo' ? page.undo() : page.redo(); }
});
words.addEventListener('input', event => {
    if (event.isComposing) { return; }
    const line = page.here('p,h1,h2,h3,h4,div');
    // After a title comes ordinary text.
    if (event.inputType === 'insertParagraph' && line && ! line.textContent.trim() && /\bw-(title|subtitle|sign)\b/.test(line.className)) { line.removeAttribute('class'); line.removeAttribute('style'); }
    if (line?.nodeName === 'DIV' && line.parentElement === words && ! line.className) { const at = page.place(); const other = make('p'); other.append(...line.childNodes); line.replaceWith(other); page.goTo(at); }
    if (event.inputType === 'insertText' && event.data === ' ' && line?.matches('p') && ! page.here('li')) {
        const begin = line.textContent.replace(/\u00A0/g, ' ');
        if (/^([-*•]|1[.)]) $/.test(begin)) { page.note(true); line.innerHTML = '<br>'; page.at(line); dress.list(page, /^1/.test(begin) ? 'insertOrderedList' : 'insertUnorderedList'); return; }
    }
    if (words.querySelector(':is(ul,ol)>:is(ul,ol)')) { const at = getSelection().getRangeAt(0).cloneRange(); dress.tidy(page); page.stand(at); }
    if (! words.firstElementChild) { page.ready(); page.at(words.firstElementChild); }
    page.note(/^(insertText|deleteContent)/.test(event.inputType));
});
words.addEventListener('compositionend', () => page.note(true));

const keys = { b: 'bold', i: 'italic', u: 'underline', z: 'undo', y: 'redo', s: 'save', p: 'print', k: 'link', f: ['side', 'find'], h: ['side', 'find'], l: ['align', 'left'], e: ['align', 'center'], r: ['align', 'right'], j: ['align', 'justify'], Enter: 'pageBreak' };
document.addEventListener('keydown', event => {
    const isIn = words.contains(event.target) || event.target === words;
    const isHere = isIn || event.target === document.body || root.contains(event.target);
    if (event.key === 'F7' && isHere) { event.preventDefault(); side('check'); return; }
    if (event.key === 'Escape') { closeMenus(); if (brush) { doing.painter(); } return; }
    if ((event.ctrlKey || event.metaKey) && ! event.altKey && isHere) {
        const key = event.key.length === 1 ? event.key.toLowerCase() : event.key;
        const what = key === 'z' && event.shiftKey ? 'redo' : event.shiftKey ? null : keys[key];
        if (! what || (! isIn && ! ['s', 'p', 'f', 'h'].includes(key))) { return; }
        event.preventDefault();
        Promise.resolve(Array.isArray(what) ? doing[what[0]](what[1]) : doing[what]()).catch(() => {});

        return;
    }
    if (! isIn) { return; }
    if (chosen && (event.key === 'Delete' || event.key === 'Backspace')) { event.preventDefault(); doing.pictureGone(); return; }
    if (chosen && ! ['Shift', 'Control', 'Alt'].includes(event.key)) { choose(null); }
    if (event.key === 'Tab') {
        event.preventDefault();
        if (! table.tab(page, event.shiftKey)) { page.here('li') || event.shiftKey ? dress.shift(page, event.shiftKey ? -1 : 1) : place('&emsp;'); }
    }
    const line = page.here('.w-quote,.w-box,blockquote');
    if (event.key === 'Enter' && ! event.shiftKey && line && ! page.here('li') && ! (page.here('p') ?? line).textContent.trim()) { event.preventDefault(); page.do(() => { if (line.nodeName === 'BLOCKQUOTE') { const next = make('p'); next.innerHTML = '<br>'; line.after(next); page.here('p')?.remove(); page.at(next); } else { line.removeAttribute('class'); } }); }
});

words.addEventListener('mouseup', () => { if (brush && ! page.range().collapsed) { const look = brush; doing.painter(); dress.paint(page, look); } });
words.addEventListener('click', event => {
    choose(event.target.nodeName === 'IMG' ? event.target : null);
    const link = event.target.closest('a');
    if (link && (event.ctrlKey || event.metaKey)) { open(link.href, '_blank', 'noopener'); }
});
let standing = 0;
document.addEventListener('selectionchange', () => { if (page.live()) { cancelAnimationFrame(standing); standing = requestAnimationFrame(stand); } });
table.pull(page, () => zoom);

// A picture is made larger and smaller by its corner.
one('[data-handle]').addEventListener('pointerdown', event => {
    event.preventDefault();
    const handle = event.target;
    const picture = chosen;
    const all = picture.parentElement.clientWidth - 0;
    const [from, wide] = [event.clientX, picture.offsetWidth];
    handle.setPointerCapture(event.pointerId);
    handle.onpointermove = now => { const share = Math.min(100, Math.max(5, Math.round(100 * (wide + (now.clientX - from) / zoom) / all))); picture.classList.remove('w-passport'); picture.style.width = `${share}%`; one('[data-set="pictureWidth"]').value = share; stand(); };
    handle.onpointerup = () => { handle.onpointermove = null; handle.onpointerup = null; changePicture(() => {}); touch(); };
});

// ---- Pictures and what is pasted ----------------------------------------------------------------------------------------

/** A picture of a phone is far larger than any paper needs. */
async function smaller(file) {
    if (file.size < 900_000 && /png|jpe?g|webp/.test(file.type)) { return file; }
    try {
        const picture = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const share = Math.min(1, 1800 / Math.max(picture.width, picture.height));
        const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(picture.width * share), height: Math.round(picture.height * share) });
        const ink = canvas.getContext('2d');
        ink.fillStyle = '#fff';
        ink.fillRect(0, 0, canvas.width, canvas.height);
        ink.drawImage(picture, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise(done => canvas.toBlob(done, 'image/jpeg', .87));

        return new File([blob], 'picture.jpg', { type: 'image/jpeg' });
    } catch { return file; }
}

async function keepPicture(file, isPassport = false) {
    const body = new FormData();
    body.append('picture', await smaller(file));
    if (isPassport) { body.append('passport', '1'); }

    return (await ask(setup.pictures, 'POST', body)).url;
}

async function putPicture(file, isPassport = false) {
    saved.textContent = 'The picture comes…';
    try {
        const address = await keepPicture(file, isPassport);
        const picture = new Image();
        picture.src = address;
        await picture.decode().catch(() => {});
        const room = words.clientWidth;
        place(isPassport ? `<img src="${address}" alt="Passport photo" class="w-passport">` : `<img src="${address}" alt="" style="width:${Math.min(100, Math.max(10, Math.round(100 * picture.naturalWidth / room)))}%">`);
        saved.textContent = 'Not saved yet';
    } catch (problem) { saved.textContent = 'The picture was not taken'; tell(problem.message); }
}

all('[data-file]').forEach(field => field.addEventListener('change', async () => {
    const files = [...field.files];
    field.value = '';
    if (! files.length) { return; }
    if (field.dataset.file !== 'attach') { await putPicture(files[0], field.dataset.file === 'passport'); return; }
    const body = new FormData();
    for (const file of files) {
        const ready = /^image\//.test(file.type) ? await smaller(file) : file;
        if (ready.size > setup.most * 1024) { tell(`${file.name} is larger than ${Math.floor(setup.most / 1024 * 10) / 10} MB.`); return; }
        body.append('files[]', ready, ready === file ? file.name : file.name.replace(/\.\w+$/, '.jpg'));
    }
    body.append('type', one('[data-attach-type]').value);
    sending(ask(setup.attach, 'POST', body));
}));

words.addEventListener('paste', async event => {
    event.preventDefault();
    const given = event.clipboardData;
    const [rich, plain] = [given.getData('text/html'), given.getData('text/plain')];
    const pictures = [...given.files].filter(file => file.type.startsWith('image/'));
    if (! rich && pictures.length) { for (const file of pictures) { await putPicture(file); } return; }
    if (! rich || event.shiftKey) { const lines = plain.replace(/\r/g, '').split('\n'); page.do(() => lines.length > 1 && ! page.here('td,th,li') ? document.execCommand('insertHTML', false, lines.map(line => { const one = make('p', '', line); return one.innerHTML ? one.outerHTML : ''; }).join('')) : document.execCommand('insertText', false, plain)); return; }
    try { const ready = await clean(rich, file => keepPicture(file).catch(() => null)); ready ? place(ready) : place(make('p', '', plain).innerHTML); } catch { place(make('p', '', plain).innerHTML); }
});
words.addEventListener('dragover', event => { if ([...event.dataTransfer.types].includes('Files')) { event.preventDefault(); } });
words.addEventListener('drop', async event => {
    const files = [...event.dataTransfer.files];
    if (! files.length) { setTimeout(() => page.note()); return; }
    event.preventDefault();
    const at = document.caretRangeFromPoint?.(event.clientX, event.clientY);
    if (at) { page.stand(at); }
    for (const file of files.filter(file => file.type.startsWith('image/'))) { await putPicture(file); }
});
words.addEventListener('cut', () => setTimeout(() => page.note()));

// ---- Find and replace ---------------------------------------------------------------------------------------------------

let spots = [];
let spot = 0;

function find(at = 0) {
    const what = one('[data-find]').value;
    spots = [];
    if (what) {
        const safe = what.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\s+/g, '\\s+');
        const rule = new RegExp(one('[data-find-whole]').checked ? `(?<![\\p{L}\\p{N}])${safe}(?![\\p{L}\\p{N}])` : safe, one('[data-find-case]').checked ? 'gu' : 'giu');
        blocks(page).forEach(block => { for (const match of block.text.matchAll(rule)) { spots.push(rangeOf(block, match.index, match.index + match[0].length)); } });
    }
    spot = Math.min(at, Math.max(0, spots.length - 1));
    showFound();
}

function showFound() {
    show('found', spots);
    show('found-now', spots[spot] ? [spots[spot]] : []);
    one('[data-found]').textContent = ! one('[data-find]').value ? '' : spots.length ? `${spot + 1} of ${spots.length}` : 'Nothing like that in this paper.';
    if (spots[spot]) { look(spots[spot]); }
}

const go = by => { if (spots.length) { spot = (spot + by + spots.length) % spots.length; showFound(); } };
all('[data-find],[data-find-case],[data-find-whole]').forEach(field => field.addEventListener('input', () => find()));
one('[data-find]').addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); go(event.shiftKey ? -1 : 1); } });

// ---- Spelling and grammar -------------------------------------------------------------------------------------------------

let faults = [];
let isChecking = false;
const KNOWN = 'writer-known-words';
const NAMES = { spelling: 'Spelling', grammar: 'Grammar', punctuation: 'Signs', style: 'Style' };
const known = () => { try { return new Set(JSON.parse(localStorage.getItem(KNOWN) ?? '[]')); } catch { return new Set(); } };

async function check() {
    if (isChecking) { return; }
    isChecking = true;
    const says = one('[data-checked]');
    says.textContent = 'Reading the words… The first time takes a little longer.';
    try {
        const { check: read } = await import('./check.js');
        const tongues = new Set();
        const found = await read(blocks(page), setup.look.language, tongue => tongues.add(tongue));
        const skip = known();
        faults = found.map(one => ({ ...one, range: rangeOf(one.block, one.start, one.end) })).map(one => ({ ...one, words: one.range.toString() })).filter(one => ! skip.has(one.words.toLowerCase()));
        one('[data-tongue]').textContent = [...tongues].map(tongue => tongue === 'sw' ? 'Kiswahili' : 'English').join(' and ');
        isChecking = false;
        showFaults(true);
    } catch (problem) {
        isChecking = false;
        says.textContent = '';
        tell(navigator.onLine ? `The words could not be checked: ${problem.message}` : 'There is no connection. The first check needs one; after that it works without.');
    }
}

const stands = fault => fault.words !== '' && words.contains(fault.range.startContainer) && fault.range.toString() === fault.words;

function showFaults(isNew = false) {
    faults = faults.filter(stands);
    Object.keys(NAMES).forEach(kind => show(`fault-${kind}`, faults.filter(one => one.kind === kind).map(one => one.range)));
    if (isNew || one('[data-checked]').textContent) { one('[data-checked]').textContent = faults.length ? `${faults.length} ${faults.length === 1 ? 'thing' : 'things'} to look at.` : 'Nothing found. Read it once yourself too.'; }
    one('[data-faults]').replaceChildren(...faults.slice(0, 200).map(fault => {
        const row = make('li', `is-${fault.kind}`);
        const head = make('button', 'wr-fault');
        head.type = 'button';
        head.append(make('small', '', NAMES[fault.kind]), make('b', '', fault.words.trim() === '' ? 'Space' : fault.words), make('span', '', fault.message));
        head.onclick = () => { if (stands(fault)) { look(fault.range); page.stand(fault.range.cloneRange()); } };
        const ways = make('div', 'wr-fixes');
        const button = (text, name, work) => { const way = make('button', name, text); way.type = 'button'; way.onclick = work; return way; };
        (fault.fixes ?? []).slice(0, 4).forEach(fix => ways.append(button(fix === '' ? 'Take it out' : fix.trim() === '' ? 'One space' : fix, 'is-fix', () => { if (stands(fault)) { page.do(() => put(fault.range, fix)); } faults = faults.filter(other => other !== fault); showFaults(); })));
        ways.append(button('Leave it', '', () => { faults = faults.filter(other => other !== fault); showFaults(); }));
        if (fault.kind === 'spelling') { ways.append(button('It is right, always', '', () => { const list = known(); list.add(fault.words.toLowerCase()); try { localStorage.setItem(KNOWN, JSON.stringify([...list].slice(-2000))); } catch { /* This device keeps nothing. */ } faults = faults.filter(other => other.words.toLowerCase() !== fault.words.toLowerCase()); showFaults(); })); }
        row.append(head, ways);

        return row;
    }));
}

// ---- How it stood before ----------------------------------------------------------------------------------------------------

async function olds() {
    const list = one('[data-olds]');
    try {
        const rows = await ask(setup.versions);
        list.replaceChildren(...(rows.length ? rows.map(old => {
            const row = make('li');
            const button = make('button');
            button.type = 'button';
            button.append(make('b', '', old.at), make('span', '', `${old.by}, ${old.words.toLocaleString('en')} words`), make('small', '', old.why ?? ''));
            button.onclick = async () => { try { const was = await ask(old.url); one('[data-old]').innerHTML = was.html; one('[data-old-form]').action = old.url; openModal('wr-old'); } catch (problem) { tell(problem.message); } };
            row.append(button);

            return row;
        }) : [make('li', 'text-sm text-gray-600', 'Nothing is kept yet.')]));
    } catch (problem) { tell(problem.message); }
}

// ---- Who reads it, what is attached, who agrees -------------------------------------------------------------------------------

let way = [];
let isOwnWay = false;
const person = id => setup.people.find(one => one.id === Number(id));

async function sending(answer) {
    let now;
    try { now = await answer; } catch (problem) { tell(problem.message); return; }
    one('[data-attached]').replaceChildren(...now.attachments.map(file => {
        const row = make('li');
        const name = make(file.look === 'file' ? 'span' : 'button', 'wr-file');
        name.append(make('b', '', file.type), make('small', '', file.name));
        if (file.look !== 'file') { name.type = 'button'; Object.assign(name.dataset, { look: file.look, lookUrl: file.url, lookName: file.type }); }
        const gone = make('button', 'kade-icon-btn');
        gone.type = 'button';
        gone.title = 'Take it away';
        gone.setAttribute('aria-label', `Take ${file.name} away`);
        gone.append(icon('ph-x'));
        gone.onclick = () => sending(ask(file.remove, 'DELETE'));
        row.append(icon(file.look === 'image' ? 'ph-image' : file.look === 'pdf' ? 'ph-file-pdf' : 'ph-file'), name, gone);

        return row;
    }), ...now.missing.map(name => { const row = make('li', 'is-missing'); row.append(icon('ph-warning-circle'), make('span', '', `${name} is still missing`)); return row; }));
    if (! one('[data-way]')) { return; }
    if (! isOwnWay) { way = now.way.filter(step => person(step.id)); }
    const stop = one('[data-stop]');
    const why = now.noHead ? `${now.noHead} has no head yet. Somebody who manages the office files chooses one under Departments.` : now.missing.length ? `Attach first: ${now.missing.join(', ')}.` : one('#wr_to')?.required && ! one('#wr_to').value ? 'Choose the department that is asked.' : '';
    stop.textContent = why;
    stop.hidden = ! why;
    drawWay();
}

function drawWay() {
    one('[data-way]').replaceChildren(...way.map((step, at) => {
        const row = make('li');
        const who = person(step.id);
        const name = make('span');
        name.append(make('b', '', who.name), make('small', '', step.as || who.role || ''));
        const tools = make('span', 'wr-way-tools');
        [['ph-caret-up', 'Earlier', () => { [way[at - 1], way[at]] = [way[at], way[at - 1]]; }, at === 0], ['ph-caret-down', 'Later', () => { [way[at + 1], way[at]] = [way[at], way[at + 1]]; }, at === way.length - 1], ['ph-x', 'Take out', () => way.splice(at, 1), false]].forEach(([mark, title, work, isOff]) => {
            const button = make('button');
            Object.assign(button, { type: 'button', title, disabled: isOff });
            button.setAttribute('aria-label', `${title}: ${who.name}`);
            button.append(icon(mark));
            button.onclick = () => { work(); isOwnWay = true; drawWay(); };
            tools.append(button);
        });
        row.append(make('i', '', String(at + 1)), name, tools);

        return row;
    }));
    const button = one('[data-send-button]');
    if (button) { button.disabled = ! way.length || ! one('[data-stop]').hidden; }
}

one('[data-add-person]')?.addEventListener('change', event => {
    const id = Number(event.target.value);
    event.target.value = '';
    if (! id || way.some(step => step.id === id)) { return; }
    way.push({ id, as: '' });
    isOwnWay = true;
    drawWay();
});
all('[data-about],[data-need]').forEach(field => field.addEventListener('change', () => {
    if (field.dataset.about?.endsWith('department_id')) { isOwnWay = false; }
    sending(ask(setup.about, 'PUT', { ...Object.fromEntries(all('[data-about]').map(other => [other.dataset.about, other.value || null])), needs: all('[data-need]:checked').map(other => other.value) }));
}));

// ---- Begin ------------------------------------------------------------------------------------------------------------------

settle();
dressPage();
let wideBefore = innerWidth;
// The keyboard of a phone changes only the height; the size then stays.
addEventListener('resize', () => { if (innerWidth !== wideBefore) { wideBefore = innerWidth; innerWidth < 640 ? flow(true) : innerWidth < 1100 ? (flow(false), fit()) : flow(false); } soon(); });
document.fonts?.ready.then(soon);
all('img', words).forEach(picture => picture.addEventListener('load', soon));
if (innerWidth < 640) { flow(true); } else if (innerWidth < 1100) { fit(); } else { setZoom(1); }
if (setup.missing.length || new URLSearchParams(location.search).get('side') === 'send') { side('send'); }
if (innerWidth >= 1024) { page.at(words.firstElementChild); }
stand();
inkButton();
