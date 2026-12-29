/** Writing on the paper itself: a small word processor. */
export const letterEditor = (start = {}) => ({
    about: start.about ?? 'client',
    signer: start.signer ?? '',
    me: start.me ?? '',
    at: 'words',
    marks: {},
    init() { document.execCommand('defaultParagraphSeparator', false, 'p'); this.keep(); },
    keep() {
        const editor = this.$refs.editor;
        // An editor that was emptied keeps a line break; that is no letter.
        this.$refs.html.value = editor.textContent.trim() === '' ? '' : editor.innerHTML;
        editor.classList.toggle('is-empty', this.$refs.html.value === '');
    },
    dress(command, value = null) {
        this.$refs.editor.focus();
        document.execCommand('styleWithCSS', false, true);
        document.execCommand(command, false, value);
        this.look();
        this.keep();
    },
    look() {
        const names = ['bold', 'italic', 'underline', 'insertOrderedList', 'insertUnorderedList', 'justifyLeft', 'justifyCenter', 'justifyRight', 'justifyFull'];
        this.marks = Object.fromEntries(names.map(name => [name, document.queryCommandState(name)]));
    },
    put(field) {
        const words = `{${field}}`;
        if (this.at === 'subject') {
            const box = this.$refs.subject;
            box.setRangeText(words, box.selectionStart, box.selectionEnd, 'end');
            box.focus();
            return;
        }
        this.$refs.editor.focus();
        document.execCommand('insertText', false, words);
        this.keep();
    },
    table() {
        this.$refs.editor.focus();
        const row = cell => `<tr>${`<${cell}><br></${cell}>`.repeat(3)}</tr>`;
        document.execCommand('insertHTML', false, `<table style="width:100%"><tbody>${row('th')}${row('td')}${row('td')}</tbody></table><p><br></p>`);
        this.keep();
    },
    /** Words from Word or a web page come without their dress. */
    paste(event) {
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
        this.keep();
    },
});

/** Who gets a new letter. */
export const letterStart = (address, templates) => ({
    other: false, text: '', found: [], looking: false, client: null, loan: '', template: '',
    get fitting() {
        return templates.filter(one => this.other ? one.about === 'anyone' : one.about === 'client' || (one.about === 'loan' && this.loan));
    },
    async look() {
        const asked = this.text;
        if (asked.trim().length < 2) { this.found = []; return; }
        this.looking = true;
        try {
            const answer = await fetch(`${address}?q=${encodeURIComponent(asked)}`, { headers: { Accept: 'application/json' } });
            const found = answer.ok ? await answer.json() : [];
            if (asked === this.text) { this.found = found; }
        } catch { this.found = []; }
        this.looking = false;
    },
});

/** A signature drawn with a finger, a pen or the mouse. */
export const signaturePad = () => ({
    drawing: false, drawn: false, last: null,
    point(event) {
        const pad = this.$refs.pad;
        const box = pad.getBoundingClientRect();
        return { x: (event.clientX - box.left) * pad.width / box.width, y: (event.clientY - box.top) * pad.height / box.height };
    },
    start(event) {
        event.preventDefault();
        this.$refs.pad.setPointerCapture(event.pointerId);
        this.drawing = this.drawn = true;
        this.last = this.point(event);
        this.line(this.last);
    },
    move(event) { if (this.drawing) { this.line(this.point(event)); } },
    line(to) {
        const pen = this.$refs.pad.getContext('2d');
        Object.assign(pen, { lineWidth: 6, lineCap: 'round', lineJoin: 'round', strokeStyle: '#14275E' });
        pen.beginPath();
        pen.moveTo(this.last.x, this.last.y);
        pen.lineTo(to.x, to.y);
        pen.stroke();
        this.last = to;
    },
    clear() { this.$refs.pad.getContext('2d').clearRect(0, 0, 900, 300); this.drawn = false; },
    take() { if (this.drawn) { this.$refs.drawn.disabled = false; this.$refs.drawn.value = this.$refs.pad.toDataURL('image/png'); } },
});
