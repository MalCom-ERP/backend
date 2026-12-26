@extends('layouts.admin')
@section('title', $boutique->nom)

@section('content')
<div class="space-y-6">
    {{-- En-tête fiche réseau / établissement --}}
    <div class="card card-pad flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div class="min-w-0 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2 text-xs font-bold text-slate-500">
                <a href="{{ route('admin.boutiques.index') }}" class="hover:text-brand-600">Réseau de boutiques</a>
                @if ($isFiliale && $boutique->parent)
                    <i class="bi bi-chevron-right text-[10px]"></i>
                    <a href="{{ route('admin.boutiques.show', $boutique->parent) }}" class="hover:text-brand-600">{{ $boutique->parent->nom }}</a>
                @endif
                <i class="bi bi-chevron-right text-[10px]"></i>
                <span class="text-slate-800">{{ $boutique->nom }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">{{ $boutique->nom }}</h1>
                <span class="badge tone-indigo">{{ $boutique->nature?->name ?? 'Non classée' }}</span>
                <span class="badge {{ $isFiliale ? 'tone-slate' : 'tone-violet' }}">{{ $isFiliale ? 'Filiale' : 'Boutique principale' }}</span>
                @include('admin.partials.state-badge', ['state' => $state])
            </div>
            <p class="text-xs font-medium text-slate-500">
                {{ $boutique->adresse ?: 'Adresse non renseignée' }} · {{ $boutique->telephone ?: '—' }} · {{ $boutique->email ?: '—' }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('admin.boutiques.superviser', $boutique) }}" target="_blank">
                @csrf
                <button type="submit" class="btn btn-supervise">
                    <i class="bi bi-shield-check text-indigo-300"></i> Superviser cette boutique
                </button>
            </form>
            @if (!$isFiliale)
                <button type="button" class="btn btn-primary btn-sm" data-open="gen-key-dialog">
                    <i class="bi bi-key-fill"></i> Générer une clé
                </button>
                <button type="button" class="btn btn-success btn-sm" data-open="prolong-dialog"
                    data-action="{{ route('admin.boutiques.prolonger-licence', $boutique) }}" data-fill-nom="{{ $boutique->nom }}">
                    <i class="bi bi-clock-history"></i> Prolonger
                </button>
            @endif
            <form method="POST" action="{{ route('admin.boutiques.toggle-status', $boutique) }}"
                onsubmit="return confirmSubmit(event, '{{ $boutique->is_active ? 'Suspendre' : 'Activer' }} ?', '{{ $isFiliale ? 'Le statut de cette filiale sera modifié.' : 'La boutique principale et toutes ses filiales seront concernées.' }}', '{{ $boutique->is_active ? 'Suspendre' : 'Activer' }}')">
                @csrf
                <button type="submit" class="btn btn-ghost btn-sm">
                    <i class="bi {{ $boutique->is_active ? 'bi-pause-circle text-amber-600' : 'bi-play-circle text-emerald-600' }}"></i>
                    {{ $boutique->is_active ? 'Suspendre' : 'Activer' }}
                </button>
            </form>
            <a href="{{ route('admin.backups.dump-boutique', ['boutique' => $boutique, 'groupe' => $isFiliale ? 0 : 1]) }}" class="btn btn-ghost btn-sm">
                <i class="bi bi-database-down"></i> Dump SQL
            </a>
        </div>
    </div>

    {{-- Bandeau clé nouvellement générée --}}
    @if (session('success_cle'))
        <div class="rounded-2xl bg-slate-950 p-5 text-white shadow-lg">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1">
                    <div class="text-xs font-bold uppercase tracking-wider text-emerald-400">Clé prête à transmettre</div>
                    <div class="text-sm font-semibold">{{ session('success_cle')['message'] }}</div>
                    <div class="text-xs text-slate-400">Validité : {{ session('success_cle')['duree'] }}</div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <code class="rounded-xl bg-white px-4 py-2.5 font-mono text-lg font-extrabold tracking-wider text-slate-950 select-all">
                        {{ session('success_cle')['cle'] }}
                    </code>
                    <button type="button" class="btn btn-primary" onclick="copyText('{{ session('success_cle')['cle'] }}', this)">
                        <i class="bi bi-clipboard"></i> Copier
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Carte récap réseau / licence / quota (AUCUN chiffre de vente) --}}
    <div class="grid gap-3.5 sm:grid-cols-3">
        <div class="kpi-card">
            <div class="label">Admin principal</div>
            <div class="text-base font-extrabold text-slate-900">{{ $owner?->name ?? '—' }}</div>
            <div class="truncate text-xs text-slate-500">{{ $owner?->email ?? '' }}</div>
        </div>
        <div class="kpi-card">
            <div class="label">Abonnement {{ $isFiliale ? '(hérité du réseau)' : 'du réseau' }}</div>
            <div class="mt-1">@include('admin.partials.state-badge', ['state' => $state])</div>
            <div class="mt-1.5 text-xs text-slate-500">
                @if ($state['key'] === 'illimitee')
                    Accès permanent
                @elseif ($root->date_expiration_licence)
                    Expire le {{ $root->date_expiration_licence->format('d/m/Y') }}
                @else
                    Aucune licence active
                @endif
            </div>
        </div>
        <div class="kpi-card">
            <div class="label">Quota établissements</div>
            @if ($quota)
                <div class="flex items-baseline justify-between">
                    <span class="text-2xl font-extrabold font-mono">{{ $quota['used'] }} / {{ $quota['limit'] }}</span>
                    <a href="{{ route('admin.admins.index') }}" class="text-xs font-bold text-brand-600 hover:underline">Modifier →</a>
                </div>
                <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-200">
                    @php $pct = $quota['limit'] > 0 ? min(100, round(($quota['used'] / $quota['limit']) * 100)) : 100; @endphp
                    <div class="h-full {{ $pct >= 100 ? 'bg-rose-500' : 'bg-brand-600' }}" style="width: {{ $pct }}%"></div>
                </div>
            @else
                <div class="text-sm text-slate-500">—</div>
            @endif
        </div>
    </div>

    {{-- SECTION 1 : Filiales (UNIQUEMENT visible dans la boutique principale) --}}
    @if (!$isFiliale)
        <section class="card overflow-hidden" aria-labelledby="filiales-title">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 bg-slate-50/70 px-4 py-3 sm:px-5">
                <div>
                    <h2 id="filiales-title" class="text-sm font-extrabold">Filiales rattachées ({{ $filiales->count() }})</h2>
                    <p class="text-xs text-slate-500">Partagent la licence de {{ $boutique->nom }}. Vous pouvez superviser chaque filiale séparément.</p>
                </div>
                <button type="button" class="btn btn-primary btn-sm" data-open="create-filiale">
                    <i class="bi bi-plus-lg"></i> Ajouter une filiale
                </button>
            </div>

            @if ($filiales->isNotEmpty())
                <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="filiales-title">
                    <table class="rtable">
                        <thead>
                            <tr>
                                <th>Filiale</th>
                                <th>Utilisateurs</th>
                                <th>Statut</th>
                                <th class="text-right">Actions &amp; Supervision</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($filiales as $f)
                                <tr>
                                    <th>
                                        <a href="{{ route('admin.boutiques.show', $f) }}" class="font-extrabold hover:text-brand-600">{{ $f->nom }}</a>
                                        <div class="text-xs font-medium text-slate-500">{{ $f->adresse ?: '—' }} · {{ $f->telephone ?: '—' }}</div>
                                    </th>
                                    <td data-label="Utilisateurs"><span class="badge tone-slate">{{ $f->users_count }} compte(s)</span></td>
                                    <td data-label="Statut">
                                        <span class="badge {{ $f->is_active ? 'tone-emerald' : 'tone-slate' }}">{{ $f->is_active ? 'Active' : 'Suspendue' }}</span>
                                    </td>
                                    <td class="cell-actions">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <form method="POST" action="{{ route('admin.boutiques.superviser', $f) }}" target="_blank">
                                                @csrf
                                                <button type="submit" class="btn btn-supervise btn-sm" title="Superviser cette filiale">
                                                    <i class="bi bi-eye-fill text-indigo-300"></i> Superviser
                                                </button>
                                            </form>
                                            <a href="{{ route('admin.boutiques.show', $f) }}" class="btn btn-ghost btn-sm">Ouvrir</a>
                                            <form method="POST" action="{{ route('admin.boutiques.toggle-status', $f) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-ghost btn-sm" title="{{ $f->is_active ? 'Suspendre' : 'Activer' }}">
                                                    <i class="bi {{ $f->is_active ? 'bi-pause-fill text-amber-600' : 'bi-play-fill text-emerald-600' }}"></i>
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.boutiques.destroy', $f) }}"
                                                onsubmit="return confirmSubmit(event, 'Supprimer la filiale ?', 'La filiale « {{ addslashes($f->nom) }} » sera supprimée définitivement.', 'Supprimer')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-soft-danger btn-sm" title="Supprimer"><i class="bi bi-trash3"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="px-5 py-8 text-center text-sm text-slate-500">Aucune filiale rattachée à cette boutique principale.</div>
            @endif
        </section>
    @endif

    {{-- SECTION 2 : Utilisateurs de la boutique (ou du groupe) + simulation support --}}
    <section id="utilisateurs" class="card overflow-hidden" aria-labelledby="users-title">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 bg-slate-50/70 px-4 py-3 sm:px-5">
            <div>
                <h2 id="users-title" class="text-sm font-extrabold">Utilisateurs ({{ $users->count() }})</h2>
                <p class="text-xs text-slate-500">
                    {{ $isFiliale ? 'Membres affectés à cette filiale.' : 'Ensemble des comptes du réseau. Cliquez sur « Simuler » pour voir exactement l\'interface de cet utilisateur.' }}
                </p>
            </div>
            <button type="button" class="btn btn-primary btn-sm" data-open="create-user">
                <i class="bi bi-person-plus-fill"></i> Ajouter un utilisateur
            </button>
        </div>

        <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="users-title">
            <table class="rtable">
                <thead>
                    <tr>
                        <th>Utilisateur</th>
                        <th>Rôle</th>
                        @if (!$isFiliale)<th>Affectation</th>@endif
                        <th>Statut</th>
                        <th class="text-right">Actions &amp; Diagnostic</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $u)
                        <tr>
                            <th>
                                <div class="font-extrabold">{{ $u->name }}</div>
                                <div class="text-xs font-medium text-slate-500">{{ $u->email }}</div>
                            </th>
                            <td data-label="Rôle">
                                <span class="badge {{ $u->role === 'admin' ? 'tone-violet' : ($u->role === 'gestionnaire' ? 'tone-indigo' : 'tone-slate') }}">
                                    {{ ucfirst($u->role) }}
                                </span>
                            </td>
                            @if (!$isFiliale)
                                <td data-label="Affectation" class="text-xs font-semibold text-slate-600">{{ $u->boutique?->nom ?? '—' }}</td>
                            @endif
                            <td data-label="Statut">
                                <span class="badge {{ $u->is_active ? 'tone-emerald' : 'tone-rose' }}">{{ $u->is_active ? 'Actif' : 'Désactivé' }}</span>
                            </td>
                            <td class="cell-actions">
                                @if (!$u->isSuperAdmin())
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <form method="POST" action="{{ route('admin.boutiques.superviser', $u->boutique_id ?: $boutique->id) }}" target="_blank">
                                            @csrf
                                            <input type="hidden" name="user_id" value="{{ $u->id }}">
                                            <button type="submit" class="btn btn-supervise btn-sm" title="Ouvrir l'app avec le compte et les droits de {{ $u->name }}">
                                                <i class="bi bi-person-badge text-indigo-300"></i> Simuler
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-ghost btn-sm" data-open="pwd-dialog"
                                            data-action="{{ route('admin.users.update-password', $u) }}" data-fill-nom="{{ $u->name }}" title="Changer le mot de passe">
                                            <i class="bi bi-key"></i>
                                        </button>
                                        <form method="POST" action="{{ route('admin.users.toggle-status', $u) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-ghost btn-sm" title="{{ $u->is_active ? 'Désactiver' : 'Activer' }}">
                                                <i class="bi {{ $u->is_active ? 'bi-person-slash text-amber-600' : 'bi-person-check text-emerald-600' }}"></i>
                                            </button>
                                        </form>
                                        @if (!$owner || $owner->id !== $u->id)
                                            <form method="POST" action="{{ route('admin.users.destroy', $u) }}"
                                                onsubmit="return confirmSubmit(event, 'Supprimer cet utilisateur ?', 'Le compte de {{ addslashes($u->name) }} sera supprimé.', 'Supprimer')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-soft-danger btn-sm" title="Supprimer"><i class="bi bi-trash3"></i></button>
                                            </form>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400">SuperAdmin</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8 text-center text-sm text-slate-500">Aucun utilisateur.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- SECTION 3 : Historique des licences --}}
    @if (!$isFiliale)
        <section class="card overflow-hidden" aria-labelledby="lic-title">
            <div class="flex items-center justify-between border-b border-slate-200/80 bg-slate-50/70 px-4 py-3 sm:px-5">
                <h2 id="lic-title" class="text-sm font-extrabold">Clés &amp; licences du réseau ({{ $boutique->licences->count() }})</h2>
                <a href="{{ route('admin.licences.index', ['boutique_id' => $boutique->id]) }}" class="text-xs font-bold text-brand-600 hover:underline">Vue globale →</a>
            </div>
            <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="lic-title">
                <table class="rtable">
                    <thead>
                        <tr>
                            <th>Clé</th>
                            <th>Durée</th>
                            <th>Statut</th>
                            <th>Expiration</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($boutique->licences as $lic)
                            <tr>
                                <th>
                                    <div class="flex items-center gap-2">
                                        <code class="font-mono text-xs font-bold text-slate-900">{{ $lic->cle_licence }}</code>
                                        <button type="button" class="btn btn-ghost btn-sm" onclick="copyText('{{ $lic->cle_licence }}', this)" title="Copier"><i class="bi bi-clipboard"></i></button>
                                    </div>
                                    @if ($lic->note)<div class="mt-0.5 text-xs font-normal text-slate-500">{{ $lic->note }}</div>@endif
                                </th>
                                <td data-label="Durée">{{ $lic->duree_jours >= 90000 ? 'À vie' : $lic->duree_jours . ' j' }}</td>
                                <td data-label="Statut">
                                    <span class="badge {{ match($lic->statut) { 'active' => 'tone-emerald', 'inutilisee' => 'tone-amber', default => 'tone-rose' } }}">
                                        {{ ucfirst($lic->statut) }}
                                    </span>
                                </td>
                                <td data-label="Expiration" class="text-xs text-slate-600">
                                    {{ $lic->duree_jours >= 90000 ? 'Illimitée' : ($lic->date_expiration?->format('d/m/Y') ?? 'En attente') }}
                                </td>
                                <td class="cell-actions">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if (in_array($lic->statut, ['active', 'inutilisee'], true))
                                            <form method="POST" action="{{ route('admin.licences.revoquer', $lic) }}"
                                                onsubmit="return confirmSubmit(event, 'Révoquer cette clé ?', 'La clé {{ $lic->cle_licence }} ne sera plus utilisable.', 'Révoquer')">
                                                @csrf
                                                <button type="submit" class="btn btn-ghost btn-sm text-amber-700">Révoquer</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('admin.licences.destroy', $lic) }}"
                                            onsubmit="return confirmSubmit(event, 'Supprimer cette clé ?', 'Action irréversible.', 'Supprimer')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-soft-danger btn-sm"><i class="bi bi-trash3"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-sm text-slate-500">Aucune clé générée pour ce réseau.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    {{-- Zone sensible : réinitialisation sélective/complète & suppression --}}
    <div class="card card-pad border-rose-200/80 bg-rose-50/40 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="space-y-0.5">
            <h2 class="text-sm font-extrabold text-rose-900"><i class="bi bi-exclamation-triangle-fill me-1.5 text-rose-600"></i>Zone sensible</h2>
            <p class="text-xs text-rose-800/80">
                Réinitialisez tout ou partie des données métier de cette boutique tout en conservant les comptes du personnel et les licences.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn btn-soft-danger btn-sm" data-open="reset-data-dialog">
                <i class="bi bi-arrow-counterclockwise"></i> Réinitialiser les données
            </button>
            <form method="POST" action="{{ route('admin.boutiques.destroy', $boutique) }}"
                onsubmit="return confirmSubmit(event, 'Supprimer {{ addslashes($boutique->nom) }} ?', 'Cette action est définitive.{{ !$isFiliale && $filiales->isNotEmpty() ? ' Supprimez d\'abord les filiales.' : '' }}', 'Supprimer')">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm">
                    <i class="bi bi-trash3"></i> Supprimer {{ $isFiliale ? 'cette filiale' : 'cette boutique' }}
                </button>
            </form>
        </div>
    </div>
