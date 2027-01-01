/**
 * One calendar for every field that asks for a day, a month or a time, in place of the one each browser brings.
 * The field itself stays the browser's own: what it holds, its limits, x-model and the keyboard work as before.
 * Two fields inside [data-range] are one choice: the first day, then the last.
 */
const KINDS = ['date', 'month', 'datetime-local', 'time'];
const FIELD = KINDS.map(kind => `input[type="${kind}"]`).join(',');
const WORDS = {
    en: { empty: { date: 'Choose a day', month: 'Choose a month', time: 'Choose a time', 'datetime-local': 'Choose a day and time' }, clear: 'Clear', today: 'Today', now: 'Now', thisMonth: 'This month', done: 'Done', first: 'Choose the first day', last: 'Choose the last day', back: 'Back', next: 'Next', year: 'Choose the month and year', calendar: 'Calendar', hour: 'Hour', minute: 'Minute' },
    sw: { empty: { date: 'Chagua siku', month: 'Chagua mwezi', time: 'Chagua saa', 'datetime-local': 'Chagua siku na saa' }, clear: 'Futa', today: 'Leo', now: 'Sasa', thisMonth: 'Mwezi huu', done: 'Tayari', first: 'Chagua siku ya kwanza', last: 'Chagua siku ya mwisho', back: 'Nyuma', next: 'Mbele', year: 'Chagua mwezi na mwaka', calendar: 'Kalenda', hour: 'Saa', minute: 'Dakika' },
};
const speaks = () => (document.documentElement.dataset.days === 'sw' ? 'sw' : 'en');
const say = () => WORDS[speaks()];
const native = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
const two = number => String(number).padStart(2, '0');
const write = date => `${String(date.getFullYear()).padStart(4, '0')}-${two(date.getMonth() + 1)}-${two(date.getDate())}`;
const read = text => { const [year, month, day] = text.split('-').map(Number); const date = new Date(2000, (month || 1) - 1, day || 1); date.setFullYear(year); return date; };
const named = (date, how) => new Intl.DateTimeFormat(speaks() === 'sw' ? 'sw' : 'en-GB', how).format(date);
const monthName = (month, long = true) => named(new Date(2024, month, 1), { month: long ? 'long' : 'short' }).replace('Sept', 'Sep');

/* ---- What the field shows ---- */

function face(field) {
    const value = native.get.call(field);
    if (! value) { return ''; }
    if (field.type === 'time') { return value.slice(0, 5); }
    const [day, time] = value.split('T');
    const date = read(day);
    const month = monthName(date.getMonth(), field.type === 'month');
    const text = field.type === 'month' ? `${month} ${date.getFullYear()}` : `${two(date.getDate())} ${month} ${date.getFullYear()}`;

    return time ? `${text}, ${time.slice(0, 5)}` : text;
}

function refresh(field) {
    const text = face(field);
    field.dataset.face = text || field.dataset.empty || say().empty[field.type];
    field.toggleAttribute('data-nothing', ! text);
}

function take(field) {
    if (! KINDS.includes(field.type)) { delete field.dataset.face; return; }
    if (! Object.hasOwn(field, 'value')) {
        // A value written by a script says nothing, so the field is asked here.
        Object.defineProperty(field, 'value', { configurable: true, get() { return native.get.call(this); }, set(value) { native.set.call(this, value); refresh(this); } });
    }
    refresh(field);
}

const takeAll = root => { root.matches?.(FIELD) && take(root); root.querySelectorAll?.(FIELD).forEach(take); };

/* ---- The calendar ---- */

let box = null;
let on = null; // { field, kind, view, year, month, first, last, step, time, hover }

/** Nobody is born tomorrow, also where the field itself sets no limit. */
const limits = field => ({ min: (field.min || '').slice(0, 10), max: (field.max || (/birth|dob/i.test(field.name) ? today() : '')).slice(0, 10) });
/** A day is held against days and a month against months, whatever the limit is written in. */
const isOut = (text, { min, max }) => Boolean((min && text < min.slice(0, text.length)) || (max && text > max.slice(0, text.length)));
const pair = field => { const both = [...(field.closest('[data-range]')?.querySelectorAll('input[type="date"]') ?? [])]; return both.length === 2 ? both : null; };
const today = () => write(new Date());

