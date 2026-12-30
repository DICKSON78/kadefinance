/*
 * The installed app. It keeps only what looks the same for everybody: styles, scripts, fonts, icons and the
 * "no internet" page. Pages and figures always come from the server and are never kept on the computer, because
 * they hold the money and the names of clients and the computer may be shared.
 */
const SHELL = 'fedhadesk-shell-1';
const FILES = 'fedhadesk-files-1';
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
            .then((names) => Promise.all(names.filter((name) => name.startsWith('fedhadesk-') && ! [SHELL, FILES].includes(name)).map((name) => caches.delete(name))))
            .then(() => self.clients.claim()),
    );
});

async function kept(request, isFar) {
    const cache = await caches.open(FILES);
    const found = await cache.match(request.url);
    if (found) { return found; }

    // Asked for openly, a file from another address shows whether it came whole; a hidden failure must not be kept.
    const answer = await fetch(isFar ? new Request(request.url, { mode: 'cors', credentials: 'omit' }) : request);
    if (answer.ok && answer.status === 200) {
        await cache.put(request.url, answer.clone());
        const names = await cache.keys();
        await Promise.all(names.slice(0, Math.max(0, names.length - MOST_FILES)).map((name) => cache.delete(name)));
    }

    return answer;
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET' || request.headers.has('range')) { return; }

    if (request.mode === 'navigate') {
        // The browser shows its own message there.
        if (WEBSITE.test(new URL(request.url).pathname)) { return; }
        event.respondWith(fetch(request).catch(async () => (await caches.match(OFFLINE)) ?? Response.error()));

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