</div>

@if (!$isFiliale)
<dialog id="create-filiale" class="modal" aria-labelledby="cf-title" closedby="any">
    <div class="modal-head">
        <div>
            <h1 id="cf-title" class="text-base font-extrabold">Ajouter une filiale</h1>
            <p class="text-xs text-slate-500">Rattachée à {{ $boutique->nom }} ({{ $boutique->nature?->name ?? 'Non classée' }}).</p>
        </div>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="{{ route('admin.boutiques.filiales.store', $boutique) }}" class="flex min-h-0 flex-1 flex-col">
        @csrf
        <div class="modal-body space-y-3">
            <div><label for="cf-nom" class="label">Nom de la filiale *</label><input id="cf-nom" type="text" name="nom" required autofocus class="field" placeholder="ex: Annexe Marché"></div>
            <div>
                <label for="cf-nature" class="label">Nature d'activité</label>
                <select id="cf-nature" name="nature_id" class="field">
                    @foreach ($natures as $n)
                        <option value="{{ $n->id }}" @selected((int) $boutique->nature_id === (int) $n->id)>{{ $n->name }}</option>
                    @endforeach
                </select>
            </div>
            <div><label for="cf-adr" class="label">Adresse</label><input id="cf-adr" type="text" name="adresse" class="field" placeholder="{{ $boutique->adresse }}"></div>
            <div><label for="cf-tel" class="label">Téléphone</label><input id="cf-tel" type="text" name="telephone" class="field" placeholder="{{ $boutique->telephone }}"></div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Ajouter</button>
        </div>
    </form>
