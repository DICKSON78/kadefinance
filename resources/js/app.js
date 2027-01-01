import Alpine from 'alpinejs';
import mailbox from './mailbox';
import { letterEditor, letterStart, signaturePad } from './letters';
import accounts from './accounts';
import days from './days';
import install from './install';
import lists from './lists';
import live from './live';
import look from './look';
import { keptMeetings, takeAway } from './meeting/taking';
import room from './room';
import photo from './photo';
import pen from './pen';
import { paperDrop } from './shrink';
import search from './search';
import steps from './steps';
import profile from './profile';
import talk from './talk';
import wait from './wait';
import wheels from './wheel';

window.Alpine = Alpine;
Alpine.data('siteSearch', search);
Alpine.data('minutes', (words = '') => ({ words, ...pen(word => word, function (now) { this.words = now; }) }));

// Region, district, ward and street: a choice fetches the list of the next one.
Alpine.data('locationFields', (options, values, url) => ({
    options, values, waiting: null, levels: ['region', 'district', 'ward', 'street'],

    placeholder(level) {
        if (this.waiting === level) { return 'Loading…'; }
        const before = this.levels[this.levels.indexOf(level) - 1];

        if (before && ! this.values[before]) { return `Choose the ${before} first`; }

        return this.options[level].length ? 'Choose' : 'None on the list';
    },

    async choose(level, value) {
        const below = this.levels.slice(this.levels.indexOf(level) + 1);
        this.values[level] = String(value ?? '');
        below.forEach(name => { this.values[name] = ''; this.options[name] = []; });
        this.waiting = null;
        if (! value || ! below.length) { return; }

        this.waiting = below[0];
        try {
            const response = await fetch(`${url}/${below[0]}/${value}`, { headers: { Accept: 'application/json' } });
            const list = response.ok ? await response.json() : [];
            if (this.values[level] === String(value)) { this.options[below[0]] = list; }
        } finally {
            if (this.waiting === below[0]) { this.waiting = null; }
        }
    },

    // Puts a saved record into the form, as the edit buttons of the admin lists do.
    async fill(record) {
        for (const level of this.levels) {
            if (level === 'region' || this.options[level].length) { await this.choose(level, record[`${level}_id`]); }
        }
    },
}));

// A quotation being written: the same sums the server makes when it is saved (App\Services\Insurance\Rating).
Alpine.data('quoteForm', (catalogue, productId, items, people, months, instalments, reinsurer) => ({
    productId, items, people, months, instalments, reinsurer,
    init() {
        this.lifePeople();
    },
    get product() {
        return catalogue[this.productId];
    },
    get sum() {
        return this.items.reduce((sum, item) => sum + Number(item.sum_insured || 0), 0);
    },
    get premium() {
        if (! this.product || ! this.sum) {
            return 0;
        }
        const full = this.items.reduce((sum, item) => sum + Math.round(Number(item.sum_insured || 0) * Number(item.rate || 0)) / 100, 0);

        return Math.max(full * this.months / this.product.months, this.product.min);
    },
    get vat() {
        return this.premium * (this.product?.vat ?? 0) / 100;
    },
    get levy() {
        return this.premium * (this.product?.levy ?? 0) / 100;
    },
    get total() {
        return this.premium ? this.premium + this.vat + this.levy + this.product.stamp : 0;
    },
    get needsDirector() {
        return this.product && ((this.product.limit !== null && this.sum > this.product.limit) || this.items.some((item) => item.rate !== '' && Number(item.rate) < this.product.rate));
    },
    money: (amount) => Math.round(amount).toLocaleString('en-US'),
    addItem() {
        this.items.push({ description: '', identifier: '', sum_insured: '', rate: this.product?.rate ?? '', chassis: '', make: '', model: '', made_in: '' });
    },
    useRate() {
        this.items.forEach((item) => (item.rate = this.product?.rate ?? ''));
        this.lifePeople();
    },
    lifePeople() {
        if (this.product?.life && this.people.length === 0) {
            this.people.push({ name: '', relationship: '', phone: '', share: 100 });
        }
    },
}));

// Every form has a number of its own, kept while the page is open: a double click sends the same one, and the server saves it once.
const formNumbers = new WeakMap();
document.addEventListener('formdata', (event) => {
    const form = event.target;
    if ((form.getAttribute('method') ?? '').toLowerCase() !== 'post') { return; }
    if (! formNumbers.has(form)) { formNumbers.set(form, `${Date.now()}-${Math.random().toString(36).slice(2)}`); }
    event.formData.set('_once', formNumbers.get(form));
});

// The apps of the first page, two rows at a time as on a phone. The page somebody was on is opened again.
Alpine.data('appPages', (many) => ({
    page: 0, per: 16, from: 0,
    init() {
        this.fit();
        try { this.go(Number(sessionStorage.getItem('apps-page') ?? 0)); } catch { /* Kept nowhere: it begins on the first. */ }
    },
    get pages() { return Math.ceil(many / this.per); },
    fit() {
        const first = this.page * this.per;
        this.per = (innerWidth >= 1024 ? 8 : innerWidth >= 640 ? 5 : 4) * 2;
        this.page = Math.floor(first / this.per);
    },
    shows(at) { return Math.floor(at / this.per) === this.page; },
    go(page) {
        this.page = Math.min(Math.max(0, page || 0), this.pages - 1);
        try { sessionStorage.setItem('apps-page', this.page); } catch { /* As above. */ }
    },
    swipe(to) { if (Math.abs(to - this.from) > 60) { this.go(this.page + (to < this.from ? 1 : -1)); } },
}));

Alpine.data('mailbox', mailbox);
Alpine.data('takeAway', takeAway);
Alpine.data('keptMeetings', keptMeetings);
Alpine.data('meetingRoom', room);
Alpine.data('supportTalk', talk);
Alpine.data('photoField', photo);
Alpine.data('paperDrop', paperDrop);
Alpine.data('letterEditor', letterEditor);
Alpine.data('letterStart', letterStart);
Alpine.data('signaturePad', signaturePad);

Alpine.start();
days();
steps();
profile();
accounts();
install();
lists();
wait();
live();
look();
wheels();
