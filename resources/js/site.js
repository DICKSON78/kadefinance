import '../css/site.css';
import glide from './site/glide';

// A phone, or a tablet held upright; the same rule as in site.css.
const narrow = matchMedia('(max-width: 739px), (max-width: 1100px) and (orientation: portrait)');
const isSmall = narrow.matches;
const all = (selector, root = document) => [...root.querySelectorAll(selector)];
const hold = (low, value, high) => Math.min(high, Math.max(low, value));
/** How far the reader is through a tall section, from 0 to 1. */
const through = box => hold(0, -box.getBoundingClientRect().top / Math.max(1, box.offsetHeight - innerHeight), 1);
const onScreen = (box, tell, options) => new IntersectionObserver(entries => entries.forEach(entry => tell(entry.isIntersecting, entry.target)), options).observe(box);
const watchers = [];
const ease = k => k * k * (3 - 2 * k);

glide();
all('[data-rest]').forEach(one => onScreen(one, seen => one.classList.toggle('is-moving', seen)));

/* ---------- Words that rise one after another ---------- */
all('[data-words], .story h1, .story h2').forEach(title => {
    title.innerHTML = title.textContent.trim().split(/\s+/).map((word, i) => `<span class="word"><span style="--w:${i}">${word.replace(/[&<>]/g, one => `&#${one.charCodeAt(0)};`)}</span></span>`).join(' ');
    title.matches('[data-words]') && onScreen(title, seen => seen && title.classList.add('is-seen'), { rootMargin: '0px 0px -12% 0px' });
});
all('[data-rise]').forEach(one => onScreen(one, seen => seen && one.classList.add('is-seen'), { rootMargin: '0px 0px -8% 0px' }));

/* ---------- One shilling, followed ---------- */
const story = document.querySelector('[data-story]');
if (story) {
    const scenes = all('[data-scene]', story);
    const lines = all('[data-line]', story);
    const totals = all('[data-total]', story);
    const last = scenes.length - 1;
    const films = all('[data-film]', story);
    const marks = all('[data-marks]', story);
    const rim = story.querySelector('[data-rim]');
    const video = story.querySelector('video');
    const box = story.firstElementChild;
    let shown = 0;
    let written = -1;
    let counting = 0;

    const count = goal => {
        const [from, start] = [shown, performance.now()];
        cancelAnimationFrame(counting);
        const tick = now => {
            const k = hold(0, (now - start) / 700, 1);
            shown = Math.round(from + (goal - from) * (1 - (1 - k) ** 3));
            totals.forEach(one => { one.textContent = shown.toLocaleString('en-US'); });
            if (k < 1) { counting = requestAnimationFrame(tick); }
        };
        counting = requestAnimationFrame(tick);
    };

    const dress = film => {
        const picture = film.querySelector('img[data-src]');
        if (picture) { picture.src = isSmall ? picture.dataset.srcSmall : picture.dataset.src; delete picture.dataset.src; }
    };
    // The pictures of the later scenes come one after another while the opening is read, so none is missing on a slow line.
    const fetchNext = () => {
        const film = films.find(one => one.querySelector('img[data-src]'));
        if (! film) { return; }
        const picture = film.querySelector('img');
        ['load', 'error'].forEach(end => picture.addEventListener(end, fetchNext, { once: true }));
        dress(film);
    };
    addEventListener('load', () => setTimeout(fetchNext, 600));

    // On a phone and an upright tablet the cards stand over the words. Each scene gets as many cards, and as large, as the
    // screen has room for, and what is left is shared between the space above and the space below.
    const fit = () => {
        const boards = marks.slice(1);
        const lay = (board, isFull, size) => { board.classList.toggle('is-full', isFull); board.style.setProperty('--size', size); return board.offsetHeight; };
        boards.forEach(board => { lay(board, false, 1); board.style.removeProperty('--down'); });
        if (! narrow.matches) { return; }
        const at = story.dataset.at;
        story.dataset.at = 1; // The passbook is away in the first scene, and its height counts.
        const words = story.querySelector('.story-words');
        const book = story.querySelector('.passbook');
        const style = getComputedStyle(words);
        const floor = words.clientHeight - parseFloat(style.paddingBottom) - (book.offsetHeight ? book.offsetHeight + parseFloat(style.rowGap) : 0);
        const sizes = innerWidth < 540 ? [1.08, 1, 0.94] : [1.5, 1.4, 1.3, 1.2, 1.1, 1, 0.92];
        const ways = innerHeight > 760 ? [...sizes.map(size => [true, size]), ...sizes.map(size => [false, size])] : [[false, 1], [false, 0.92], [false, 0.85]];
        boards.forEach((board, i) => {
            const room = floor - scenes[i + 1].offsetHeight - board.offsetTop - 24;
            const way = ways.find(([isFull, size]) => lay(board, isFull, size) <= room) ?? ways.at(-1);
            board.style.setProperty('--down', `${Math.max(0, (room - lay(board, ...way)) / 2).toFixed(0)}px`);
        });
        story.dataset.at = at;
    };
    fit();
    document.fonts?.ready.then(fit);
    let refit;
    addEventListener('resize', () => { clearTimeout(refit); refit = setTimeout(fit, 150); });
    const roll = on => {
        if (on) { video.src || (video.src = isSmall ? video.dataset.small : video.dataset.large); video.play().catch(() => {}); } else { video.pause(); }
    };
    onScreen(video.parentElement, seen => roll(seen && story.dataset.at < 2));

    watchers.push(() => {
        const place = through(story) * last;
        const now = Math.round(place);
        scenes.forEach((scene, i) => { scene.classList.toggle('is-on', i === now); scene.inert = i !== now; });

        // The next picture opens through a growing coin, and the cards change with it.
        const step = Math.min(last - 1, Math.floor(place));
        const k = ease(hold(0, (place - step - 0.32) / 0.56, 1));
        const [x, y] = narrow.matches ? [0.5, 0.29] : [0.71, 0.515];
        const radius = k * Math.hypot(Math.max(x, 1 - x) * box.clientWidth, Math.max(y, 1 - y) * box.clientHeight);
        films.forEach((film, i) => {
            film.style.visibility = i === step || (i === step + 1 && k > 0) ? 'visible' : 'hidden';
            film.style.clipPath = i === step + 1 && k < 1 ? `circle(${radius}px at ${x * 100}% ${y * 100}%)` : '';
            // A slow push in, for as long as the picture is up.
            film.firstElementChild.style.transform = `scale(${1.03 + hold(0, place - i + 0.7, 1.8) * 0.09})`;
            i <= place + 1.3 && dress(film);
        });
        rim.style.opacity = k > 0.001 ? hold(0, (box.clientWidth * 0.36 - radius) / 90, 1) : 0;
        rim.style.transform = `translate(${x * box.clientWidth}px,${y * box.clientHeight}px) scale(${radius / 500}) rotate(${place * 220}deg)`;
        box.style.setProperty('--shut', Math.sin(Math.PI * k).toFixed(3));
        marks.forEach((list, i) => {
            const d = place - i;
            list.classList.toggle('is-on', Math.abs(d) < 0.42);
            list.classList.toggle('is-past', d >= 0.42);
            list.style.setProperty('--go', hold(-1, d, 1).toFixed(3));
        });
        if (now !== written) {
            written = now;
            roll(now < 2);
            story.dataset.at = now;
            lines.forEach(line => line.classList.toggle('is-written', Number(line.dataset.line) <= now));
            count(lines.reduce((sum, line) => sum + (Number(line.dataset.line) <= now ? Number(line.dataset.amount) : 0), 0));
        }
    });
    if (matchMedia('(hover: hover)').matches) {
        box.addEventListener('pointermove', event => {
            const [x, y] = [event.clientX / innerWidth * 2 - 1, 1 - (event.clientY - box.getBoundingClientRect().top) / box.clientHeight * 2];
            box.style.setProperty('--px', x.toFixed(3));
            box.style.setProperty('--py', y.toFixed(3));
        });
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
        const middle = innerHeight * (narrow.matches ? 0.68 : 0.5);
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

/* ---------- Photos and functions slide past, each row its own way ---------- */
all('[data-reel]').forEach(reel => {
    const rows = all('[data-slide]', reel);
    watchers.push(() => {
        const box = reel.getBoundingClientRect();
        if (box.bottom < -200 || box.top > innerHeight + 200) { return; }
        const k = hold(0, (innerHeight - box.top) / (innerHeight + box.height), 1);
        rows.forEach((row, i) => {
            const room = Math.max(0, row.scrollWidth - innerWidth);
            const way = Number(row.dataset.slide) < 0 ? k : 1 - k;
            row.style.transform = `translate3d(${-room * (isSmall ? 0.2 + way * 0.45 : way)}px,0,0)`;
        });
    });
});

/* ---------- The coin with a photo in it rolls a little ---------- */
const turn = document.querySelector('[data-turn]');
turn && watchers.push(() => turn.style.setProperty('--turn', `${(turn.getBoundingClientRect().top * 0.12).toFixed(1)}deg`));

/* ---------- The page with all apps, and the certificates, stand up as they come into sight ---------- */
all('[data-lift]').forEach((lift) => {
    const place = lift.parentElement;
    watchers.push(() => {
        const top = place.getBoundingClientRect().top;
        lift.style.setProperty('--lift', 1 - ease(hold(0, (innerHeight - top) / (innerHeight * 0.75), 1)));
    });
});

/* ---------- The screens: a deck that is dealt while the reader scrolls ---------- */
const show = document.querySelector('[data-show]');
if (show) {
    const screens = all('[data-screen]', show);
    const items = all('[data-item]', show);
    watchers.push(() => {
        const box = show.getBoundingClientRect();
        if (box.bottom < -100 || box.top > innerHeight + 100) { return; }
        const raw = through(show) * (screens.length - 1);
        // Each screen lies still for a while before the next one comes.
        const place = Math.floor(raw) + ease(hold(0, (raw % 1 - 0.3) / 0.5, 1));
        screens.forEach((screen, i) => {
            const d = i - place;
            const back = Math.max(0, -d);
            const wait = hold(0, d, 1);
            screen.style.transform = `translate3d(${wait * 12}%,${wait * 118 - back * 5.5}%,${-back * 110}px) rotateX(${wait * -34}deg) rotateY(${isSmall ? 0 : -9 + wait * 20}deg) rotateZ(${wait * 7}deg)`;
            screen.style.opacity = d >= 1 ? 0 : hold(0, 3.2 - back, 1);
            screen.style.setProperty('--dim', hold(0, back * 0.32, 0.8));
        });
        const now = Math.round(place);
        items.forEach((item, i) => item.classList.toggle('is-on', i === now));
        show.style.setProperty('--done', raw / (screens.length - 1));
    });
}

/* ---------- The last picture: the sun goes down behind the words ---------- */
const end = document.querySelector('[data-last]');
end && watchers.push(() => end.style.setProperty('--near', hold(0, (innerHeight - end.getBoundingClientRect().top) / (innerHeight + end.offsetHeight * 0.4), 1).toFixed(3)));

/* ---------- How much of the page has been read ---------- */
const read = document.querySelector('[data-read]');
read && watchers.push(() => { read.style.transform = `scaleX(${scrollY / Math.max(1, document.documentElement.scrollHeight - innerHeight)})`; });

let waiting = false;
const look = () => { waiting = false; watchers.forEach(watch => watch()); };
const ask = () => { if (! waiting) { waiting = true; requestAnimationFrame(look); } };
addEventListener('scroll', ask, { passive: true });
addEventListener('resize', ask);
look();

const head = document.querySelector('[data-head]');
head && addEventListener('scroll', () => head.classList.toggle('is-down', scrollY > 24), { passive: true });
