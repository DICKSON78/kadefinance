<!DOCTYPE html>
<html translate="no" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>@yield('title', 'FedhaDesk')</title>

    <!-- Fonts -->
    <link rel="icon" type="image/svg+xml" href="/images/mark.svg">
    @include('partials.app-head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css" integrity="sha384-6p9AefaqUhEVheRlj1mpAkbngHXy9mbYMrIdcIt4Jlc9lOLIablJq3bBsLOjGwZ7" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css" integrity="sha384-pPVoXE8ft+zxKtxIDDI7SfTK6y95NHm4qa+hKEg/hs8VkjW5IP+9/dGOPCbDpUPl" crossorigin="anonymous">

    <!-- Vite -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        /* Prevent FOUC */
        html { visibility: hidden; opacity: 0; }
        html.css-ready { visibility: visible; opacity: 1; transition: opacity 0.15s ease; }

        @media print { html { visibility: visible !important; opacity: 1 !important; } }
        .print-header { display: none; }
    </style>
</head>
<body class="bg-canvas">
    <script>
        document.documentElement.classList.add('css-ready');
    </script>

    @include('partials.header')

    <div class="@unless(View::hasSection('launcher')) has-sidebar @endunless">
        @unless(View::hasSection('launcher'))
            <div class="sidebar-overlay" id="sidebar-overlay" onclick="toggleSidebar(false)"></div>
            @include('partials.sidebar')
        @endunless

        <div class="main-content @if(View::hasSection('launcher')) main-content-launcher @endif">
            @includeWhen(View::hasSection('launcher'), 'partials.launcher-backdrop')
            <!-- Flash toasts -->
            <div class="toast-container" id="toast-container"></div>

            <!-- Page Content -->
            <main class="content-wrapper">
                @include('partials.print-head')
                @include('partials.trial-banner')

                @if($errors->any())
                    <div class="notice notice-danger" style="display:block">
                        <div class="flex items-center gap-3 mb-1">
                            <span class="mark mark-warning" aria-hidden="true"><i class="ph-fill ph-warning"></i></span>
                            <span class="text-sm font-semibold" style="color:#b91c1c;">Please fix the following errors:</span>
                        </div>
                        <ul class="list-disc ml-8 text-sm" style="color:#b91c1c;">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    <div id="kf-confirm-modal" class="modal-overlay hidden" role="alertdialog" aria-modal="true" aria-labelledby="kf-confirm-title" aria-describedby="kf-confirm-message">
        <div class="modal-content modal-ask">
            <button type="button" class="modal-close" id="kf-confirm-close" aria-label="Close"><i class="ph ph-x"></i></button>
            <span class="mark" id="kf-confirm-mark" aria-hidden="true"><i></i></span>
            <h3 id="kf-confirm-title">Confirm action</h3>
            <p id="kf-confirm-message"></p>
            <div class="modal-ask-buttons">
                <button type="button" id="kf-confirm-cancel" class="kade-btn kade-btn-outline"><i class="ph ph-x"></i> Cancel</button>
                <button type="button" id="kf-confirm-ok" class="kade-btn kade-btn-danger">Confirm</button>
            </div>
        </div>
    </div>

    {{-- What became of the last action. --}}
    <div id="kf-result-modal" class="modal-overlay hidden" role="alertdialog" aria-modal="true" aria-labelledby="kf-result-title" aria-describedby="kf-result-message">
        <div class="modal-content modal-ask">
            <span class="mark" id="kf-result-mark" aria-hidden="true"><i></i></span>
            <h3 id="kf-result-title"></h3>
            <p id="kf-result-message"></p>
            <div class="modal-ask-buttons"><button type="button" id="kf-result-ok" class="kade-btn kade-btn-primary">OK</button></div>
            <span class="modal-ask-time" id="kf-result-time" aria-hidden="true"></span>
        </div>
    </div>

    @include('partials.table-marks')

    <script>
        function toggleSidebar(open) {
            const sidebar = document.querySelector('.sidebar');
            const overlay = document.getElementById('sidebar-overlay');
            sidebar.classList.toggle('open', open);
            overlay.classList.toggle('active', open);
        }

        // Modal helpers
        function openModal(id) {
            const el = document.getElementById(id);
            if (el) el.classList.remove('hidden');
        }
        function closeModal(id) {
            const el = document.getElementById(id);
            if (el) el.classList.add('hidden');
        }
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') document.querySelectorAll('.modal-overlay:not(.hidden)').forEach(m => {
                if (m._kfResolve) { m._kfResolve(false); m._kfResolve = null; }
                m.classList.add('hidden');
            });
        });
        document.addEventListener('click', (e) => {
            const overlay = e.target.closest('.modal-overlay');
            if (overlay && e.target === overlay) {
                if (overlay._kfResolve) { overlay._kfResolve(false); overlay._kfResolve = null; }
                overlay.classList.add('hidden');
            }
        });

// The marks that move: a tick for what is done, a cross for what failed or was called off, and one for each kind of question.
        const KF_MARKS = { success: 'ph-seal-check', error: 'ph-x-circle', cancel: 'ph-x-circle', delete: 'ph-trash', warning: 'ph-warning', question: 'ph-question', info: 'ph-info' };
        function kfMark(place, kind) {
            const icon = document.createElement('i');
            icon.className = 'ph-fill ' + (KF_MARKS[kind] || KF_MARKS.info);
            place.className = 'mark mark-' + kind;
            place.replaceChildren(icon); // A new one, so that it moves each time.
        }

