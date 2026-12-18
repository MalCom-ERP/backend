<!DOCTYPE html>
<html lang="fr" class="h-full bg-slate-950">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
    <meta name="googlebot" content="noindex, nofollow, noarchive, nosnippet">
    <title>Connexion SuperAdmin · MalCom</title>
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
                    fontFamily: { sans: ['"Plus Jakarta Sans"', 'sans-serif'], mono: ['"JetBrains Mono"', 'monospace'] },
                    colors: { brand: { 50: '#eef2ff', 500: '#6366f1', 600: '#4f46e5', 700: '#4338ca' } }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
</head>

<body class="min-h-full bg-slate-950 text-slate-900 flex items-center justify-center p-4 sm:p-6 lg:p-10 relative overflow-x-hidden">
    <div class="pointer-events-none fixed inset-0 overflow-hidden">
        <div class="absolute -top-40 left-1/2 -translate-x-1/2 h-[540px] w-[720px] rounded-full bg-indigo-600/20 blur-[140px]"></div>
        <div class="absolute bottom-0 right-0 h-80 w-80 rounded-full bg-violet-600/15 blur-[120px]"></div>
    </div>

    <div class="relative w-full max-w-4xl grid lg:grid-cols-12 rounded-3xl overflow-hidden border border-white/10 shadow-2xl bg-slate-900/60 backdrop-blur-2xl">
        <!-- Panneau gauche exécutif -->
        <section class="hidden lg:flex lg:col-span-5 flex-col justify-between p-9 bg-gradient-to-br from-slate-900 via-indigo-950 to-slate-950 text-white border-r border-white/10">
            <div class="space-y-6">
                <div class="flex items-center gap-3">
                    <div class="h-11 w-11 rounded-2xl bg-white p-2 shadow-lg">
                        <img src="{{ asset('img/icone_droite.svg') }}" alt="MalCom" class="h-full w-full object-contain">
                    </div>
                    <div>
                        <div class="text-xl font-extrabold tracking-tight">MalCom</div>
                        <div class="text-[10px] font-bold uppercase tracking-widest text-indigo-300">SuperAdmin Central</div>
                    </div>
                </div>

                <div class="space-y-2 pt-2">
                    <h2 class="text-xl font-extrabold leading-snug">Pilotage réseau, licences &amp; supervision support.</h2>
                    <p class="text-xs leading-relaxed text-slate-300">
                        Accédez en un clic à vos réseaux multi-boutiques, diagnostiquez les erreurs techniques en direct et sécurisez vos sauvegardes hors-site.
                    </p>
                </div>
            </div>

            <div class="space-y-3 text-xs text-slate-300 pt-8 border-t border-white/10">
                <div class="flex items-center gap-2.5">
                    <i class="bi bi-shield-check text-emerald-400"></i>
                    <span>Supervision client scopée sans modifier vos données</span>
                </div>
                <div class="flex items-center gap-2.5">
                    <i class="bi bi-cloud-check text-indigo-400"></i>
                    <span>Sauvegardes compressées (.sql.gz) &amp; Google Drive</span>
                </div>
                <div class="flex items-center gap-2.5">
                    <i class="bi bi-lock text-sky-400"></i>
                    <span>Confidentialité financière totale des boutiques</span>
                </div>
            </div>
        </section>

        <!-- Formulaire -->
        <section class="lg:col-span-7 bg-white p-7 sm:p-10 flex flex-col justify-center">
            <div class="mb-7 flex items-center gap-3 lg:hidden">
                <div class="h-11 w-11 rounded-2xl bg-slate-50 border border-slate-200 p-2">
                    <img src="{{ asset('img/icone_droite.svg') }}" alt="MalCom" class="h-full w-full object-contain">
                </div>
                <div>
                    <h1 class="text-xl font-extrabold text-slate-900">MalCom <span class="text-brand-600">SuperAdmin</span></h1>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Console Centrale</p>
                </div>
            </div>

            <div class="hidden lg:block mb-6">
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Connexion administrateur</h1>
                <p class="mt-1 text-xs font-medium text-slate-500">Identifiez-vous pour accéder à l'espace SuperAdmin.</p>
            </div>

            @if(session('success'))
                <div role="status" class="mb-5 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2.5 text-xs font-bold">
                    <i class="bi bi-check-circle-fill text-base text-emerald-600"></i>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if(isset($errors) && $errors->any())
                <div role="alert" class="mb-5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800">
                    <div class="flex items-center gap-2 mb-1 text-xs font-extrabold uppercase tracking-wider">
                        <i class="bi bi-exclamation-triangle-fill text-rose-600"></i> Erreur d'authentification
                    </div>
                    <ul class="text-xs font-semibold space-y-0.5 list-disc list-inside text-rose-700">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form class="space-y-4" action="{{ route('admin.login') }}" method="POST">
                @csrf
                <div>
                    <label for="email" class="block mb-1.5 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Adresse e-mail</label>
                    <div class="relative">
                        <i class="bi bi-envelope-fill absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
                        <input id="email" name="email" type="email" autocomplete="username" spellcheck="false" enterkeyhint="next" required value="{{ old('email') }}"
                            placeholder="super@malcom-lgc.com"
                            class="w-full pl-10 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-900 placeholder-slate-400 focus:bg-white focus:border-brand-600 focus:ring-3 focus:ring-brand-500/15 outline-none transition-all">
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="password" class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Mot de passe</label>
                        <a href="{{ route('password.request') }}" class="text-xs font-bold text-brand-600 hover:underline">Mot de passe oublié ?</a>
                    </div>
                    <div class="relative">
                        <i class="bi bi-lock-fill absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
                        <input id="password" name="password" type="password" autocomplete="current-password" enterkeyhint="done" required
                            placeholder="••••••••••••"
                            class="w-full pl-10 pr-11 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-900 placeholder-slate-400 focus:bg-white focus:border-brand-600 focus:ring-3 focus:ring-brand-500/15 outline-none transition-all">
                        <button type="button" id="toggle-pwd-btn" onclick="togglePasswordVisibility()" aria-label="Afficher le mot de passe"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-1 cursor-pointer">
                            <i id="toggle-pwd-icon" class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <label class="inline-flex items-center gap-2 cursor-pointer pt-1">
                    <input id="remember-me" name="remember" type="checkbox" value="1" checked
                        class="w-4 h-4 text-brand-600 rounded border-slate-300 focus:ring-brand-500">
                    <span class="text-xs font-semibold text-slate-600">Maintenir la session ouverte</span>
                </label>

                <button type="submit"
                    class="w-full py-3.5 px-5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-extrabold text-sm shadow-lg shadow-brand-500/25 active:scale-[0.99] transition-all flex items-center justify-center gap-2 cursor-pointer">
                    <i class="bi bi-box-arrow-in-right text-base"></i>
                    <span>Se connecter au Cockpit</span>
                </button>
            </form>

            <p class="mt-7 text-[11px] font-semibold text-slate-400 text-center lg:text-left">
                MalCom Suite Retail &bull; Plateforme d'administration centrale UEMOA
            </p>
        </section>
    </div>

    <script>
        function togglePasswordVisibility() {
            const input = document.getElementById('password');
            const icon = document.getElementById('toggle-pwd-icon');
            const btn = document.getElementById('toggle-pwd-btn');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            btn.setAttribute('aria-label', show ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
        }
    </script>
</body>

</html>
