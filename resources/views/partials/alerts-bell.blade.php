<div class="relative" x-data="alertsBell" @support-news.window="load()" @open-alerts.window="open = true" @keydown.escape="open = false">
    <button type="button" class="header-link" title="Notifications" @click="open = !open"
            :aria-label="badge ? 'Notifications, ' + badge + ' need you' : 'Notifications'" :aria-expanded="open">
        <span class="header-icon-btn header-icon-amber relative"><i class="ph ph-bell"></i><span class="alert-count" x-show="badge" x-text="badge > 99 ? '99+' : badge" x-cloak></span></span>
    </button>
    <div class="alert-panel" x-show="open" @click.outside="open = false" x-cloak>
        <div class="flex items-center justify-between gap-2 px-4 py-3">
            <h2 class="font-semibold">Notifications</h2>
            <div class="flex items-center gap-3 text-sm">
                <button type="button" class="text-[#4E5186] hover:underline" x-show="unread" @click="readAll()">Mark all read</button>
                <button type="button" class="text-gray-600 hover:text-gray-900" @click="toggleSound()" :aria-pressed="sound" :title="sound ? 'Sound is on' : 'Sound is off'" aria-label="Notification sound">
                    <i class="ph" :class="sound ? 'ph-speaker-high' : 'ph-speaker-slash'"></i>
                </button>
            </div>
        </div>
        <div class="alert-list max-h-96 overflow-y-auto divide-y divide-[#E9EBF4] border-y border-[#E9EBF4]">
            <p class="alert-part" x-show="waiting.length">Waiting for you</p>
            <template x-for="item in waiting" :key="item.title + item.url">
                <a :href="item.url" class="alert-row unread" :class="{ 'is-late': item.late }">
                    <i class="ph" :class="item.icon"></i>
                    <span class="flex-1 min-w-0"><b x-text="item.title"></b><span x-text="item.body"></span></span>
                    <i class="ph ph-caret-right"></i>
                </a>
            </template>
            <p class="alert-part" x-show="alerts.length">Recent</p>
            <template x-for="alert in alerts" :key="alert.id">
                <a :href="alert.url" class="alert-row" :class="{ unread: !alert.read }">
                    <i class="ph" :class="alert.icon"></i>
                    <span class="flex-1 min-w-0"><b x-text="alert.title"></b><span x-text="alert.body"></span></span>
                    <time x-text="alert.time"></time>
                </a>
            </template>
            <p class="px-4 py-8 text-center text-sm text-gray-500" x-show="!alerts.length && !waiting.length">Nothing yet.</p>
        </div>
        <a href="{{ route('alerts.index') }}" class="block px-4 py-3 text-center text-sm font-medium text-[#4E5186] hover:underline">See all notifications</a>
    </div>
</div>
<script>
    document.addEventListener('alpine:init', () => Alpine.data('alertsBell', () => ({
        open: false, badge: 0, unread: 0, waiting: [], alerts: [],
        sound: localStorage.getItem('kade-alert-sound') !== 'off',
        seenKey: 'kade-alert-seen-{{ auth()->id() }}',
        audio: null, soundDue: false, active: Date.now(),

        init() {
            // Browsers keep sound off until the person first touches the page.
            ['pointerdown', 'keydown'].forEach(type => document.addEventListener(type, () => {
                const idle = this.isIdle();
                this.active = Date.now();
                if (idle) this.load();
                if (this.soundDue) this.play();
            }, true));
            this.load(true);
            setInterval(() => this.isIdle() || this.load(), 30000);
        },

        // Asking the server renews the session, so an unattended screen must stop asking.
        isIdle() { return Date.now() - this.active > {{ (int) config('session.lifetime') }} * 60000; },

        // Opening a page that a notification leads to is reading it, so the first round says where we are.
        async load(isNewPage = false) {
            try {
                const response = await fetch('{{ route('alerts.feed') }}?here=' + Number(Date.now() - this.active < 300000) + (isNewPage ? '&at=' + encodeURIComponent(location.pathname + location.search) : ''), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!response.ok) return;
                const feed = await response.json();
                this.badge = feed.badge;
                this.unread = feed.unread;
                this.waiting = feed.waiting;
                this.alerts = feed.alerts;
                window.dispatchEvent(new CustomEvent('support-feed', { detail: feed.support }));
                this.announce(feed.newest);
            } catch (e) { /* offline: the next round tries again */ }
        },

        // The newest alert is remembered in the browser, so it rings once across tabs and pages.
        announce(newest) {
            const seen = JSON.parse(localStorage.getItem(this.seenKey) || 'null');
            localStorage.setItem(this.seenKey, JSON.stringify(newest ? { id: newest.id, at: newest.at } : { id: null, at: 0 }));
            if (!seen || !newest || newest.read || newest.id === seen.id || newest.at < seen.at) return;
            showToast(newest.title + ': ' + newest.body, 'info');
            this.play();
        },

        async play() {
            if (!this.sound) return;
            this.soundDue = true;
            this.audio ??= new AudioContext();
            this.audio.resume().then(() => {
                if (!this.soundDue) return;
                this.soundDue = false;
                [[880, 0], [1318.5, .16]].forEach(([pitch, delay]) => {
                    const at = this.audio.currentTime + delay, tone = this.audio.createOscillator(), volume = this.audio.createGain();
                    tone.frequency.value = pitch;
                    volume.gain.setValueAtTime(.0001, at);
                    volume.gain.exponentialRampToValueAtTime(.25, at + .02);
                    volume.gain.exponentialRampToValueAtTime(.0001, at + .5);
                    tone.connect(volume).connect(this.audio.destination);
                    tone.start(at);
                    tone.stop(at + .55);
                });
            });
        },

        toggleSound() {
            this.sound = !this.sound;
            localStorage.setItem('kade-alert-sound', this.sound ? 'on' : 'off');
            this.soundDue = false;
            if (this.sound) this.play();
        },

        async readAll() {
            const response = await fetch('{{ route('alerts.read') }}', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
            if (response.ok) this.load();
        },
    })));
</script>
