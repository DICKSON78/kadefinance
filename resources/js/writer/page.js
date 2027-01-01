/** What the page is made of: its blocks, where the writer stands, and the steps back. */
export const BLOCKS = 'p,h1,h2,h3,h4,li,td,th,blockquote,pre,div';
const LINES = new Set(['P', 'H1', 'H2', 'H3', 'H4', 'UL', 'OL', 'TABLE', 'BLOCKQUOTE', 'PRE', 'DIV', 'HR']);

export class Page {
    constructor(words, changed) {
        this.words = words;
        this.changed = changed;
        this.back = [];
        this.on = [];
        this.last = null;
        this.ready();
        this.last = this.state();
        document.addEventListener('selectionchange', () => { const range = this.live(); if (range) { this.kept = range.cloneRange(); } });
    }

    /** What cannot be written in is marked, and loose words get a paragraph. */
    ready() {
        this.words.querySelectorAll('.page-break').forEach(one => { one.contentEditable = 'false'; });
        this.words.querySelectorAll('li > p:only-child').forEach(one => one.replaceWith(...one.childNodes));
        let line = null;
        for (const node of [...this.words.childNodes]) {
            if (node.nodeType === 8) { node.remove(); continue; }
            if (node.nodeType === 1 && LINES.has(node.nodeName)) { line = null; continue; }
            if (node.nodeType === 3 && ! node.data.trim()) { node.remove(); continue; }
            if (! line) { line = document.createElement('p'); node.before(line); }
            line.append(node);
        }
        if (! this.words.firstElementChild) { this.words.innerHTML = '<p><br></p>'; }
        // After a table, a break or a picture there is always a line to write on.
        if (/^(TABLE|HR)$/.test(this.words.lastElementChild.nodeName) || this.words.lastElementChild.matches('.page-break')) { this.words.insertAdjacentHTML('beforeend', '<p><br></p>'); }
    }

    /** The words as they are saved. */
    html() {
        const copy = this.words.cloneNode(true);
        copy.querySelectorAll('[contenteditable]').forEach(one => one.removeAttribute('contenteditable'));
        copy.querySelectorAll('.is-chosen').forEach(one => one.classList.remove('is-chosen'));
        copy.querySelectorAll('[class=""]').forEach(one => one.removeAttribute('class'));
        copy.querySelectorAll('[style=""]').forEach(one => one.removeAttribute('style'));

        return copy.innerHTML;
    }

    text() { return this.words.innerText; }

    live() {
        const chosen = getSelection();
        if (! chosen.rangeCount) { return null; }
        const range = chosen.getRangeAt(0);

        return this.words.contains(range.commonAncestorContainer) ? range : null;
    }

    /** Where somebody stood, also when they went to a box of the tools meanwhile. */
    range() {
        const range = this.live() ?? this.kept;
        if (range && this.words.contains(range.commonAncestorContainer)) { return range; }
        const end = document.createRange();
        end.selectNodeContents(this.words.lastElementChild ?? this.words);
        end.collapse(false);

        return end;
    }

    stand(range = this.range()) {
        if (document.activeElement !== this.words) { this.words.focus({ preventScroll: true }); }
        const chosen = getSelection();
        chosen.removeAllRanges();
        chosen.addRange(range);

        return range;
    }

    at(node, isEnd = false) {
        const range = document.createRange();
        range.selectNodeContents(node);
        range.collapse(! isEnd);
        this.stand(range);
    }

    /** The element somebody stands in. */
    here(what) {
        const node = this.range().startContainer;
        const found = (node.nodeType === 1 ? node : node.parentElement)?.closest(what);

        return found && this.words.contains(found) && found !== this.words ? found : null;
    }

    /** Every line the chosen words touch; the innermost ones. */
    lines() {
        const range = this.range();
        const all = [...this.words.querySelectorAll(BLOCKS)].filter(one => ! one.matches('.page-break,.w-contents') && range.intersectsNode(one));
        const inner = all.filter(one => ! all.some(other => other !== one && one.contains(other)));
        // A range that ends before the first letter of a line does not mean that line.
        const good = inner.length > 1 && range.endOffset === 0 ? inner.filter(one => ! (one.contains(range.endContainer) && one !== inner[0])) : inner;

        return good.length ? good : [this.here(BLOCKS)].filter(Boolean);
    }

    texts() {
        const range = this.range();
        const walk = document.createTreeWalker(this.words, NodeFilter.SHOW_TEXT, { acceptNode: node => range.intersectsNode(node) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT });
        const found = [];
        while (walk.nextNode()) {
            const node = walk.currentNode;
            const from = node === range.startContainer ? range.startOffset : 0;
            const to = node === range.endContainer ? range.endOffset : node.data.length;
            if (to > from) { found.push({ node, from, to }); }
        }

        return found;
    }

    // ---- Steps back. The browser keeps its own, but loses count as soon as something else touches the page.

    state() { return { html: this.words.innerHTML, at: this.place() }; }

    place() {
        const range = this.live();
        if (! range) { return this.last?.at ?? null; }
        const path = (node, offset) => {
            const steps = [offset];
            for (let one = node; one !== this.words; one = one.parentNode) { steps.unshift([...one.parentNode.childNodes].indexOf(one)); }

            return steps;
        };

        return [path(range.startContainer, range.startOffset), path(range.endContainer, range.endOffset)];
    }

    goTo(at) {
        if (! at) { return; }
        const find = steps => {
            let node = this.words;
            for (const step of steps.slice(0, -1)) { node = node.childNodes[step] ?? node; }

            return [node, Math.min(steps.at(-1), node.nodeType === 3 ? node.data.length : node.childNodes.length)];
        };
        try {
            const range = document.createRange();
            range.setStart(...find(at[0]));
            range.setEnd(...find(at[1]));
            this.stand(range);
        } catch { /* The place is gone: the writer stands where the browser puts them. */ }
    }

    /** Something changed. Letters that follow each other are one step. */
    note(isTyping = false) {
        const now = this.words.innerHTML;
        if (now === this.last.html) { this.last.at = this.place(); return; }
        const moment = Date.now();
        if (! isTyping || ! this.isTyping || moment - this.moment > 900) { this.back.push(this.last); if (this.back.length > 200) { this.back.shift(); } }
        this.isTyping = isTyping;
        this.moment = moment;
        this.on = [];
        this.last = this.state();
        this.changed();
    }

    step(from, to) {
        if (! from.length) { return; }
        to.push(this.last);
        this.last = from.pop();
        this.words.innerHTML = this.last.html;
        this.words.focus({ preventScroll: true });
        this.goTo(this.last.at);
        this.isTyping = false;
        this.changed();
    }

    undo() { this.step(this.back, this.on); }

    redo() { this.step(this.on, this.back); }

    /** Does something to the page as one step. */
    do(work) {
        this.stand();
        work();
        this.ready();
        this.note();
    }
}
