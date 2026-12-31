import { hideWheel, showWheel } from './wheel';

// The Mail page (resources/views/campaigns/mailbox.blade.php): reading, and the window messages are written in.

const NOTICE = 'mail-notice';
const LARGE = 'mail-large';

export default (config) => {
    const json = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.token };
    const url = (name, id) => config.urls[name].replace(/\/0(\/|$)/, `/${id}$1`);
    const ask = async (address, body, method = 'POST') => {
        const answer = await fetch(address, { method, headers: json, ...(body === undefined ? {} : { body: JSON.stringify(body) }) });
        const data = await answer.json().catch(() => ({}));
        if (! answer.ok) { throw new Error(Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? 'That did not work. Try again.'); }

        return data;
    };
    const say = (problem) => window.showToast(problem.message, 'error');
    const isAddress = (text) => /^[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+$/.test(text);
    let timer = null;
    let range = null;
    let turn = 0;
    let saving = null;

    return {
        open: config.at, reading: config.isReading, counts: config.counts, chosen: [], fetching: false, looking: null, place: 0,
        noticed: config.notice !== null && localStorage.getItem(NOTICE) !== config.notice,

        writing: false, small: false, large: false, sending: false, saved: false, menu: null, dressing: false, marks: {}, spelling: true, plain: false, opensLarge: localStorage.getItem(LARGE) === '1',
        channel: 'email', who: { to: [], cc: [], bcc: [] }, typed: { to: '', cc: '', bcc: '' }, copies: { cc: false, bcc: false }, found: [], field: 'to', at: 0,
        subject: '', body: '', together: false, files: [], label: null, labels: config.labels, answering: null, sendAt: null, draft: null, shelf: null,

        get isPlain() { return this.plain || this.channel === 'sms'; },
        get file() { return this.looking[this.place]; },

        init() {
            if (config.start) { this.$nextTick(() => this.compose(config.start)); }
            if (config.receives) { setInterval(() => document.visibilityState === 'visible' && this.news(), 60000); }
            document.addEventListener('selectionchange', () => { if (this.writing && this.$refs.editor?.contains(document.getSelection().anchorNode)) { this.remember(); } });
        },
        hush() { localStorage.setItem(NOTICE, config.notice); this.noticed = false; },

        // Reading
        async read(id, address) {
            this.open = id;
            this.reading = true;
            showWheel();
            const answer = await fetch(url('message', id), { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).finally(hideWheel);
            if (! answer.ok) { location.href = address; return; }
            this.$refs.pane.innerHTML = await answer.text();
            this.$refs.pane.scrollTop = 0;
            history.replaceState(null, '', address);
            const row = document.querySelector(`[data-row="${id}"]`);
            if (row?.classList.contains('is-new')) { row.classList.remove('is-new'); this.counts.inbox = Math.max(0, (this.counts.inbox ?? 1) - 1); }
        },
        fit(frame) {
            const page = frame.contentDocument?.documentElement;
            if (! page) { return; }
            const measure = () => { frame.style.height = '0'; frame.style.height = `${page.scrollHeight + 4}px`; };
            measure();
            page.querySelectorAll('img').forEach(picture => picture.addEventListener('load', measure));
        },
        print(address) {
            const frame = Object.assign(document.createElement('iframe'), { src: address, className: 'mail-print' });
            frame.onload = () => { frame.contentWindow.print(); setTimeout(() => frame.remove(), 60000); };
            document.body.append(frame);
        },
        async star(id) { return (await ask(`${url('message', id)}/star`)).starred; },
        async mark(ids, what, label = undefined) {
            try {
                this.counts = await ask(config.urls.mark, { ids, do: what, label });
                this.chosen = [];
                if (['archive', 'back', 'unread'].includes(what) && ids.includes(this.open)) { this.open = null; this.reading = false; this.$refs.pane.innerHTML = '<div class="mail-nothing"><i class="ph ph-envelope-open"></i><p>Choose a message to read it</p></div>'; const clean = new URL(location.href); clean.searchParams.delete('m'); history.replaceState(null, '', clean); }
                await this.rows();
                if (what === 'label' && this.open && ids.includes(this.open)) { this.read(this.open, location.href); }
                if (what === 'archive') { window.showToast('Archived.'); }
            } catch (problem) { say(problem); }
        },
        // The list again, without leaving the page.
        async rows() {
            const answer = await fetch(location.href);
            if (! answer.ok) { return; }
            const rows = new DOMParser().parseFromString(await answer.text(), 'text/html').querySelector('.mail-rows');
            if (rows) { this.$refs.rows.innerHTML = rows.innerHTML; }
        },
        async news() {
            const now = await fetch(config.urls.counts, { headers: json }).then(answer => answer.ok ? answer.json() : null).catch(() => null);
            if (! now) { return; }
            const came = now.counts.inbox > (this.counts.inbox ?? 0);
            this.counts = now.counts;
            if (came && config.folder === 'inbox') { this.rows(); }
            if (came) { window.showToast('New mail came.', 'info'); }
        },
        async refresh() {
            if (this.fetching) { return; }
            this.fetching = true;
            try {
                const now = await ask(config.urls.fetch);
                this.counts = now.counts;
                if (now.problem) { window.showToast(now.problem, 'error'); } else { window.showToast(now.new ? `${now.new} new.` : 'Nothing new.', 'info'); }
                if (now.new) { this.rows(); }
            } catch (problem) { say(problem); } finally { this.fetching = false; }
        },

        // Looking at files
        show(files, at = 0) { this.looking = files; this.place = Math.max(0, at); },
        step(by) { this.place = (this.place + by + this.looking.length) % this.looking.length; },

        // Writing
        async compose(wanted) {
            await this.finish();
            const { to = [], cc = [], bcc = [], subject = '', body = '', html = null, channel = 'email', id = null, files = [], label = null, answer = null, together = false } = wanted;
            Object.assign(this, { writing: true, small: false, large: this.opensLarge, saved: id !== null, sending: false, menu: null, who: { to: [...to], cc: [...cc], bcc: [...bcc] }, copies: { cc: cc.length > 0, bcc: bcc.length > 0 }, typed: { to: '', cc: '', bcc: '' }, found: [], subject, body, channel, files: [...files], label, answering: answer, together, draft: id, sendAt: null, shelf: null });
            // A message begun without any dress goes on without it.
            this.plain = channel === 'email' && html === null && body !== '';
            const isAnswer = (html ?? '').startsWith('<br><br><div>');
            const signs = config.signature && id === null && ! wanted.isWhole && (isAnswer || (html === null && body === ''));
            this.$refs.editor.innerHTML = (signs ? `<br><br>${config.signature}` : '') + (html ?? '');
            range = null;
            this.$nextTick(() => {
                if (! this.who.to.length) { this.$refs.to.focus(); return; }
                this.isPlain ? this.$refs.plain.focus() : this.toStart();
            });
        },
        async answer(id, kind) {
            try { this.compose({ ...(await ask(`${url('message', id)}/answer?kind=${kind}`, undefined, 'GET')), isWhole: kind === 'again' }); } catch (problem) { say(problem); }
        },
        async hold(id) {
            try { const draft = await ask(url('hold', id)); await this.compose(draft); window.showToast('It is a draft again. Set the time once more, or send it.', 'info'); this.rows(); } catch (problem) { say(problem); }
        },
        // What was being written before is kept before another begins.
        async finish() { clearTimeout(timer); if (this.writing && ! this.saved) { await this.save(); } },
        turn(channel) {
            if (this.channel === channel) { return; }
            if (channel === 'sms') { this.body = this.isPlain ? this.body : (this.isUntouched() ? '' : this.$refs.editor.innerText.trim().slice(0, 640)); this.who = { to: this.who.to.filter(one => one.value.startsWith('client:')), cc: [], bcc: [] }; this.copies = { cc: false, bcc: false }; } else if (! this.plain && this.body) { this.$refs.editor.innerText = this.body; }
            this.channel = channel;
            this.found = [];
            this.keep();
        },

        // Nothing but the signature is in it.
        isUntouched() {
            const words = this.$refs.editor.innerText.trim();
            const signature = Object.assign(document.createElement('div'), { innerHTML: config.signature ?? '' }).textContent;
            const bare = (text) => text.replace(/\s+/g, '');

            return ! this.$refs.editor.querySelector('img') && (words === '' || bare(words) === bare(signature));
        },

        // People
        async search(field) {
            const asked = this.typed[field].trim();
            this.field = field;
            if (asked.length < 2) { this.found = []; return; }
            const list = await fetch(`${config.urls.people}?${new URLSearchParams({ q: asked, channel: this.channel })}`, { headers: json }).then(answer => answer.ok ? answer.json() : []).catch(() => []);
            if (asked === this.typed[field].trim() && this.field === field) { this.found = list.filter(one => ! this.everyone().some(other => other.value === one.value)); this.at = 0; }
        },
        everyone() { return [...this.who.to, ...this.who.cc, ...this.who.bcc]; },
        pick(field) {
            const typed = this.typed[field].trim().replace(/[,;]$/, '');
            const one = (this.field === field ? this.found[this.at] : null) ?? (this.channel === 'email' && isAddress(typed) ? { value: typed, name: typed } : null);
            if (! one) { return; }
            if (! this.everyone().some(other => other.value === one.value)) { this.who[field].push({ value: one.value, name: one.name }); }
            this.typed[field] = '';
            this.found = [];
            this.shelf = null;
            this.keep();
        },
        paste(event, field) {
            const many = event.clipboardData.getData('text').split(/[\s,;<>]+/).filter(isAddress);
            if (this.channel !== 'email' || many.length < 2) { return; }
            event.preventDefault();
            many.filter(one => ! this.everyone().some(other => other.value === one)).forEach(one => this.who[field].push({ value: one, name: one }));
            this.keep();
        },

        // The look of the text
        remember() {
            const chosen = document.getSelection();
            if (chosen.rangeCount && this.$refs.editor.contains(chosen.anchorNode)) { range = chosen.getRangeAt(0).cloneRange(); }
        },
        back() {
            this.$refs.editor.focus();
            const chosen = document.getSelection();
            if (range && this.$refs.editor.contains(range.startContainer)) { chosen.removeAllRanges(); chosen.addRange(range); } else { this.toStart(); }
        },
        toStart() {
            this.$refs.editor.focus();
            const start = document.createRange();
            start.setStart(this.$refs.editor, 0);
            document.getSelection().removeAllRanges();
            document.getSelection().addRange(start);
        },
        dress(command, value = null) {
            this.back();
            document.execCommand('styleWithCSS', false, true);
            document.execCommand(command, false, value);
            this.look();
            this.keep();
        },
        look() {
            const names = ['bold', 'italic', 'underline', 'strikeThrough', 'insertOrderedList', 'insertUnorderedList', 'justifyCenter', 'justifyRight'];
            this.marks = Object.fromEntries(names.map(name => [name, document.queryCommandState(name)]));
        },
        put(words) {
            if (this.isPlain) {
                const box = this.$refs.plain;
                box.setRangeText(words, box.selectionStart, box.selectionEnd, 'end');
                this.body = box.value;
                box.focus();
            } else {
                this.back();
                document.execCommand('insertText', false, words);
            }
            this.keep();
        },
        putHtml(html) { this.back(); document.execCommand('insertHTML', false, html); this.keep(); },
        link() {
            let address = this.$refs.url.value.trim();
            if (! address) { return; }
            if (isAddress(address)) { address = `mailto:${address}`; } else if (! /^(https?:\/\/|mailto:|tel:)/i.test(address)) { address = `https://${address}`; }
            const words = this.$refs.words.value.trim();
            this.back();
            if (words || document.getSelection().isCollapsed) {
                const made = Object.assign(document.createElement('a'), { href: address, textContent: words || address });
                document.execCommand('insertHTML', false, `${made.outerHTML}&nbsp;`);
            } else { document.execCommand('createLink', false, address); }
            this.$refs.url.value = this.$refs.words.value = '';
            this.menu = null;
            this.keep();
        },
        undress() {
            this.menu = null;
            if (this.plain) { this.plain = false; this.$refs.editor.innerText = this.body; this.keep(); return; }
            this.body = this.$refs.editor.innerText;
            this.plain = true;
            this.keep();
        },
        async pasteWords(event) {
            const picture = [...event.clipboardData.files].find(file => file.type.startsWith('image/'));
            if (picture && ! event.clipboardData.getData('text/html')) { event.preventDefault(); this.remember(); this.picture(picture); }
        },

        // Files
        async give(file, isInline = false) {
            const data = new FormData();
            data.append('file', file);
            if (isInline) { data.append('inline', '1'); }
            const answer = await fetch(config.urls.upload, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': config.token }, body: data });
            const found = await answer.json().catch(() => ({}));
            if (! answer.ok) { throw new Error(answer.status === 413 ? 'This file is too large.' : (Object.values(found.errors ?? {})[0]?.[0] ?? 'The file was not taken.')); }

            return found;
        },
        async upload(list) {
            await Promise.all([...list].map(async (file) => {
                const key = `new-${++turn}`;
                this.files.push({ key, name: file.name, weight: '', busy: true });
                const mine = () => this.files.findIndex(one => one.key === key);
                try {
                    const taken = await this.give(file);
                    if (mine() >= 0) { this.files.splice(mine(), 1, { ...taken, key }); this.keep(); }
                } catch (problem) {
                    if (mine() >= 0) { this.files.splice(mine(), 1, { key, name: file.name, wrong: problem.message }); }
                }
            }));
        },
        async picture(file) {
            if (! file) { return; }
            try { const taken = await this.give(file, true); this.putHtml(`<img src="${taken.url}" alt="" style="max-width:100%">`); } catch (problem) { say(problem); }
        },
        async papers() {
            if (this.menu === 'papers') { this.menu = null; return; }
            this.menu = 'papers';
            const clients = this.who.to.filter(one => one.value.startsWith('client:')).map(one => one.value.slice(7));
            this.shelf = clients.length ? await fetch(`${config.urls.papers}?${new URLSearchParams(clients.map(one => ['clients[]', one]))}`, { headers: json }).then(answer => answer.json()).catch(() => null) : null;
        },
        async take(paper) {
            this.menu = null;
            const key = `new-${++turn}`;
            this.files.push({ key, name: paper.name, weight: '', busy: true });
            const mine = () => this.files.findIndex(one => one.key === key);
            try { const taken = await ask(config.urls.take, { take: paper.take }); this.files.splice(mine(), 1, { ...taken, key }); this.keep(); } catch (problem) { this.files.splice(mine(), 1); say(problem); }
        },
        async meet(form) {
            try {
                const { words, ...file } = await ask(config.urls.meeting, Object.fromEntries(new FormData(form)));
                this.files.push(file);
                this.isPlain ? this.put(new DOMParser().parseFromString(words.replace(/<br>/g, '\n'), 'text/html').body.textContent) : this.putHtml(words);
                if (! this.subject) { this.subject = form.elements.title.value; }
                form.reset();
                window.closeModal('newMeeting');
            } catch (problem) { say(problem); }
        },

        // Signature, printing, size
        openSignature() { this.$refs.signature.innerHTML = config.signature ?? ''; window.openModal('mySignature'); this.$refs.signature.focus(); },
        async sign() {
            try {
                const before = config.signature;
                config.signature = (await ask(config.urls.signature, { signature: this.$refs.signature.innerHTML })).signature;
                window.closeModal('mySignature');
                if (config.signature && ! before && ! this.isPlain) { this.$refs.editor.insertAdjacentHTML('beforeend', `<br><br>${config.signature}`); this.keep(); }
                window.showToast('Your signature is kept.');
            } catch (problem) { say(problem); }
        },
        printDraft() {
            const frame = Object.assign(document.createElement('iframe'), { className: 'mail-print' });
            frame.setAttribute('sandbox', 'allow-same-origin allow-modals');
            document.body.append(frame);
            const page = frame.contentDocument;
            page.body.style.cssText = 'font-family:Arial,sans-serif;font-size:14px;line-height:1.5';
            const words = page.createElement('div');
            if (this.isPlain) { words.style.whiteSpace = 'pre-wrap'; words.textContent = this.body; } else { words.innerHTML = this.$refs.editor.innerHTML; }
            const head = page.createElement('h2');
            head.textContent = this.subject || 'No subject';
            const people = page.createElement('p');
            people.textContent = `To: ${this.who.to.map(one => one.name).join(', ')}`;
            page.body.append(head, people, words);
            setTimeout(() => { frame.contentWindow.print(); setTimeout(() => frame.remove(), 60000); }, 300);
        },
        alwaysLarge() { this.opensLarge = ! this.opensLarge; localStorage.setItem(LARGE, this.opensLarge ? '1' : '0'); this.large = this.opensLarge; this.menu = null; },

        // Sending
        times() {
            const made = (days, hour) => { const day = new Date(); day.setDate(day.getDate() + days); day.setHours(hour, 0, 0, 0); return day; };
            const text = (day) => `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}T${String(day.getHours()).padStart(2, '0')}:${String(day.getMinutes()).padStart(2, '0')}`;
            const list = [['Tomorrow morning', made(1, 8)], ['Tomorrow afternoon', made(1, 14)], ['Monday morning', made(((8 - new Date().getDay()) % 7) || 7, 8)]];
            if (new Date().getHours() < 16) { list.unshift(['This evening', made(0, 18)]); }

            return list.map(([name, day]) => ({ name, at: text(day), words: day.toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) }));
        },
        later(at) { this.menu = null; this.sendAt = at; this.$nextTick(() => this.$refs.window.requestSubmit()); },
        words() { return { html: this.isPlain ? '' : this.$refs.editor.innerHTML, body: this.isPlain ? this.body : '' }; },
        leave(event) {
            const { html, body } = this.words();
            const problem = this.files.some(file => file.busy) ? 'Wait until the files are up.' : (this.files.some(file => file.wrong) ? 'Take out the file that was not taken.' : (! (this.isPlain ? body.trim() : (this.$refs.editor.innerText.trim() || html.includes('<img') || this.files.length)) ? 'Write something first.' : null));
            if (problem) { event.preventDefault(); this.sendAt = null; window.showToast(problem, 'warning'); return; }
            clearTimeout(timer);
            // The draft being kept right now must be known, or it would stay behind.
            if (saving) { event.preventDefault(); saving.catch(() => null).then(() => setTimeout(() => this.$refs.window.requestSubmit())); return; }
            this.$refs.html.value = html;
            this.$refs.body.value = body;
            this.sending = true;
        },
        keep() { this.saved = false; clearTimeout(timer); timer = setTimeout(() => this.save(), 1500); },
        async save() {
            const { html, body } = this.words();
            if (this.sending || ! (this.everyone().length || this.subject || body.trim() || this.files.length || (! this.isPlain && ! this.isUntouched()))) { return; }
            try {
                saving = ask(config.urls.draft, { id: this.draft, channel: this.channel, recipients: this.who.to, cc: this.who.cc, bcc: this.who.bcc, subject: this.subject, body, html, together: this.together, label: this.label, answer: this.answering, attached: this.files.map(file => file.id).filter(Boolean) });
                const { id } = await saving;
                if (! this.draft) { this.counts.drafts = (this.counts.drafts ?? 0) + 1; }
                this.draft = id;
                this.saved = true;
            } catch { /* The next key press tries again. */ } finally { saving = null; }
        },
        async shut() { await this.finish(); this.writing = false; },
        async discard() {
            clearTimeout(timer);
            this.writing = false;
            await saving?.catch(() => null);
            if (this.draft) { await ask(url('discard', this.draft), undefined, 'DELETE').catch(() => null); this.counts.drafts = Math.max(0, (this.counts.drafts ?? 1) - 1); if (config.folder === 'drafts') { this.rows(); } }
            this.draft = null;
        },
    };
};
