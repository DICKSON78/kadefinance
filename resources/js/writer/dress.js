/** How words and lines look. */
const say = (command, value = null, isCss = false) => { document.execCommand('styleWithCSS', false, isCss); document.execCommand(command, false, value); };

export const plain = (page, command) => page.do(() => say(command));
export const ink = (page, colour) => page.do(() => say('foreColor', colour, true));
export const font = (page, name) => page.do(() => say('fontName', name, true));

export const marker = (page, colour) => page.do(() => {
    say('hiliteColor', colour, true);
    page.words.querySelectorAll('[style*="background-color"]').forEach(one => { if (/^(transparent|rgba\(0, 0, 0, 0\))$/.test(one.style.backgroundColor)) { one.style.backgroundColor = ''; } });
});

/** The browser knows only seven sizes, so the largest marks the words and is then given the size that was asked. */
export const size = (page, points) => page.do(() => {
    if (page.range().collapsed) {
        const mark = document.createElement('span');
        mark.style.fontSize = `${points}pt`;
        mark.append('\u200B');
        page.range().insertNode(mark);
        const range = document.createRange();
        range.setStart(mark.firstChild, 1);
        range.collapse(true);
        page.stand(range);

        return;
    }
    say('fontSize', '7');
    page.words.querySelectorAll('font[size="7"]').forEach(one => {
        const mark = document.createElement('span');
        if (one.color) { mark.style.color = one.color; }
        if (one.face) { mark.style.fontFamily = one.face; }
        mark.style.fontSize = `${points}pt`;
        mark.append(...one.childNodes);
        mark.querySelectorAll('[style*="font-size"]').forEach(inner => { inner.style.fontSize = ''; });
        one.replaceWith(mark);
        if (mark.firstChild) { const chosen = getSelection(); chosen.rangeCount || chosen.selectAllChildren(mark); }
    });
});

export const pointsHere = page => {
    const node = page.range().startContainer;

    return Math.round(parseFloat(getComputedStyle(node.nodeType === 1 ? node : node.parentElement).fontSize) * 7.5 / (page.zoomed ?? 1)) / 10;
};

export const clear = page => page.do(() => {
    say('removeFormat');
    page.lines().forEach(one => { if (! one.matches('td,th')) { one.removeAttribute('style'); } one.classList.remove('w-box'); });
});

export const align = (page, where) => page.do(() => page.lines().forEach(one => { one.style.textAlign = where === 'left' ? '' : where; }));
export const space = (page, times) => page.do(() => page.lines().forEach(one => { one.style.lineHeight = times; }));
export const gap = (page, side) => page.do(() => page.lines().forEach(one => { const name = side === 'before' ? 'marginTop' : 'marginBottom'; one.style[name] = side === 'before' ? (parseFloat(one.style[name]) > 0 ? '' : '12pt') : (one.style[name] === '0pt' ? '' : '0pt'); }));
export const box = page => page.do(() => { const lines = page.lines().filter(one => ! one.matches('td,th,li')); const isOn = lines.every(one => one.classList.contains('w-box')); lines.forEach(one => one.classList.toggle('w-box', ! isOn)); });

const named = (one, to) => {
    const [tag, name] = to.split('.');
    const line = document.createElement(tag);
    line.append(...one.childNodes);
    if (one.style.textAlign) { line.style.textAlign = one.style.textAlign; }
    if (name) { line.className = name; line.style.textAlign = ''; }
    // A style brings its own size and weight.
    if (to !== 'p') { line.querySelectorAll('span,b,strong,font').forEach(inner => { inner.style.fontSize = ''; if (/^(B|STRONG)$/.test(inner.nodeName) && /^h\d/.test(tag)) { inner.replaceWith(...inner.childNodes); } }); }

    return line;
};

export const style = (page, to) => page.do(() => {
    const at = page.place();
    page.lines().forEach(one => {
        if (one.matches('td,th')) { const line = named(one, to); one.replaceChildren(line); return; }
        if (one.matches('li')) { const line = named(one, to); if (to !== 'p') { one.replaceChildren(line); } return; }
        one.replaceWith(named(one, to));
    });
    page.goTo(at);
});

export const letters = (page, how) => page.do(() => {
    const at = page.place();
    let begins = true;
    if (page.range().collapsed) { return; }
    page.texts().forEach(({ node, from, to }) => {
        const words = node.data.slice(from, to);
        const made = how === 'upper' ? words.toUpperCase() : how === 'lower' ? words.toLowerCase() : how === 'title' ? words.toLowerCase().replace(/(^|[\s(“"'-])(\p{L})/gu, (all, before, letter) => before + letter.toUpperCase())
            : words.toLowerCase().replace(/(^|[.!?]\s+)(\p{L})/gu, (all, before, letter, place) => before + (before || place > 0 || begins ? letter.toUpperCase() : letter));
        begins = /[.!?]\s*$/.test(words);
        node.replaceData(from, to - from, made);
    });
    page.goTo(at);
});

// ---- Lists ---------------------------------------------------------------------------------------------------------

/** The browser puts a list inside a list beside the line above it; it belongs in that line. */
export const tidy = page => page.words.querySelectorAll('ul > ul, ul > ol, ol > ul, ol > ol').forEach(one => {
    const above = one.previousElementSibling;
    if (above?.nodeName === 'LI') { above.append(one); } else { const line = document.createElement('li'); one.before(line); line.append(one); }
});

export const list = (page, command) => page.do(() => { say(command); page.words.querySelectorAll('p > ul, p > ol').forEach(one => { const line = one.parentElement; line.replaceWith(...line.childNodes); }); tidy(page); });

export const listKind = (page, value) => {
    const [tag, type] = value.split(':');
    if (page.here('ul,ol')?.nodeName.toLowerCase() !== tag) { list(page, tag === 'ul' ? 'insertUnorderedList' : 'insertOrderedList'); }
    page.do(() => { const one = page.here('ul,ol'); if (one) { type ? one.setAttribute('type', type) : one.removeAttribute('type'); } });
};

export const shift = (page, by) => page.do(() => {
    if (page.here('li')) { say(by > 0 ? 'indent' : 'outdent'); tidy(page); return; }
    page.lines().filter(one => ! one.matches('td,th')).forEach(one => { const now = Math.max(0, (parseFloat(one.style.marginLeft) || 0) + by * 24); one.style.marginLeft = now ? `${now}pt` : ''; });
});

// ---- The brush -------------------------------------------------------------------------------------------------------

export const lookHere = page => {
    const node = page.range().startContainer;
    const one = node.nodeType === 1 ? node : node.parentElement;
    const css = getComputedStyle(one);
    const line = page.here('p,h1,h2,h3,h4,li,td,th');

    return { bold: parseInt(css.fontWeight, 10) >= 600, italic: css.fontStyle === 'italic', underline: !! one.closest('u'), colour: css.color, font: css.fontFamily.split(',')[0].replace(/["']/g, ''), points: pointsHere(page), marker: one.closest('[style*="background-color"]')?.style.backgroundColor ?? null, align: line?.style.textAlign ?? '', space: line?.style.lineHeight ?? '' };
};

export const paint = (page, look) => {
    if (page.range().collapsed) { return; }
    size(page, look.points);
    page.do(() => {
        ['bold', 'italic', 'underline'].forEach(name => { if (document.queryCommandState(name) !== look[name]) { say(name); } });
        say('foreColor', look.colour, true);
        say('fontName', look.font, true);
        if (look.marker) { say('hiliteColor', look.marker, true); }
        page.lines().forEach(one => { one.style.textAlign = look.align; one.style.lineHeight = look.space; });
    });
};
