/** Tables: rows, columns, and cells that are joined. */
const cells = row => [...row.cells];

/** Every place of the table => the cell that covers it. */
function grid(table) {
    const map = [];
    [...table.rows].forEach((row, y) => {
        map[y] ??= [];
        let x = 0;
        cells(row).forEach(cell => {
            while (map[y][x]) { x++; }
            for (let down = 0; down < cell.rowSpan; down++) { for (let across = 0; across < cell.colSpan; across++) { (map[y + down] ??= [])[x + across] = cell; } }
            x += cell.colSpan;
        });
    });

    return map;
}

const place = (map, cell) => { for (let y = 0; y < map.length; y++) { const x = map[y].indexOf(cell); if (x >= 0) { return { x, y }; } } return { x: 0, y: 0 }; };
const empty = (like, tag = null) => { const cell = document.createElement(tag ?? like?.nodeName ?? 'td'); cell.innerHTML = '<br>'; if (like?.style.backgroundColor && ! tag) { cell.style.backgroundColor = like.style.backgroundColor; } return cell; };

/** Puts a cell into a row where column x begins. */
function putIn(table, map, y, x, cell) {
    const row = table.rows[y];
    const next = map[y].slice(x).find((one, at) => one && one.parentElement === row && map[y].indexOf(one) === x + at);
    next ? row.insertBefore(cell, next) : row.append(cell);
}

export function make(page, rows, columns) {
    page.do(() => {
        const line = tag => `<tr>${`<${tag}><br></${tag}>`.repeat(columns)}</tr>`;
        const mark = document.createElement('div');
        mark.innerHTML = `<table style="width:100%"><tbody>${rows > 1 ? line('th') : ''}${line('td').repeat(rows > 1 ? rows - 1 : 1)}</tbody></table>`;
        const table = mark.firstChild;
        const at = page.here('td,th') ?? page.here('li') ?? page.here('p,h1,h2,h3,h4,div');
        if (at?.matches('td,th')) { at.append(table); } else if (at) { const top = at.matches('li') ? at.closest('ul,ol') : at; top.after(table); if (! top.textContent.trim() && top.matches('p') && ! top.querySelector('img')) { top.remove(); } } else { page.words.append(table); }
        if (! table.nextElementSibling && ! table.closest('td,th')) { table.insertAdjacentHTML('afterend', '<p><br></p>'); }
        page.at(table.rows[0].cells[0]);
    });
}

export const jobs = {
    rowAbove: (table, map, { y }) => addRow(table, map, y),
    rowBelow: (table, map, { y }, cell) => addRow(table, map, y + cell.rowSpan),
    colLeft: (table, map, { x }) => addColumn(table, map, x),
    colRight: (table, map, { x }, cell) => addColumn(table, map, x + cell.colSpan),
    rowGone(table, map, { y }) {
        if (table.rows.length === 1) { table.remove(); return null; }
        const seen = new Set();
        map[y].forEach((cell, x) => {
            if (seen.has(cell)) { return; }
            seen.add(cell);
            if (cell.rowSpan > 1) {
                const begins = place(map, cell).y === y;
                cell.rowSpan -= 1;
                if (begins) { putIn(table, map, y + 1, x, cell); }
            }
        });
        table.rows[y].remove();

        return table.rows[Math.min(y, table.rows.length - 1)].cells[0];
    },
    colGone(table, map, { x }) {
        if (map[0].length === 1) { table.remove(); return null; }
        new Set(map.map(row => row[x])).forEach(cell => { if (! cell) { return; } cell.colSpan > 1 ? cell.colSpan -= 1 : cell.remove(); });
        [...table.rows].forEach(row => { if (! row.cells.length) { row.remove(); } });

        return table.rows[0]?.cells[0];
    },
    tableGone(table) { table.remove(); return null; },
    joinRight(table, map, { x, y }, cell) {
        const next = map[y][x + cell.colSpan];
        if (! next || next.rowSpan !== cell.rowSpan || place(map, next).y !== y) { return cell; }
        take(cell, next);
        cell.colSpan += next.colSpan;
        next.remove();

        return cell;
    },
    joinDown(table, map, { x, y }, cell) {
        const under = map[y + cell.rowSpan]?.[x];
        if (! under || under.colSpan !== cell.colSpan || place(map, under).x !== x) { return cell; }
        take(cell, under);
        cell.rowSpan += under.rowSpan;
        under.remove();

        return cell;
    },
    split(table, map, { x, y }, cell) {
        const { colSpan, rowSpan } = cell;
        for (let down = rowSpan - 1; down >= 0; down--) {
            for (let across = colSpan - 1; across >= (down ? 0 : 1); across--) { down ? putIn(table, map, y + down, x + colSpan, empty(cell)) : cell.after(empty(cell)); }
        }
        cell.colSpan = 1;
        cell.rowSpan = 1;

        return cell;
    },
    headRow(table) {
        const isHead = cells(table.rows[0]).every(cell => cell.nodeName === 'TH');
        cells(table.rows[0]).forEach(cell => { const other = document.createElement(isHead ? 'td' : 'th'); [...cell.attributes].forEach(one => other.setAttribute(one.name, one.value)); other.append(...cell.childNodes); cell.replaceWith(other); });

        return table.rows[0].cells[0];
    },
    lines(table, map, at, cell) { table.classList.toggle('w-plain'); return cell; },
    even(table, map, at, cell) { table.style.width = '100%'; table.querySelectorAll('td,th').forEach(one => { one.style.width = ''; }); map[0].forEach(one => { one.style.width = `${Math.round(1000 * one.colSpan / map[0].length) / 10}%`; }); return cell; },
    middle(table, map, { y }, cell) { const isOn = cell.style.verticalAlign === 'middle'; cells(table.rows[y]).forEach(one => { one.style.verticalAlign = isOn ? '' : 'middle'; }); return cell; },
};

