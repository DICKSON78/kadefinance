<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>@yield('title', 'KADEFinance')</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Lora:ital,wght@0,400;0,700;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <!-- Vite -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        /* Prevent FOUC */
        html { visibility: hidden; opacity: 0; }
        html.css-ready { visibility: visible; opacity: 1; transition: opacity 0.15s ease; }

        /* Print: only table/card content, no nav */
        @media print {
            .sidebar, .sidebar-overlay, .app-header, .topbar, .no-print { display: none !important; }
            .main-content { margin-left: 0 !important; width: 100% !important; }
            .content-wrapper { padding: 0 !important; }
            .card { box-shadow: none !important; border: 1px solid #ddd !important; break-inside: avoid; }
            table { font-size: 11px !important; }
            body { background: #fff !important; }
            html { visibility: visible !important; opacity: 1 !important; }
            .print-header { display: block !important; }
        }
        .print-header { display: none; }
    </style>
</head>
<body class="bg-canvas">
    <script>
        document.documentElement.classList.add('css-ready');
    </script>

    <div class="flex min-h-screen">
        <!-- Sidebar Overlay -->
        <div class="sidebar-overlay" id="sidebar-overlay" onclick="toggleSidebar(false)"></div>

        <!-- Sidebar -->
        @include('partials.sidebar')

        <!-- Main Content -->
        <div class="main-content">
            <!-- Header -->
            @include('partials.header')

            <!-- Flash toasts -->
            <div class="toast-container" id="toast-container"></div>

            <!-- Page Content -->
            <main class="content-wrapper">
                @include('partials.trial-banner')

                @if($errors->any())
                    <div class="card mb-6 px-5 py-4" style="border-color:#fecaca; background:#fef2f2;">
                        <div class="flex items-center gap-3 mb-1">
                            <i class="fas fa-exclamation-triangle" style="color:#dc2626;"></i>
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

    <div id="kf-confirm-modal" class="modal-overlay hidden" role="dialog" aria-modal="true">
        <div class="modal-content">
            <div class="modal-content-header">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="section-icon"><i class="fas" id="kf-confirm-icon"></i></div>
                    <div class="min-w-0">
                        <h3 id="kf-confirm-title">Confirm action</h3>
                    </div>
                </div>
                <button type="button" class="modal-close" onclick="closeModal('kf-confirm-modal')" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <p id="kf-confirm-message" class="text-gray-600 leading-relaxed"></p>
            </div>
            <div class="modal-footer">
                <button type="button" id="kf-confirm-cancel" class="kade-btn kade-btn-outline"><i class="fas fa-times"></i> Cancel</button>
                <button type="button" id="kf-confirm-ok" class="kade-btn kade-btn-danger"><i class="fas fa-check"></i> Confirm</button>
            </div>
        </div>
    </div>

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
        function kfConfirm({ title = 'Confirm action', message = '', confirmText = 'Confirm', tone = 'danger' } = {}) {
            return new Promise((resolve) => {
                const modal = document.getElementById('kf-confirm-modal');
                if (!modal) return resolve(true);
                modal.querySelector('#kf-confirm-title').textContent = title;
                modal.querySelector('#kf-confirm-message').textContent = message;
                modal.querySelector('#kf-confirm-icon').className = tone === 'danger' ? 'fas fa-triangle-exclamation' : 'fas fa-circle-check';
                const ok = modal.querySelector('#kf-confirm-ok');
                ok.textContent = confirmText;
                ok.className = 'kade-btn ' + (tone === 'danger' ? 'kade-btn-danger' : 'kade-btn-primary');
                modal.querySelector('#kf-confirm-cancel').style.display = tone === 'danger' ? '' : 'none';
                modal._kfResolve = resolve;
                openModal('kf-confirm-modal');
            });
        }
        function kfAlert(message) {
            return kfConfirm({ title: 'Notice', message, confirmText: 'OK', tone: 'primary' });
        }
        document.getElementById('kf-confirm-cancel').addEventListener('click', () => {
            const modal = document.getElementById('kf-confirm-modal');
            if (modal._kfResolve) { modal._kfResolve(false); modal._kfResolve = null; }
            closeModal('kf-confirm-modal');
        });
        document.getElementById('kf-confirm-ok').addEventListener('click', () => {
            const modal = document.getElementById('kf-confirm-modal');
            if (modal._kfResolve) { modal._kfResolve(true); modal._kfResolve = null; }
            closeModal('kf-confirm-modal');
        });
        document.addEventListener('click', (e) => {
            const el = e.target.closest('[data-confirm]');
            if (!el) return;
            if (el.dataset.kfConfirmed === '1') { delete el.dataset.kfConfirmed; return; }
            e.preventDefault();
            e.stopPropagation();
            kfConfirm({ message: el.dataset.confirm }).then(ok => {
                if (!ok) return;
                el.dataset.kfConfirmed = '1';
                const form = el.closest('form');
                if (form) { form.requestSubmit ? form.requestSubmit() : form.submit(); }
                else if (el.tagName === 'A') { el.click(); }
            });
        });

// Toast notifications (ROC pattern)
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            const icons = { success: 'fa-check-circle', error: 'fa-exclamation-circle', warning: 'fa-triangle-exclamation', info: 'fa-circle-info' };
            const toast = document.createElement('div');
            toast.className = 'toast toast-' + type;
            toast.innerHTML = `
                <div class="toast-icon"><i class="fas ${icons[type] || icons.info}"></i></div>
                <div class="toast-msg"></div>
                <button class="toast-close" onclick="this.closest('.toast').remove()"><i class="fas fa-times"></i></button>`;
            toast.querySelector('.toast-msg').textContent = message;
            container.appendChild(toast);
            requestAnimationFrame(() => toast.classList.add('show'));
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 350);
            }, 4500);
        }
        @if(session('success'))
            showToast('{{ addslashes(session('success')) }}', 'success');
        @endif
        @if(session('error'))
            showToast('{{ addslashes(session('error')) }}', 'error');
        @endif
        @if(session('status'))
            showToast('{{ addslashes(session('status')) }}', 'success');
        @endif
    </script>

    <script>
        // Sidebar collapsible groups
        document.querySelectorAll('.sidebar-group-label').forEach(label => {
            label.addEventListener('click', () => {
                const items = label.nextElementSibling;
                const collapsed = items.classList.toggle('collapsed');
                label.classList.toggle('collapsed', collapsed);
            });
        });

        // Auto-expand active group
        (function() {
            const active = document.querySelector('.sidebar-link.active');
            if (active) {
                const group = active.closest('.sidebar-group-items');
                if (group) {
                    group.classList.remove('collapsed');
                    const label = group.previousElementSibling;
                    if (label && label.classList.contains('sidebar-group-label')) {
                        label.classList.remove('collapsed');
                    }
                }
            }
        })();
    </script>

    @stack('scripts')
</body>
</html>