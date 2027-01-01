/*
 * The installed app. It keeps only what looks the same for everybody: styles, scripts, fonts, icons and the
 * "no internet" page. Pages and figures always come from the server and are never kept on the computer, because
 * they hold the money and the names of clients and the computer may be shared. The one exception is the page for
 * recording a group's meeting without internet: the page itself is empty, and what it works with is locked with a PIN
 * by the page (resources/js/meeting/store.js), not by this worker.
 */
const SHELL = 'fedhadesk-shell-2';
const FILES = 'fedhadesk-files-1';
const MEETING_FILES = 'fedhadesk-meeting-1';
const MEETING = '/vicoba/meeting-offline';
const OFFLINE = '/offline.html';
const FAR = ['cdn.jsdelivr.net', 'fonts.googleapis.com', 'fonts.gstatic.com'];
const MOST_FILES = 80;
// The website, the pages of an institution's clients and the checks of a paper are not the app: nothing is done for them.
const WEBSITE = /^\/($|(register|terms|privacy|credits|check|check-letter|certificates|apply|my|client-page)(\/|$))/;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(SHELL).then((cache) => cache.addAll([OFFLINE, '/images/mark.svg'].map((url) => new Request(url, { cache: 'reload' })))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((names) => Promise.all(names.filter((name) => name.startsWith('fedhadesk-') && ! [SHELL, FILES, MEETING_FILES].includes(name)).map((name) => caches.delete(name))))
            .then(() => self.clients.claim()),
    );
});

async function kept(request, isFar) {
    const found = await caches.match(request.url, { ignoreVary: true });
    if (found) { return found; }
    const cache = await caches.open(FILES);

    // Asked for openly, a file from another address shows whether it came whole; a hidden failure must not be kept.
    const answer = await fetch(isFar ? new Request(request.url, { mode: 'cors', credentials: 'omit' }) : request);
    if (answer.ok && answer.status === 200) {
        await cache.put(request.url, answer.clone());
        const names = await cache.keys();
        await Promise.all(names.slice(0, Math.max(0, names.length - MOST_FILES)).map((name) => cache.delete(name)));
    }

    return answer;
}

// Brings the meeting page with everything it is drawn with, and only then lets go of the older copy.
async function keepMeetingPage() {
    const page = await fetch(MEETING, { cache: 'reload', credentials: 'same-origin', headers: { Accept: 'text/html' } });
    if (! page.ok || page.redirected) { throw new Error('Not signed in'); }

    const cache = await caches.open(MEETING_FILES);
    const bring = async (url) => {
        const answer = await fetch(url, { mode: 'cors', credentials: 'omit' });
        if (answer.status !== 200) { throw new Error(url); }
        await cache.put(url, answer.clone());

        return answer;
    };
    const tags = [...(await page.clone().text()).matchAll(/<(?:link|script)\b[^>]*>/g)].map(([tag]) => tag).filter((tag) => tag.startsWith('<script') || /rel="(stylesheet|modulepreload|icon)"/.test(tag));
    const files = [...new Set(tags.map((tag) => tag.match(/\s(?:href|src)="([^"]+)"/)?.[1]).filter(Boolean).map((url) => new URL(url.replaceAll('&amp;', '&'), self.location.origin).href))];
    const inside = await Promise.all(files.map(async (url) => {
        const answer = await bring(url);
        if (! answer.headers.get('content-type')?.includes('css')) { return []; }

        return [...(await answer.text()).matchAll(/url\(["']?([^"')]+\.woff2[^"')]*)["']?\)/g)].map(([, font]) => new URL(font, url).href);
    }));
    const fonts = [...new Set(inside.flat())];
    await Promise.all(fonts.map(bring));
    await cache.put(MEETING, page);

    const wanted = new Set([...files, ...fonts, new URL(MEETING, self.location.origin).href]);
    await Promise.all((await cache.keys()).filter((kept) => ! wanted.has(kept.url)).map((kept) => cache.delete(kept)));
}

self.addEventListener('message', (event) => {
    if (event.data !== 'keep-meeting-page') { return; }
    event.waitUntil(keepMeetingPage().then(() => event.ports[0]?.postMessage(true), () => event.ports[0]?.postMessage(false)));
});

// From the server while it answers, else from the device; where the signal is weak nobody waits long for it.
async function meetingPage(request) {
    const found = await caches.match(MEETING, { ignoreVary: true });
    const fresh = fetch(request);
    if (! found) { return fresh; }
    fresh.catch(() => {});

    return Promise.race([fresh, new Promise((yes) => setTimeout(() => yes(found), 5000))]).catch(() => found);
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET' || request.headers.has('range')) { return; }

    if (request.mode === 'navigate') {
        // The browser shows its own message there.
        const path = new URL(request.url).pathname;
        if (WEBSITE.test(path)) { return; }
        event.respondWith((path === MEETING ? meetingPage(request) : fetch(request)).catch(async () => (await caches.match(OFFLINE)) ?? Response.error()));

        return;
    }

    const url = new URL(request.url);
    const isFar = FAR.includes(url.hostname);
    // Built files carry a new name each time they change, so an old copy is never wrong.
    if (isFar || (url.origin === self.location.origin && url.pathname.startsWith('/build/assets/'))) {
        event.respondWith((async () => {
            const page = event.clientId ? await self.clients.get(event.clientId) : null;

            return page && WEBSITE.test(new URL(page.url).pathname) ? fetch(request) : kept(request, isFar).catch(() => fetch(request));
        })());
    } else if (url.origin === self.location.origin && url.pathname === '/images/mark.svg') {
        event.respondWith(fetch(request).catch(async () => (await caches.match('/images/mark.svg')) ?? Response.error()));
    }
});
