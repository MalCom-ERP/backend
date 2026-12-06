@extends('layouts.admin')
@section('title', 'Réseau de boutiques')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">Réseau de boutiques</h1>
            <p class="mt-1 text-sm text-slate-500">
                <strong>{{ $roots->count() }} boutique(s) principale(s)</strong> classée(s) par nature. Ouvrez une boutique pour voir ses filiales ou connectez-vous directement en mode Supervision.
            </p>
        </div>
        <button type="button" class="btn btn-primary" data-open="create-network">
            <i class="bi bi-plus-lg"></i> Nouveau réseau
        </button>
    </div>

    {{-- Filtres --}}
    <form method="GET" action="{{ route('admin.boutiques.index') }}" class="card card-pad grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="lg:col-span-5">
            <label for="f-q" class="label">Recherche</label>
            <input id="f-q" type="search" name="q" value="{{ request('q') }}" class="field" placeholder="Boutique, admin, téléphone, e-mail...">
        </div>
        <div class="lg:col-span-3">
            <label for="f-nature" class="label">Nature</label>
            <select id="f-nature" name="nature_id" class="field" onchange="this.form.submit()">
                <option value="">Toutes les natures</option>
                @foreach ($natures as $n)
                    <option value="{{ $n->id }}" @selected((string) request('nature_id') === (string) $n->id)>{{ $n->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-2">
            <label for="f-statut" class="label">Statut licence</label>
            <select id="f-statut" name="statut" class="field" onchange="this.form.submit()">
                <option value="">Tous</option>
                <option value="active" @selected(request('statut') === 'active')>Active</option>
                <option value="illimitee" @selected(request('statut') === 'illimitee')>À vie</option>
                <option value="bientot" @selected(request('statut') === 'bientot')>Expire bientôt</option>
                <option value="expiree" @selected(request('statut') === 'expiree')>Expirée</option>
                <option value="suspendue" @selected(request('statut') === 'suspendue')>Suspendue</option>
            </select>
        </div>
        <div class="flex items-end gap-2 lg:col-span-2">
            <button type="submit" class="btn btn-primary flex-1"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->hasAny(['q', 'nature_id', 'statut']))
                <a href="{{ route('admin.boutiques.index') }}" class="btn btn-ghost btn-sm" title="Réinitialiser"><i class="bi bi-arrow-counterclockwise"></i></a>
            @endif
        </div>
    </form>

    {{-- Groupes par nature --}}
    @forelse ($parNature as $natureNom => $items)
        <section class="card overflow-hidden" aria-labelledby="nat-{{ \Illuminate\Support\Str::slug($natureNom) }}">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 bg-slate-50/70 px-4 py-3 sm:px-5">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-600 border border-brand-200/70">
                        <i class="bi bi-shop-window"></i>
                    </span>
                    <h2 id="nat-{{ \Illuminate\Support\Str::slug($natureNom) }}" class="text-sm font-extrabold text-slate-900">{{ $natureNom }}</h2>
                </div>
                <span class="badge tone-indigo">{{ $items->count() }} boutique(s) principale(s)</span>
            </div>

            <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="nat-{{ \Illuminate\Support\Str::slug($natureNom) }}">
                <table class="rtable">
                    <thead>
                        <tr>
                            <th>Boutique principale</th>
                            <th>Admin principal</th>
                            <th>Filiales</th>
                            <th>Licence</th>
                            <th class="text-right">Actions &amp; Supervision</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $b)
                            @php $state = $b->licenceState(); @endphp
                            <tr>
                                <th>
                                    <a href="{{ route('admin.boutiques.show', $b) }}" class="text-sm font-extrabold text-slate-900 hover:text-brand-600">
                                        {{ $b->nom }}
                                    </a>
                                    <div class="mt-0.5 text-xs font-medium text-slate-500">
                                        {{ $b->telephone ?: '—' }} @if($b->adresse) · {{ $b->adresse }} @endif
                                    </div>
                                </th>
                                <td data-label="Admin">
                                    <div class="text-right sm:text-left">
                                        <div class="font-bold text-slate-800">{{ $b->creator?->name ?? '—' }}</div>
                                        <div class="text-xs text-slate-500">{{ $b->creator?->email ?? '' }}</div>
                                    </div>
                                </td>
                                <td data-label="Filiales">
                                    <span class="badge {{ $b->filiales_count > 0 ? 'tone-indigo' : 'tone-slate' }}">
                                        {{ $b->filiales_count }} filiale(s)
                                    </span>
                                </td>
                                <td data-label="Licence">
                                    <div class="flex flex-col items-end gap-0.5 sm:items-start">
                                        @include('admin.partials.state-badge', ['state' => $state])
                                        @if ($b->date_expiration_licence && $state['key'] !== 'illimitee')
                                            <span class="text-[11px] text-slate-500">Jusqu'au {{ $b->date_expiration_licence->format('d/m/Y') }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="cell-actions">
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <form method="POST" action="{{ route('admin.boutiques.superviser', $b) }}" target="_blank">
                                            @csrf
                                            <button type="submit" class="btn btn-supervise btn-sm" title="Ouvrir l'application MalCom dans cette boutique">
                                                <i class="bi bi-eye-fill text-indigo-300"></i> Superviser
                                            </button>
                                        </form>
                                        <a href="{{ route('admin.boutiques.show', $b) }}" class="btn btn-primary btn-sm">
                                            <i class="bi bi-diagram-3"></i> Gérer
                                        </a>
                                        <button type="button" class="btn btn-success btn-sm" data-open="prolong-dialog"
                                            data-action="{{ route('admin.boutiques.prolonger-licence', $b) }}" data-fill-nom="{{ $b->nom }}" title="Prolonger la licence">
                                            <i class="bi bi-clock-history"></i>
                                        </button>
                                        <form method="POST" action="{{ route('admin.boutiques.toggle-status', $b) }}"
                                            onsubmit="return confirmSubmit(event, '{{ $b->is_active ? 'Suspendre' : 'Activer' }} {{ addslashes($b->nom) }} ?', '{{ $b->is_active ? 'La boutique principale et ses filiales seront suspendues.' : 'La boutique principale et ses filiales seront réactivées.' }}', '{{ $b->is_active ? 'Suspendre' : 'Activer' }}')">
                                            @csrf
                                            <button type="submit" class="btn btn-ghost btn-sm" title="{{ $b->is_active ? 'Suspendre' : 'Activer' }}">
                                                <i class="bi {{ $b->is_active ? 'bi-pause-fill text-amber-600' : 'bi-play-fill text-emerald-600' }}"></i>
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
            <i class="bi bi-shop text-3xl text-slate-300"></i>
            <p class="mt-2 font-semibold">Aucune boutique principale ne correspond à ces critères.</p>
        </div>
    @endforelse
</div>

@include('admin.partials.dialog-create-network')
@include('admin.partials.dialog-prolong')
@endsection
