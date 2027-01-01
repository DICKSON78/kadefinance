import pen from './pen';

// The room of an online meeting. Each browser sends picture and sound straight to every other one (WebRTC), locked on the
// way. The server only hands over the first letters with which two browsers find each other.
const FINDERS = [{ urls: ['stun:stun.cloudflare.com:3478', 'stun:stun.l.google.com:19302'] }];
const CAMERA = { width: { ideal: 640 }, height: { ideal: 360 }, frameRate: { ideal: 20, max: 24 }, facingMode: 'user' };
const SOUND = { echoCancellation: true, noiseSuppression: true, autoGainControl: true };
/** What somebody can show without speaking. Only these are taken from another browser. */
const FACES = { agree: '👍', clap: '👏', laugh: '😂', happy: '😊', love: '❤️', party: '🎉', wow: '😮', sad: '😢', disagree: '👎' };
const wait = (ms) => new Promise((done) => setTimeout(done, ms));

/** @param {{ enter: string, pulse: string, leave: string, out: string, notes: string, promise: string, writer: ?string, myId: number, withPicture: number, book: object, writerId: number, words: object }} about */
export default (about) => {
    // Kept outside of Alpine: a browser refuses to work with its own connections through a proxy.
    const links = new Map();
    const streams = new Map();
    let sound = null;
    let picture = null;
    let letters = [];
    let timers = [];
    let lock = null;
    let ear = null;

    // The words of the page, in the language of whoever reads it.
    const say = (text, fill = {}) => Object.entries(fill).reduce((words, [key, value]) => words.replace(`:${key}`, value), about.words[text] ?? text);
    const post = (url, body, method = 'POST') => fetch(url, {
        method, body: JSON.stringify(body),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
    });

    return {
        cameras: [], microphones: [], cameraId: '', microphoneId: '', level: 0, wasHeard: false, isOnline: navigator.onLine,
        step: 'door', problem: '', why: '', seat: null, others: [], mic: true, cam: true, share: false, hand: false, busy: false,
        tab: 'notes', chat: [], words: '', unread: 0, notes: about.book.minutes, tasks: about.book.tasks, writerId: about.writerId, saved: '', task: { what: '', person: '', due_on: '' }, isAdding: false, note: '', isFull: false, clock: '00:00',
        faces: FACES, isPlanning: false, isSaving: false, names: about.names, isFeeling: false, myFace: '', flying: [],

        async init() {
            window.addEventListener('pagehide', () => this.goOut());
            document.addEventListener('fullscreenchange', () => { this.isFull = Boolean(document.fullscreenElement); });
            ['online', 'offline'].forEach((name) => window.addEventListener(name, () => { this.isOnline = navigator.onLine; }));
            const looks = setInterval(() => (this.step === 'door' ? this.lookInside() : clearInterval(looks)), 10000);
            await this.openMic();
            await this.openCamera();
            await this.findDevices();
        },
        /** Who is inside, read again while somebody stands at the door. */
        async lookInside() {
            if (document.hidden) { return; }
            const page = await fetch(location.href, { headers: { Accept: 'text/html' } }).then((answer) => (answer.ok && ! answer.redirected ? answer.text() : '')).catch(() => '');
            const now = page && new DOMParser().parseFromString(page, 'text/html').getElementById('meetInside');
            if (now) { document.getElementById('meetInside').replaceChildren(...now.childNodes); }
        },

        // ---- what this device has ----
        async findDevices() {
            const all = await navigator.mediaDevices?.enumerateDevices().catch(() => []) ?? [];
            const of = (kind) => all.filter((one) => one.kind === kind && one.deviceId && one.label).map((one) => ({ id: one.deviceId, name: one.label.replace(/\s*\([\da-f]{4}:[\da-f]{4}\)$/i, '') }));
            this.cameras = of('videoinput');
            this.microphones = of('audioinput');
            this.cameraId = picture?.getSettings().deviceId ?? this.cameras[0]?.id ?? '';
            this.microphoneId = sound?.getSettings().deviceId ?? this.microphones[0]?.id ?? '';
        },
        async choose(thing) {
            this.problem = '';
            if (thing === 'camera') { await this.openCamera(); } else { sound?.stop(); this.mic = true; await this.openMic(); }
        },
        /** Bars that move with the voice, so that nobody finds out inside that they are not heard. */
        hearMyself() {
            this.hush();
            const Context = window.AudioContext ?? window.webkitAudioContext;
            if (this.step !== 'door' || ! sound || ! Context) { return; }
            const context = new Context();
            const meter = context.createAnalyser();
            meter.fftSize = 512;
            context.createMediaStreamSource(new MediaStream([sound])).connect(meter);
            const waves = new Uint8Array(meter.fftSize);
            const timer = setInterval(() => {
                if (context.state === 'suspended') { context.resume().catch(() => {}); }
                meter.getByteTimeDomainData(waves);
                const loud = Math.sqrt(waves.reduce((sum, wave) => sum + ((wave - 128) / 128) ** 2, 0) / waves.length);
                this.level = this.mic ? Math.min(1, loud * 7) : 0;
                if (this.level > 0.15) { this.wasHeard = true; }
            }, 90);
            ear = () => { clearInterval(timer); context.close().catch(() => {}); };
        },
        hush() { ear?.(); ear = null; this.level = 0; },

        // ---- camera, sound and screen ----
        async openMic() {
            try {
                sound = (await navigator.mediaDevices.getUserMedia({ audio: { ...SOUND, ...(this.microphoneId && { deviceId: this.microphoneId }) } })).getAudioTracks()[0];
                sound.enabled = this.mic;
                this.wasHeard = false;
                this.hearMyself();
                this.problem = '';
            } catch (error) {
                this.mic = false;
                this.problem = this.explain(error, 'microphone');
            }
        },
        async openCamera() {
            try {
                this.usePicture((await navigator.mediaDevices.getUserMedia({ video: { ...CAMERA, ...(this.cameraId && { deviceId: this.cameraId }) } })).getVideoTracks()[0]);
                this.cam = true;
            } catch (error) {
                this.cam = false;
                this.usePicture(null);
                this.problem ||= this.explain(error, 'camera');
            }
        },
        explain(error, thing) {
            if (! navigator.mediaDevices) { return say('This browser cannot hold a meeting. Use a new Chrome, Edge, Firefox or Safari.'); }
            return say(error?.name === 'NotAllowedError' ? 'The browser was not allowed to use the :thing. Press the lock beside the address, allow it, and press the button again. You can also join without it.'
                : 'No :thing was found, or another program uses it. You can join without it.', { thing: say(thing) });
        },
        usePicture(track) {
            if (picture && picture !== track) { picture.onended = null; picture.stop(); }
            picture = track;
            const mine = this.streamOf('me').picture;
            mine.getTracks().forEach((old) => mine.removeTrack(old));
            if (track) { mine.addTrack(track); }
            links.forEach((link) => link.video?.replaceTrack(track).then(() => this.measure(link)).catch(() => {}));
        },
        async toggleMic() {
            if (! sound || sound.readyState === 'ended') {
                this.mic = true;
                await this.openMic();
                links.forEach((link) => link.audio?.replaceTrack(sound).catch(() => {}));
            } else {
                this.mic = ! this.mic;
                sound.enabled = this.mic;
            }
            this.tell();
        },
        async toggleCam() {
            if (this.busy) { return; }
            this.busy = true;
            if (this.share) { await this.stopShare(false); }
            if (this.cam) {
                this.cam = false;
                this.usePicture(null);
            } else if (this.isCrowded()) {
                this.note = say('More than :count people are inside. Cameras rest so that everybody is heard well.', { count: about.withPicture });
            } else {
                this.problem = '';
                await this.openCamera();
                this.note = this.problem;
            }
            this.busy = false;
            this.tell();
        },
        canShare: Boolean(navigator.mediaDevices?.getDisplayMedia),
        async toggleShare() {
            if (this.share) { await this.stopShare(); return; }
            const who = this.others.find((one) => one.share);
            if (who) { this.note = say(':name shows a screen already. Ask them to stop first.', { name: who.name }); return; }
            try {
                const track = (await navigator.mediaDevices.getDisplayMedia({ video: { frameRate: { max: 10 } } })).getVideoTracks()[0];
                track.contentHint = 'detail';
                this.hadCam = this.cam;
                this.cam = false;
                this.share = true;
                this.usePicture(track);
                track.onended = () => this.stopShare();
                this.tell();
            } catch { /* They closed the window in which a screen is chosen. */ }
        },
        async stopShare(back = true) {
            this.share = false;
            this.usePicture(null);
            if (back && this.hadCam && ! this.isCrowded()) { await this.openCamera(); }
            this.tell();
        },

        // ---- coming in and going out ----
        async enter() {
            this.busy = true;
            const answer = await post(about.enter, {}).catch(() => null);
            this.busy = false;
            if (! answer?.ok) {
                this.problem = (await answer?.json().catch(() => null))?.message ?? say('There is no internet. Try again.');
                return;
            }
            this.seat = (await answer.json()).seat;
            this.step = 'room';
            this.began = Date.now();
            if (innerWidth > 1023) { this.openSide('notes'); } else { this.$nextTick(() => this.$refs.stage.scrollIntoView({ behavior: 'smooth', block: 'start' })); }
            timers.push(setInterval(() => this.listen(), 400));
            lock = await navigator.wakeLock?.request('screen').catch(() => null);
            this.round();
        },
        async round() {
            while (this.step === 'room') {
                const sending = letters.splice(0, 30);
                const answer = await post(about.pulse, { seat: this.seat, letters: sending, book: this.mark }).catch(() => null);
                if (this.step !== 'room') { return; }
                if (answer?.ok) {
                    const news = await answer.json();
                    if (news.status !== 'Live') { this.stop(say('The meeting has ended.')); return; }
                    this.follow(news);
                    this.meet(news.here);
                    for (const letter of news.letters) { await this.read(letter).catch(() => {}); }
                } else if (answer?.status === 409) {
                    this.stop(say('You joined this meeting from another window or device.')); return;
                } else if ([401, 403, 404, 419].includes(answer?.status)) {
                    this.stop(say('You are no longer in this meeting.')); return;
                } else {
                    letters.unshift(...sending); // No internet for a moment. Those already connected still hear each other.
                }
                const isLooking = this.others.some((one) => one.link === 'looking');
                await wait(letters.length ? 150 : (isLooking ? 1000 : (this.others.length > 12 ? 5000 : 3000)));
            }
        },
        goOut() {
            if (this.step !== 'room') { return; }
            const form = new FormData();
            form.append('_token', document.querySelector('meta[name="csrf-token"]').content);
            form.append('seat', this.seat);
            navigator.sendBeacon(about.leave, form);
            this.stop('');
        },
        stop(why) {
            this.step = 'gone';
            this.why = why;
            timers.forEach(clearInterval);
            [...links.keys()].forEach((seat) => this.cut(seat));
            this.others = [];
            sound?.stop();
            this.hush();
            this.usePicture(null);
            lock?.release?.().catch(() => {});
            if (document.fullscreenElement) { document.exitFullscreen().catch(() => {}); }
        },
        async copyLink() {
            const isCopied = await navigator.clipboard?.writeText(about.link).then(() => true).catch(() => false);
            this.note = isCopied ? say('The link is copied.') : about.link;
        },
        leave() {
            this.goOut();
            location.href = about.out;
        },

        // ---- finding each other ----
        meet(here) {
            const seats = here.map((one) => one.seat);
            this.others.filter((one) => ! seats.includes(one.seat)).forEach((one) => { this.cut(one.seat); streams.delete(one.seat); });
            this.others = this.others.filter((one) => seats.includes(one.seat));
            here.filter((one) => one.seat !== this.seat && ! this.others.some((known) => known.seat === one.seat)).forEach((one) => {
                this.streamOf(one.seat);
                this.others.push({ ...one, mic: true, cam: false, share: false, hand: false, face: '', speaks: false, link: 'looking', since: Date.now(), tries: 0 });
                if (this.calls(one.seat)) { this.call(one.seat); }
            });
            // Whoever calls tries again when nothing came of it.
            this.others.filter((one) => one.link !== 'there' && this.calls(one.seat) && Date.now() - one.since > (one.tries < 3 ? 14000 : 30000)).forEach((one) => this.call(one.seat));
            this.others.filter((one) => one.link === 'looking' && Date.now() - one.since > 45000).forEach((one) => { one.link = 'lost'; });
            if (this.isCrowded() && this.cam) {
                this.cam = false;
                this.usePicture(null);
                this.note = say('More than :count people are inside. Cameras rest so that everybody is heard well.', { count: about.withPicture });
                this.tell();
            }
        },
        /** Of two browsers the one with the higher seat calls, so that they never talk over each other. */
        calls(seat) { return this.seat > seat; },
        isCrowded() { return this.others.length + 1 > about.withPicture; },
        one(seat) { return this.others.find((one) => one.seat === seat); },
        streamOf(seat) {
            if (! streams.has(seat)) { streams.set(seat, { picture: new MediaStream(), sound: new MediaStream() }); }
            return streams.get(seat);
        },
        open(seat, turn) {
            this.cut(seat);
            const line = new RTCPeerConnection({ iceServers: FINDERS });
            const link = { line, turn, talk: line.createDataChannel('talk', { negotiated: true, id: 0 }) };
            links.set(seat, link);
            line.ontrack = ({ track }) => {
                const into = this.streamOf(seat)[track.kind === 'audio' ? 'sound' : 'picture'];
                into.getTracks().forEach((old) => into.removeTrack(old));
                into.addTrack(track);
            };
            line.onconnectionstatechange = () => {
                const one = this.one(seat);
                if (! one || links.get(seat) !== link) { return; }
                if (line.connectionState === 'connected') {
                    one.link = 'there';
                    one.tries = 0;
                    links.forEach((each) => this.measure(each));
                } else if (line.connectionState === 'failed') {
                    one.link = 'looking';
                    one.since = Date.now();
                    if (this.calls(seat) && one.tries < 3) { this.call(seat); }
                }
            };
            link.talk.onopen = () => this.tell(link);
            link.talk.onmessage = ({ data }) => this.hear(seat, data);
            return link;
        },
        async call(seat) {
            const one = this.one(seat);
            if (one.link !== 'looking') { one.link = 'looking'; }
            one.since = Date.now();
            one.tries += 1;
            const link = this.open(seat, `${this.seat}-${one.tries}-${Date.now()}`);
            link.audio = link.line.addTransceiver(sound ?? 'audio', { direction: 'sendrecv' }).sender;
            link.video = link.line.addTransceiver(picture ?? 'video', { direction: 'sendrecv' }).sender;
            await link.line.setLocalDescription(await link.line.createOffer());
            await this.write(seat, link, 'offer');
        },
        async read({ from, body }) {
            if (! this.one(from)) { return; }
            const letter = JSON.parse(body);
            if (letter.type === 'offer' && ! this.calls(from)) {
                const link = this.open(from, letter.turn);
                await link.line.setRemoteDescription({ type: 'offer', sdp: letter.sdp });
                for (const way of link.line.getTransceivers()) {
                    const kind = way.receiver.track.kind;
                    way.direction = 'sendrecv';
                    link[kind] = way.sender;
                    await way.sender.replaceTrack(kind === 'audio' ? sound : picture);
                }
                await link.line.setLocalDescription(await link.line.createAnswer());
                // Not waited for, so that the letters of others are read meanwhile.
                this.write(from, link, 'answer');
            } else if (letter.type === 'answer' && links.get(from)?.turn === letter.turn && links.get(from).line.signalingState === 'have-local-offer') {
                await links.get(from).line.setRemoteDescription({ type: 'answer', sdp: letter.sdp });
            }
        },
        /** One letter with every way in, rather than many small ones: kinder to a shared server. */
        async write(seat, link, type) {
            await Promise.race([wait(2500), new Promise((done) => {
                if (link.line.iceGatheringState === 'complete') { done(); }
                link.line.addEventListener('icegatheringstatechange', () => link.line.iceGatheringState === 'complete' && done());
            })]);
            if (links.get(seat) === link) { letters.push({ to: seat, body: JSON.stringify({ type, turn: link.turn, sdp: link.line.localDescription.sdp.replace(/useinbandfec=1(?!;usedtx)/g, 'useinbandfec=1;usedtx=1') }) }); }
        },
        cut(seat) {
            const link = links.get(seat);
            links.delete(seat);
            if (link) { link.line.onconnectionstatechange = null; link.line.close(); }
        },
        /** The more there are, the smaller each picture that leaves here. */
        async measure(link) {
            const many = this.others.length;
            this.measureSound(link);
            const wish = link.video?.getParameters();
            if (! wish?.encodings?.length) { return; }
            wish.encodings[0].maxBitrate = this.share ? 700000 : (many < 2 ? 700000 : (many < 4 ? 350000 : 200000));
            await link.video.setParameters(wish).catch(() => {});
        },

        /** In a large room the sound takes less, so that a phone can send it to everybody. */
        async measureSound(link) {
            const wish = link.audio?.getParameters();
            if (! wish?.encodings?.length) { return; }
            wish.encodings[0].maxBitrate = this.others.length > 6 ? 18000 : 32000;
            await link.audio.setParameters(wish).catch(() => {});
        },

        // ---- what is said beside the sound ----
        say(word, link = null) {
            const text = JSON.stringify(word);
            (link ? [link] : [...links.values()]).filter((each) => each.talk.readyState === 'open').forEach((each) => each.talk.send(text));
        },
        tell(link = null) { this.say({ is: 'state', mic: this.mic, cam: this.cam, share: this.share, hand: this.hand }, link); },
        hear(seat, text) {
            const one = this.one(seat);
            let word = null;
            try { word = JSON.parse(text); } catch { return; }
            if (! one || ! word) { return; }
            if (word.is === 'state') {
                if (word.hand && ! one.hand) { this.note = say(':name raised a hand.', { name: one.name }); }
                ['mic', 'cam', 'share', 'hand'].forEach((key) => { one[key] = Boolean(word[key]); });
            } else if (word.is === 'face') {
                this.fly(word.face, one.name, one);
            } else if (word.is === 'chat') {
                this.keep(one.name, String(word.text).slice(0, 1000), false);
            } else if (word.is === 'quiet' && one.isHost && this.mic && sound) {
                this.mic = false;
                sound.enabled = false;
                this.note = say('The host muted everybody. Press the microphone when you speak.');
                this.tell();
            }
        },
        keep(name, text, isMine) {
            this.chat.push({ name, text, isMine, at: new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }) });
            if (this.tab !== 'chat') { this.unread += 1; }
            this.$nextTick(() => { this.$refs.chat.scrollTop = this.$refs.chat.scrollHeight; });
        },
        send() {
            const text = this.words.trim().slice(0, 1000);
            if (! text) { return; }
            this.say({ is: 'chat', text });
            this.keep(say('You'), text, true);
            this.words = '';
        },
        raise() { this.hand = ! this.hand; this.tell(); },
        feel(face) {
            if (Date.now() - (this.felt ?? 0) < 300) { return; }
            this.felt = Date.now();
            this.say({ is: 'face', face });
            this.fly(face, say('You'));
        },
        /** The face rises over the room with the name of whoever sent it, and rests on their picture for a moment. */
        fly(face, name, one = null) {
            if (! Object.hasOwn(FACES, face) || this.flying.length > 24) { return; }
            const id = this.flown = (this.flown ?? 0) + 1;
            this.flying.push({ id, name, icon: FACES[face], left: 4 + Math.random() * 30 });
            setTimeout(() => { this.flying = this.flying.filter((each) => each.id !== id); }, 3600);
            const rest = (value) => { if (one) { const now = this.one(one.seat); if (now) { now.face = value; } } else { this.myFace = value; } };
            rest(FACES[face]);
            const key = one?.seat ?? 'me';
            this.resting ??= {};
            clearTimeout(this.resting[key]);
            this.resting[key] = setTimeout(() => rest(''), 4500);
        },
        quiet() { this.say({ is: 'quiet' }); this.note = say('Everybody is muted. Each one can speak again with a press.'); },
        listen() {
            const passed = Math.floor((Date.now() - this.began) / 1000);
            this.clock = [passed >= 3600 ? Math.floor(passed / 3600) : null, Math.floor(passed / 60) % 60, passed % 60].filter((part) => part !== null).map((part) => String(part).padStart(2, '0')).join(':');
            links.forEach((link, seat) => {
                const one = this.one(seat);
                const level = link.line.getReceivers().find((each) => each.track.kind === 'audio')?.getSynchronizationSources?.()[0]?.audioLevel ?? 0;
                const speaks = level > 0.02 && one?.mic;
                if (one && one.speaks !== speaks) { one.speaks = speaks; }
            });
        },

        // ---- the page ----
        show(seat, element, kind = 'picture') {
            element.srcObject = this.streamOf(seat)[kind];
            element.play?.().catch(() => {});
        },
        isInside(id) { return this.step === 'room' && (id === about.myId || this.others.some((one) => one.id === id)); },
        isShowing() { return this.share || this.others.some((one) => one.share); },
        fill() { this.isFull ? document.exitFullscreen() : this.$refs.stage.requestFullscreen?.(); },
        async save() {
            clearTimeout(this.later);
            this.saved = say('Saving…');
            this.isSaving = true;
            const sent = this.notes;
            const answer = await post(about.notes, { minutes: sent }, 'PUT').catch(() => null);
            this.isSaving = false;
            if (answer?.ok) {
                this.saved = this.notes === sent ? say('Saved. Everybody inside sees it.') : this.saved;
            } else if (answer?.status === 403) {
                this.saved = say('Somebody else writes now.');
            } else {
                this.saved = say('Not saved yet. Trying again…');
                this.later = setTimeout(() => this.save(), 5000);
            }
        },
        // What is pressed above the minutes; each change is saved a moment later.
        ...pen(say, function (words) {
            this.notes = words;
            clearTimeout(this.later);
            this.later = setTimeout(() => this.save(), 900);
        }),
        /** The minutes line by line for those who read, each told by what it begins with. */
        lines() {
            return this.notes.split('\n').map((text) => {
                const kind = Object.keys(about.marks).find((key) => about.marks[key].some((word) => text.startsWith(`${word}:`)));
                if (kind) { const end = text.indexOf(':'); return { is: kind, mark: text.slice(0, end), text: text.slice(end + 1).trim() }; }
                return text.startsWith('- ') ? { is: 'list', mark: '', text: text.slice(2) } : { is: '', mark: '', text };
            });
        },
        /** Everybody reads the minutes while they are written. Whoever writes keeps their own words. */
        follow(news) {
            const wrote = this.writes();
            if (news.writer !== this.writerId) {
                this.writerId = news.writer;
                if (this.writes()) { this.note = say('You write the minutes now.'); this.openSide('notes'); }
            }
            if (! news.book) { return; }
            this.mark = news.book.mark;
            this.tasks = news.book.tasks;
            if (! wrote || ! this.writes()) { this.notes = news.book.minutes; }
        },
        writes() { return this.writerId === about.myId; },
        openSide(tab) {
            this.tab = tab;
            if (tab === 'chat') { this.unread = 0; }
            this.$nextTick(() => {
                const side = this.$refs.side;
                if (side.getBoundingClientRect().top > innerHeight - 160) { side.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                if (tab === 'notes' && this.writes()) { this.$refs.notes?.focus({ preventScroll: true }); }
            });
        },
        async give(id) {
            const answer = await post(about.writer.replace('/0', `/${id}`), {}, 'PUT').catch(() => null);
            if (! answer?.ok) { this.note = say('There is no internet. Try again.'); return; }
            if (this.writes()) { clearTimeout(this.later); }
            this.writerId = id;
        },
        async promise() {
            this.isAdding = true;
            const answer = await post(about.promise, this.task).catch(() => null);
            this.isAdding = false;
            if (! answer?.ok) { this.note = (await answer?.json().catch(() => null))?.message ?? say('There is no internet. Try again.'); return; }
            const who = this.$refs.who.selectedOptions[0].text;
            this.tasks.push({ what: this.task.what, who, due: this.task.due_on.split('-').reverse().join('/') });
            this.task = { what: '', person: '', due_on: '' };
            this.isPlanning = false;
        },
    };
};
