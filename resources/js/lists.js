import { hideWheel, showWheel } from './wheel';

/**
 * Lists that answer at once: typing in a search box or choosing a filter, an order or a page size fetches the page
 * and changes only what differs, without loading everything again. The address follows, so a list can be shared or kept.
 *
 * Every GET form inside <main> works like this. A form marked data-manual waits for its button.
 */
const FORM = 'form[method="get" i]:not([data-manual])';
const TYPED = ['text', 'search', 'number', 'tel', ''];
const ROWS = [10, 15, 20];
const MEMORY = 'list-focus';
const page = () => document.querySelector('main');
const formsLike = (form, root) => [...root.querySelectorAll(FORM)].filter(one => one.dataset.listTools === form.dataset.listTools);

let timer = null;
let asking = null;

/** The address of the list as the form asks for it. Other choices of the page stay; the page number starts again. */
function address(form) {
    const url = new URL(form.getAttribute('action') || location.href, location.href);
    if (url.pathname === location.pathname) { url.search = location.search; }

    [...form.elements].forEach(field => field.name && url.searchParams.delete(field.name));
    for (const [name, value] of new FormData(form)) {
        if (typeof value === 'string' && value !== '') { url.searchParams.append(name, value); }
    }
    url.searchParams.delete(form.dataset.listTools || 'page');
    if (form.elements.per_page) { document.querySelectorAll('[data-list-tools]').forEach(one => url.searchParams.delete(one.dataset.listTools)); }
    url.hash = location.hash;

    return url;
}

/** A day that is half typed, such as year 0002, is not asked for. */
function isReady(form) {
    return form.checkValidity() && [...form.querySelectorAll('input[type="date"], input[type="month"]')].every(one => ! one.value || Number(one.value.slice(0, 4)) >= 1900);
}

const scripts = root => new Set([...root.querySelectorAll('script:not([src])')].filter(one => ! one.type || one.type === 'module' || one.type.includes('javascript')).map(one => one.textContent));

/** The way from the page down to the form: the parts that must stay in place while somebody types. */
function way(element, top) {
    const steps = [];
    for (let one = element; one && one !== top; one = one.parentElement) { steps.unshift(one); }

    return steps;
}

function replaceAround(parent, kept, freshParent, freshKept) {
    const side = (from, to) => { const nodes = []; for (let one = from; one && one !== to; one = one.nextSibling) { nodes.push(one); } return nodes; };
    const put = (old, fresh, before) => {
        const olds = old.filter(one => one.nodeType === 1);
        const news = fresh.filter(one => one.nodeType === 1);
        if (olds.length === news.length) { olds.forEach((one, i) => one.isEqualNode(news[i]) || one.replaceWith(news[i])); return; }
        old.forEach(one => one.remove());
        fresh.forEach(one => parent.insertBefore(one, before));
    };
    const after = kept?.nextSibling ?? null;
    put(side(parent.firstChild, kept), side(freshParent.firstChild, freshKept), kept);
    if (kept) { put(side(after, null), side(freshKept.nextSibling, null), null); }
}

/** The form itself stays, so the words and the cursor stay too. Only its links and its count follow the answer. */
function followForm(form, fresh) {
    form.querySelectorAll('a').forEach(one => one.remove());
    fresh.querySelectorAll('a').forEach(one => form.append(one));
    const count = form.querySelector('[data-list-total]');
    if (count) { count.textContent = fresh.querySelector('[data-list-total]')?.textContent ?? ''; }
}

function swap(form, answer) {
    const now = page();
    const next = answer.querySelector('main');
    const fresh = form && formsLike(form, next)[formsLike(form, now).indexOf(form)];
    const steps = form ? way(form, now) : [];
    const freshSteps = fresh ? way(fresh, next) : [];
    const isSame = steps.length > 0 && steps.length === freshSteps.length && steps.every((one, i) => one.tagName === freshSteps[i].tagName);

    if (! isSame) { now.replaceChildren(...next.childNodes); return; }

    // The deepest part first: the parts above are read from the answer before anything is taken out of it.
    let parent = now;
    let freshParent = next;
    followForm(form, fresh);
    steps.forEach((one, i) => { replaceAround(parent, one, freshParent, freshSteps[i]); parent = one; freshParent = freshSteps[i]; });
}

