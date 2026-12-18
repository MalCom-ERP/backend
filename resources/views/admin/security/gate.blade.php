<!DOCTYPE html>
<html lang="fr" class="h-full bg-slate-950">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
    <meta name="googlebot" content="noindex, nofollow, noarchive, nosnippet">
    <title>Vérification d'accès · Portail Protégé</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('img/icone_droite.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'sans-serif'],
                        mono: ['"JetBrains Mono"', 'monospace'],
                    },
                    colors: {
                        brand: { 50: '#eef2ff', 500: '#6366f1', 600: '#4f46e5', 700: '#4338ca' }
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
</head>

<body class="min-h-full bg-slate-950 text-slate-900 flex items-center justify-center p-4 sm:p-6 relative overflow-x-hidden">
    <div class="pointer-events-none fixed inset-0 overflow-hidden">
        <div class="absolute -top-40 left-1/2 -translate-x-1/2 h-[520px] w-[700px] rounded-full bg-indigo-600/20 blur-[140px]"></div>
        <div class="absolute bottom-0 right-0 h-80 w-80 rounded-full bg-emerald-500/10 blur-[130px]"></div>
    </div>

    <div class="relative w-full max-w-lg rounded-3xl overflow-hidden border border-white/10 shadow-2xl bg-white p-7 sm:p-9">
        <div class="flex items-center gap-3.5 mb-6">
            <div class="h-12 w-12 shrink-0 rounded-2xl bg-slate-950 text-indigo-400 flex items-center justify-center shadow-lg">
                <i class="bi bi-shield-lock-fill text-2xl"></i>
            </div>
            <div>
                <div class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 border border-amber-200 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-amber-700 mb-1">
                    <i class="bi bi-exclamation-diamond-fill"></i> Navigateur non reconnu
                </div>
                <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Vérification d'accès requise</h1>
            </div>
        </div>

        <p class="text-xs leading-relaxed text-slate-600 mb-5">
            Cet espace d'administration est protégé contre les connexions non autorisées et désindexé des moteurs de recherche.
            Saisissez votre <strong>clé de sécurité appareil</strong> chiffrée en base de données pour autoriser ce navigateur.
        </p>

        @if(session('success'))
            <div role="status" class="mb-5 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2.5 text-xs font-bold">
                <i class="bi bi-check-circle-fill text-base text-emerald-600"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if(!empty($gateError))
            <div role="alert" class="mb-5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold flex items-center gap-2">
                <i class="bi bi-shield-exclamation text-rose-600 text-base"></i>
                <span>{{ $gateError }}</span>
            </div>
        @endif

        @if(isset($errors) && $errors->any())
            <div role="alert" class="mb-5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800">
                <div class="flex items-center gap-2 mb-1 text-xs font-extrabold uppercase tracking-wider">
                    <i class="bi bi-exclamation-triangle-fill text-rose-600"></i> Accès refusé
                </div>
                <ul class="text-xs font-semibold space-y-0.5 list-disc list-inside text-rose-700">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if(empty($hasActiveKey) || !$hasActiveKey)
            <div class="p-4 rounded-xl bg-slate-100 border border-slate-200 text-xs text-slate-700 space-y-2">
                <div class="font-extrabold text-slate-900">Aucune clé de sécurité active</div>
                <p>Initialisez la clé depuis le serveur avec la commande :</p>
                <pre class="p-2.5 rounded-lg bg-slate-900 text-indigo-200 font-mono text-[11px] overflow-x-auto">php artisan admin:access-key --ensure</pre>
            </div>
        @else
            <form action="{{ route('admin.security.verify') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="access_key" class="block mb-1.5 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                        Clé de sécurité navigateur
                    </label>
                    <div class="relative">
                        <i class="bi bi-key-fill absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
                        <input id="access_key" name="access_key" type="password" required autofocus
                            autocomplete="off" spellcheck="false" autocapitalize="characters"
                            placeholder="MC-ADM-XXXX-XXXX-XXXX-XXXX"
                            class="w-full pl-10 pr-11 py-3 bg-slate-50 border border-slate-200 rounded-xl font-mono text-sm font-bold text-slate-900 placeholder-slate-400 focus:bg-white focus:border-brand-600 focus:ring-3 focus:ring-brand-500/15 outline-none transition-all">
                        <button type="button" id="toggle-key-btn" onclick="toggleKeyVisibility()" aria-label="Afficher la clé"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-1 cursor-pointer">
                            <i id="toggle-key-icon" class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <label class="inline-flex items-start gap-2.5 cursor-pointer pt-1">
                    <input type="hidden" name="trust_browser" value="0">
                    <input name="trust_browser" type="checkbox" value="1" checked
                        class="mt-0.5 w-4 h-4 text-brand-600 rounded border-slate-300 focus:ring-brand-500">
                    <span class="text-xs font-semibold text-slate-600 leading-snug">
                        Mémoriser ce navigateur pendant 180 jours
                        <span class="block text-[11px] font-normal text-slate-400">Décochez sur un ordinateur public ou temporaire.</span>
                    </span>
                </label>

                <button type="submit"
                    class="w-full py-3.5 px-5 rounded-xl bg-slate-950 hover:bg-brand-600 text-white font-extrabold text-sm shadow-lg active:scale-[0.99] transition-all flex items-center justify-center gap-2 cursor-pointer">
                    <i class="bi bi-unlock-fill"></i>
                    <span>Déverrouiller ce navigateur</span>
                </button>
            </form>
        @endif

        <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between text-[11px] font-semibold text-slate-400">
            <span>Protection appareil &bull; Chiffrement AES-256</span>
            <span class="font-mono">noindex / nofollow</span>
        </div>
    </div>

    <script>
        function toggleKeyVisibility() {
            const input = document.getElementById('access_key');
            const icon = document.getElementById('toggle-key-icon');
            const btn = document.getElementById('toggle-key-btn');
            if (!input) return;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            btn.setAttribute('aria-label', show ? 'Masquer la clé' : 'Afficher la clé');
        }
    </script>
</body>

</html>
