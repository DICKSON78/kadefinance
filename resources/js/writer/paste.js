/** What comes from Word, a web page or another program keeps its shape, and leaves everything else behind. */
const KEEP = { A: ['href'], TD: ['colspan', 'rowspan'], TH: ['colspan', 'rowspan'], OL: ['type', 'start'], UL: ['type'] };
const KNOWN = new Set(['P', 'H1', 'H2', 'H3', 'H4', 'UL', 'OL', 'LI', 'TABLE', 'THEAD', 'TBODY', 'TR', 'TD', 'TH', 'B', 'STRONG', 'I', 'EM', 'U', 'S', 'STRIKE', 'SUB', 'SUP', 'A', 'BR', 'SPAN', 'BLOCKQUOTE', 'PRE', 'HR', 'IMG', 'DIV', 'FONT']);
const STYLES = ['text-align', 'font-weight', 'font-style', 'text-decoration', 'color', 'background-color', 'font-size', 'text-indent', 'margin-left'];
const GONE = 'script,style,meta,link,title,head,xml,iframe,object,embed,svg,form,input,button,select,textarea,noscript,template';

export async function clean(html, keepPicture) {
    const page = new DOMParser().parseFromString(html, 'text/html');
    const isWord = /mso-|MsoNormal|urn:schemas-microsoft-com/i.test(html);
    page.querySelectorAll(GONE).forEach(one => one.remove());
    const walk = page.createTreeWalker(page.body, NodeFilter.SHOW_COMMENT);
    const notes = [];
    while (walk.nextNode()) { notes.push(walk.currentNode); }
    notes.forEach(one => one.remove());
    if (isWord) { wordLists(page); }
    for (const one of [...page.body.querySelectorAll('*')].reverse()) {
        if (/^H[56]$/.test(one.nodeName)) { rename(page, one, 'h4'); continue; }
        if (/Title/.test(one.className) && one.nodeName === 'P') { one.setAttribute('data-name', 'w-title'); }
        if (! KNOWN.has(one.nodeName)) { one.replaceWith(...one.childNodes); continue; }
        const style = STYLES.map(name => [name, one.style.getPropertyValue(name)]).filter(([name, value]) => useful(one, name, value)).map(rule => rule.join(':')).join(';');
        const name = one.getAttribute('data-name');
        const kept = (KEEP[one.nodeName] ?? []).map(key => [key, one.getAttribute(key)]).filter(([, value]) => value);
        const source = one.nodeName === 'IMG' ? one.getAttribute('src') ?? '' : '';
        [...one.attributes].forEach(attribute => one.removeAttribute(attribute.name));
        kept.forEach(([key, value]) => one.setAttribute(key, value));
        if (style) { one.setAttribute('style', style); }
        if (name) { one.className = name; }
        if (one.nodeName === 'IMG') {
            const address = /^data:image\/(png|jpe?g|webp|gif);/.test(source) ? await keepPicture(await (await fetchData(source))) : null;
            address ? one.setAttribute('src', address) : one.remove();
        } else if (one.nodeName === 'SPAN' && ! one.attributes.length) { one.replaceWith(...one.childNodes); } else if (one.nodeName === 'TABLE') { one.style.width = '100%'; } else if (one.nodeName === 'DIV') { one.querySelector('p,h1,h2,h3,h4,ul,ol,table,div') ? one.replaceWith(...one.childNodes) : rename(page, one, 'p'); } else if (one.nodeName === 'P' && one.parentElement?.nodeName === 'LI') { one.replaceWith(...one.childNodes); }
    }

    return page.body.innerHTML.replace(/\u00A0{2,}/g, ' ').replace(/<p[^>]*>(\s|&nbsp;)*<\/p>/g, '').trim();
}

/** Without asking the network for it, which the rules of the page do not allow. */
function fetchData(source) {
    const [head, body] = source.split(',');
    const bytes = Uint8Array.from(atob(body), letter => letter.charCodeAt(0));

    return new File([bytes], 'pasted.png', { type: head.match(/data:([^;]+)/)[1] });
}

function useful(one, name, value) {
    if (! value || /var\(|url\(|inherit|initial/.test(value)) { return false; }
    if (name === 'color') { return ! /^(windowtext|black|rgb\(0, 0, 0\)|#000000|rgb\(3[0-9], 3[0-9], 3[0-9]\))$/i.test(value); }
    if (name === 'background-color') { return ! /^(white|transparent|rgb\(255, 255, 255\)|rgba\(0, 0, 0, 0\))$/i.test(value); }
    if (name === 'font-weight') { return ! /^(normal|400)$/.test(value) && ! /^(B|STRONG|H\d)$/.test(one.nodeName); }
    if (name === 'font-style' || name === 'text-decoration') { return ! /^(normal|none)/.test(value) && one.nodeName !== 'A'; }
    if (name === 'font-size') { return one.nodeName === 'SPAN' && /pt$/.test(value); }
    if (name === 'margin-left' || name === 'text-indent') { return one.nodeName === 'P' && /^[1-9][\d.]*(pt|px|cm|in)$/.test(value); }

    return ! (name === 'text-align' && /^(left|start)$/.test(value));
}

function rename(page, one, tag) {
    const other = page.createElement(tag);
    other.append(...one.childNodes);
    if (one.style?.textAlign) { other.style.textAlign = one.style.textAlign; }
    one.replaceWith(other);
}

/** Word writes its lists as paragraphs with a mark in front. */
function wordLists(page) {
    let open = [];
    page.body.querySelectorAll('p').forEach(line => {
        const found = (line.getAttribute('style') ?? '').match(/mso-list:\s*l(\d+)\s+level(\d+)/i);
        if (! found) { open = []; return; }
        const mark = line.querySelector('[style*="mso-list:Ignore" i],[style*="mso-list: Ignore" i]');
        const sign = mark?.textContent.trim() ?? '';
        mark?.remove();
        const tag = /^[\divxa-z]+[.)]/i.test(sign) ? 'ol' : 'ul';
        const level = Number(found[2]);
        open = open.slice(0, level);
        if (! open.length || line.previousElementSibling !== open[0]) { open = [page.createElement(tag)]; line.before(open[0]); }
        while (open.length < level) { const inner = page.createElement(tag); const last = open.at(-1); (last.lastElementChild ?? last.appendChild(page.createElement('li'))).append(inner); open.push(inner); }
        const item = page.createElement('li');
        item.append(...line.childNodes);
        open.at(-1).append(item);
        line.remove();
    });
}
