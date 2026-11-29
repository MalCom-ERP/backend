<!DOCTYPE html>
<html lang="fr" class="h-full bg-slate-50">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="icon" type="image/svg+xml" href="{{ asset('img/icone_droite.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
    <title>@yield('title', 'Console') · MalCom SuperAdmin</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                        mono: ['"JetBrains Mono"', 'monospace'],
                    },
                    colors: {
                        brand: {
                            50: '#eef2ff', 100: '#e0e7ff', 200: '#c7d2fe', 300: '#a5b4fc', 400: '#818cf8',
                            500: '#6366f1', 600: '#4f46e5', 700: '#4338ca', 800: '#3730a3', 900: '#312e81'
                        }
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; -webkit-font-smoothing: antialiased; }
        .app-shell { height: 100vh; height: 100dvh; }

        /* ---------- Composants communs ---------- */
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 1rem; box-shadow: 0 1px 2px rgba(15,23,42,.04); }
        .card-pad { padding: 1rem; }
        @media (min-width: 640px) { .card-pad { padding: 1.25rem; } }

        .btn { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; min-height: 2.5rem;
               padding: .5rem 1rem; border-radius: .75rem; font-weight: 700; font-size: .8125rem; line-height: 1;
               cursor: pointer; transition: background-color .15s, transform .05s; border: 1px solid transparent; white-space: nowrap; }
        .btn:active { transform: scale(.98); }
        .btn-primary { background: #4f46e5; color: #fff; } .btn-primary:hover { background: #4338ca; }
        .btn-success { background: #059669; color: #fff; } .btn-success:hover { background: #047857; }
        .btn-ghost { background: #fff; color: #334155; border-color: #cbd5e1; } .btn-ghost:hover { background: #f1f5f9; }
        .btn-danger { background: #e11d48; color: #fff; } .btn-danger:hover { background: #be123c; }
        .btn-soft-danger { background: #fff1f2; color: #be123c; } .btn-soft-danger:hover { background: #ffe4e6; }
        .btn-sm { min-height: 2.25rem; padding: .375rem .75rem; font-size: .75rem; }

        .field { display: block; width: 100%; min-height: 2.75rem; padding: .5rem .875rem; border: 1px solid #cbd5e1;
                 border-radius: .75rem; background: #fff; font-size: .875rem; font-weight: 600; color: #0f172a; }
        .field:focus { outline: 2px solid #6366f1; outline-offset: 0; border-color: #6366f1; }
        .label { display: block; margin-bottom: .375rem; font-size: .6875rem; font-weight: 800; letter-spacing: .08em;
                 text-transform: uppercase; color: #64748b; }

        .badge { display: inline-flex; align-items: center; gap: .3rem; padding: .2rem .625rem; border-radius: 999px;
                 font-size: .6875rem; font-weight: 800; white-space: nowrap; }
        .tone-emerald { background: #d1fae5; color: #047857; } .tone-amber { background: #fef3c7; color: #b45309; }
        .tone-rose { background: #ffe4e6; color: #be123c; } .tone-slate { background: #e2e8f0; color: #475569; }
        .tone-violet { background: #ede9fe; color: #6d28d9; } .tone-indigo { background: #e0e7ff; color: #4338ca; }

        .nav-link { display: flex; align-items: center; gap: .75rem; padding: .75rem 1rem; border-radius: .75rem;
                    font-weight: 700; font-size: .875rem; color: #94a3b8; min-height: 2.75rem; }
        .nav-link:hover { background: rgba(255,255,255,.07); color: #fff; }
        .nav-link.active { background: #4f46e5; color: #fff; }

        /* ---------- Tableau responsive (carte empilée sur petit conteneur) ---------- */
        .table-wrapper { container-type: inline-size; overflow-x: auto; max-inline-size: 100%; }
        .rtable { width: 100%; border-collapse: collapse; text-align: left; }
        .rtable thead th { padding: .75rem 1rem; font-size: .6875rem; font-weight: 800; text-transform: uppercase;
                           letter-spacing: .08em; color: #64748b; background: #f8fafc; border-bottom: 1px solid #e2e8f0; white-space: nowrap; }
        .rtable tbody td, .rtable tbody th { padding: .875rem 1rem; border-bottom: 1px solid #f1f5f9; font-size: .875rem; vertical-align: middle; }
        .rtable tbody th { font-weight: 700; text-align: left; color: #0f172a; }
        .rtable tbody tr:last-child > * { border-bottom: 0; }
        @container (width < 680px) {
            .rtable, .rtable thead, .rtable tbody, .rtable tr, .rtable th, .rtable td { display: block; }
            .rtable thead { display: none; }
            .rtable tbody tr { margin: .75rem; border: 1px solid #e2e8f0; border-radius: .875rem; overflow: hidden; background: #fff; }
            .rtable tbody th { background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
            .rtable tbody td { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .625rem 1rem; }
            .rtable tbody td[data-label]::before { content: attr(data-label); font-size: .6875rem; font-weight: 800;
                text-transform: uppercase; letter-spacing: .06em; color: #94a3b8; flex-shrink: 0; }
            .rtable tbody td.cell-actions { justify-content: flex-end; flex-wrap: wrap; }
        }

        /* ---------- Dialogues natifs ---------- */
        dialog.modal { border: 0; border-radius: 1.25rem; padding: 0; width: min(32rem, calc(100vw - 1.5rem));
                       max-height: calc(100dvh - 1.5rem); box-shadow: 0 25px 60px -12px rgba(15,23,42,.45); color: #0f172a; }
        dialog.modal::backdrop { background: rgba(15,23,42,.6); backdrop-filter: blur(4px); overflow: hidden; overscroll-behavior: contain; }
        dialog.modal:modal { overscroll-behavior: contain; }
        dialog.modal[open] { display: flex; flex-direction: column; }
        .modal-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1rem 1.25rem; border-bottom: 1px solid #e2e8f0; }
        .modal-body { padding: 1.25rem; overflow-y: auto; }
        .modal-foot { display: flex; justify-content: flex-end; flex-wrap: wrap; gap: .5rem; padding: 1rem 1.25rem; border-top: 1px solid #e2e8f0; background: #f8fafc; }

        .no-scrollbar::-webkit-scrollbar { display: none; }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; animation: none !important; } }
    </style>
</head>

<body class="h-full bg-slate-50 text-slate-900">
    <div class="app-shell flex overflow-hidden">
        <!-- Fond du menu mobile -->
        <div id="sidebar-backdrop" class="fixed inset-0 z-40 hidden bg-slate-950/60 lg:hidden" onclick="toggleSidebar(false)"></div>

        <!-- Menu latéral -->
        <aside id="sidebar" aria-label="Navigation principale"
            class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] -translate-x-full flex-col bg-slate-950 transition-transform duration-200 lg:static lg:translate-x-0">
            <div class="flex items-center gap-3 border-b border-white/10 px-5 py-5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-white p-2">
                    <img src="{{ asset('img/icone_droite.svg') }}" alt="" class="h-full w-full object-contain">
                </div>
                <div class="min-w-0">
                    <div class="text-lg font-extrabold leading-none text-white">MalCom</div>
                    <div class="mt-1 text-[10px] font-bold uppercase tracking-widest text-slate-400">SuperAdmin</div>
                </div>
                <button type="button" onclick="toggleSidebar(false)" aria-label="Fermer le menu"
                    class="ml-auto flex h-9 w-9 items-center justify-center rounded-lg bg-white/10 text-slate-300 lg:hidden">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
                <a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <i class="bi bi-grid-1x2-fill text-lg"></i><span>Vue d'ensemble</span>
                </a>
                <a href="{{ route('admin.boutiques.index') }}" class="nav-link {{ request()->routeIs('admin.boutiques.*') ? 'active' : '' }}">
                    <i class="bi bi-diagram-3-fill text-lg"></i><span>Réseau de boutiques</span>
                </a>
                <a href="{{ route('admin.licences.index') }}" class="nav-link {{ request()->routeIs('admin.licences.*') ? 'active' : '' }}">
                    <i class="bi bi-key-fill text-lg"></i><span>Licences</span>
                </a>
                <a href="{{ route('admin.admins.index') }}" class="nav-link {{ request()->routeIs('admin.admins.*') ? 'active' : '' }}">
                    <i class="bi bi-people-fill text-lg"></i><span>Comptes &amp; quotas</span>
                </a>
                <a href="{{ route('admin.backups.index') }}" class="nav-link {{ request()->routeIs('admin.backups.*') ? 'active' : '' }}">
                    <i class="bi bi-database-fill-down text-lg"></i><span>Sauvegardes</span>
                </a>
            </nav>

            <div class="border-t border-white/10 p-3">
                <div class="mb-3 flex items-center gap-3 px-2">
                    <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-600 text-sm font-extrabold text-white">
                        {{ strtoupper(substr(auth()->user()->name ?? 'A', 0, 1)) }}
                    </div>
                    <div class="min-w-0">
                        <div class="truncate text-sm font-bold text-white">{{ auth()->user()->name }}</div>
                        <div class="truncate text-[11px] text-slate-400">{{ auth()->user()->email }}</div>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn w-full bg-rose-500/10 text-rose-300 hover:bg-rose-500 hover:text-white">
                        <i class="bi bi-box-arrow-right"></i> Déconnexion
                    </button>
                </form>
            </div>
        </aside>

        <!-- Zone principale -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex h-14 flex-shrink-0 items-center gap-3 border-b border-slate-200 bg-white px-4 lg:hidden">
                <button type="button" id="sidebar-open" onclick="toggleSidebar(true)" aria-label="Ouvrir le menu" aria-expanded="false" aria-controls="sidebar"
                    class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 text-slate-700">
                    <i class="bi bi-list text-2xl"></i>
                </button>
                <span class="truncate text-sm font-extrabold">@yield('title', 'Console')</span>
            </header>

            <main class="flex-1 overflow-y-auto px-4 py-5 sm:px-6 lg:px-8 lg:py-8">
                <div class="mx-auto w-full max-w-6xl">
                    @if (session('success'))
                        <div role="status" class="mb-5 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">
                            <i class="bi bi-check-circle-fill mt-0.5 text-emerald-600"></i><span>{{ session('success') }}</span>
                        </div>
                    @endif

                    @if (isset($errors) && $errors->any())
                        <div role="alert" class="mb-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-800">
                            <div class="mb-1 flex items-center gap-2"><i class="bi bi-exclamation-triangle-fill text-rose-600"></i> Action impossible</div>
                            <ul class="list-inside list-disc space-y-0.5 text-xs">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @yield('content')
                </div>
            </main>
        </div>
    </div>

    <!-- Confirmation générique (dialog natif) -->
    <dialog id="confirm-dialog" class="modal" aria-labelledby="confirm-title" closedby="any">
        <div class="modal-head">
            <h1 id="confirm-title" class="text-base font-extrabold">Confirmer</h1>
            <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
        </div>
        <div class="modal-body"><p id="confirm-message" class="text-sm text-slate-600">Voulez-vous continuer ?</p></div>
        <form method="dialog" class="modal-foot">
            <button class="btn btn-ghost" value="cancel" autofocus>Annuler</button>
            <button class="btn btn-danger" value="confirm" id="confirm-ok">Confirmer</button>
        </form>
    </dialog>

    <script>
        /* Menu mobile */
        function toggleSidebar(open) {
            const sidebar = document.getElementById('sidebar');
            const backdrop = document.getElementById('sidebar-backdrop');
            const btn = document.getElementById('sidebar-open');
            sidebar.classList.toggle('-translate-x-full', !open);
            backdrop.classList.toggle('hidden', !open);
            if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        document.addEventListener('keydown', e => { if (e.key === 'Escape') toggleSidebar(false); });

        /* Dialogues natifs : ouverture via data-open="id" */
        document.addEventListener('click', e => {
            const opener = e.target.closest('[data-open]');
            if (opener) {
                const dlg = document.getElementById(opener.dataset.open);
                if (dlg) {
                    // Pré-remplissage éventuel : data-fill-xxx -> input[name=xxx] / [data-fill=xxx]
                    for (const [k, v] of Object.entries(opener.dataset)) {
                        if (k.startsWith('fill')) {
                            const key = k.slice(4).replace(/^./, c => c.toLowerCase());
                            dlg.querySelectorAll(`[data-fill="${key}"]`).forEach(n => {
                                if ('value' in n && n.tagName !== 'SPAN') n.value = v; else n.textContent = v;
                            });
                        }
                    }
                    if (opener.dataset.action) { const f = dlg.querySelector('form[data-dynamic-action]'); if (f) f.action = opener.dataset.action; }
                    dlg.showModal();
                }
            }
        });

        /* Repli clic extérieur si closedby n'est pas supporté (Safari) */
        if (!('closedBy' in HTMLDialogElement.prototype)) {
            document.querySelectorAll('dialog[closedby="any"], dialog.modal').forEach(dialog => {
                const outside = (e) => { const r = dialog.getBoundingClientRect();
                    return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom; };
                let pressedOutside = false;
                dialog.addEventListener('pointerdown', e => { pressedOutside = outside(e); });
                dialog.addEventListener('pointerup', e => { if (pressedOutside && outside(e)) dialog.close(); });
            });
        }

        /* Confirmation avant soumission : onsubmit="return confirmSubmit(event, 'Titre', 'Message')" */
        function confirmSubmit(event, title, message, okLabel) {
            event.preventDefault();
            const form = event.target.closest('form');
            const dlg = document.getElementById('confirm-dialog');
            document.getElementById('confirm-title').textContent = title || 'Confirmer';
            document.getElementById('confirm-message').textContent = message || 'Voulez-vous continuer ?';
            document.getElementById('confirm-ok').textContent = okLabel || 'Confirmer';
            dlg.returnValue = '';
            dlg.addEventListener('close', function handler() {
                dlg.removeEventListener('close', handler);
                if (dlg.returnValue === 'confirm') form.submit();
                dlg.returnValue = '';
            });
            dlg.showModal();
            return false;
        }
        window.triggerDeleteConfirm = (e, t, m) => confirmSubmit(e, t, m, 'Supprimer');

        /* Copier dans le presse-papiers */
        function copyText(text, btn) {
            navigator.clipboard?.writeText(text).then(() => {
                if (!btn) return; const old = btn.innerHTML; btn.innerHTML = '<i class="bi bi-check2"></i> Copié';
                setTimeout(() => btn.innerHTML = old, 1800);
            });
        }
    </script>
</body>

</html>