</dialog>

<dialog id="gen-key-dialog" class="modal" aria-labelledby="gk-title" closedby="any">
    <div class="modal-head">
        <h1 id="gk-title" class="text-base font-extrabold">Générer une clé pour {{ $boutique->nom }}</h1>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="{{ route('admin.licences.store') }}" class="flex min-h-0 flex-1 flex-col">
        @csrf
        <input type="hidden" name="boutique_id" value="{{ $boutique->id }}">
        <div class="modal-body space-y-4">
            <div>
                <label for="gk-duree" class="label">Validité *</label>
                <select id="gk-duree" name="duree_jours" class="field" onchange="toggleCustomDays(this, 'gk-custom-wrap')">
                    <option value="30">1 mois (30 jours)</option>
                    <option value="90">3 mois (90 jours)</option>
                    <option value="180">6 mois (180 jours)</option>
                    <option value="365" selected>1 an (365 jours)</option>
                    <option value="99999">À vie (Illimité)</option>
                    <option value="custom">Durée personnalisée...</option>
                </select>
            </div>
            <div id="gk-custom-wrap" class="hidden">
                <input type="hidden" name="duree_mode" value="preset">
                <label for="gk-custom" class="label">Nombre de jours</label>
                <input id="gk-custom" type="number" name="duree_jours_custom" min="1" class="field">
            </div>
            <div><label for="gk-note" class="label">Note (optionnel)</label><input id="gk-note" type="text" name="note" class="field" placeholder="ex: Renouvellement annuel"></div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-key-fill"></i> Générer la clé</button>
        </div>
    </form>
