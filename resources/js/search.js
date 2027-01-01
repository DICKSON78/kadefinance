// The search box at the top. It answers while you type; arrows choose, Enter opens the choice or the full list.
export default (url, text = '') => ({
    text, found: [], open: false, on: -1, failed: false, asked: 0,

    init() {
        const button = document.querySelector('[data-open-search]');
        button?.addEventListener('click', event => {
            event.stopPropagation();
            const shown = this.$root.classList.toggle('open');
            button.setAttribute('aria-expanded', shown);
            shown ? this.$root.querySelector('input[type=search]').focus() : this.close();
        });
    },

    async look() {
        const text = this.text.trim(), mine = ++this.asked;
        if (text.length < 2) { this.open = false; this.found = []; return; }
        try {
            const answer = await fetch(`${url}?search=${encodeURIComponent(text)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (! answer.ok) { throw new Error(answer.status); }
            const { found } = await answer.json();
            if (mine !== this.asked) { return; } // a newer question is on its way
            let at = 0;
            this.found = found.map(group => ({ ...group, items: group.items.map(item => ({ ...item, at: at++ })) }));
            this.failed = false;
        } catch {
            if (mine !== this.asked) { return; }
            this.found = [];
            this.failed = true;
        }
        this.on = -1;
        this.open = true;
    },

    items() { return this.found.flatMap(group => group.items); },

    move(step) {
        const count = this.items().length;
        if (! this.open || ! count) { return; }
        this.on = this.on < 0 && step < 0 ? count - 1 : (this.on + step + count) % count;
        this.$nextTick(() => this.$root.querySelector('.header-found .on')?.scrollIntoView({ block: 'nearest' }));
    },

    // Enter on a chosen line opens it. Where there is no list to show, the first answer opens.
    async go(event, hasList) {
        const chosen = this.items()[this.on];
        if (! chosen && hasList) { return; }
        event.preventDefault();
        if (! chosen && ! this.found.length) { await this.look(); }
        const item = chosen ?? this.items()[0];
        if (item) { location.href = item.url; }
    },

    close(isAll = false) {
        this.asked++;
        this.open = false;
        if (isAll || this.$root.classList.contains('open')) {
            this.$root.classList.remove('open');
            document.querySelector('[data-open-search]')?.setAttribute('aria-expanded', 'false');
        }
    },
});
