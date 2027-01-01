import Alpine from 'alpinejs';
import { all, canKeep, daysLeft, forget, keep, keepPage, open, PAGE } from './store';
import { takeGroup } from './taking';
import { cents, dueNow, late, money, owes, problems, totals } from './sums';

window.Alpine = Alpine;

const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const initials = (name) => name.split(/\s+/).slice(0, 2).map((word) => word[0] ?? '').join('').toUpperCase();

// What opens the meeting stays out of what Alpine watches.
let key = null, entry = null, timer = null, writing = Promise.resolve();

Alpine.data('meetingAway', () => ({
    rows: [], chosen: null, pin: '', again: '', problem: '', groups: null, search: '', isBusy: false, isOnline: navigator.onLine, pack: null, form: null, number: null, state: null, keptAt: null, money, late, owes, initials, today,

    init() {
        this.list();
        this.look();
        window.addEventListener('online', () => { this.isOnline = true; this.look(); if (this.state === 'saved') { this.send(); } });
        window.addEventListener('offline', () => { this.isOnline = false; });
        window.addEventListener('beforeunload', (event) => { if (timer) { event.preventDefault(); } });
        // With internet the kept page is made new, so that it is never older than the system.
        if (navigator.onLine && canKeep() && this.rows.length) { keepPage().catch(() => {}); }
    },
    list() { this.rows = all().map((row) => ({ ...row, left: daysLeft(row) })); },
    count(state) { return this.rows.filter((row) => row.state === state).length; },
    get least() { const left = this.rows.filter((row) => row.state === 'taken').map((row) => row.left); return left.length ? Math.min(...left) : null; },
    day(text) { return new Date(`${text.slice(0, 10)}T12:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }); },

    // The groups come from the server and are never kept; without internet there is nothing to choose from.
    async look() {
        try {
            const answer = await fetch(PAGE, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(20000) });
            this.groups = answer.ok && ! answer.redirected ? (await answer.json()).groups : null;
        } catch { this.groups = null; }
    },
    get found() { const word = this.search.trim().toLowerCase(); return (this.groups ?? []).filter((group) => group.name.toLowerCase().includes(word)); },
    isHere(group) { return this.rows.some((row) => row.group === group.id); },
    choose(group) { this.chosen = group; this.pin = this.again = this.problem = ''; openModal('take'); this.$nextTick(() => document.getElementById('take_pin').focus()); },
    async take() {
        this.problem = '';
        this.isBusy = true;
        try {
            const asked = await fetch(PAGE, { headers: { Accept: 'application/json' }, cache: 'no-store' }).catch(() => { throw new Error('There is no internet now. Do this before you leave.'); });
            if (asked.status === 401 || asked.redirected) { throw new Error('You were signed out. Open this page again and sign in.'); }
            await takeGroup(`/vicoba/${this.chosen.id}/meeting-offline`, (await asked.json()).token, this.pin, this.again);
            closeModal('take');
            this.list();
            showResult(`${this.chosen.name} is on this device for 7 days.`);
        } catch (error) {
            this.problem = error.message;
        } finally {
            this.isBusy = false;
        }
    },
    say(row) { return { taken: `${row.left} ${row.left === 1 ? 'day' : 'days'} left to use it`, draft: 'Being written', saved: 'Waiting to be sent' }[row.state]; },

    async unlock() {
        this.isBusy = true;
        try {
            const found = await open(this.chosen, this.pin);
            key = found.key;
            entry = this.chosen;
            this.pack = found.inside.pack;
            this.number = found.inside.number;
            this.form = found.inside.form;
            this.form.meeting_date ||= today();
            this.state = entry.state;
            closeModal('unlock');
            window.scrollTo(0, 0);
            this.$nextTick(() => this.$watch('form', () => this.changed()));
        } catch {
            showResult('The PIN is not the right one.', 'error');
        } finally {
            this.isBusy = false;
            this.pin = '';
        }
    },
    ask(row) { this.chosen = row; this.pin = ''; openModal('unlock'); this.$nextTick(() => document.getElementById('pin').focus()); },

    // Kept a moment after each change, so that a battery that dies takes nothing with it.
    changed() {
        if (! this.form) { return; }
        this.state = 'draft';
        clearTimeout(timer);
        timer = setTimeout(() => { timer = null; this.keep('draft'); }, 500);
    },
    keep(state) {
        clearTimeout(timer);
        timer = null;
        const inside = JSON.parse(JSON.stringify({ pack: this.pack, form: this.form, number: this.number }));
        // One after the other, so that an older copy never lands on a newer one.
        writing = writing.catch(() => {}).then(async () => {
            entry = await keep(entry, key, inside, state);
            this.keptAt = new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
        });

        return writing.catch((error) => { showResult('This device could not keep what you wrote: its memory may be full. Write it on paper too.', 'error'); throw error; });
    },

    get sums() { return totals(this.pack, this.form.items); },
    get difference() { return this.form.cash_counted === '' || this.form.cash_counted === null ? null : cents(this.form.cash_counted - this.sums.box); },
    due(member) { return dueNow(member, this.form.meeting_date || today()); },
    each(what, amount) {
        Object.values(this.form.items).forEach((row) => { if (['Present', 'Late'].includes(row.attendance) && ! row[what]) { row[what] = amount; } });
    },

    async save() {
        const wrong = problems(this.pack, this.form, today());
        if (wrong.length) { this.tell(wrong); return; }
        this.isBusy = true;
        try {
            await this.keep('saved');
            this.state = 'saved';
        } catch {
            return;
        } finally {
            this.isBusy = false;
        }
        if (! navigator.onLine) { showResult('The meeting is kept on this device. Open this page again when there is internet, and send it.', 'info'); return; }
        await this.send();
    },
    tell(lines) {
        showResult(lines[0], 'error');
        if (lines.length > 1) {
            const list = document.createElement('ul');
            lines.slice(0, 8).forEach((text) => { const line = document.createElement('li'); line.textContent = text; list.append(line); });
            document.getElementById('kf-result-message').replaceChildren(list);
        }
    },

    async send() {
        if (this.isBusy) { return; }
        this.isBusy = true;
        try {
            // Who is signed in may have changed since the group was taken, so the server is asked first.
            const asked = await fetch(PAGE, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(20000) });
            if (asked.status === 401 || asked.redirected) { openModal('signin'); return; }
            if (! asked.ok) { throw new Error(asked.status === 403 ? 'You are signed in as somebody who may not record meetings.' : 'The server did not answer well. The meeting is still on this device; try again later.'); }
            const { token } = await asked.json();
            const answer = await fetch(`/vicoba/${this.pack.group.id}/meetings`, {
                method: 'POST', signal: AbortSignal.timeout(45000),
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({ ...this.form, device_key: this.number }),
            });
            const said = await answer.json().catch(() => ({}));
            if (answer.status === 422) { this.tell([...new Set(Object.values(said.errors ?? { general: [said.message] }).flat())]); return; }
            if (answer.status === 404) { throw new Error('This group is not in the institution you are signed in to.'); }
            if (! answer.ok || ! said.saved) { throw new Error(said.message || 'The server did not save it. The meeting is still on this device; try again later.'); }

            this.leave();
            forget(entry.group);
            this.list();
            this.look();
            document.getElementById('sent-link').href = said.url;
            document.getElementById('sent-again').hidden = ! said.again;
            kfMark(document.getElementById('sent-mark'), 'success');
            openModal('sent');
        } catch (error) {
            showResult(['TypeError', 'TimeoutError', 'AbortError'].includes(error.name) ? 'There is no internet, or it is too weak. The meeting is kept on this device; send it again later.' : error.message, 'error');
        } finally {
            this.isBusy = false;
        }
    },
    leave() {
        clearTimeout(timer);
        timer = null;
        key = null;
        this.pack = this.form = this.number = this.state = this.keptAt = null;
    },
    async back() {
        if (timer) { await this.keep('draft'); }
        await writing.catch(() => {});
        this.leave();
        this.list();
    },
    remove() { forget(this.chosen.group); closeModal('remove'); this.list(); showResult('It was removed from this device.'); },
}));

Alpine.start();
