// A talk with the support of the platform, followed while it goes on: the corner of the support page, and the page of one talk.
const SOON = 3000;
const LATER = 20000;

/** @param {{ news: string, send: string, after: number, isCorner: boolean, here: boolean, idle: number, page?: string }} about */
export default (about) => ({
    isOpen: ! about.isCorner, list: [], words: '', file: '', last: about.after, here: about.here, types: false, seen: 0, unread: 0, isClosed: false, has: ! about.isCorner,
    isSending: false, problem: '', active: Date.now(), typed: 0, next: null, asking: false,

    init() {
        ['pointerdown', 'keydown', 'scroll'].forEach((name) => window.addEventListener(name, () => { const wasIdle = this.isIdle(); this.active = Date.now(); if (wasIdle) { this.ask(); } }, { capture: true, passive: true }));
        document.addEventListener('visibilitychange', () => { if (! document.hidden) { this.ask(); } });
        this.ask();
    },
    // Asking the server renews the session, so an unattended screen must stop asking.
    isIdle() { return Date.now() - this.active > about.idle * 60000; },
    isLooking() { return this.isOpen && ! document.hidden; },

    async ask() {
        clearTimeout(this.next);
        if (this.asking) { return; }
        this.asking = true;
        const query = new URLSearchParams({ after: this.last, open: Number(this.isLooking()), types: Number(this.words.trim() !== '' && Date.now() - this.typed < 5000) });
        const answer = await fetch(`${about.news}?${query}`, { headers: { Accept: 'application/json' } }).catch(() => null);
        if (answer?.ok) { this.take(await answer.json().catch(() => ({}))); }
        this.asking = false;
        this.plan();
    },
    plan() {
        clearTimeout(this.next);
        // Nothing was written yet: nobody can answer, so there is nothing to ask for.
        if (this.isIdle() || (! this.has && ! this.isOpen)) { return; }
        this.next = setTimeout(() => this.ask(), this.isLooking() && this.has ? SOON : LATER);
    },
    take(news) {
        this.here = news.here ?? this.here;
        if (! news.id) { return; }
        this.has = true;
        this.types = news.types;
        this.seen = news.seen;
        // The support icon at the top says the same as the chat.
        if (news.unread !== this.unread || news.messages.some((one) => ! one.mine)) { window.dispatchEvent(new Event('support-news')); }
        this.unread = news.unread;
        this.isClosed = news.isClosed;
        const fresh = news.messages.filter((one) => one.id > this.last);
        if (! fresh.length) { return; }
        this.list.push(...fresh);
        this.last = fresh.at(-1).id;
        this.down();
    },
    down() { this.$nextTick(() => { const box = this.$refs.list; if (box) { box.scrollTop = box.scrollHeight; } }); },
    /** The last of one's own words that the other side has on the screen. */
    wasSeen() { return this.list.at(-1)?.mine && this.seen >= this.list.at(-1).id; },

    toggle() {
        this.isOpen = ! this.isOpen;
        if (this.isOpen) { this.unread = 0; this.down(); this.$nextTick(() => this.$refs.words?.focus({ preventScroll: true })); this.ask(); }
    },
    begin(words) { this.words = words; this.$refs.words.focus(); },
    async send() {
        const file = this.$refs.file?.files[0];
        if (this.isSending || (! this.words.trim() && ! file)) { return; }
        this.isSending = true;
        this.problem = '';
        const form = new FormData();
        form.append('body', this.words);
        form.append('after', this.last);
        form.append('open', 1);
        if (about.page) { form.append('page', about.page); }
        if (file) { form.append('file', file); }
        const answer = await fetch(about.send, { method: 'POST', body: form, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } }).catch(() => null);
        const news = await answer?.json().catch(() => null);
        this.isSending = false;
        if (! answer?.ok) { this.problem = (news?.errors ? Object.values(news.errors)[0][0] : news?.message) || 'It was not sent. Check your internet and send again.'; return; }
        this.words = '';
        this.file = '';
        if (this.$refs.file) { this.$refs.file.value = ''; }
        this.take(news);
        this.plan();
        this.$nextTick(() => this.$refs.words?.focus({ preventScroll: true }));
    },
});