function put(field, value) {
    if (native.get.call(field) === value) { return; }
    field.value = value;
    ['input', 'change'].forEach(name => field.dispatchEvent(new Event(name, { bubbles: true })));
}

function open(field) {
    if (field.disabled || (field.readOnly && ! field.dataset.held)) { return; }
    close(false);
    const value = native.get.call(field);
    const [day, time] = field.type === 'time' ? ['', value] : value.split('T');
    const both = pair(field);
    const edge = limits(field);
    const now = today();
    const start = read(day || (isOut(now, edge) ? (edge.max && now > edge.max ? edge.max : edge.min) : now));
    on = {
        field, both, kind: field.type, view: field.type === 'month' ? 'months' : field.type === 'time' ? 'time' : 'days',
        year: start.getFullYear(), month: start.getMonth(), chosen: day, time: time?.slice(0, 5) ?? '',
        first: both ? both[0].value : '', last: both ? both[1].value : '', step: both?.[1] === field && both[0].value ? 1 : 0, hover: '',
    };

    box = document.createElement('div');
    box.className = 'days no-print';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-label', say().calendar);
    if (box.showPopover) { box.popover = 'manual'; }
    // It stands beside the field, so that a window around the field does not take it for a click outside.
    field.parentElement.prepend(box);
    draw();
    box.showPopover?.();
    bringIntoView();
    place();
    field.setAttribute('aria-expanded', 'true');
    (box.querySelector('[tabindex="0"], .days-clock [aria-pressed="true"], .is-near') ?? box.querySelector('button'))?.focus({ preventScroll: true });

    ['click', 'mousedown', 'pointerdown', 'touchstart', 'change', 'input'].forEach(name => box.addEventListener(name, event => event.stopPropagation()));
    box.addEventListener('click', press);
    box.addEventListener('keydown', walk);
    box.addEventListener('pointerover', event => {
        const day = event.target.closest('[data-day]')?.dataset.day;
        if (on?.both && on.step === 1 && day && day !== on.hover) { on.hover = day; paint(); }
    });
}

function close(isBack = true) {
    if (! box) { return; }
    const { field, both, step, first } = on;
    const half = both && step === 1 && first && first !== native.get.call(both[0]);
    [box, on] = [(box.remove(), null), null];
    field.removeAttribute('aria-expanded');
    if (field.dataset.held) { delete field.dataset.held; setTimeout(() => { field.readOnly = false; }, 0); }
    if (isBack && field.isConnected) { field.focus({ preventScroll: true }); }
    // Only the first day was chosen: the last one never stands before it.
    if (half) { put(both[0], first); if (both[1].value && both[1].value < first) { put(both[1], first); } }
}

/** Under the field, or above it where there is no room. On a phone it rises from below. */
function place() {
    if (! box || matchMedia('(max-width:640px)').matches) { return; }
    const at = (pair(on.field) ? on.field.closest('[data-range]') : on.field).getBoundingClientRect();
    const own = pair(on.field) ? on.field.getBoundingClientRect() : at;
    const { offsetWidth: width, offsetHeight: height } = box;
    const isUp = at.bottom + height + 12 > innerHeight && at.top > height + 12;
    box.style.left = `${Math.max(8, Math.min(own.left, innerWidth - width - 8))}px`;
    box.style.top = `${Math.max(8, isUp ? at.top - height - 6 : Math.min(at.bottom + 6, innerHeight - height - 8))}px`;
}

/** What is chosen stands in the middle of a list that scrolls. */
function bringIntoView() {
    box.querySelectorAll('.days-years, .days-clock > div').forEach(list => { const chosen = list.querySelector('[aria-pressed="true"], .is-near'); if (chosen) { list.scrollTop = chosen.offsetTop - list.clientHeight / 2 + chosen.offsetHeight / 2; } });
}

const icon = name => `<i class="ph ph-${name}" aria-hidden="true"></i>`;

