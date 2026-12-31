// While somebody waits to be let in: the button of the form turns a wheel and says what is happening, and a second press sends nothing.
function start(button) {
    const before = [...button.childNodes];
    const wheel = document.createElement('i');
    wheel.className = 'wait-wheel';
    wheel.setAttribute('aria-hidden', 'true');
    const words = document.createElement('span');
    words.setAttribute('role', 'status');
    words.textContent = button.dataset.wait || 'Please wait…';
    button.replaceChildren(wheel, words);
    button.classList.add('is-waiting');
    button.setAttribute('aria-busy', 'true');
    // The browser keeps the page as it was; coming back to it must not find the wheel still turning.
    window.addEventListener('pageshow', event => {
        if (! event.persisted) { return; }
        button.replaceChildren(...before);
        button.classList.remove('is-waiting');
        button.removeAttribute('aria-busy');
    }, { once: true });
}

export default function wait() {
    const place = document.querySelector('.auth-main');
    if (! place) { return; }
    document.addEventListener('submit', event => {
        const button = event.submitter ?? event.target.querySelector('button[type="submit"]');
        if (event.defaultPrevented || ! button || ! place.contains(event.target)) { return; }
        if (button.classList.contains('is-waiting')) { event.preventDefault(); return; }
        start(button);
    });
    place.addEventListener('click', event => {
        const link = event.target.closest('a[data-wait]');
        if (! link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) { return; }
        if (link.classList.contains('is-waiting')) { event.preventDefault(); return; }
        start(link);
    });
}