// KF confirmation modal (replaces native confirm/alert)
        function kfKind(message) {
            if (/^(are you sure you want to )?(delete|remove)\b/i.test(message)) return 'delete';
            return /^(agree|approve|ask|bring|claim|confirm this transfer|did you|free|has the|is the|issue|let the|mark|post|record|run|save|send|start)\b/i.test(message) ? 'question' : 'warning';
        }
        function kfConfirm({ title = 'Confirm action', message = '', confirmText = 'Confirm', tone = 'danger', kind = null } = {}) {
            return new Promise((resolve) => {
                const modal = document.getElementById('kf-confirm-modal');
                if (!modal) return resolve(true);
                kind = kind || (tone === 'danger' ? kfKind(message) : 'info');
                modal.querySelector('#kf-confirm-title').textContent = title;
                modal.querySelector('#kf-confirm-message').textContent = message;
                kfMark(modal.querySelector('#kf-confirm-mark'), kind);
                const ok = modal.querySelector('#kf-confirm-ok');
                ok.textContent = confirmText;
                ok.className = 'kade-btn ' + (['delete', 'warning'].includes(kind) ? 'kade-btn-danger' : 'kade-btn-primary');
                modal.querySelector('#kf-confirm-cancel').style.display = tone === 'danger' ? '' : 'none';
                modal._kfResolve = resolve;
                openModal('kf-confirm-modal');
                modal.querySelector(tone === 'danger' ? '#kf-confirm-cancel' : '#kf-confirm-ok').focus();
            });
        }
        function kfAlert(message) {
            return kfConfirm({ title: 'Notice', message, confirmText: 'OK', tone: 'primary' });
        }
        function kfAnswer(answer) {
            const modal = document.getElementById('kf-confirm-modal');
            if (modal._kfResolve) { modal._kfResolve(answer); modal._kfResolve = null; }
            closeModal('kf-confirm-modal');
        }
        ['cancel', 'close'].forEach((name) => document.getElementById('kf-confirm-' + name).addEventListener('click', () => kfAnswer(false)));
        document.getElementById('kf-confirm-ok').addEventListener('click', () => kfAnswer(true));

// The result of an action. Good news leaves by itself; a problem stays until it is read.
        let kfResultTimer = null;
        function kfResultClose() { clearTimeout(kfResultTimer); closeModal('kf-result-modal'); }
        function showResult(message, kind = 'success') {
            const stay = { success: 2600 + message.length * 25, cancel: 1500 }[kind] || 0;
            kfMark(document.getElementById('kf-result-mark'), kind);
            document.getElementById('kf-result-title').textContent = { success: 'Done', error: 'It did not work', cancel: 'Cancelled', warning: 'Please check' }[kind] || 'Notice';
            document.getElementById('kf-result-message').textContent = message;
            const time = document.getElementById('kf-result-time');
            time.style.animation = 'none'; void time.offsetWidth;
            time.style.animation = stay ? `markTime ${stay}ms linear forwards` : 'none';
            time.hidden = ! stay;
            clearTimeout(kfResultTimer);
            openModal('kf-result-modal');
            document.getElementById('kf-result-ok').focus({ preventScroll: true });
            if (stay) kfResultTimer = setTimeout(kfResultClose, stay);
        }
        document.getElementById('kf-result-ok').addEventListener('click', kfResultClose);
        document.addEventListener('click', (e) => {
            const el = e.target.closest('[data-confirm]');
            if (!el) return;
            if (el.dataset.kfConfirmed === '1') { delete el.dataset.kfConfirmed; return; }
            e.preventDefault();
            e.stopPropagation();
            kfConfirm({ message: el.dataset.confirm }).then(ok => {
                if (!ok) return showResult('Nothing was changed.', 'cancel');
                el.dataset.kfConfirmed = '1';
                const form = el.closest('form');
                if (form) { form.requestSubmit ? form.requestSubmit() : form.submit(); }
                else if (el.tagName === 'A') { el.click(); }
            });
        });

// Toast notifications (ROC pattern)
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = 'toast toast-' + type;
            toast.innerHTML = `
                <div class="toast-icon"><span class="mark"></span></div>
                <div class="toast-msg"></div>
                <button class="toast-close" onclick="this.closest('.toast').remove()"><i class="ph ph-x"></i></button>`;
            kfMark(toast.querySelector('.mark'), type);
            toast.querySelector('.toast-msg').textContent = message;
            container.appendChild(toast);
            requestAnimationFrame(() => toast.classList.add('show'));
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 350);
            }, 4500);
        }
        @if($errors->isEmpty() && ($told = collect(['error' => 'error', 'success' => 'success', 'status' => 'success', 'info' => 'info'])->first(fn ($kind, $key) => session($key))))
            showResult({{ Js::from((string) (session('error') ?? session('success') ?? session('status') ?? session('info'))) }}, '{{ $told }}');
        @endif
    </script>

    @stack('scripts')
</body>
</html>