function draw() {
    const t = say();
    const { view, kind, year, month, both, step } = on;
    const title = view === 'days' ? `${monthName(month)} ${year}` : String(year);
    const head = view === 'time' ? '' : `<div class="days-head"><button type="button" data-go="-1" aria-label="${t.back}">${icon('caret-left')}</button>
        <button type="button" class="days-title" data-view aria-label="${title}. ${t.year}">${title} ${icon(view === 'years' ? 'caret-up' : 'caret-down')}</button>
        <button type="button" data-go="1" aria-label="${t.next}">${icon('caret-right')}</button></div>`;
    const hint = both && view === 'days' ? `<p class="days-hint">${step === 0 ? t.first : t.last}</p>` : '';
    const body = { days: dayGrid, months: monthGrid, years: yearGrid, time: clock }[view]();
    const now = kind === 'month' ? t.thisMonth : kind === 'time' ? t.now : t.today;
    const canClear = ! (on.both ?? [on.field]).some(one => one.required) && native.get.call(on.field);
    box.innerHTML = `<div class="days-box">${head}${hint}${body}${kind === 'datetime-local' && view === 'days' ? clock() : ''}
        <div class="days-foot">${canClear ? `<button type="button" data-clear>${t.clear}</button>` : '<span></span>'}<span class="days-end"><button type="button" data-now ${isOut(kind === 'month' ? today().slice(0, 7) : today(), limits(on.field)) ? 'disabled' : ''}>${now}</button>${['time', 'datetime-local'].includes(kind) ? `<button type="button" class="is-done" data-done>${t.done}</button>` : ''}</span></div></div>`;
    paint();
    bringIntoView();
}

function dayGrid() {
    const first = read(`${on.year}-${on.month + 1}-1`);
    const from = new Date(first);
    from.setDate(1 - (first.getDay() + 6) % 7);
    const edge = on.both ? { min: on.both[0].min, max: on.both[1].max } : limits(on.field);
    const names = Array.from({ length: 7 }, (_, at) => named(new Date(2024, 0, 1 + at), { weekday: 'short' }).slice(0, speaks() === 'sw' ? 3 : 2));
    const cells = Array.from({ length: 42 }, (_, at) => {
        const date = new Date(from);
        date.setDate(from.getDate() + at);
        const text = write(date);

        return `<button type="button" tabindex="-1" data-day="${text}" class="${date.getMonth() === on.month ? '' : 'is-other'}${text === today() ? ' is-today' : ''}" aria-label="${named(date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}" ${isOut(text, edge) ? 'disabled' : ''}>${date.getDate()}</button>`;
    });

    return `<div class="days-week" aria-hidden="true">${names.map(name => `<span>${name}</span>`).join('')}</div><div class="days-grid">${cells.join('')}</div>`;
}

function monthGrid() {
    const edge = limits(on.field);

    return `<div class="days-months">${Array.from({ length: 12 }, (_, at) => {
        const text = `${String(on.year).padStart(4, '0')}-${two(at + 1)}`;
        const isChosen = on.chosen.slice(0, 7) === text;

        return `<button type="button" tabindex="-1" data-month="${at}" class="${text === today().slice(0, 7) ? 'is-today' : ''}" aria-pressed="${isChosen}" aria-label="${monthName(at)} ${on.year}" ${isOut(text, edge) ? 'disabled' : ''}>${monthName(at, false)}</button>`;
    }).join('')}</div>`;
}

function yearGrid() {
    const { min, max } = limits(on.field);
    const now = new Date().getFullYear();
    const from = Math.min(Number(min.slice(0, 4)) || 1925, on.year);
    const to = Math.max(Number(max.slice(0, 4)) || now + 30, on.year);

    return `<div class="days-months days-years">${Array.from({ length: to - from + 1 }, (_, at) => `<button type="button" tabindex="-1" data-year="${from + at}" class="${from + at === now ? 'is-today' : ''}" aria-pressed="${from + at === on.year}">${from + at}</button>`).join('')}</div>`;
}

function clock() {
    const t = say();
    const [hour, minute] = on.time ? on.time.split(':').map(Number) : [null, null];
    const minutes = [...new Set([...Array.from({ length: 12 }, (_, at) => at * 5), ...(minute === null ? [] : [minute])])].sort((a, b) => a - b);
    const list = (name, label, all, chosen, near) => `<div role="group" aria-label="${label}">${all.map(one => `<button type="button" data-${name}="${one}" aria-label="${label} ${two(one)}" aria-pressed="${one === chosen}" class="${chosen === null && one === near ? 'is-near' : ''}">${two(one)}</button>`).join('')}</div>`;

    return `<div class="days-clock">${list('hour', t.hour, Array.from({ length: 24 }, (_, at) => at), hour, 8)}<b aria-hidden="true">:</b>${list('minute', t.minute, minutes, minute, 0)}</div>`;
}