function take(cell, other) {
    if (! other.textContent.trim() && ! other.querySelector('img')) { return; }
    if (cell.textContent.trim() || cell.querySelector('img')) { cell.append(document.createElement('br')); } else { cell.replaceChildren(); }
    cell.append(...other.childNodes);
}

function addRow(table, map, at) {
    const row = document.createElement('tr');
    const like = map[Math.min(at, map.length - 1)];
    const seen = new Set();
    like.forEach((cell, x) => {
        // A cell that goes over the new row only becomes taller.
        if (at > 0 && at < map.length && map[at - 1][x] === map[at][x]) { if (! seen.has(cell)) { cell.rowSpan += 1; } seen.add(cell); return; }
        row.append(empty(null, 'td'));
    });
    at >= table.rows.length ? table.rows[table.rows.length - 1].after(row) : table.rows[at].before(row);

    return row.cells[0] ?? table.rows[0].cells[0];
}

function addColumn(table, map, at) {
    const seen = new Set();
    let first = null;
    map.forEach((row, y) => {
        if (at > 0 && at < row.length && row[at - 1] === row[at]) { if (! seen.has(row[at])) { row[at].colSpan += 1; } seen.add(row[at]); return; }
        const cell = empty(row[Math.min(at, row.length - 1)], row[Math.min(at, row.length - 1)]?.nodeName.toLowerCase());
        putIn(table, map, y, at, cell);
        first ??= cell;
    });
    // Widths that were set before would not add up any more.
    table.querySelectorAll('td,th').forEach(cell => { cell.style.width = ''; });

    return first;
}

export function work(page, name, value = null) {
    const cell = page.here('td,th');
    const table = cell?.closest('table');
    if (! table) { return; }
    page.do(() => {
        if (name === 'shade') { cell.style.backgroundColor = value === 'transparent' ? '' : value; cell.style.color = /^#1/.test(value) ? '#FFFFFF' : ''; return; }
        const after = table.nextElementSibling ?? table.previousElementSibling;
        const map = grid(table);
        const next = jobs[name](table, map, place(map, cell), cell);
        if (next) { page.at(next, true); } else if (after && page.words.contains(after)) { page.at(after); }
    });
}

/** Tab goes to the next cell, and makes a row at the end. */
export function tab(page, isBack) {
    const cell = page.here('td,th');
    if (! cell) { return false; }
    const all = [...cell.closest('table').querySelectorAll('td,th')];
    const next = all[all.indexOf(cell) + (isBack ? -1 : 1)];
    if (next) { page.at(next, true); } else if (! isBack) { work(page, 'rowBelow'); }

    return true;
}

/** The line between two columns is pulled with the mouse. */
export function pull(page, zoom) {
    let held = null;
    const near = event => {
        const cell = event.target.closest?.('td,th');
        const edge = cell?.getBoundingClientRect();

        return cell && page.words.contains(cell) && Math.abs(edge.right - event.clientX) < 5 && cell.nextElementSibling ? cell : null;
    };
    page.words.addEventListener('pointermove', event => {
        if (held) { return; }
        page.words.style.cursor = near(event) ? 'col-resize' : '';
    });
    page.words.addEventListener('pointerdown', event => {
        const cell = near(event);
        if (! cell || event.button !== 0) { return; }
        event.preventDefault();
        const table = cell.closest('table');
        const map = grid(table);
        const at = place(map, cell).x + cell.colSpan - 1;
        const top = map.find(row => row[at] !== row[at + 1] && row[at].colSpan === 1 && row[at + 1].colSpan === 1);
        if (! top) { return; }
        const all = table.offsetWidth;
        const widths = top.map(one => one.offsetWidth / one.colSpan);
        held = { from: event.clientX, left: top[at], right: top[at + 1], widths, at };
        page.words.setPointerCapture(event.pointerId);
        const move = now => {
            const by = Math.max(24 - widths[at], Math.min(widths[at + 1] - 24, (now.clientX - held.from) / zoom()));
            table.style.tableLayout = 'fixed';
            top.forEach((one, x) => { one.style.width = `${Math.round(1000 * (widths[x] + (x === at ? by : x === at + 1 ? -by : 0)) / all) / 10}%`; });
            map[0].forEach((one, x) => { if (one.colSpan === 1) { one.style.width = top[x].style.width; } });
        };
        const up = () => { page.words.removeEventListener('pointermove', move); page.words.removeEventListener('pointerup', up); page.words.removeEventListener('pointercancel', up); held = null; page.note(); };
        page.words.addEventListener('pointermove', move);
        page.words.addEventListener('pointerup', up);
        page.words.addEventListener('pointercancel', up);
    });
}
