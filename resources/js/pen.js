/**
 * Helps to write the minutes of a meeting, in the room and in the records. The box is the one with x-ref="notes".
 * @param {(word: string) => string} say the word in the language of the page
 * @param {(words: string) => void} changed told what the box holds now
 */
export default (say, changed) => ({
    /** Begins a new line of a kind: a point, a decision, a note, a list or the time. */
    put(kind, text = '') {
        const box = this.$refs.notes;
        if (! box) { return; }
        const begins = { list: '- ', time: `[${new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })}] ` }[kind] ?? `${say(kind[0].toUpperCase() + kind.slice(1))}: ${text}`;
        const before = box.value.slice(0, box.selectionStart);
        const gap = before === '' || before.endsWith('\n') ? '' : '\n';
        const room = kind === 'point' && before.trim() && ! `${before}${gap}`.endsWith('\n\n') ? '\n' : '';
        this.type(`${gap}${room}${begins}${text ? '\n' : ''}`);
    },
    type(words) {
        const box = this.$refs.notes;
        const at = box.selectionStart;
        box.setRangeText(words, at, box.selectionEnd, 'end');
        changed.call(this, box.value);
        box.focus({ preventScroll: true });
        if (box.selectionEnd === box.value.length) { box.scrollTop = box.scrollHeight; }
    },
    /** A list goes on by itself; Enter on an empty line of it ends it. */
    goOn(event) {
        const box = event.target;
        const line = box.value.slice(box.value.lastIndexOf('\n', box.selectionStart - 1) + 1, box.selectionStart);
        if (event.shiftKey || event.isComposing || ! line.startsWith('- ')) { return; }
        event.preventDefault();
        if (line === '- ') { box.setSelectionRange(box.selectionStart - 2, box.selectionStart); this.type(''); } else { this.type('\n- '); }
    },
});