/** Marks what is chosen, without drawing the days again under the finger. */
function paint() {
    const days = [...box.querySelectorAll('[data-day]')];
    if (! days.length) { const all = [...box.querySelectorAll('.days-months button:not(:disabled)')]; (all.find(one => one.ariaPressed === 'true') ?? all.find(one => one.classList.contains('is-today')) ?? all[0])?.setAttribute('tabindex', '0'); return; }
    const end = on.step === 1 ? (on.hover >= on.first ? on.hover : '') || on.last : on.last;
    days.forEach(one => {
        const day = one.dataset.day;
        const isEnd = on.both ? day === on.first || (day === end && end >= on.first) : day === on.chosen;
        one.setAttribute('aria-pressed', isEnd);
        one.classList.toggle('is-between', Boolean(on.both && on.first && end && day > on.first && day < end));
        one.classList.toggle('is-first', Boolean(on.both && end > on.first && day === on.first));
        one.classList.toggle('is-last', Boolean(on.both && on.first && end > on.first && day === end));
        one.tabIndex = -1;
    });
    const open = days.filter(one => ! one.disabled && ! one.classList.contains('is-other'));
    const stop = open.find(one => one.ariaPressed === 'true') ?? open.find(one => one.classList.contains('is-today')) ?? open[0];
    if (stop) { stop.tabIndex = 0; }
}

function go(step) {
    if (on.view !== 'days') { on.year += step; } else {
        const date = new Date(on.year, on.month + step, 1);
        [on.year, on.month] = [date.getFullYear(), date.getMonth()];
    }
    draw();
}

function choose(day) {
    if (on.kind === 'datetime-local') { on.chosen = day; on.time ||= '08:00'; keepTime(); draw(); return; }
    if (! on.both) { const { field } = on; close(); put(field, day); return; }
    if (on.step === 0 || day < on.first) {
        on.first = day;
        on.step = 1;
        on.hover = '';
        if (on.last < day) { on.last = ''; }
        const date = read(day);
        [on.year, on.month] = [date.getFullYear(), date.getMonth()];
        draw();
        box.querySelector(`[data-day="${day}"]`)?.focus({ preventScroll: true });
        return;
    }
    const { both, first } = on;
    on.step = 0;
    close();
    put(both[0], first);
    put(both[1], day);
}

function keepTime() {
    const { field, kind, chosen, time } = on;
    if (kind === 'time') { put(field, time); } else if (chosen && time) { put(field, `${chosen}T${time}`); }
}

function press(event) {
    event.preventDefault();
    const button = event.target.closest('button');
    if (! button) { if (event.target === box) { close(); } return; }
    const { day, month, year, go: step, hour, minute } = button.dataset;
    if (day) { choose(day); return; }
    if (step) { go(Number(step)); box.querySelector(`[data-go="${step}"]`).focus({ preventScroll: true }); return; }
    if ('view' in button.dataset) { on.view = { days: 'months', months: 'years', years: 'months' }[on.view]; draw(); place(); box.querySelector('.days-title').focus({ preventScroll: true }); return; }
    if (year) { on.year = Number(year); on.view = 'months'; }
    if (month) {
        on.month = Number(month);
        if (on.kind === 'month') { const { field, year: of } = on; close(); put(field, `${String(of).padStart(4, '0')}-${two(Number(month) + 1)}`); return; }
        on.view = 'days';
    }
    if (hour || minute) {
        const [h, m] = on.time ? on.time.split(':') : ['08', '00'];
        on.time = `${hour ? two(hour) : h}:${minute ? two(minute) : m}`;
        if (on.kind === 'datetime-local') { on.chosen ||= today(); }
        keepTime();
    }
    if ('done' in button.dataset) { close(); return; }
    if ('clear' in button.dataset) { const all = on.both ?? [on.field]; on.step = 0; close(); all.forEach(one => put(one, '')); return; }
    if ('now' in button.dataset) {
        const now = new Date();
        const { field, kind } = on;
        const time = `${two(now.getHours())}:${two(now.getMinutes())}`;
        if (kind === 'date') { choose(today()); return; }
        close();
        put(field, { month: today().slice(0, 7), time, 'datetime-local': `${today()}T${time}` }[kind]);
        return;
    }
    draw();
    place();
    (box.querySelector(hour ? `[data-hour="${hour}"]` : minute ? `[data-minute="${minute}"]` : '[tabindex="0"]') ?? box.querySelector('button')).focus({ preventScroll: true });
}

