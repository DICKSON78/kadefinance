// The one sign of waiting: the mark of FedhaDesk in the middle, and a line that runs around it.
const PATIENCE = 350;
const TOO_LONG = 15000;
let sign = null;
let soon = null;
let late = null;
let left = null;

export function wheel() {
    const one = document.createElement('span');
    one.className = 'wheel';
    one.setAttribute('aria-hidden', 'true');
    return one;
}

/** In the middle of the window, over what is there; what takes no time shows nothing. It never stands in the way of a press. */
export function showWheel() {
    clearTimeout(soon);
    clearTimeout(late);
    soon = setTimeout(() => {
        sign ??= Object.assign(document.createElement('div'), { className: 'page-wheel' });
        sign.setAttribute('role', 'status');
        sign.setAttribute('aria-label', 'Loading');
        sign.replaceChildren(wheel());
        document.body.append(sign);
    }, PATIENCE);
    late = setTimeout(hideWheel, TOO_LONG);
}

export function hideWheel() {
    clearTimeout(soon);
    clearTimeout(late);
    sign?.remove();
}

// These answer with a file, so the page stays where it is.
const isFile = link => link.hasAttribute('download') || (link.target && link.target !== '_self') || ! /^https?:$/.test(link.protocol)
    || /[?&](download|view=(csv|pdf|excel|xlsx)|pdf|csv|format|export)\b|\/(download|export|backup)|\.(csv|pdf|zip|xlsx?|txt)\b/i.test(link.href);

export default function wheels() {
    // Kept ready, so the mark is there the moment somebody has to wait.
    new Image().src = '/images/mark.svg';
    if (window !== window.top) { return; }
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        left = link && isFile(link) ? Date.now() : null;
    }, true);
    window.addEventListener('beforeunload', () => {
        // A button of the page itself already says it.
        if ((left && Date.now() - left < 1000) || document.querySelector('.is-waiting')) { return; }
        showWheel();
    });
    window.addEventListener('pageshow', hideWheel);
}