/** Pages that draw charts are loaded in full; the cursor goes back to where it was. */
function visit(url, form) {
    const field = document.activeElement;
    if (form?.contains(field) && field.name) {
        sessionStorage.setItem(MEMORY, JSON.stringify({ path: url.pathname, tools: form.dataset.listTools ?? null, place: formsLike(form, page()).indexOf(form), name: field.name }));
    }
    location.assign(url);
}

async function ask(url, form) {
    if (url.pathname !== location.pathname) { visit(url, form); return; }

    clearTimeout(timer);
    asking?.abort();
    const mine = asking = new AbortController();
    page().classList.add('is-asking');
    showWheel();

    try {
        const response = await fetch(url, { signal: mine.signal, headers: { Accept: 'text/html' }, credentials: 'same-origin' });
        const isHere = new URL(response.url).pathname === url.pathname;
        if (! response.ok || ! isHere || ! (response.headers.get('content-type') ?? '').includes('text/html')) { visit(url, form); return; }

        const answer = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (mine.signal.aborted) { return; }
        const known = scripts(document);
        if (! answer.querySelector('main') || [...scripts(answer.body)].some(one => ! known.has(one))) { visit(url, form); return; }

        swap(form?.isConnected ? form : null, answer);
        history.replaceState(history.state, '', url);
        window.markTables?.();
        plainTables();
    } catch (problem) {
        if (problem.name !== 'AbortError') { visit(url, form); }
    } finally {
        if (asking === mine) { asking = null; page().classList.remove('is-asking'); hideWheel(); }
    }
}

const send = form => isReady(form) && ask(address(form), form);

/** On paper a column of buttons is only an empty column. */
window.addEventListener('beforeprint', () => document.querySelectorAll('main table').forEach(table => {
    const rows = [...table.tBodies].flatMap(body => [...body.rows]);
    [...(table.tHead?.rows[0]?.cells ?? [])].forEach((head, at) => {
        const cells = rows.map(row => row.cells.length === table.tHead.rows[0].cells.length ? row.cells[at] : null).filter(Boolean);
        const isTools = cells.length > 0 && cells.every(cell => { const copy = cell.cloneNode(true); copy.querySelectorAll('button, form, .kade-btn, .kade-icon-btn').forEach(one => one.remove()); return ! copy.textContent.trim(); });
        if (isTools && /^(actions?)?$/i.test(head.textContent.trim())) { [head, ...cells].forEach(cell => cell.classList.add('is-tool')); }
    });
}));

/* ---- Tables that hold all their rows: searched, sorted and cut here ---- */

const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
function words(cell) {
    const text = (cell?.innerText ?? '').replace(/\s+/g, ' ').trim();
    const letters = cell?.querySelector('.avatar, .table-avatar')?.textContent.trim();

    return letters && text.startsWith(letters) ? text.slice(letters.length).trim() : text;
}

function day(text) {
    const named = text.match(/^(\d{1,2}) ([a-z]{3})[a-z]* (\d{4})/i);
    if (named) { return Number(named[3]) * 10000 + (MONTHS.indexOf(named[2].toLowerCase()) + 1) * 100 + Number(named[1]); }
    const plain = text.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})/);

    return plain ? Number(plain[3]) * 10000 + Number(plain[2]) * 100 + Number(plain[1]) : null;
}

