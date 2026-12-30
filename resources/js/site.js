import '../css/site.css';
import coins from './site/coins';

const isStill = matchMedia('(prefers-reduced-motion: reduce)').matches;
const all = (selector, root = document) => [...root.querySelectorAll(selector)];
const hold = (low, value, high) => Math.min(high, Math.max(low, value));
/** How far the reader is through a tall section, from 0 to 1. */
const through = box => hold(0, -box.getBoundingClientRect().top / Math.max(1, box.offsetHeight - innerHeight), 1);
const onScreen = (box, tell, options) => new IntersectionObserver(entries => entries.forEach(entry => tell(entry.isIntersecting, entry.target)), options).observe(box);
const watchers = [];

/* ---------- One shilling, followed ---------- */
const story = document.querySelector('[data-story]');
if (story) {
    const scenes = all('[data-scene]', story);
    const lines = all('[data-line]', story);
    const totals = all('[data-total]', story);
    const canvas = story.querySelector('canvas');
    const stage = coins(canvas, isStill);
    const last = scenes.length - 1;
    let shown = 0;
    let written = -1;
    let counting = 0;

    const count = goal => {
        const [from, start] = [shown, performance.now()];
        cancelAnimationFrame(counting);
        const tick = now => {
            const k = isStill ? 1 : hold(0, (now - start) / 700, 1);
            shown = Math.round(from + (goal - from) * (1 - (1 - k) ** 3));
            totals.forEach(one => { one.textContent = shown.toLocaleString('en-US'); });
            if (k < 1) { counting = requestAnimationFrame(tick); }
        };
        counting = requestAnimationFrame(tick);
    };

    watchers.push(() => {
        const place = through(story) * last;
        const now = Math.round(place);
        stage?.go(place);
        scenes.forEach((scene, i) => { scene.classList.toggle('is-on', i === now); scene.inert = i !== now; });
        if (now !== written) {
            written = now;
            story.dataset.at = now;
            lines.forEach(line => line.classList.toggle('is-written', Number(line.dataset.line) <= now));
            count(lines.reduce((sum, line) => sum + (Number(line.dataset.line) <= now ? Number(line.dataset.amount) : 0), 0));
        }
    });
    onScreen(canvas, seen => stage?.play(seen && ! document.hidden));
    document.addEventListener('visibilitychange', () => stage?.play(! document.hidden && story.getBoundingClientRect().bottom > 0));
    if (matchMedia('(hover: hover)').matches) {
        const box = canvas.parentElement;
        box.addEventListener('pointermove', event => stage?.point(event.clientX / innerWidth * 2 - 1, 1 - (event.clientY - box.getBoundingClientRect().top) / box.clientHeight * 2));
        box.addEventListener('pointerleave', () => stage?.point(9, 9));
    }
}

/* ---------- One working day: the sky and the clock follow the reader ---------- */
const day = document.querySelector('[data-day]');
if (day) {
    const hours = all('[data-minute]', day);
    const minutes = hours.map(one => Number(one.dataset.minute));
    const clock = day.querySelector('[data-clock]');
    const sun = day.querySelector('[data-sun]');
    // Minute of the day, the colour at the top of the sky, the colour at the bottom.
    const skies = [[480, [252, 224, 205], [255, 243, 232]], [660, [190, 222, 243], [236, 246, 252]], [900, [198, 224, 240], [250, 240, 224]], [1040, [246, 152, 114], [253, 214, 170]], [1230, [52, 58, 108], [96, 84, 128]], [1500, [12, 30, 34], [27, 58, 57]]];
    const mix = (a, b, k) => a.map((one, i) => one + (b[i] - one) * k);
    const brightness = color => color.map(one => (one / 255) ** 2.2).reduce((sum, one, i) => sum + one * [0.2126, 0.7152, 0.0722][i], 0);

    watchers.push(() => {
        // On a phone the clock stands above the words, so the middle is that of the room below it.
        const middle = innerHeight * (innerWidth <= 860 ? 0.68 : 0.5);
        const spots = hours.map(one => { const box = one.getBoundingClientRect(); return box.top + box.height / 2; });
        let at = spots.findIndex(spot => spot > middle);
        at = at === -1 ? spots.length : at;
        const minute = at === 0 ? minutes[0] : at === spots.length ? minutes.at(-1) : minutes[at - 1] + (minutes[at] - minutes[at - 1]) * (middle - spots[at - 1]) / (spots[at] - spots[at - 1]);
        const near = spots.reduce((best, spot, i) => Math.abs(spot - middle) < Math.abs(spots[best] - middle) ? i : best, 0);
        hours.forEach((one, i) => one.classList.toggle('is-now', i === near));

        const shown = Math.round(minute / 5) * 5 % 1440;
        clock.textContent = `${String(Math.floor(shown / 60)).padStart(2, '0')}:${String(shown % 60).padStart(2, '0')}`;
        const next = Math.max(1, skies.findIndex(sky => sky[0] >= minute));
        const k = hold(0, (minute - skies[next - 1][0]) / (skies[next][0] - skies[next - 1][0]), 1);
        const [top, bottom] = [1, 2].map(part => mix(skies[next - 1][part], skies[next][part], k));
        day.style.setProperty('--top', `rgb(${top.map(Math.round)})`);
        day.style.setProperty('--bottom', `rgb(${bottom.map(Math.round)})`);
        day.classList.toggle('is-dark', brightness(mix(top, bottom, 0.5)) < 0.19);

        // Up in the east, down in the west, and a pale one after dark.
        const isNight = minute > 1140;
        const way = isNight ? hold(0, (minute - 1140) / 480, 1) : hold(0, (minute - 400) / 740, 1);
        const angle = Math.PI * (1 - way);
        sun.style.transform = `translate(${Math.cos(angle) * 42}cqw, ${-Math.sin(angle) * 34}cqh)`;
        sun.classList.toggle('is-moon', isNight);
    });
}

/* ---------- The screen that stands up ---------- */
const desk = document.querySelector('[data-desk]');
if (desk && ! isStill) {
    watchers.push(() => desk.style.setProperty('--up', hold(0, (innerHeight - desk.getBoundingClientRect().top) / (innerHeight * 0.85), 1).toFixed(3)));
}

let waiting = false;
const look = () => { waiting = false; watchers.forEach(watch => watch()); };
const ask = () => { if (! waiting) { waiting = true; requestAnimationFrame(look); } };
addEventListener('scroll', ask, { passive: true });
addEventListener('resize', ask);
look();

const head = document.querySelector('[data-head]');
head && addEventListener('scroll', () => head.classList.toggle('is-down', scrollY > 24), { passive: true });
