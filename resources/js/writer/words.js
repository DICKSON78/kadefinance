/** The words of the page as plain text, and the way from a place in that text back to the page. */
import { BLOCKS } from './page.js';

export function blocks(page) {
    const found = new Map();
    const walk = document.createTreeWalker(page.words, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT);
    while (walk.nextNode()) {
        const node = walk.currentNode;
        if (node.nodeType === 1 && node.nodeName !== 'BR' && node.nodeName !== 'IMG') { continue; }
        const block = node.parentElement.closest(BLOCKS) ?? page.words;
        if (block.closest('.page-break')) { continue; }
        if (! found.has(block)) { found.set(block, { block, text: '', pieces: [] }); }
        const one = found.get(block);
        const words = node.nodeType === 3 ? node.data.replace(/[\u00A0\r\n\t]/g, ' ') : node.nodeName === 'BR' ? '\n' : ' ';
        if (node.nodeType === 3) { one.pieces.push({ node, at: one.text.length }); }
        one.text += words;
    }

    return [...found.values()];
}

export function rangeOf(one, start, end) {
    const place = (at, isEnd) => {
        const piece = [...one.pieces].reverse().find(part => isEnd ? part.at < at : part.at <= at) ?? one.pieces[0];

        return [piece.node, Math.min(Math.max(0, at - piece.at), piece.node.data.length)];
    };
    const range = document.createRange();
    range.setStart(...place(start, false));
    range.setEnd(...place(end, true));

    return range;
}

/** Puts other words where a range stands; they look like the first letter that was there. */
export function put(range, words) {
    const { startContainer: node, startOffset: at } = range;
    if (node.nodeType !== 3) { range.deleteContents(); if (words) { range.insertNode(document.createTextNode(words)); } return; }
    if (node === range.endContainer) { node.replaceData(at, range.endOffset - at, words); return; }
    const end = document.createRange();
    end.setStart(node, node.data.length);
    end.setEnd(range.endContainer, range.endOffset);
    node.replaceData(at, node.data.length - at, words);
    end.deleteContents();
}

export const canShow = () => 'highlights' in CSS && typeof Highlight === 'function';

export function show(name, ranges) {
    if (! canShow()) { return; }
    ranges.length ? CSS.highlights.set(name, new Highlight(...ranges)) : CSS.highlights.delete(name);
}

export function look(range) {
    const at = range.getBoundingClientRect();
    if (at.top < 220 || at.bottom > innerHeight - 90) { (range.startContainer.parentElement ?? range.startContainer).scrollIntoView({ block: 'center' }); }
}
