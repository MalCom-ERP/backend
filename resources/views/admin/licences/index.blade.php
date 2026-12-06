@extends('layouts.admin')
@section('title', 'Licences')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Licences &amp; abonnements</h1>
            <p class="mt-1 text-sm text-slate-500">Chaque clé s'applique à une boutique principale et débloque automatiquement toutes ses filiales.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" data-open="lic-generate">
                <i class="bi bi-key-fill"></i> Générer une clé
            </button>
            <button type="button" class="btn btn-success" data-open="lic-prolong">
                <i class="bi bi-clock-history"></i> Prolongation directe
            </button>
        </div>
    </div>

    @if (session('success_cle'))
        <div class="rounded-2xl bg-slate-950 p-5 text-white">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1">
                    <div class="text-xs font-bold uppercase tracking-wider text-emerald-400">Clé prête à transmettre</div>
                    <div class="text-sm font-semibold">{{ session('success_cle')['message'] }}</div>
                    <div class="text-xs text-slate-400">Réseau : {{ session('success_cle')['boutique'] }} · Validité : {{ session('success_cle')['duree'] }}</div>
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

    {{-- Compteurs --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Total clés</p>
                    <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ $stats['total'] }}</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg>
                </span>
            </div>
        </div>
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">En attente</p>
                    <p class="mt-2 text-3xl font-extrabold text-amber-600">{{ $stats['inutilisees'] }}</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </span>
            </div>
        </div>
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Actives</p>
                    <p class="mt-2 text-3xl font-extrabold text-emerald-600">{{ $stats['actives'] }}</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                </span>
            </div>
        </div>
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Expirées / révoquées</p>
                    <p class="mt-2 text-3xl font-extrabold text-rose-600">{{ $stats['expirees'] + $stats['revoquees'] }}</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>
                </span>
            </div>
        </div>
    </div>

    {{-- Filtres --}}
    <form method="GET" action="{{ route('admin.licences.index') }}" class="card card-pad grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="lg:col-span-3">
            <label for="l-nature" class="label">Nature</label>
            <select id="l-nature" name="nature_id" class="field" onchange="this.form.submit()">
                <option value="">Toutes les natures</option>
                @foreach ($natures as $n)
                    <option value="{{ $n->id }}" @selected((string) request('nature_id') === (string) $n->id)>{{ $n->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-4">
            <label for="l-shop" class="label">Boutique principale</label>
            <select id="l-shop" name="boutique_id" class="field" onchange="this.form.submit()">
                <option value="">Toutes les boutiques principales</option>
                @foreach ($rootsParNature as $nat => $list)
                    <optgroup label="{{ $nat }}">
                        @foreach ($list as $b)
                            <option value="{{ $b->id }}" @selected((string) request('boutique_id') === (string) $b->id)>{{ $b->nom }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-3">
            <label for="l-statut" class="label">Statut</label>
            <select id="l-statut" name="statut" class="field" onchange="this.form.submit()">
                <option value="">Tous</option>
                <option value="inutilisee" @selected(request('statut') === 'inutilisee')>En attente</option>
                <option value="active" @selected(request('statut') === 'active')>Active</option>
                <option value="expiree" @selected(request('statut') === 'expiree')>Expirée</option>
                <option value="revoquee" @selected(request('statut') === 'revoquee')>Révoquée</option>
            </select>
        </div>
        <div class="flex items-end gap-2 lg:col-span-2">
            <button type="submit" class="btn btn-primary flex-1">Filtrer</button>
            @if (request()->hasAny(['nature_id', 'boutique_id', 'statut']))
                <a href="{{ route('admin.licences.index') }}" class="btn btn-ghost btn-sm" title="Réinitialiser"><i class="bi bi-arrow-counterclockwise"></i></a>
            @endif
        </div>
    </form>

    {{-- Registre des clés --}}
    <section class="card overflow-hidden" aria-labelledby="reg-title">
        <div class="border-b border-slate-200 bg-slate-50 px-4 py-3 sm:px-5">
            <h2 id="reg-title" class="text-sm font-extrabold">Registre des clés</h2>
        </div>
        <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="reg-title">
            <table class="rtable">
                <thead>
                    <tr>
                        <th>Clé</th>
                        <th>Boutique principale</th>
                        <th>Durée</th>
                        <th>Statut</th>
                        <th>Expiration</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($licences as $lic)
                        <tr>
                            <th>
                                <div class="flex items-center gap-2">
                                    <code class="font-mono text-xs font-extrabold">{{ $lic->cle_licence }}</code>
                                    <button type="button" class="btn btn-ghost btn-sm" onclick="copyText('{{ $lic->cle_licence }}', this)" title="Copier"><i class="bi bi-clipboard"></i></button>
                                </div>
                                @if ($lic->note)<div class="mt-0.5 text-xs font-normal text-slate-500">{{ $lic->note }}</div>@endif
                            </th>
                            <td data-label="Boutique">
                                @if ($lic->boutique)
                                    <div class="text-right sm:text-left">
                                        <a href="{{ route('admin.boutiques.show', $lic->boutique) }}" class="font-bold text-brand-700 hover:underline">{{ $lic->boutique->nom }}</a>
                                        <div class="text-xs text-slate-500">{{ $lic->boutique->nature?->name ?? 'Non classée' }}</div>
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </td>
                            <td data-label="Durée">{{ $lic->duree_jours >= 90000 ? 'À vie' : $lic->duree_jours . ' j' }}</td>
                            <td data-label="Statut">
                                <span class="badge {{ match($lic->statut) { 'active' => 'tone-emerald', 'inutilisee' => 'tone-amber', default => 'tone-rose' } }}">
                                    {{ $lic->statut === 'inutilisee' ? 'En attente' : ucfirst($lic->statut) }}
                                </span>
                            </td>
                            <td data-label="Expiration" class="text-xs text-slate-600">
                                {{ $lic->duree_jours >= 90000 ? 'Illimitée' : ($lic->date_expiration?->format('d/m/Y') ?? '—') }}
                            </td>
                            <td class="cell-actions">
                                <div class="flex items-center justify-end gap-1.5">
                                    @if ($lic->boutique)
                                        <form method="POST" action="{{ route('admin.boutiques.superviser', $lic->boutique) }}" target="_blank">
                                            @csrf
                                            <button type="submit" class="btn btn-supervise btn-sm" title="Superviser {{ $lic->boutique->nom }}">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                        </form>
                                    @endif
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
                        <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">Aucune clé trouvée.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($licences->hasPages())
            <div class="border-t border-slate-200 px-4 py-3 sm:px-5">{{ $licences->links() }}</div>
        @endif
    </section>
</div>

{{-- Dialog : Générer une clé --}}
<dialog id="lic-generate" class="modal" aria-labelledby="lg-title" closedby="any">
    <div class="modal-head">
        <h1 id="lg-title" class="text-base font-extrabold">Générer une clé d'activation</h1>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="{{ route('admin.licences.store') }}" class="flex min-h-0 flex-1 flex-col">
        @csrf
        <div class="modal-body space-y-4">
            <div>
                <label for="lg-shop" class="label">Boutique principale *</label>
                <select id="lg-shop" name="boutique_id" required autofocus class="field">
                    <option value="">Choisir un réseau...</option>
                    @foreach ($rootsParNature as $nat => $list)
                        <optgroup label="{{ $nat }}">
                            @foreach ($list as $b)
                                <option value="{{ $b->id }}">{{ $b->nom }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="lg-duree" class="label">Durée *</label>
                <select id="lg-duree" name="duree_jours" class="field" onchange="toggleCustomDays(this, 'lg-custom-wrap')">
                    <option value="30">1 mois (30 jours)</option>
                    <option value="90">3 mois (90 jours)</option>
                    <option value="180">6 mois (180 jours)</option>
                    <option value="365" selected>1 an (365 jours)</option>
                    <option value="99999">À vie (Illimité)</option>
                    <option value="custom">Durée personnalisée...</option>
                </select>
            </div>
            <div id="lg-custom-wrap" class="hidden">
                <input type="hidden" name="duree_mode" value="preset">
                <label for="lg-custom" class="label">Nombre de jours</label>
                <input id="lg-custom" type="number" name="duree_jours_custom" min="1" class="field">
            </div>
            <div><label for="lg-note" class="label">Note (optionnel)</label><input id="lg-note" type="text" name="note" class="field" placeholder="ex: Règlement annuel"></div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-key-fill"></i> Générer</button>
        </div>
    </form>
</dialog>

{{-- Dialog : Prolongation directe --}}
<dialog id="lic-prolong" class="modal" aria-labelledby="lp-title" closedby="any">
    <div class="modal-head">
        <h1 id="lp-title" class="text-base font-extrabold">Prolongation directe d'un réseau</h1>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="" id="lp-form" class="flex min-h-0 flex-1 flex-col" onsubmit="return submitDirectProlong(event)">
        @csrf
        <div class="modal-body space-y-4">
            <div>
                <label for="lp-shop" class="label">Boutique principale *</label>
                <select id="lp-shop" required autofocus class="field">
                    <option value="">Choisir un réseau...</option>
                    @foreach ($rootsParNature as $nat => $list)
                        <optgroup label="{{ $nat }}">
                            @foreach ($list as $b)
                                <option value="{{ route('admin.boutiques.prolonger-licence', $b) }}">{{ $b->nom }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="lp-duree" class="label">Durée à ajouter *</label>
                <select id="lp-duree" name="duree_jours" class="field" onchange="toggleCustomDays(this, 'lp-custom-wrap')">
                    <option value="30">1 mois (30 jours)</option>
                    <option value="90">3 mois (90 jours)</option>
                    <option value="180">6 mois (180 jours)</option>
                    <option value="365" selected>1 an (365 jours)</option>
                    <option value="99999">À vie (Illimité)</option>
                    <option value="custom">Durée personnalisée...</option>
                </select>
            </div>
            <div id="lp-custom-wrap" class="hidden">
                <input type="hidden" name="duree_mode" value="preset">
                <label for="lp-custom" class="label">Nombre de jours</label>
                <input id="lp-custom" type="number" name="duree_jours_custom" min="1" class="field">
            </div>
            <div><label for="lp-note" class="label">Note (optionnel)</label><input id="lp-note" type="text" name="note" class="field"></div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" class="btn btn-success"><i class="bi bi-clock-history"></i> Prolonger</button>
        </div>
    </form>
</dialog>

@include('admin.partials.dialog-prolong')
<script>
    function submitDirectProlong(event) {
        const url = document.getElementById('lp-shop').value;
        if (!url) { event.preventDefault(); return false; }
        document.getElementById('lp-form').action = url;
        return true;
    }
</script>
@endsection