function number(text) {
    const found = text.replace(/^TZS\s*/i, '').match(/^\(?-?[\d,]+(\.\d+)?\)?\s*(%|[KMB]\b)?/i);
    if (! found || found[0].length < text.replace(/^TZS\s*/i, '').length * 0.5) { return null; }
    const size = { k: 1e3, m: 1e6, b: 1e9 }[(found[2] ?? '').toLowerCase()] ?? 1;

    return parseFloat(found[0].replace(/[(),]/g, '')) * size * (found[0].startsWith('(') || / Cr$/.test(text) ? -1 : 1);
}

/** What the cells of a column hold: days, numbers or words. */
function kindOf(texts) {
    const filled = texts.filter(one => one && ! ['—', '–', '-'].includes(one));
    if (filled.length === 0) { return null; }
    if (filled.every(one => day(one) !== null)) { return { read: day, up: 'oldest first', down: 'newest first' }; }
    if (filled.every(one => number(one) !== null)) { return { read: number, up: 'low to high', down: 'high to low' }; }

    return { read: null, up: 'A to Z', down: 'Z to A' };
}

/** A last row that adds up the others stays last. */
function totalRow(table) {
    const last = table.tBodies[0].rows[table.tBodies[0].rows.length - 1];

    return last && /^(grand )?totals?\b/i.test(words(last)) ? last : null;
}

const isHeading = row => [...row.cells].some(cell => cell.colSpan > 1);

/** Every table with rows of its own, except documents and those that already have a search box above them. */
function canHelp(table) {
    if (table.dataset.listed || table.closest('[data-plain]') || table.tBodies.length === 0) { return false; }
    const above = (table.closest('.overflow-x-auto') ?? table).previousElementSibling;
    const card = table.closest('.card');
    // The tools may stand further up when the card holds this one table.
    if (card?.querySelector('.list-tools') && card.querySelectorAll('table').length === 1) { return false; }

    return ! above?.matches('.list-tools') && ! table.querySelector('tbody > template, tbody [rowspan]')
        && [...table.tBodies].some(body => [...body.rows].some(row => ! isHeading(row)));
}