function walk(event) {
    if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); close(); return; }
    if (event.key === 'Tab') {
        const all = [...box.querySelectorAll('button:not(:disabled):not([tabindex="-1"])')];
        const at = all.indexOf(document.activeElement) + (event.shiftKey ? -1 : 1);
        event.preventDefault();
        all.at(at % all.length)?.focus();
        return;
    }
    if (event.key === 'PageUp' || event.key === 'PageDown') { event.preventDefault(); if (on.view !== 'time') { go(event.key === 'PageUp' ? -1 : 1); box.querySelector('[tabindex="0"]')?.focus({ preventScroll: true }); } return; }
    const from = document.activeElement;
    const day = from.dataset.day;
    const way = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: day ? -7 : -3, ArrowDown: day ? 7 : 3 }[event.key];
    if (! way) { return; }
    event.preventDefault();
    if (day) {
        const date = read(day);
        date.setDate(date.getDate() + way);
        if (date.getMonth() !== on.month || date.getFullYear() !== on.year) { [on.year, on.month] = [date.getFullYear(), date.getMonth()]; draw(); }
        const next = box.querySelector(`[data-day="${write(date)}"]`);
        if (next && ! next.disabled) { if (on.both && on.step === 1) { on.hover = write(date); paint(); } next.focus({ preventScroll: true }); }
        return;
    }
    const all = [...(from.closest('.days-months, .days-clock > div')?.children ?? [])];
    all[all.indexOf(from) + (from.closest('.days-clock') ? Math.sign(way) : way)]?.focus();
}

export default function days() {
    takeAll(document);
    new MutationObserver(changes => changes.forEach(({ type, target, addedNodes }) => {
        if (type === 'attributes') { target.matches('input') && take(target); return; }
        addedNodes.forEach(one => one.nodeType === 1 && takeAll(one));
        if (box && ! box.isConnected) { [box, on] = [null, null]; }
    })).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['type', 'value'] });

    const field = event => (event.target instanceof Element ? event.target.closest(FIELD) : null);
    // Where a finger opens the wheel of the phone, the field is held still until the calendar is closed again.
    document.addEventListener('pointerdown', event => {
        const one = field(event);
        if (one && event.pointerType === 'touch' && ! one.readOnly && ! one.disabled) { one.dataset.held = '1'; one.readOnly = true; }
        if (box && ! one && ! box.contains(event.target)) { close(false); }
    }, true);
    document.addEventListener('pointercancel', event => { const one = field(event); if (one?.dataset.held) { delete one.dataset.held; one.readOnly = false; } }, true);
    document.addEventListener('mousedown', event => { if (field(event)) { event.preventDefault(); } }, true);
    document.addEventListener('click', event => {
        const one = field(event);
        if (! one) { return; }
        event.preventDefault();
        on?.field === one ? close() : open(one);
    });
    document.addEventListener('keydown', event => {
        const one = field(event);
        if (! one) { return; }
        if (event.key === ' ' || event.key === 'F4' || (event.altKey && event.key === 'ArrowDown')) { event.preventDefault(); open(one); return; }
        // Whoever types sees the parts of the day as they are typed.
        if (/^(\d|Arrow.*|Backspace|Delete)$/.test(event.key)) { one.dataset.typing = '1'; }
    }, true);
    ['input', 'change'].forEach(name => document.addEventListener(name, event => { const one = field(event); if (one) { refresh(one); } }, true));
    document.addEventListener('focusout', event => { const one = field(event); if (one) { delete one.dataset.typing; refresh(one); } });
    document.addEventListener('reset', event => setTimeout(() => event.target.querySelectorAll(FIELD).forEach(refresh), 0));
    window.addEventListener('scroll', event => { if (! box?.contains(event.target)) { place(); } }, { capture: true, passive: true });
    window.addEventListener('resize', place);
}
