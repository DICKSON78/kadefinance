// The ring beside the client form: how much of what a loan needs is written (app/Services/ClientProfile.php).

const RULES = {
    name: ['first_name', 'last_name', 'gender'], born: ['date_of_birth'], phone: ['phone'], id_number: ['id_type', 'id_number'],
    home: ['region_id', 'district_id', 'address'], kin: ['next_of_kin_name', 'next_of_kin_phone'],
};

export default function profile() {
    const ring = document.querySelector('[data-profile]');
    const form = ring?.closest('form');
    if (! form) { return; }

    const parts = JSON.parse(ring.dataset.profile);
    const needed = Number(ring.dataset.needed);
    const field = name => form.querySelector(`[name="${name}"]:not([type=hidden])`) ?? form.querySelector(`[name="${name}"]`);
    const value = name => field(name)?.value.trim() ?? '';
    // A picture that is on file stays there when none is chosen.
    const isDone = key => ({
        work: () => Boolean(value('occupation') || value('sector_id')),
        income: () => Number(value('monthly_income')) > 0,
        photo: () => parts.photo.done || Boolean(field('photo')?.files.length),
        id_picture: () => parts.id_picture.done || Boolean(field('papers[id_front]')?.files.length),
    }[key] ?? (() => RULES[key].every(value)))();
    const placeOf = key => field({ work: 'occupation', income: 'monthly_income', photo: 'photo', id_picture: 'papers[id_front]' }[key] ?? RULES[key].find(name => ! value(name)) ?? RULES[key][0]);

    function draw() {
        const keys = Object.keys(parts);
        const missing = keys.filter(key => ! isDone(key));
        const percent = Math.floor((keys.length - missing.length) / keys.length * 100);
        const donut = ring.querySelector('.donut');
        donut.style.setProperty('--p', percent);
        donut.style.setProperty('--ring', percent >= needed ? '#1B7F52' : '#F69872');
        donut.firstElementChild.textContent = `${percent}%`;
        ring.querySelector('p').textContent = percent === 100 ? 'Complete. A larger loan is open too.' : percent >= needed ? 'Enough for a loan' : `A loan needs ${needed}%`;
        ring.querySelector('ul').replaceChildren(...missing.map(key => {
            const item = document.createElement('li');
            const button = Object.assign(document.createElement('button'), { type: 'button', textContent: parts[key].label });
            button.prepend(Object.assign(document.createElement('i'), { className: 'ph ph-circle-dashed' }));
            button.addEventListener('click', () => show(placeOf(key)));
            item.append(button);

            return item;
        }));
        // The step itself says what it still lacks.
        const left = new Map();
        missing.forEach(key => { const panel = placeOf(key)?.closest('.section-card'); if (panel) { left.set(panel, (left.get(panel) ?? 0) + 1); } });
        form.querySelectorAll('.section-card').forEach(panel => {
            const note = left.has(panel) ? `${left.get(panel)} missing` : null;
            if ((panel.dataset.note ?? null) !== note) { note ? panel.dataset.note = note : delete panel.dataset.note; }
        });
    }

    function show(target) {
        const panel = target?.closest('.section-card');
        if (! panel) { return; }
        panel.dispatchEvent(new CustomEvent('step-open', { bubbles: true }));
        // The field itself may be hidden behind a nicer one.
        const face = target.offsetParent && ! target.classList.contains('sr-only') ? target : (target.parentElement.querySelector('button, input:not([type=hidden]):not(.sr-only)') ?? target);
        face.focus({ preventScroll: true });
        face.scrollIntoView({ block: 'center' });
    }

    let waiting = null;
    const later = () => { clearTimeout(waiting); waiting = setTimeout(draw, 120); };
    ['input', 'change', 'click', 'location-set'].forEach(name => form.addEventListener(name, later));
    draw();
    // Lists that Alpine fills have their choice a moment later.
    setTimeout(draw, 400);
}
