<!DOCTYPE html>
<html lang="fr" class="h-full bg-slate-50">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
    <meta name="googlebot" content="noindex, nofollow, noarchive, nosnippet">
    <link rel="icon" type="image/svg+xml" href="{{ asset('img/icone_droite.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
    <title>@yield('title', 'Console') · MalCom SuperAdmin</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700&display=swap" rel="stylesheet">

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
        body {
            font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;
            -webkit-font-smoothing: antialiased;
            background: #f4f6fb;
            color: #0f172a;
        }
        .app-shell { height: 100vh; height: 100dvh; }

        /* ---------- Surfaces & Cards ---------- */
        .card {
            background: #ffffff;
            border: 1px solid rgba(226, 232, 240, 0.9);
            border-radius: 1rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04), 0 8px 24px -16px rgba(15, 23, 42, 0.08);
        }
        .card-pad { padding: 1rem; }
        @media (min-width: 640px) { .card-pad { padding: 1.25rem; } }

        .kpi-card {
            background: #ffffff;
            border: 1px solid rgba(226, 232, 240, 0.95);
            border-radius: 1rem;
            padding: 1.125rem 1.25rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .kpi-card:hover {
            border-color: #cbd5e1;
            box-shadow: 0 8px 20px -12px rgba(15, 23, 42, 0.12);
        }

        /* ---------- Boutons ---------- */
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
            min-height: 2.5rem; padding: .5rem 1rem; border-radius: .75rem;
            font-weight: 700; font-size: .8125rem; line-height: 1;
            cursor: pointer; transition: all .15s ease;
            border: 1px solid transparent; white-space: nowrap; text-decoration: none;
        }
        .btn:active { transform: scale(.98); }
        .btn-primary { background: #4f46e5; color: #fff; box-shadow: 0 4px 12px -4px rgba(79, 70, 229, .45); }
        .btn-primary:hover { background: #4338ca; }
        .btn-supervise {
            background: linear-gradient(135deg, #0f172a 0%, #312e81 100%);
            color: #fff;
            border-color: rgba(99, 102, 241, .35);
            box-shadow: 0 4px 12px -4px rgba(15, 23, 42, .45);
        }
        .btn-supervise:hover {
            background: linear-gradient(135deg, #1e293b 0%, #4338ca 100%);
        }
        .btn-success { background: #059669; color: #fff; }
        .btn-success:hover { background: #047857; }
        .btn-ghost { background: #fff; color: #334155; border-color: #cbd5e1; }
        .btn-ghost:hover { background: #f8fafc; border-color: #94a3b8; }
        .btn-danger { background: #e11d48; color: #fff; }
        .btn-danger:hover { background: #be123c; }
        .btn-soft-danger { background: #fff1f2; color: #be123c; border-color: #ffe4e6; }
        .btn-soft-danger:hover { background: #ffe4e6; }
        .btn-sm { min-height: 2.125rem; padding: .375rem .75rem; font-size: .75rem; border-radius: .625rem; }

        /* ---------- Champs & Labels ---------- */
        .field {
            display: block; width: 100%; min-height: 2.625rem; padding: .5rem .875rem;
            border: 1px solid #cbd5e1; border-radius: .75rem; background: #fff;
            font-size: .875rem; font-weight: 600; color: #0f172a; transition: border-color .15s, box-shadow .15s;
        }
        .field:focus { outline: 0; border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(99, 102, 241, .16); }
        .label {
            display: block; margin-bottom: .375rem; font-size: .6875rem;
            font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #64748b;
        }

        /* ---------- Badges ---------- */
        .badge {
            display: inline-flex; align-items: center; gap: .3rem;
            padding: .22rem .625rem; border-radius: 999px;
            font-size: .6875rem; font-weight: 800; white-space: nowrap;
        }
        .tone-emerald { background: #d1fae5; color: #047857; }
        .tone-amber { background: #fef3c7; color: #b45309; }
        .tone-rose { background: #ffe4e6; color: #be123c; }
        .tone-slate { background: #e2e8f0; color: #475569; }
        .tone-violet { background: #ede9fe; color: #6d28d9; }
        .tone-indigo { background: #e0e7ff; color: #4338ca; }

        /* ---------- Sidebar ---------- */
        .nav-section {
            padding: .75rem .75rem .25rem;
            font-size: .625rem; font-weight: 800; letter-spacing: .12em;
            text-transform: uppercase; color: #64748b;
        }
        .nav-link {
            display: flex; align-items: center; gap: .75rem;
            padding: .65rem .875rem; border-radius: .75rem;
            font-weight: 600; font-size: .84rem; color: #94a3b8;
            min-height: 2.625rem; transition: background-color .15s, color .15s;
        }
        .nav-link:hover { background: rgba(255, 255, 255, .07); color: #f8fafc; }
        .nav-link.active {
            background: linear-gradient(90deg, #4f46e5 0%, #6366f1 100%);
            color: #fff;
            font-weight: 700;
            box-shadow: 0 6px 16px -6px rgba(99, 102, 241, .65);
        }

        /* ---------- Tableau responsive (@container) ---------- */
        .table-wrapper { container-type: inline-size; overflow-x: auto; max-inline-size: 100%; }
        .rtable { width: 100%; border-collapse: collapse; text-align: left; }
        .rtable thead th {
            padding: .75rem 1.125rem; font-size: .6875rem; font-weight: 800; text-transform: uppercase;
            letter-spacing: .08em; color: #64748b; background: #f8fafc; border-bottom: 1px solid #e2e8f0; white-space: nowrap;
        }
        .rtable tbody td, .rtable tbody th {
            padding: .875rem 1.125rem; border-bottom: 1px solid #f1f5f9; font-size: .875rem; vertical-align: middle;
        }
        .rtable tbody tr:hover > * { background: #fafbff; }
        .rtable tbody th { font-weight: 700; text-align: left; color: #0f172a; }
        .rtable tbody tr:last-child > * { border-bottom: 0; }
        @container (width < 680px) {
            .rtable, .rtable thead, .rtable tbody, .rtable tr, .rtable th, .rtable td { display: block; }
            .rtable thead { display: none; }
            .rtable tbody tr {
                margin: .75rem; border: 1px solid #e2e8f0; border-radius: .875rem;
                overflow: hidden; background: #fff;
            }
            .rtable tbody th { background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
            .rtable tbody td {
                display: flex; align-items: center; justify-content: space-between;
                gap: 1rem; padding: .625rem 1rem;
            }
            .rtable tbody td[data-label]::before {
                content: attr(data-label); font-size: .6875rem; font-weight: 800;
                text-transform: uppercase; letter-spacing: .06em; color: #94a3b8; flex-shrink: 0;
            }
            .rtable tbody td.cell-actions { justify-content: flex-end; flex-wrap: wrap; }
        }

        /* ---------- Dialogues natifs ---------- */
        dialog.modal {
            border: 0; border-radius: 1.25rem; padding: 0;
            width: min(34rem, calc(100vw - 1.5rem)); max-height: calc(100dvh - 1.5rem);
            box-shadow: 0 25px 60px -12px rgba(15, 23, 42, .45); color: #0f172a;
        }
        dialog.modal-lg { width: min(48rem, calc(100vw - 1.5rem)); }
        dialog.modal::backdrop { background: rgba(15, 23, 42, .62); backdrop-filter: blur(4px); overflow: hidden; overscroll-behavior: contain; }
        dialog.modal:modal { overscroll-behavior: contain; }
        dialog.modal[open] { display: flex; flex-direction: column; }
        .modal-head {
            display: flex; align-items: center; justify-content: space-between; gap: 1rem;
            padding: 1rem 1.25rem; border-bottom: 1px solid #e2e8f0;
        }
        .modal-body { padding: 1.25rem; overflow-y: auto; }
        .modal-foot {
            display: flex; justify-content: flex-end; flex-wrap: wrap; gap: .5rem;
            padding: 1rem 1.25rem; border-top: 1px solid #e2e8f0; background: #f8fafc;
        }

        .no-scrollbar::-webkit-scrollbar { display: none; }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; animation: none !important; } }

        /* ---------- n8n Studio Canvas & Thème Sombre/Clair ---------- */
        :root {
            --n8n-bg: #f4f5f8;
            --n8n-sidebar: #ffffff;
            --n8n-dot: rgba(100, 116, 139, 0.22);
            --n8n-surface: #ffffff;
            --n8n-surface-2: #f8fafc;
            --n8n-border: rgba(203, 213, 225, 0.9);
            --n8n-text: #0f172a;
            --n8n-muted: #64748b;
            --n8n-accent: #ff6d5a;
            --n8n-track: #e2e8f0;
        }
        html.n8n-dark {
            --n8n-bg: #111319;
            --n8n-sidebar: #151821;
            --n8n-dot: rgba(148, 163, 184, 0.16);
            --n8n-surface: #1b1e28;
            --n8n-surface-2: #222633;
            --n8n-border: #2e3446;
            --n8n-text: #f1f5f9;
            --n8n-muted: #94a3b8;
            --n8n-accent: #ff6d5a;
            --n8n-track: #2a3040;
            color-scheme: dark;
        }
        #sidebar {
            background: var(--n8n-sidebar) !important;
            border-right: 1px solid var(--n8n-border) !important;
            color: var(--n8n-text) !important;
        }
        #sidebar .n8n-sidebar-sep { border-color: var(--n8n-border) !important; }
        #sidebar .n8n-sidebar-footer { background: var(--n8n-sidebar) !important; border-color: var(--n8n-border) !important; }
        #sidebar .n8n-sidebar-brand-logo {
            background: var(--n8n-surface-2) !important;
            border: 1px solid var(--n8n-border);
        }
        #sidebar .n8n-sidebar-brand-text { color: var(--n8n-text) !important; }
        #sidebar .n8n-sidebar-sub { color: var(--n8n-muted) !important; }
        #sidebar .nav-section { color: var(--n8n-muted) !important; opacity: 0.8; }
        #sidebar .nav-link { color: var(--n8n-muted); }
        #sidebar .nav-link:hover {
            background: rgba(255, 109, 90, 0.08);
            color: var(--n8n-text);
        }
        #sidebar .nav-link.active {
            background: linear-gradient(90deg, rgba(255, 109, 90, 0.18) 0%, rgba(234, 75, 113, 0.08) 100%) !important;
            color: var(--n8n-accent) !important;
            border: 1px solid rgba(255, 109, 90, 0.35) !important;
        }
        #sidebar .n8n-sidebar-supervise {
            background: var(--n8n-surface-2) !important;
            border-color: var(--n8n-border) !important;
            color: var(--n8n-text) !important;
        }
        #sidebar .n8n-sidebar-supervise:hover {
            border-color: #ff6d5a !important;
        }
        #sidebar .n8n-sidebar-avatar {
            background: linear-gradient(135deg, #ff6d5a 0%, #ea4b71 100%) !important;
            color: #ffffff !important;
        }
        body {
            background-color: var(--n8n-bg);
            background-image: radial-gradient(var(--n8n-dot) 1.15px, transparent 1.15px);
            background-size: 22px 22px;
            color: var(--n8n-text);
        }
        .n8n-title { color: var(--n8n-text) !important; }
        .n8n-muted { color: var(--n8n-muted) !important; }
        .n8n-divider { border-color: var(--n8n-border) !important; }
        .n8n-divide > :not(:first-child) { border-color: var(--n8n-border) !important; }
        .n8n-track { background: var(--n8n-track); }

        html.n8n-dark header {
            background: rgba(20, 23, 31, 0.92) !important;
            border-bottom-color: var(--n8n-border) !important;
        }
        html.n8n-dark .card,
        html.n8n-dark .kpi-card {
            background: var(--n8n-surface) !important;
            border-color: var(--n8n-border) !important;
            color: var(--n8n-text);
            box-shadow: 0 8px 24px -16px rgba(0, 0, 0, 0.7);
        }
        html.n8n-dark .card .bg-white,
        html.n8n-dark .card .bg-slate-50\/70,
        html.n8n-dark .card .bg-slate-50\/50,
        html.n8n-dark .card .bg-slate-50 {
            background: var(--n8n-surface-2) !important;
            border-color: var(--n8n-border) !important;
        }
        html.n8n-dark .text-slate-900,
        html.n8n-dark .text-slate-800 { color: #f1f5f9 !important; }
        html.n8n-dark .text-slate-700 { color: #cbd5e1 !important; }
        html.n8n-dark .text-slate-600,
        html.n8n-dark .text-slate-500 { color: #94a3b8 !important; }
        html.n8n-dark .border-slate-200,
        html.n8n-dark .border-slate-200\/90,
        html.n8n-dark .border-slate-200\/80,
        html.n8n-dark .border-slate-100 { border-color: var(--n8n-border) !important; }
        html.n8n-dark .divide-slate-100 > :not(:first-child) { border-color: var(--n8n-border) !important; }
        html.n8n-dark .field {
            background: #141720;
            border-color: #32394d;
            color: #f1f5f9;
        }
        html.n8n-dark .field::placeholder { color: #64748b; }
        html.n8n-dark .btn-ghost {
            background: #1f2330;
            border-color: #333a4e;
            color: #e2e8f0;
        }
        html.n8n-dark .btn-ghost:hover {
            background: #292f42;
            border-color: #475569;
            color: #f8fafc;
        }
        html.n8n-dark .rtable thead th { background: #222633; border-color: var(--n8n-border); color: #94a3b8; }
        html.n8n-dark .rtable tbody td, html.n8n-dark .rtable tbody th { border-color: var(--n8n-border); color: #e2e8f0; }
        html.n8n-dark .rtable tbody tr:hover > * { background: rgba(255, 109, 90, 0.05); }

        /* Badges adaptés au mode sombre */
        html.n8n-dark .tone-indigo { background: rgba(99, 102, 241, 0.22); color: #a5b4fc; }
        html.n8n-dark .tone-emerald { background: rgba(16, 185, 129, 0.2); color: #6ee7b7; }
        html.n8n-dark .tone-amber { background: rgba(245, 158, 11, 0.2); color: #fcd34d; }
        html.n8n-dark .tone-rose { background: rgba(244, 63, 94, 0.2); color: #fda4af; }
        html.n8n-dark .tone-violet { background: rgba(139, 92, 246, 0.22); color: #c4b5fd; }
        html.n8n-dark .tone-slate { background: rgba(148, 163, 184, 0.18); color: #cbd5e1; }

        /* Dialogues / Modales en mode sombre */
        html.n8n-dark dialog.modal {
            background: #1b1e28;
            color: #f1f5f9;
            border: 1px solid #2e3446;
            box-shadow: 0 28px 70px -12px rgba(0, 0, 0, 0.82);
        }
        html.n8n-dark dialog.modal::backdrop {
            background: rgba(7, 9, 14, 0.78);
            backdrop-filter: blur(6px);
        }
        html.n8n-dark .modal-head,
        html.n8n-dark .modal-foot {
            background: #151821;
            border-color: #2e3446;
        }
        html.n8n-dark dialog.modal .bg-white {
            background: #222633 !important;
            border-color: var(--n8n-border) !important;
        }
        html.n8n-dark dialog.modal .bg-slate-50,
        html.n8n-dark dialog.modal .bg-slate-50\/80,
        html.n8n-dark dialog.modal .bg-slate-50\/70,
        html.n8n-dark dialog.modal .bg-slate-50\/50 {
            background: #151821 !important;
            border-color: var(--n8n-border) !important;
        }
        html.n8n-dark dialog.modal .bg-slate-100 {
            background: #2a3040 !important;
            color: #e2e8f0 !important;
            border-color: var(--n8n-border) !important;
        }
        html.n8n-dark dialog.modal .hover\:bg-slate-50:hover {
            background: rgba(255, 109, 90, 0.08) !important;
        }
        html.n8n-dark dialog.modal .hover\:bg-slate-200:hover {
            background: #333a4e !important;
        }
        html.n8n-dark dialog.modal .border-slate-300 {
            border-color: #3a4259 !important;
        }
        html.n8n-dark dialog.modal kbd {
            background: #222633 !important;
            border-color: #3a4259 !important;
            color: #cbd5e1 !important;
        }
        html.n8n-dark dialog.modal input[type="file"]::file-selector-button {
            background: #2a3040;
            color: #e2e8f0;
        }
        html.n8n-dark dialog.modal .text-brand-700,
        html.n8n-dark dialog.modal .text-brand-600 {
            color: #ff8e7e !important;
        }
        html.n8n-dark dialog.modal .border-brand-600 {
            border-color: #ff6d5a !important;
        }
        html.n8n-dark dialog.modal .bg-emerald-50,
        html.n8n-dark [role="status"].bg-emerald-50 {
            background: rgba(16, 185, 129, 0.14) !important;
            border-color: rgba(16, 185, 129, 0.35) !important;
            color: #a7f3d0 !important;
        }
        html.n8n-dark dialog.modal .bg-rose-50,
        html.n8n-dark dialog.modal .bg-rose-50\/40,
        html.n8n-dark dialog.modal .bg-rose-50\/60,
        html.n8n-dark [role="alert"].bg-rose-50 {
            background: rgba(244, 63, 94, 0.14) !important;
            border-color: rgba(244, 63, 94, 0.35) !important;
            color: #fecdd3 !important;
        }
        html.n8n-dark dialog.modal .bg-amber-50 {
            background: rgba(245, 158, 11, 0.14) !important;
            border-color: rgba(245, 158, 11, 0.35) !important;
            color: #fde68a !important;
        }
        html.n8n-dark dialog.modal .bg-indigo-50 {
            background: rgba(99, 102, 241, 0.16) !important;
            border-color: rgba(99, 102, 241, 0.4) !important;
            color: #c7d2fe !important;
        }
        html.n8n-dark dialog.modal label:has(:checked).has-\[\:checked\]\:bg-emerald-50 {
            background: rgba(16, 185, 129, 0.16) !important;
            border-color: rgba(16, 185, 129, 0.55) !important;
        }
        html.n8n-dark dialog.modal label:has(:checked).has-\[\:checked\]\:bg-amber-50 {
            background: rgba(245, 158, 11, 0.16) !important;
            border-color: rgba(245, 158, 11, 0.55) !important;
        }
        html.n8n-dark dialog.modal label:has(:checked).has-\[\:checked\]\:bg-indigo-50 {
            background: rgba(99, 102, 241, 0.18) !important;
            border-color: rgba(99, 102, 241, 0.55) !important;
        }
        html.n8n-dark dialog.modal .text-emerald-900 { color: #a7f3d0 !important; }
        html.n8n-dark dialog.modal .text-rose-900,
        html.n8n-dark dialog.modal .text-rose-800 { color: #fecdd3 !important; }

        .btn-primary {
            background: linear-gradient(135deg, #ff6d5a 0%, #ea4b71 100%);
            box-shadow: 0 6px 16px -6px rgba(255, 109, 90, 0.65);
        }
        .btn-primary:hover { filter: brightness(1.06); background: linear-gradient(135deg, #ff6d5a 0%, #ea4b71 100%); }
        .nav-link.active {
            background: linear-gradient(90deg, rgba(255, 109, 90, 0.22) 0%, rgba(234, 75, 113, 0.12) 100%);
            color: #ff8e7e;
            border: 1px solid rgba(255, 109, 90, 0.35);
            box-shadow: none;
        }

        /* n8n Workflow Node Cards */
        .n8n-canvas {
            position: relative;
            background-color: var(--n8n-surface-2);
            background-image: radial-gradient(var(--n8n-dot) 1.25px, transparent 1.25px);
            background-size: 20px 20px;
            border: 1px solid var(--n8n-border);
            border-radius: 1rem;
        }
        .n8n-node {
            position: relative;
            background: var(--n8n-surface);
            border: 1.5px solid var(--n8n-border);
            border-radius: 0.9rem;
            padding: 0.9rem 1rem;
            box-shadow: 0 6px 18px -10px rgba(0, 0, 0, 0.35);
            transition: transform .15s ease, border-color .15s ease;
        }
        .n8n-node:hover { transform: translateY(-2px); border-color: #ff6d5a; }
        .n8n-port {
            position: absolute;
            top: 50%;
            width: 10px;
            height: 10px;
            border-radius: 999px;
            background: var(--n8n-surface);
            border: 2px solid #ff6d5a;
            transform: translateY(-50%);
        }
        .n8n-port-left { left: -6px; }
        .n8n-port-right { right: -6px; }
        @keyframes n8nDash { to { stroke-dashoffset: -28; } }
        .n8n-wire { stroke-dasharray: 6 6; animation: n8nDash 1.4s linear infinite; }
    </style>
    <script>
        (function(){
            try {
                var saved = localStorage.getItem('mc_admin_n8n_theme');
                if (saved !== 'light') document.documentElement.classList.add('n8n-dark');
            } catch(e) { document.documentElement.classList.add('n8n-dark'); }
        })();
    </script>
</head>

<body class="h-full">
    <div class="app-shell flex overflow-hidden">
        <!-- Fond du menu mobile -->
        <div id="sidebar-backdrop" class="fixed inset-0 z-40 hidden bg-slate-950/60 backdrop-blur-xs lg:hidden" onclick="toggleSidebar(false)"></div>

        <!-- Menu latéral exécutif -->
        <aside id="sidebar" aria-label="Navigation principale"
            class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] -translate-x-full flex-col transition-transform duration-200 lg:static lg:translate-x-0">
            <div class="n8n-sidebar-sep flex items-center gap-3 border-b px-5 py-4">
                <div class="n8n-sidebar-brand-logo flex h-10 w-10 items-center justify-center rounded-xl p-2 shadow-sm">
                    <img src="{{ asset('img/icone_droite.svg') }}" alt="" class="h-full w-full object-contain">
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <span class="n8n-sidebar-brand-text text-lg font-extrabold leading-none">MalCom</span>
                        <span class="rounded-md bg-[#ff6d5a]/15 px-1.5 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-[#ff6d5a] border border-[#ff6d5a]/30">Central</span>
                    </div>
                    <div class="n8n-sidebar-sub mt-1 text-[10px] font-bold uppercase tracking-widest">Console SuperAdmin</div>
                </div>
                <button type="button" onclick="toggleSidebar(false)" aria-label="Fermer le menu"
                    class="ml-auto flex h-9 w-9 items-center justify-center rounded-lg border n8n-divider n8n-muted lg:hidden">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            <div class="px-3 pt-3">
                <button type="button" data-open="quick-supervise-dialog"
                    class="n8n-sidebar-supervise flex w-full items-center justify-between gap-2 rounded-xl border px-3 py-2.5 text-left text-xs font-bold transition-colors cursor-pointer">
                    <span class="flex items-center gap-2 truncate">
                        <i class="bi bi-shield-check text-[#ff6d5a]"></i>
                        <span>Superviser une boutique</span>
                    </span>
                    <kbd class="rounded px-1.5 py-0.5 font-mono text-[10px] n8n-muted border n8n-divider">⌘K</kbd>
                </button>
            </div>

            <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-2 no-scrollbar">
                <div class="nav-section">Pilotage</div>
                <a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <i class="bi bi-grid-1x2-fill text-base"></i><span>Vue d'ensemble</span>
                </a>
                <a href="{{ route('admin.boutiques.index') }}" class="nav-link {{ request()->routeIs('admin.boutiques.*') ? 'active' : '' }}">
                    <i class="bi bi-diagram-3-fill text-base"></i><span>Réseau de boutiques</span>
                </a>

                <div class="nav-section">Licences &amp; Accès</div>
                <a href="{{ route('admin.licences.index') }}" class="nav-link {{ request()->routeIs('admin.licences.*') ? 'active' : '' }}">
                    <i class="bi bi-key-fill text-base"></i><span>Licences &amp; clés</span>
                </a>
                <a href="{{ route('admin.admins.index') }}" class="nav-link {{ request()->routeIs('admin.admins.*') ? 'active' : '' }}">
                    <i class="bi bi-people-fill text-base"></i><span>Comptes &amp; quotas</span>
                </a>

                <div class="nav-section">Infrastructure &amp; Support</div>
                <a href="{{ route('admin.monitoring.index') }}" class="nav-link {{ request()->routeIs('admin.monitoring.*') ? 'active' : '' }}">
                    <i class="bi bi-broadcast-pin text-base text-[#ff6d5a]"></i>
                    <span>Trafic &amp; Telegram</span>
                    <span class="ml-auto h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                </a>
                <a href="{{ route('admin.backups.index') }}" class="nav-link {{ request()->routeIs('admin.backups.*') ? 'active' : '' }}">
                    <i class="bi bi-cloud-check-fill text-base"></i><span>Sauvegardes &amp; Drive</span>
                </a>
                <a href="{{ route('admin.diagnostics.index') }}" class="nav-link {{ request()->routeIs('admin.diagnostics.*') ? 'active' : '' }}">
                    <i class="bi bi-activity text-base"></i><span>Diagnostic &amp; erreurs</span>
                </a>
                <a href="{{ route('admin.security.index') }}" class="nav-link {{ request()->routeIs('admin.security.*') ? 'active' : '' }}">
                    <i class="bi bi-shield-lock-fill text-base"></i><span>Sécurité &amp; navigateurs</span>
                </a>
            </nav>

            <div class="n8n-sidebar-footer border-t p-3 space-y-2.5">
                <div class="flex items-center gap-3 px-2">
                    <div class="n8n-sidebar-avatar flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-sm font-extrabold shadow-sm">
                        {{ strtoupper(substr(auth()->user()->name ?? 'A', 0, 1)) }}
                    </div>
                    <div class="min-w-0">
                        <div class="n8n-sidebar-brand-text truncate text-sm font-bold">{{ auth()->user()->name }}</div>
                        <div class="n8n-sidebar-sub truncate text-[11px]">{{ auth()->user()->email }}</div>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn w-full bg-rose-500/10 text-rose-400 border-rose-500/25 hover:bg-rose-500 hover:text-white">
                        <i class="bi bi-box-arrow-right"></i> Déconnexion
                    </button>
                </form>
            </div>
        </aside>

        <!-- Zone principale -->
        <div class="flex min-w-0 flex-1 flex-col">
            <!-- Topbar compacte -->
            <header class="flex h-16 flex-shrink-0 items-center justify-between gap-3 border-b border-slate-200/90 bg-white/95 backdrop-blur px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-3 min-w-0">
                    <button type="button" id="sidebar-open" onclick="toggleSidebar(true)" aria-label="Ouvrir le menu" aria-expanded="false" aria-controls="sidebar"
                        class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 text-slate-700 lg:hidden cursor-pointer">
                        <i class="bi bi-list text-2xl"></i>
                    </button>
                    <div class="flex items-center gap-2 text-xs font-bold text-slate-400 truncate">
                        <span class="hidden sm:inline">SuperAdmin</span>
                        <i class="bi bi-chevron-right text-[10px] hidden sm:inline"></i>
                        <span class="truncate text-sm font-extrabold text-slate-900">@yield('title', 'Console')</span>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.monitoring.index') }}" class="hidden md:inline-flex items-center gap-1.5 rounded-full border border-[#ff6d5a]/35 bg-[#ff6d5a]/10 px-2.5 py-1 text-[11px] font-mono font-bold text-[#ff6d5a] hover:bg-[#ff6d5a]/20" title="Trafic API en temps réel">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-ping"></span>
                        <span id="topbar-live-rpm">—</span> req/min
                    </a>
                    <button type="button" id="n8n-theme-toggle" class="btn btn-ghost btn-sm" title="Basculer thème Studio Sombre / Clair">
                        <i class="bi bi-circle-half"></i>
                    </button>
                    <button type="button" data-open="quick-supervise-dialog"
                        class="hidden sm:inline-flex btn btn-supervise btn-sm">
                        <i class="bi bi-eye-fill text-indigo-300"></i>
                        <span>Connexion Support</span>
                        <kbd class="ml-1 rounded bg-white/10 px-1.5 py-0.5 font-mono text-[10px] text-indigo-200">⌘K</kbd>
                    </button>
                    <a href="{{ route('admin.diagnostics.index') }}" class="btn btn-ghost btn-sm" title="Diagnostic & erreurs serveur">
                        <i class="bi bi-terminal"></i>
                        <span class="hidden md:inline">Logs</span>
                    </a>
                </div>
            </header>

            <main class="flex-1 overflow-y-auto px-4 py-5 sm:px-6 lg:px-8 lg:py-7">
                <div class="mx-auto w-full max-w-7xl">
                    @if (session('success'))
                        <div role="status" class="mb-5 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-900 shadow-xs">
                            <i class="bi bi-check-circle-fill mt-0.5 text-emerald-600"></i><span>{{ session('success') }}</span>
                        </div>
                    @endif

                    @if (isset($errors) && $errors->any())
                        <div role="alert" class="mb-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-900 shadow-xs">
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

    <!-- Modal palette rapide de Supervision (boutiques principales classées par nature) -->
    <dialog id="quick-supervise-dialog" class="modal modal-lg" aria-labelledby="qs-title" closedby="any">
        <div class="modal-head">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-900 text-indigo-300 border border-indigo-500/25">
                    <i class="bi bi-shield-check text-lg"></i>
                </span>
                <div>
                    <h1 id="qs-title" class="text-base font-extrabold">Supervision directe d'une boutique</h1>
                    <p class="text-xs text-slate-500">Connectez-vous en 1 clic dans n'importe quelle boutique pour diagnostiquer l'interface client.</p>
                </div>
            </div>
            <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
        </div>
        <div class="border-b border-slate-200 bg-slate-50 px-5 py-3">
            <div class="relative">
                <i class="bi bi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
                <input id="qs-search" type="search" autofocus oninput="filterQuickSupervise(this.value)"
                    placeholder="Rechercher une boutique ou nature ({{ $quickSuperviseTotal ?? 0 }} réseaux)..."
                    class="field !pl-10">
            </div>
        </div>
        <div class="modal-body space-y-4 max-h-[60vh]">
            @forelse ($quickSuperviseParNature ?? [] as $natNom => $qsList)
                <div class="qs-group space-y-2" data-nature="{{ strtolower($natNom) }}">
                    <div class="flex items-center justify-between px-1">
                        <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">{{ $natNom }}</span>
                        <span class="badge tone-indigo">{{ $qsList->count() }}</span>
                    </div>
                    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white overflow-hidden">
                        @foreach ($qsList as $qb)
                            <div class="qs-row flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 hover:bg-slate-50"
                                data-search="{{ strtolower($qb->nom . ' ' . $natNom . ' ' . ($qb->creator?->name ?? '')) }}">
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-bold text-slate-900">{{ $qb->nom }}</div>
                                    <div class="truncate text-[11px] text-slate-500">{{ $qb->creator?->name ?? 'Sans admin' }}</div>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <a href="{{ route('admin.boutiques.show', $qb) }}" class="btn btn-ghost btn-sm">Fiche</a>
                                    <form method="POST" action="{{ route('admin.boutiques.superviser', $qb) }}" target="_blank">
                                        @csrf
                                        <button type="submit" class="btn btn-supervise btn-sm">
                                            <i class="bi bi-box-arrow-up-right"></i> Superviser
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="py-8 text-center text-sm text-slate-500">Aucune boutique disponible.</div>
            @endforelse
        </div>
        <div class="modal-foot justify-between">
            <span class="text-[11px] font-semibold text-slate-500">Raccourci : <kbd class="rounded border border-slate-300 bg-white px-1.5 py-0.5 font-mono">⌘K</kbd> ou <kbd class="rounded border border-slate-300 bg-white px-1.5 py-0.5 font-mono">Ctrl+K</kbd></span>
            <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Fermer</button>
        </div>
    </dialog>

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
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') toggleSidebar(false);
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                const dlg = document.getElementById('quick-supervise-dialog');
                if (dlg) {
                    if (dlg.open) dlg.close(); else { dlg.showModal(); document.getElementById('qs-search')?.focus(); }
                }
            }
        });

        /* Filtre palette supervision */
        function filterQuickSupervise(query) {
            const q = (query || '').trim().toLowerCase();
            document.querySelectorAll('#quick-supervise-dialog .qs-group').forEach(group => {
                let anyVisible = false;
                group.querySelectorAll('.qs-row').forEach(row => {
                    const match = !q || (row.dataset.search || '').includes(q);
                    row.classList.toggle('hidden', !match);
                    if (match) anyVisible = true;
                });
                group.classList.toggle('hidden', !anyVisible);
            });
        }

        /* Dialogues natifs : ouverture via data-open="id" */
        document.addEventListener('click', e => {
            const opener = e.target.closest('[data-open]');
            if (opener) {
                const dlg = document.getElementById(opener.dataset.open);
                if (dlg) {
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
                    const auto = dlg.querySelector('[autofocus]');
                    if (auto) auto.focus();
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

        /* Confirmation avant soumission */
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

        /* Toggle Studio Sombre / Clair façon n8n */
        document.getElementById('n8n-theme-toggle')?.addEventListener('click', () => {
            const isDark = document.documentElement.classList.toggle('n8n-dark');
            try { localStorage.setItem('mc_admin_n8n_theme', isDark ? 'dark' : 'light'); } catch(e) {}
        });

        /* Indicateur live req/min dans la topbar */
        (function pollTopbarRpm(){
            const el = document.getElementById('topbar-live-rpm');
            if (!el) return;
            const load = () => fetch(@json(route('admin.telemetry.live')), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.ok ? r.json() : null)
                .then(d => { if (d && typeof d.rpm_current === 'number') el.textContent = d.rpm_current; })
                .catch(() => {});
            load();
            setInterval(load, 10000);
        })();
    </script>
</body>

</html>