</dialog>
@endif

<dialog id="create-user" class="modal" aria-labelledby="cu-title" closedby="any">
    <div class="modal-head">
        <h1 id="cu-title" class="text-base font-extrabold">Ajouter un utilisateur</h1>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="{{ route('admin.boutiques.users.store', $boutique) }}" class="flex min-h-0 flex-1 flex-col">
        @csrf
        <div class="modal-body space-y-3">
            <div><label for="cu-name" class="label">Nom complet *</label><input id="cu-name" type="text" name="name" required autofocus class="field"></div>
            <div><label for="cu-email" class="label">Adresse e-mail *</label><input id="cu-email" type="email" name="email" required class="field"></div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="cu-role" class="label">Rôle *</label>
                    <select id="cu-role" name="role" required class="field">
                        <option value="vendeur">Vendeur</option>
                        <option value="gestionnaire">Gestionnaire</option>
                        <option value="comptable">Comptable</option>
                        <option value="admin">Administrateur</option>
                    </select>
                </div>
                @if ($groupBoutiques->count() > 1)
                    <div>
                        <label for="cu-shop" class="label">Boutique d'affectation</label>
                        <select id="cu-shop" name="boutique_id" class="field">
                            @foreach ($groupBoutiques as $gb)
                                <option value="{{ $gb->id }}">{{ $gb->nom }}{{ $gb->parent_id ? ' (Filiale)' : ' (Principale)' }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>
            <div><label for="cu-pass" class="label">Mot de passe (min. 6) *</label><input id="cu-pass" type="password" name="password" required minlength="6" class="field"></div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Créer</button>
        </div>
    </form>
</dialog>

<dialog id="pwd-dialog" class="modal" aria-labelledby="pwd-title" closedby="any">
    <div class="modal-head">
        <div>
            <h1 id="pwd-title" class="text-base font-extrabold">Réinitialiser le mot de passe</h1>
            <p class="text-xs text-slate-500">Compte : <strong data-fill="nom">—</strong></p>
        </div>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="" data-dynamic-action class="flex min-h-0 flex-1 flex-col">
        @csrf
        <div class="modal-body space-y-3">
            <div><label for="pwd-new" class="label">Nouveau mot de passe (min. 6) *</label><input id="pwd-new" type="password" name="password" required minlength="6" autofocus class="field"></div>
            <div><label for="pwd-conf" class="label">Confirmation *</label><input id="pwd-conf" type="password" name="password_confirmation" required minlength="6" class="field"></div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Mettre à jour</button>
        </div>
    </form>
</dialog>

<dialog id="reset-data-dialog" class="modal modal-lg" aria-labelledby="rd-title" closedby="any">
    <div class="modal-head">
        <div>
            <h1 id="rd-title" class="text-base font-extrabold text-rose-700">
                <i class="bi bi-arrow-counterclockwise me-1"></i> Réinitialiser les données — {{ $boutique->nom }}
            </h1>
            <p class="text-xs text-slate-500">Sélectionnez les sections à supprimer ou effectuez une réinitialisation complète.</p>
        </div>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="{{ route('admin.boutiques.reset-data', $boutique) }}" class="flex min-h-0 flex-1 flex-col" id="reset-data-form">
        @csrf
        <div class="modal-body space-y-4">
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-900">
                <div class="font-extrabold mb-0.5"><i class="bi bi-shield-check me-1"></i> Toujours conservé :</div>
                Comptes du personnel (utilisateurs), fiche boutique{{ !$isFiliale ? ' & filiales' : '' }}, licences, exercices et plan comptable SYSCOHADA.
            </div>

            @if (!$isFiliale && $filiales->isNotEmpty())
                <div class="space-y-1.5">
                    <div class="label">Périmètre concerné</div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 cursor-pointer hover:border-brand-500">
                            <input type="radio" name="scope" value="single" checked class="mt-0.5">
                            <span class="text-xs">
                                <strong class="block text-slate-900">Uniquement {{ $boutique->nom }}</strong>
                                <span class="text-slate-500">Les filiales ne seront pas touchées.</span>
                            </span>
                        </label>
                        <label class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50/40 px-3 py-2.5 cursor-pointer hover:border-rose-500">
                            <input type="radio" name="scope" value="group" class="mt-0.5">
                            <span class="text-xs">
                                <strong class="block text-rose-900">Principale + {{ $filiales->count() }} filiale(s)</strong>
                                <span class="text-rose-700/80">Applique la purge à tout le réseau.</span>
                            </span>
                        </label>
                    </div>
                </div>
            @endif

            <div class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="label m-0">Sections à réinitialiser *</span>
                    <div class="flex items-center gap-1.5">
                        <button type="button" class="btn btn-ghost btn-sm text-xs" onclick="toggleAllResetSections(true)">
                            <i class="bi bi-check2-all"></i> Tout sélectionner (complet)
                        </button>
                        <button type="button" class="btn btn-ghost btn-sm text-xs" onclick="toggleAllResetSections(false)">
                            Tout désélectionner
                        </button>
                    </div>
                </div>

                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($resetSections as $secKey => $sec)
                        <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 cursor-pointer transition hover:border-rose-400">
                            <input type="checkbox" name="sections[]" value="{{ $secKey }}" class="mt-0.5 reset-section-cb" onchange="updateResetSubmitState()">
                            <span class="min-w-0 text-xs">
                                <strong class="block text-slate-900">
                                    <i class="bi {{ $sec['icon'] }} me-1 text-rose-600"></i>{{ $sec['label'] }}
                                </strong>
                                <span class="text-[11px] leading-snug text-slate-500">{{ $sec['desc'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="space-y-2.5 rounded-xl border border-rose-200 bg-rose-50/60 p-3.5">
                <label class="flex items-start gap-2 text-xs font-semibold text-rose-900 cursor-pointer">
                    <input type="checkbox" name="confirm_understood" value="1" id="rd-understood" class="mt-0.5" onchange="updateResetSubmitState()">
                    <span>Je comprends que cette suppression est <strong>définitive et irréversible</strong> (pensez à télécharger un Dump SQL avant).</span>
                </label>
                <div>
                    <label for="rd-confirm-text" class="label text-rose-900">Tapez <code>REINITIALISER</code> (ou le nom exact de la boutique) pour confirmer *</label>
                    <input id="rd-confirm-text" type="text" name="confirm_text" class="field border-rose-300 font-mono text-sm"
                        placeholder="REINITIALISER" autocomplete="off" oninput="updateResetSubmitState()">
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" id="rd-submit-btn" class="btn btn-danger" disabled>
                <i class="bi bi-arrow-counterclockwise"></i> Lancer la réinitialisation
            </button>
        </div>
    </form>
</dialog>

<script>
    window.toggleAllResetSections = function(checked) {
        document.querySelectorAll('#reset-data-form .reset-section-cb').forEach(cb => {
            cb.checked = checked;
        });
        window.updateResetSubmitState();
    };
    window.updateResetSubmitState = function() {
        const btn = document.getElementById('rd-submit-btn');
        const understood = document.getElementById('rd-understood')?.checked;
        const text = (document.getElementById('rd-confirm-text')?.value || '').trim().toUpperCase();
        const shopName = @json(mb_strtoupper(trim((string) $boutique->nom), 'UTF-8'));
        const checkedCount = document.querySelectorAll('#reset-data-form .reset-section-cb:checked').length;
        const textOk = (text === 'REINITIALISER' || text === shopName);
        if (btn) {
            btn.disabled = !(understood && checkedCount > 0 && textOk);
        }
    };
</script>

@include('admin.partials.dialog-prolong')
@endsection
