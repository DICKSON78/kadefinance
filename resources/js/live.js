// A page that follows figures which change by themselves: it asks every minute while somebody is there,
// and puts only what is new in its place. Marked with data-live-url; the parts that change have data-live="name".
import { relist } from './lists';

const EVERY = 60000;

export default function live() {
    const mark = document.querySelector('[data-live-url]');
    if (! mark) { return; }
    const words = mark.querySelector('[data-live-words]');
    let stamp = mark.dataset.liveStamp;
    let active = Date.now();
    let asking = false;

    // Asking the server renews the session, so an unattended screen must stop asking.
    const isIdle = () => Date.now() - active > Number(mark.dataset.liveIdle) * 60000;
    const parts = root => new Map([...root.querySelectorAll('[data-live]')].map(one => [one.dataset.live, one]));

    const bring = async () => {
        const response = await fetch(location.href, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
        if (! response.ok || response.redirected) { throw new Error('No page'); }
        const now = parts(document);
        parts(new DOMParser().parseFromString(await response.text(), 'text/html')).forEach((fresh, name) => {
            const old = now.get(name);
            if (! old || old.textContent.replace(/\s+/g, ' ').trim() === fresh.textContent.replace(/\s+/g, ' ').trim()) { return; }
            old.replaceChildren(...fresh.childNodes);
            old.classList.remove('is-fresh');
            void old.offsetWidth;
            old.classList.add('is-fresh');
        });
        window.markTables?.();
        new Set([...now.values()].map(one => one.closest('table')).filter(Boolean)).forEach(relist);
    };

    const ask = async () => {
        if (asking || document.visibilityState !== 'visible' || isIdle()) { return; }
        asking = true;
        try {
            const response = await fetch(mark.dataset.liveUrl, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } });
            if (! response.ok) { throw new Error(String(response.status)); }
            const answer = await response.json();
            if (answer.stamp !== stamp) { await bring(); stamp = answer.stamp; }
            mark.classList.toggle('is-late', ! answer.read);
            words.textContent = answer.read ? `Checked ${answer.at}` : 'The source did not answer. Trying again';
        } catch {
            mark.classList.add('is-late');
            words.textContent = 'No connection. Trying again';
        } finally { asking = false; }
    };

    ['pointerdown', 'pointermove', 'keydown', 'scroll'].forEach(name => window.addEventListener(name, () => { const idle = isIdle(); active = Date.now(); if (idle) { ask(); } }, { capture: true, passive: true }));
    document.addEventListener('visibilitychange', ask);
    setInterval(ask, EVERY);
    ask();
}
