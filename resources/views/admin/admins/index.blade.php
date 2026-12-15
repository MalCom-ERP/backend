@extends('layouts.admin')
@section('title', 'Comptes & quotas')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Comptes &amp; quotas</h1>
            <p class="mt-1 text-sm text-slate-500">
                Uniquement les <strong>{{ $comptes->count() }} administrateur(s) principaux</strong> de boutiques, classés par nature, pour gérer leur quota d'établissements.
            </p>
        </div>
        <button type="button" class="btn btn-primary" data-open="create-network">
            <i class="bi bi-plus-lg"></i> Nouveau réseau
        </button>
    </div>

    {{-- KPIs --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Comptes principaux</p>
                    <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ $comptes->count() }}</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <i class="bi bi-people-fill text-lg"></i>
                </span>
            </div>
        </div>
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Comptes actifs</p>
                    <p class="mt-2 text-3xl font-extrabold text-emerald-600">{{ $comptes->filter(fn ($c) => (bool) ($c->user?->is_active))->count() }}</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <i class="bi bi-check-circle-fill text-lg"></i>
                </span>
            </div>
        </div>
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Boutiques principales</p>
                    <p class="mt-2 text-3xl font-extrabold text-brand-700">{{ $comptes->sum(fn ($c) => $c->principales->count()) }}</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-700">
                    <i class="bi bi-shop text-lg"></i>
                </span>
            </div>
        </div>
    </div>

    {{-- Filtres --}}
    <form method="GET" action="{{ route('admin.admins.index') }}" class="card card-pad grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="lg:col-span-6">
            <label for="a-q" class="label">Recherche</label>
            <input id="a-q" type="search" name="q" value="{{ request('q') }}" class="field" placeholder="Nom ou e-mail de l'administrateur principal...">
        </div>
        <div class="lg:col-span-4">
            <label for="a-nature" class="label">Nature</label>
            <select id="a-nature" name="nature_id" class="field" onchange="this.form.submit()">
                <option value="">Toutes les natures</option>
                @foreach ($natures as $n)
                    <option value="{{ $n->id }}" @selected((string) request('nature_id') === (string) $n->id)>{{ $n->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end gap-2 lg:col-span-2">
            <button type="submit" class="btn btn-primary flex-1"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->hasAny(['q', 'nature_id']))
                <a href="{{ route('admin.admins.index') }}" class="btn btn-ghost btn-sm" title="Réinitialiser"><i class="bi bi-arrow-counterclockwise"></i></a>
            @endif
        </div>
    </form>

    {{-- Groupes par nature --}}
    @forelse ($parNature as $natureNom => $items)
        <section class="card overflow-hidden" aria-labelledby="adm-{{ \Illuminate\Support\Str::slug($natureNom) }}">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-3 sm:px-5">
                <h2 id="adm-{{ \Illuminate\Support\Str::slug($natureNom) }}" class="text-sm font-extrabold text-slate-900">{{ $natureNom }}</h2>
                <span class="badge tone-indigo">{{ $items->count() }} admin(s) principal(aux)</span>
            </div>

            <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="adm-{{ \Illuminate\Support\Str::slug($natureNom) }}">
                <table class="rtable">
                    <thead>
                        <tr>
                            <th>Administrateur principal</th>
                            <th>Boutique principale</th>
                            <th>Occupation</th>
                            <th>Quota maximal</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $c)
                            @php
                                $u = $c->user;
                                $pct = $c->limit > 0 ? min(100, round(($c->used / $c->limit) * 100)) : 100;
                            @endphp
                            <tr>
                                <th>
                                    <div class="font-extrabold text-slate-900">{{ $u->name }}</div>
                                    <div class="text-xs font-medium text-slate-500">{{ $u->email }}</div>
                                    <div class="mt-1">
                                        <span class="badge {{ $u->is_active ? 'tone-emerald' : 'tone-rose' }}">{{ $u->is_active ? 'Actif' : 'Désactivé' }}</span>
                                    </div>
                                </th>
                                <td data-label="Boutique">
                                    <div class="flex flex-col items-end gap-1.5 sm:items-start">
                                        @foreach ($c->principales as $p)
                                            <div class="flex flex-wrap items-center gap-2">
                                                <a href="{{ route('admin.boutiques.show', $p) }}" class="text-xs font-bold text-brand-700 hover:underline">
                                                    {{ $p->nom }}
                                                    @if ($p->filiales_count > 0)
                                                        <span class="text-slate-400">(+{{ $p->filiales_count }})</span>
                                                    @endif
                                                </a>
                                                <form method="POST" action="{{ route('admin.boutiques.superviser', $p) }}" target="_blank" class="inline">
                                                    @csrf
                                                    <input type="hidden" name="user_id" value="{{ $u->id }}">
                                                    <button type="submit" class="btn btn-supervise btn-sm !min-h-0 !px-2 !py-1 !text-[11px]" title="Superviser cette boutique en tant que {{ $u->name }}">
                                                        <i class="bi bi-eye"></i> Superviser
                                                    </button>
                                                </form>
                                            </div>
                                        @endforeach
                                    </div>
                                </td>
                                <td data-label="Occupation">
                                    <div class="w-28">
                                        <div class="flex justify-between text-xs font-bold">
                                            <span>{{ $c->used }} / {{ $c->limit }}</span>
                                            <span class="{{ $pct >= 100 ? 'text-rose-600' : 'text-slate-500' }}">{{ $pct }}%</span>
                                        </div>
                                        <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-slate-200">
                                            <div class="h-full {{ $pct >= 100 ? 'bg-rose-500' : 'bg-brand-600' }}" style="width: {{ $pct }}%"></div>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Quota">
                                    <form method="POST" action="{{ route('admin.admins.update-limit', $u) }}" class="flex items-center gap-1.5">
                                        @csrf
                                        <input type="number" name="boutique_limit" value="{{ $c->limit }}" min="{{ max(1, $c->used) }}" max="500"
                                            aria-label="Quota de {{ $u->name }}"
                                            class="field !min-h-9 !w-20 !px-2.5 text-center font-mono">
                                        <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                                    </form>
                                </td>
                                <td class="cell-actions">
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <button type="button" class="btn btn-ghost btn-sm" data-open="pwd-admin-dialog"
                                            data-action="{{ route('admin.users.update-password', $u) }}" data-fill-nom="{{ $u->name }}" title="Mot de passe">
                                            <i class="bi bi-key"></i>
                                        </button>
                                        <form method="POST" action="{{ route('admin.users.toggle-status', $u) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-ghost btn-sm" title="{{ $u->is_active ? 'Désactiver' : 'Activer' }}">
                                                <i class="bi {{ $u->is_active ? 'bi-person-slash text-amber-600' : 'bi-person-check text-emerald-600' }}"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @empty
        <div class="card card-pad py-12 text-center text-sm text-slate-500">
            <i class="bi bi-people text-3xl text-slate-300"></i>
            <p class="mt-2 font-semibold">Aucun administrateur principal trouvé.</p>
        </div>
    @endforelse
</div>

<dialog id="pwd-admin-dialog" class="modal" aria-labelledby="pa-title" closedby="any">
    <div class="modal-head">
        <div>
            <h1 id="pa-title" class="text-base font-extrabold">Réinitialiser le mot de passe</h1>
            <p class="text-xs text-slate-500">Administrateur : <strong data-fill="nom">—</strong></p>
        </div>
        <form method="dialog"><button class="btn btn-ghost btn-sm" value="cancel" aria-label="Fermer"><i class="bi bi-x-lg"></i></button></form>
    </div>
    <form method="POST" action="" data-dynamic-action class="flex min-h-0 flex-1 flex-col">
        @csrf
        <div class="modal-body space-y-3">
            <div><label for="pa-new" class="label">Nouveau mot de passe (min. 6) *</label><input id="pa-new" type="password" name="password" required minlength="6" autofocus class="field"></div>
            <div><label for="pa-conf" class="label">Confirmation *</label><input id="pa-conf" type="password" name="password_confirmation" required minlength="6" class="field"></div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Mettre à jour</button>
        </div>
    </form>
</dialog>

@include('admin.partials.dialog-create-network')
@endsection