function helpTable(table) {
    table.dataset.listed = '1';
    const body = table.tBodies[0];
    const form = table.closest('form');
    const last = table.tBodies.length === 1 ? totalRow(table) : null;
    const rows = [...table.tBodies].flatMap(one => [...one.rows]).filter(row => row !== last);
    // Rows under headings, as in the books, keep their order; they are only searched.
    const isFlat = table.tBodies.length === 1 && table.tHead?.rows.length === 1 && ! rows.some(isHeading);
    const heads = [...(table.tHead?.rows[0]?.cells ?? [])];
    const cells = new Map(rows.map(row => [row, [...row.cells].map(words)]));
    const kinds = isFlat && rows.length > 1 ? heads.map((head, i) => (words(head) ? kindOf(rows.map(row => cells.get(row)[i])) : null)) : [];
    const texts = new Map(rows.map(row => [row, cells.get(row).join(' ').toLowerCase()]));
    // A form sends every row, so none of them waits on another page.
    const hasPages = isFlat && ! form && rows.length > ROWS[0];
    const state = { words: '', sort: '', size: ! hasPages || table.tFoot || last ? Infinity : ROWS[0], page: 1 };

    const bar = document.createElement('div');
    bar.className = 'list-tools no-print';
    bar.setAttribute('role', 'search');
    bar.innerHTML = `<label class="list-search"><i class="ph ph-magnifying-glass" aria-hidden="true"></i><input type="search" placeholder="Search this list" aria-label="Search this list" autocomplete="off"></label>
        <span class="list-total" aria-live="polite"></span>
        <label class="list-pick"><span>Sort by</span><select data-sort><option value="">Usual order</option></select></label>
        <label class="list-pick"><span>Show</span><select data-size>${ROWS.map(size => `<option value="${size}">${size} rows</option>`).join('')}<option value="all">All rows</option></select></label>`;
    const [search, sort, size, total] = ['input', '[data-sort]', '[data-size]', '.list-total'].map(one => bar.querySelector(one));
    kinds.forEach((kind, i) => {
        if (! kind) { return; }
        (kind.read ? ['down', 'up'] : ['up', 'down']).forEach(way => sort.add(new Option(`${words(heads[i])}: ${kind[way]}`, `${i}:${way}`)));
    });
    size.value = state.size === Infinity ? 'all' : String(state.size);
    sort.closest('label').hidden = sort.length === 1;
    size.closest('label').hidden = ! hasPages;

    const foot = document.createElement('div');
    foot.className = 'list-pages no-print';
    foot.innerHTML = '<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" data-step="-1"><i class="ph ph-caret-left"></i> Back</button><span></span><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" data-step="1">Next <i class="ph ph-caret-right"></i></button>';
    const none = document.createElement('p');
    none.className = 'list-none no-print';
    none.textContent = 'Nothing found. Try other words.';

    const counted = rows.filter(row => ! isHeading(row)).length;
    const matches = asked => rows.filter((row, i) => {
        if (isFlat || ! isHeading(row)) { return asked.every(one => texts.get(row).includes(one)); }
        // A heading shows while something under it does.
        for (let next = i + 1; next < rows.length && ! isHeading(rows[next]); next++) {
            if (asked.every(one => texts.get(rows[next]).includes(one))) { return true; }
        }

        return asked.length === 0;
    });

    const show = () => {
        const asked = state.words.toLowerCase().split(/\s+/).filter(Boolean);
        const found = matches(asked);
        const [column, direction] = state.sort.split(':');
        if (state.sort) {
            const { read } = kinds[column];
            const sign = direction === 'down' ? -1 : 1;
            found.sort((a, b) => {
                const [x, y] = [a, b].map(row => cells.get(row)[column]).map(text => (read ? read(text) : text));
                if (x === null || y === null) { return (x === null) - (y === null); }

                return sign * (read ? x - y : x.localeCompare(y, undefined, { numeric: true, sensitivity: 'base' }));
            });
        }
        const pages = Math.max(1, Math.ceil(found.length / state.size));
        state.page = Math.min(Math.max(1, state.page), pages);
        const from = state.size === Infinity ? 0 : (state.page - 1) * state.size;
        const seen = new Set(found.slice(from, from + state.size));
        const shown = new Set(found);
        if (isFlat) { body.append(...found, ...rows.filter(row => ! shown.has(row)), ...(last ? [last] : [])); }
        rows.forEach(row => row.classList.toggle('list-away', ! seen.has(row)));
        // A total under the table counts every row, so it hides while only some are searched for.
        [table.tFoot, last].forEach(one => one?.classList.toggle('list-away', asked.length > 0));
        total.textContent = `${(asked.length ? found.filter(row => ! isHeading(row)).length : counted).toLocaleString('en')} ${asked.length ? 'found' : 'in all'}`;
        none.hidden = found.length > 0;
        foot.hidden = pages === 1;
        foot.querySelector('span').textContent = `Page ${state.page} of ${pages}`;
        foot.querySelector('[data-step="-1"]').disabled = state.page === 1;
        foot.querySelector('[data-step="1"]').disabled = state.page === pages;
    };

    search.addEventListener('input', () => { state.words = search.value; state.page = 1; show(); });
    sort.addEventListener('change', () => { state.sort = sort.value; state.page = 1; show(); });
    size.addEventListener('change', () => { state.size = size.value === 'all' ? Infinity : Number(size.value); state.page = 1; show(); });
    foot.addEventListener('click', event => { const step = event.target.closest('[data-step]'); if (step) { state.page += Number(step.dataset.step); show(); } });

    // Inside a form: Enter does not send it, and a row with a mistake comes back into view.
    search.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); } });
    form?.addEventListener('invalid', event => { if (table.contains(event.target) && state.words) { search.value = state.words = ''; show(); } }, true);
    ['input', 'change'].forEach(name => bar.addEventListener(name, event => event.stopPropagation()));

    const frame = table.closest('.overflow-x-auto') ?? table;
    frame.before(bar);
    frame.after(none, foot);
    show();
}

