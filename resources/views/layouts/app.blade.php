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
<body class="bg-canvas {{ auth()->user()?->isAuditor() ? 'only-looks' : '' }}">
    <script>
        document.documentElement.classList.add('css-ready');
        // Inside the preview only the paper itself is shown.
        if (window !== window.top) { document.documentElement.classList.add('is-framed'); }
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

    @include('partials.result')

    @if($moneyAccounts->isNotEmpty())<script type="application/json" id="money-accounts">@json($moneyAccounts)</script>@endif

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
    </script>

    @if(session()->has('ask_code') || request()->routeIs('files.*'))@include('files._ask_code')@endif
    @stack('scripts')
</body>
</html>