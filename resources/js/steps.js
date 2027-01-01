// Long forms in steps (resources/views/components/steps.blade.php). The steps are read from the page itself,
// so a section that Alpine hides or adds leaves or joins the list by itself.

const FIELDS = 'input:not([type=hidden]), select, textarea';
const PANELS = '[data-step], .section-card';

function start(root) {
    const form = root.closest('form');
    const body = root.querySelector('.steps-body');
    const list = root.querySelector('.steps-rail ol');
    const [back, next, count, draft] = ['[data-steps-back]', '[data-steps-next]', '.steps-count', '[data-steps-draft]'].map(one => root.querySelector(one));
    const progress = root.querySelector('.steps-progress');
    const errors = JSON.parse(root.dataset.errors).map(inputName);
    const sent = JSON.parse(root.dataset.sent);
    const changed = new WeakSet();
    const visited = new WeakSet();
    const wrong = new WeakSet();
    let now = null;

    const title = panel => panel.dataset.step ?? panel.querySelector('.section-title')?.textContent.trim() ?? '';
    const icon = panel => panel.dataset.icon ?? [...(panel.querySelector('.section-icon i')?.classList ?? [])].find(name => name.startsWith('ph-')) ?? 'ph-circle';
    const slug = panel => title(panel).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    const fields = panel => [...panel.querySelectorAll(FIELDS)];
    // The choices of one radio question count once.
    const missing = panel => fields(panel).filter((field, i, every) => field.willValidate && ! field.validity.valid && (field.type !== 'radio' || every.findIndex(one => one.name === field.name) === i));
    const panelOf = field => all().find(panel => panel.contains(field));

    function all() {
        return [...body.querySelectorAll(PANELS)].filter(panel => {
            const outer = panel.parentElement.closest(PANELS);

            return ! outer || ! body.contains(outer);
        });
    }

    function shown(panel) {
        for (let element = panel; element && element !== body; element = element.parentElement) {
            if (element.style.display === 'none') { return false; }
        }

        return panel.querySelector('input, select, textarea, button, template') !== null;
    }

    const panels = () => all().filter(shown);

    // What stands under the name of a step: [text, look].
    function state(panel) {
        const need = missing(panel).length;
        if (wrong.has(panel)) { return ['Check this', 'is-wrong']; }
        if (need) { return [`${need} needed`, visited.has(panel) && panel !== now ? 'is-wrong' : '']; }
        if (changed.has(panel) && 'filled' in root.dataset) { return ['Not saved yet', 'is-changed']; }
        if (panel.dataset.note) { return [panel.dataset.note, 'done' in panel.dataset ? 'is-done' : '']; }
        if (visited.has(panel) && (panel !== now || changed.has(panel)) || 'filled' in root.dataset) { return ['Done', 'is-done']; }

        return [panel.querySelector('[required]') ? 'Filled in' : 'Optional', ''];
    }

    /** How much of a step is done, from 0 to 1. What came filled in by itself counts once somebody was there. */
    function share(panel) {
        if (! changed.has(panel) && (! visited.has(panel) || panel === now)) { return 0; }
        const asked = fields(panel).filter((field, i, every) => field.required && field.willValidate && (field.type !== 'radio' || every.findIndex(one => one.name === field.name) === i)).length;
        const need = missing(panel).length;
        const part = need ? Math.max(0, asked - need) / Math.max(asked, need) : 1;

        return wrong.has(panel) ? part / 2 : part;
    }

    // Every step weighs the same, so the figure and the marks on the steps say one thing.
    function measure(steps) {
        if (! progress) { return; }
        const shares = steps.map(share);
        const need = steps.reduce((sum, panel) => sum + missing(panel).length, 0);
        const check = steps.filter(panel => wrong.has(panel)).length;
        const left = shares.filter(one => one < 1).length;
        const done = shares.reduce((sum, one) => sum + one, 0) / steps.length * 100;
        const percent = left ? Math.min(99, Math.floor(done)) : 100;
        progress.classList.toggle('is-full', percent === 100);
        progress.querySelector('b').textContent = `${percent}%`;
        progress.querySelector('span').textContent = check ? `${check} ${check === 1 ? 'step' : 'steps'} to check` : need ? `${need} needed ${need === 1 ? 'field' : 'fields'} left` : left ? `Ready to send, ${left} ${left === 1 ? 'step' : 'steps'} not opened` : 'Everything is filled in';
        progress.querySelector('i').style.width = `${percent}%`;
        progress.querySelector('[role=progressbar]').setAttribute('aria-valuenow', percent);
    }

    function draw() {
        const steps = panels();
        if (! steps.length) { return; }
        if (! steps.includes(now)) { now = steps[0]; visited.add(now); }

        all().forEach(panel => {
            panel.classList.add('step-panel');
            panel.classList.toggle('is-current', panel === now);
        });
        while (list.children.length > steps.length) { list.lastChild.remove(); }
        while (list.children.length < steps.length) {
            const item = document.createElement('li');
            item.innerHTML = '<button type="button"><span class="steps-dot"><i></i></span><span class="steps-text"><b></b><small></small></span></button>';
            list.append(item);
        }
        steps.forEach((panel, i) => {
            const item = list.children[i];
            const [text, look] = state(panel);
            const button = item.firstChild;
            item.className = `${look} ${panel === now ? 'is-now' : ''}`;
            button.onclick = () => open(panel);
            button.setAttribute('aria-label', `${title(panel)}, ${text}`);
            panel === now ? button.setAttribute('aria-current', 'step') : button.removeAttribute('aria-current');
            item.querySelector('i').className = `ph ${look === 'is-done' && panel !== now ? 'ph-check' : look === 'is-wrong' ? 'ph-warning-circle' : icon(panel)}`;
            item.querySelector('b').textContent = title(panel);
            item.querySelector('small').textContent = text;
        });

        const place = steps.indexOf(now);
        back.disabled = place === 0;
        next.hidden = place === steps.length - 1;
        count.textContent = `Step ${place + 1} of ${steps.length}`;
        measure(steps);
        root.classList.add('is-ready');
    }

    function open(panel, byHand = true) {
        now = panel;
        visited.add(panel);
        draw();
        if (! byHand) { return; }
        history.replaceState(history.state, '', `#${slug(panel)}`);
        if (root.getBoundingClientRect().top < 0) { root.scrollIntoView({ block: 'start' }); }
    }

    const move = by => { const steps = panels(); const panel = steps[steps.indexOf(now) + by]; if (panel) { open(panel); } };
    back.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));

    const touched = event => {
        const panel = panelOf(event.target);
        if (! panel) { return; }
        changed.add(panel);
        wrong.delete(panel);
        draw();
    };
    form.addEventListener('input', touched);
    form.addEventListener('change', touched);

    // The browser cannot show what is missing in a step that is not open: open that step first.
    let looking = false;
    form.addEventListener('invalid', event => {
        const panel = panelOf(event.target);
        if (! panel || looking === 'showing') { return; }
        event.preventDefault();
        if (looking) { return; }
        looking = true;
        setTimeout(() => {
            all().filter(one => missing(one).length).forEach(one => visited.add(one));
            open(panel);
            looking = 'showing';
            event.target.reportValidity();
            looking = false;
            if (draft) { window.showToast?.('Some fields are still needed. Save draft keeps what you have written.', 'warning'); }
        });
    }, true);

    form.addEventListener('submit', event => {
        if ('stay' in root.dataset) { form.setAttribute('action', `${form.getAttribute('action').split('#')[0]}#${slug(now)}`); }
        // Something of the page itself stopped the form: go to the step that says why.
        setTimeout(() => {
            const problem = event.defaultPrevented && [...body.querySelectorAll('.form-error')].find(error => error.textContent.trim() && error.style.display !== 'none');
            if (problem && panelOf(problem)) { open(panelOf(problem)); }
        });
    });

    form.addEventListener('formdata', event => {
        if (! ('changedOnly' in root.dataset)) { return; }
        all().filter(panel => panel !== now && ! changed.has(panel)).forEach(panel => panel.querySelectorAll('[name]').forEach(field => event.formData.delete(field.name)));
    });

    draft?.addEventListener('click', async () => {
        const data = new FormData(form);
        [...data].forEach(([name, value]) => { if (value instanceof File || ['_method', '_once'].includes(name)) { data.delete(name); } });
        data.set('_draft_page', draft.dataset.page);
        data.set('_draft_query', draft.dataset.query);
        draft.disabled = true;
        try {
            const answer = await fetch(draft.dataset.stepsDraft, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
            if (! answer.ok) { throw new Error(); }
            root.querySelector('[name=_draft]').value = (await answer.json()).id;
            window.showToast?.(form.querySelector('input[type=file]') ? 'Draft saved. Files are not kept in it.' : 'Draft saved. It waits for you on this page.');
        } catch {
            window.showToast?.('The draft was not saved. Check the connection and try again.', 'error');
        } finally {
            draft.disabled = false;
        }
    });

    root.querySelectorAll('[data-draft-delete]').forEach(button => button.addEventListener('click', async () => {
        if (! confirm('Delete this draft?')) { return; }
        const answer = await fetch(button.dataset.draftDelete, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value } }).catch(() => null);
        answer?.ok ? button.closest('[data-draft]').remove() : window.showToast?.('The draft was not deleted. Try again.', 'error');
    }));

    all().forEach(panel => {
        const names = [...panel.querySelectorAll('[name]')].map(field => field.name);
        if (names.some(name => errors.some(error => name === error || name.startsWith(`${error}[`)))) { wrong.add(panel); }
        if (names.some(name => sent.includes(name.split('[')[0]))) { changed.add(panel); }
    });
    const steps = panels();
    const first = steps.find(panel => wrong.has(panel)) ?? steps.find(panel => `#${slug(panel)}` === location.hash);
    first ? open(first, false) : draw();

    let waiting = null;
    new MutationObserver(() => { clearTimeout(waiting); waiting = setTimeout(draw, 30); })
        .observe(body, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'required', 'disabled', 'data-note'] });
    body.addEventListener('step-open', event => { const panel = panelOf(event.target); if (panel) { open(panel); } });
    window.addEventListener('hashchange', () => { const panel = panels().find(one => `#${slug(one)}` === location.hash); if (panel) { open(panel, false); } });
}

// items.0.rate is the field items[0][rate]
function inputName(key) {
    const [first, ...rest] = key.split('.');

    return first + rest.map(part => `[${part}]`).join('');
}

export default function steps() {
    document.querySelectorAll('[data-steps]').forEach(start);
}