function plainTables() {
    page()?.querySelectorAll('table.kade-table, table.invoice-lines').forEach(table => canHelp(table) && helpTable(table));
}

/** Rows were put in from outside: the tools are made again around them, and what was typed or chosen stays. */
export function relist(table) {
    if (! table.dataset.listed) { return; }
    const frame = table.closest('.overflow-x-auto') ?? table;
    const kept = [...frame.previousElementSibling.querySelectorAll('input, select')].map(one => one.value);
    const isTyping = frame.previousElementSibling.contains(document.activeElement);
    [frame.previousElementSibling, frame.nextElementSibling.nextElementSibling, frame.nextElementSibling].forEach(one => one.remove());
    delete table.dataset.listed;
    if (! canHelp(table)) { return; }
    helpTable(table);
    const fields = [...frame.previousElementSibling.querySelectorAll('input, select')];
    fields.forEach((one, i) => {
        if (one.value === kept[i] || (one.options && ! [...one.options].some(option => option.value === kept[i]))) { return; }
        one.value = kept[i];
        one.dispatchEvent(new Event(one.options ? 'change' : 'input'));
    });
    if (isTyping) { fields[0].focus(); }
}

export default function lists() {
    document.addEventListener('input', event => {
        const form = event.target.closest?.(`main ${FORM}`);
        if (! form || event.isComposing || ! TYPED.includes(event.target.type) || event.target.tagName !== 'INPUT') { return; }
        clearTimeout(timer);
        timer = setTimeout(() => send(form), 350);
    });
    document.addEventListener('change', event => {
        const form = event.target.closest?.(`main ${FORM}`);
        if (! form || (event.target.tagName === 'INPUT' && TYPED.includes(event.target.type))) { return; }
        clearTimeout(timer);
        timer = setTimeout(() => send(form), event.target.tagName === 'SELECT' ? 0 : 500);
    });
    document.addEventListener('submit', event => {
        const form = event.target;
        // A button with a name asks for something else, such as a file.
        if (! form.matches(`main ${FORM}`) || event.submitter?.name || event.defaultPrevented) { return; }
        event.preventDefault();
        send(form);
    });
    document.addEventListener('click', event => {
        const link = event.target.closest?.('main nav[role="navigation"] a[href]');
        if (! link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) { return; }
        const url = new URL(link.href);
        const tools = [...document.querySelectorAll('main [data-list-tools]')].filter(one => url.searchParams.has(one.dataset.listTools)).at(-1);
        if (! tools || url.pathname !== location.pathname) { return; }
        event.preventDefault();
        url.hash = location.hash;
        ask(url, tools).then(() => { if (tools.isConnected && tools.getBoundingClientRect().top < 80) { tools.scrollIntoView({ block: 'start' }); } });
    });

    plainTables();
    const kept = JSON.parse(sessionStorage.getItem(MEMORY) ?? 'null');
    sessionStorage.removeItem(MEMORY);
    if (kept?.path === location.pathname && page()) {
        const form = [...page().querySelectorAll(FORM)].filter(one => (one.dataset.listTools ?? null) === kept.tools)[kept.place];
        const field = form?.elements[kept.name];
        field?.focus?.();
        if (field?.type === 'text' || field?.type === 'search') { field.setSelectionRange(field.value.length, field.value.length); }
    }
}

// A printed page says what it is about: the name and the line under the heading on the screen.
window.addEventListener('beforeprint', () => {
    const about = document.querySelector('.print-about');
    if (! about) { return; }
    const title = about.previousElementSibling.textContent.trim().toLowerCase();
    const lines = ['main .page-header h1', 'main .page-header .subtitle'].map((place) => document.querySelector(place)?.textContent.replace(/\s+/g, ' ').trim());
    about.textContent = lines.filter((line) => line && line.toLowerCase() !== title).join(' · ');
});
