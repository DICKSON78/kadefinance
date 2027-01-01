// Meetings kept on this device until they reach the server. The names and figures are locked with the PIN of whoever took
// them; only the name of the group and the day can be read without it.
const START = 'fedhadesk-meeting-', DAYS = 7, TURNS = 600000;
export const PAGE = '/vicoba/meeting-offline';

const write = (bytes) => btoa(Array.from(new Uint8Array(bytes), (one) => String.fromCharCode(one)).join(''));
const read = (text) => Uint8Array.from(atob(text), (one) => one.charCodeAt(0));
const put = (entry) => localStorage.setItem(START + entry.group, JSON.stringify(entry));
export const daysLeft = (entry) => Math.ceil(DAYS - (Date.now() - Date.parse(entry.taken)) / 86400000);
export const forget = (group) => localStorage.removeItem(START + group);

export function find(group) {
    try { return JSON.parse(localStorage.getItem(START + group)); } catch { return null; }
}

/** Those on this device. What was never written in goes after seven days; a meeting that was written stays until it is sent. */
export function all() {
    try {
        return Object.keys(localStorage).filter((name) => name.startsWith(START)).map((name) => find(name.slice(START.length))).filter((entry) => {
            if (entry?.state === 'taken' && daysLeft(entry) <= 0) { forget(entry.group); return false; }

            return Boolean(entry);
        }).sort((a, b) => a.name.localeCompare(b.name));
    } catch {
        return []; // The browser keeps nothing, for example in a private window.
    }
}

async function keyOf(pin, salt) {
    const words = await crypto.subtle.importKey('raw', new TextEncoder().encode(pin), 'PBKDF2', false, ['deriveKey']);

    return crypto.subtle.deriveKey({ name: 'PBKDF2', hash: 'SHA-256', salt, iterations: TURNS }, words, { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
}

/** Writes what is inside, locked, and what it is now: taken, draft or saved. */
export async function keep(entry, key, inside, state) {
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const data = await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, key, new TextEncoder().encode(JSON.stringify(inside)));
    const kept = { ...entry, state, day: inside.form.meeting_date, iv: write(iv), data: write(data) };
    put(kept);

    return kept;
}

/** @throws when the PIN is not the right one */
export async function open(entry, pin) {
    const key = await keyOf(pin, read(entry.salt));
    const text = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: read(entry.iv) }, key, read(entry.data));

    return { key, inside: JSON.parse(new TextDecoder().decode(text)) };
}

export const canKeep = () => Boolean('serviceWorker' in navigator && window.isSecureContext && crypto.subtle);

/** Asks the worker to keep the page itself, so that it opens without internet. */
export async function keepPage() {
    const ready = await Promise.race([navigator.serviceWorker.ready, new Promise((_, no) => setTimeout(() => no(new Error('The browser did not answer.')), 15000))]);

    return new Promise((yes, no) => {
        const line = new MessageChannel();
        const timer = setTimeout(() => no(new Error('The page did not come whole.')), 60000);
        line.port1.onmessage = (event) => { clearTimeout(timer); event.data === true ? yes() : no(new Error('The page did not come whole.')); };
        ready.active.postMessage('keep-meeting-page', [line.port2]);
    });
}

export async function take(pack, pin) {
    const salt = crypto.getRandomValues(new Uint8Array(16));
    const items = Object.fromEntries(pack.members.map((member) => [member.id, { attendance: 'Present', shares: '', social_fund: '', fine: '', loan_repayment: '', loan_disbursed: member.request ? member.request.amount : '' }]));
    const form = { meeting_date: '', place: pack.rules.place ?? '', agenda: '', minutes: '', cash_counted: '', auto_fine_absent: true, items };
    const entry = { group: pack.group.id, name: pack.group.name, institution: pack.institution, taken: new Date().toISOString(), salt: write(salt) };
    await keep(entry, await keyOf(pin, salt), { pack, form, number: crypto.randomUUID() }, 'taken');
    navigator.storage?.persist?.().catch(() => {}); // So that a full device does not throw it away.
}
