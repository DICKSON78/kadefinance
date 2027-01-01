// Look at a paper without leaving the page: a picture that can be made larger and turned, a PDF, or a page made to be printed (anything with data-look).
import { wheel } from './wheel';

let box = null;
let turn = 0;
let size = 1;
let before = null;

function build() {
    box = document.createElement('div');
    box.className = 'look hidden';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    box.innerHTML = `<div class="look-bar"><strong></strong>
        <span class="look-language" role="group" aria-label="Language"><button type="button" data-do="speak" data-language="en">English</button><button type="button" data-do="speak" data-language="sw">Kiswahili</button></span>
        <span class="look-picture"><button type="button" data-do="smaller" aria-label="Smaller" title="Smaller"><i class="ph ph-magnifying-glass-minus"></i></button><button type="button" data-do="larger" aria-label="Larger" title="Larger"><i class="ph ph-magnifying-glass-plus"></i></button><button type="button" data-do="turn" aria-label="Turn" title="Turn"><i class="ph ph-arrow-clockwise"></i></button></span>
        <button type="button" data-do="print" aria-label="Print" title="Print"><i class="ph ph-printer"></i></button>
        <a data-do="tab" target="_blank" rel="noopener" aria-label="Open in a new tab" title="Open in a new tab"><i class="ph ph-arrow-square-out"></i></a>
        <a data-do="save" aria-label="Download" title="Download"><i class="ph ph-download-simple"></i></a>
        <button type="button" data-do="close" aria-label="Close" title="Close"><i class="ph ph-x"></i></button></div>
        <div class="look-body"></div>`;
    document.body.append(box);
    box.addEventListener('click', event => {
        const what = event.target.closest('[data-do]')?.dataset.do;
        if (what === 'close' || event.target.classList.contains('look-body')) { close(); }
        if (what === 'smaller') { size = Math.max(.5, size / 1.3); place(); }
        if (what === 'larger') { size = Math.min(6, size * 1.3); place(); }
        if (what === 'turn') { turn = (turn + 90) % 360; place(); }
        if (what === 'print') { print(); }
        if (what === 'speak') { speak(event.target.closest('button').dataset.language); }
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && ! box.classList.contains('hidden')) { event.stopPropagation(); close(); }
    }, true);
}

// A paper that can be had in two languages is opened again in the other one.
function speak(language) {
    const url = new URL(box.querySelector('[data-do=tab]').href);
    url.searchParams.set('lang', language);
    const from = before;
    open(box.dataset.kind, url.href, box.querySelector('strong').textContent, language);
    before = from;
}

// Phones cannot show all pages of a PDF inside another page, so there it is opened by itself.
const showsPdf = () => navigator.pdfViewerEnabled !== false && ! /iPhone|iPad|Android/.test(navigator.userAgent) && ! (/Mac/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);

function place() {
    const picture = box.querySelector('img');
    if (! picture) { return; }
    picture.style.width = `${size * 100}%`;
    picture.style.transform = `rotate(${turn}deg)`;
    picture.classList.toggle('is-large', size > 1);
}

function print() {
    const frame = box.querySelector('iframe');
    if (frame) { frame.contentWindow.focus(); frame.contentWindow.print(); return; }
    const picture = box.querySelector('img');
    if (! picture) { window.open(box.querySelector('[data-do=tab]').href, '_blank', 'noopener'); return; }
    const page = document.createElement('iframe');
    page.className = 'sr-only';
    page.srcdoc = `<img src="${picture.src}" style="max-width:100%">`;
    page.onload = () => { page.contentWindow.print(); setTimeout(() => page.remove(), 1000); };
    document.body.append(page);
}

function close() {
    box.classList.add('hidden');
    box.querySelector('.look-body').replaceChildren();
    document.body.style.overflow = '';
    before?.focus();
}

function open(kind, url, name, language) {
    if (! box) { build(); }
    [turn, size, before] = [0, 1, document.activeElement];
    box.querySelector('strong').textContent = name;
    box.dataset.kind = kind;
    box.querySelector('.look-language').hidden = ! language;
    box.querySelectorAll('[data-language]').forEach(one => one.setAttribute('aria-pressed', one.dataset.language === language));
    const local = url.startsWith('blob:');
    const more = extra => local ? url : `${url}${url.includes('?') ? '&' : '?'}${extra}`;
    box.querySelector('[data-do=tab]').href = url;
    box.querySelector('[data-do=save]').href = more('download=1');
    box.querySelector('[data-do=save]').toggleAttribute('hidden', local || kind === 'page');
    const body = box.querySelector('.look-body');
    if (kind === 'pdf' && ! showsPdf()) {
        body.innerHTML = '<div class="look-open"><i class="ph ph-file-pdf"></i><p></p><a class="kade-btn kade-btn-primary" target="_blank" rel="noopener">Open it</a></div>';
        body.querySelector('p').textContent = name;
        body.querySelector('a').href = url;
        reveal();
        return;
    }
    const show = document.createElement(kind === 'image' ? 'img' : 'iframe');
    show.src = kind === 'pdf' ? `${url}#navpanes=0&view=FitH` : url;
    if (kind !== 'image') { show.title = name; } else { show.alt = name; show.onerror = () => body.replaceChildren(Object.assign(document.createElement('p'), { textContent: 'This picture could not be opened.' })); }
    // The wheel stands in the middle until the paper is there.
    const turning = wheel();
    show.addEventListener('load', () => turning.remove());
    body.replaceChildren(turning, show);
    reveal();
}

function reveal() {
    box.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    box.querySelector('[data-do=close]').focus();
}

export default function look() {
    document.addEventListener('click', event => {
        const from = event.target.closest('[data-look]');
        if (! from) { return; }
        event.preventDefault();
        const { look: kind, lookUrl: url, lookName: name, lookLanguage: language } = from.dataset;
        kind === 'file' ? window.location.assign(`${url}?download=1`) : open(kind, url, name ?? '', language);
    });
    window.lookAt = open;
}
