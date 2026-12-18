@extends('layouts.admin')
@section('title', 'Sécurité & Navigateurs')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Sécurité Admin &amp; Navigateurs Autorisés</h1>
            <p class="mt-1 text-sm text-slate-500">
                Contrôle d'accès par clé chiffrée en base de données (AES-256 + Bcrypt) et désindexation Google permanente (<code class="font-mono text-xs">X-Robots-Tag: noindex</code>).
            </p>
        </div>
        <form method="POST" action="{{ route('admin.security.forget-current') }}"
            onsubmit="return confirmSubmit(event, 'Verrouiller ce navigateur ?', 'La session sera fermée et la clé secrète sera demandée lors du prochain accès sur cet appareil.', 'Verrouiller');">
            @csrf
            <button type="submit" class="btn btn-soft-danger">
                <i class="bi bi-lock-fill"></i> Verrouiller / Oublier ce navigateur
            </button>
        </form>
    </div>

    @if (session('new_plain_key'))
        <div role="status" class="card border-2 border-emerald-400 bg-emerald-50 p-5 space-y-3">
            <div class="flex items-center gap-2 text-emerald-900 font-extrabold text-sm">
                <i class="bi bi-key-fill text-lg text-emerald-600"></i>
                <span>Nouvelle clé d'accès générée (affichée une seule fois)</span>
            </div>
            <p class="text-xs text-emerald-800">
                Cette clé est chiffrée (<code class="font-mono">Crypt AES-256</code>) et hachée dans la table <code class="font-mono">admin_access_keys</code>. Enregistrez-la en lieu sûr :
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <code id="generated-admin-key" class="px-4 py-2.5 rounded-xl bg-slate-950 text-emerald-300 font-mono text-sm font-bold tracking-wider select-all">{{ session('new_plain_key') }}</code>
                <button type="button" onclick="copyText(document.getElementById('generated-admin-key').textContent, this)" class="btn btn-success btn-sm">
                    <i class="bi bi-clipboard"></i> Copier la clé
                </button>
            </div>
        </div>
    @endif

    {{-- Carte Clé d'accès chiffrée & Rotation --}}
    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card card-pad space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-50 text-brand-600">
                        <i class="bi bi-shield-lock-fill text-lg"></i>
                    </span>
                    <div>
                        <h2 class="text-base font-extrabold text-slate-900">Clé maître navigateur (BDD chiffrée)</h2>
                        <p class="text-xs text-slate-500">Exigée sur tout navigateur inconnu avant l'écran de connexion.</p>
                    </div>
                </div>
                <span class="badge tone-emerald"><i class="bi bi-check-circle-fill"></i> Active</span>
            </div>

            @if ($activeKey)
                <div class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-xs">
                    <div>
                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Empreinte masquée</div>
                        <div class="mt-0.5 font-mono font-bold text-slate-900">{{ $activeKey->key_hint ?? 'MC-ADM-••••' }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Dernière utilisation</div>
                        <div class="mt-0.5 font-semibold text-slate-700">{{ $activeKey->last_used_at ? $activeKey->last_used_at->format('d/m/Y H:i') : 'Jamais' }}</div>
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.security.rotate-key') }}" class="space-y-3 pt-1"
                onsubmit="return confirmSubmit(event, 'Régénérer une nouvelle clé ?', 'L\'ancienne clé sera immédiatement invalidée.', 'Régénérer la clé');">
                @csrf
                <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-600">
                    <input type="checkbox" name="revoke_other_browsers" value="1" checked class="w-4 h-4 rounded border-slate-300 text-brand-600">
                    <span>Révoquer également tous les autres navigateurs enregistrés</span>
                </label>
                <div>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-arrow-repeat"></i> Générer une nouvelle clé chiffrée
                    </button>
                </div>
            </form>
        </section>

        <section class="card card-pad space-y-3">
            <div class="flex items-center gap-2.5">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-100 text-slate-700">
                    <i class="bi bi-search-heart text-lg"></i>
                </span>
                <div>
                    <h2 class="text-base font-extrabold text-slate-900">Protection anti-indexation Google</h2>
                    <p class="text-xs text-slate-500">Visibilité nulle sur les moteurs de recherche.</p>
                </div>
            </div>
            <ul class="space-y-2 text-xs text-slate-600 pt-1">
                <li class="flex items-start gap-2">
                    <i class="bi bi-check-circle-fill text-emerald-600 mt-0.5"></i>
                    <span>En-tête HTTP serveur actif sur toutes les routes : <code class="font-mono text-slate-800">X-Robots-Tag: noindex, nofollow, noarchive, nosnippet</code></span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="bi bi-check-circle-fill text-emerald-600 mt-0.5"></i>
                    <span>Balises <code class="font-mono text-slate-800">&lt;meta name="robots" content="noindex, nofollow"&gt;</code> sur toutes les vues Blade et sur le portail de clé.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="bi bi-check-circle-fill text-emerald-600 mt-0.5"></i>
                    <span>Les robots et navigateurs inconnus ne reçoivent jamais le HTML de connexion SuperAdmin.</span>
                </li>
            </ul>
        </section>
    </div>

    {{-- Table des navigateurs approuvés --}}
    <section class="card overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-5 py-3.5">
            <h2 class="text-sm font-extrabold text-slate-900">Navigateurs enregistrés ({{ $browsers->whereNull('revoked_at')->count() }} actif(s))</h2>
            <span class="text-xs font-semibold text-slate-500">Jeton HMAC + signature navigateur/OS</span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Navigateur / Système</th>
                        <th class="px-5 py-3 text-left">Adresse IP</th>
                        <th class="px-5 py-3 text-left">Dernière activité</th>
                        <th class="px-5 py-3 text-left">Expiration</th>
                        <th class="px-5 py-3 text-left">Statut</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($browsers as $b)
                        @php
                            $isCurrent = $currentBrowserId && (int)$currentBrowserId === (int)$b->id;
                            $isRevoked = !is_null($b->revoked_at);
                            $isExpired = $b->expires_at && $b->expires_at->isPast();
                        @endphp
                        <tr class="{{ ($isRevoked || $isExpired) ? 'opacity-60 bg-slate-50/60' : '' }}">
                            <td class="px-5 py-3.5 font-bold text-slate-900">
                                <div class="flex items-center gap-2">
                                    <i class="bi bi-laptop text-slate-400"></i>
                                    <span>{{ $b->browser_label }}</span>
                                    @if ($isCurrent)
                                        <span class="badge tone-indigo">Ce navigateur</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-3.5 font-mono text-xs text-slate-600">{{ $b->ip_address ?? '-' }}</td>
                            <td class="px-5 py-3.5 text-xs text-slate-600">{{ $b->last_used_at ? $b->last_used_at->format('d/m/Y H:i') : '-' }}</td>
                            <td class="px-5 py-3.5 text-xs text-slate-600">{{ $b->expires_at ? $b->expires_at->format('d/m/Y') : '-' }}</td>
                            <td class="px-5 py-3.5">
                                @if ($isRevoked)
                                    <span class="badge tone-rose">Révoqué</span>
                                @elseif ($isExpired)
                                    <span class="badge tone-slate">Expiré</span>
                                @else
                                    <span class="badge tone-emerald">Autorisé</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                @if (!$isRevoked && !$isExpired)
                                    <form method="POST" action="{{ route('admin.security.browsers.revoke', $b) }}"
                                        onsubmit="return confirmSubmit(event, 'Révoquer ce navigateur ?', 'L\'utilisateur devra ressaisir la clé de sécurité.', 'Révoquer');">
                                        @csrf
                                        <button type="submit" class="btn btn-soft-danger btn-sm">Révoquer</button>
                                    </form>
                                @else
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-8 text-center text-sm text-slate-500">Aucun navigateur enregistré.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
