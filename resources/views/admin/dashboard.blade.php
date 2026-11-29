@extends('layouts.admin')
@section('title', "Vue d'ensemble")

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Vue d'ensemble</h1>
            <p class="mt-1 text-sm text-slate-500">Votre réseau de boutiques, leurs licences et leurs équipes — sans aucun chiffre de vente.</p>
        </div>
        <a href="{{ route('admin.boutiques.index') }}#nouveau" class="btn btn-primary" data-open="create-network">
            <i class="bi bi-plus-lg"></i> Nouveau réseau
        </a>
    </div>

    {{-- Indicateurs --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card card-pad">
            <div class="label">Réseaux (principales)</div>
            <div class="text-3xl font-extrabold">{{ $kpis['reseaux'] }}</div>
            <div class="mt-1 text-xs text-slate-500">+ {{ $kpis['filiales'] }} filiale(s)</div>
        </div>
        <div class="card card-pad">
            <div class="label">Licences en règle</div>
            <div class="text-3xl font-extrabold text-emerald-600">{{ $kpis['actives'] }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ $kpis['bientot'] }} à renouveler bientôt</div>
        </div>
        <div class="card card-pad">
            <div class="label">Expirées / suspendues</div>
            <div class="text-3xl font-extrabold {{ ($kpis['expirees'] + $kpis['suspendues']) > 0 ? 'text-rose-600' : 'text-slate-900' }}">
                {{ $kpis['expirees'] + $kpis['suspendues'] }}
            </div>
            <div class="mt-1 text-xs text-slate-500">{{ $kpis['expirees'] }} expirée(s) · {{ $kpis['suspendues'] }} suspendue(s)</div>
        </div>
        <div class="card card-pad">
            <div class="label">Utilisateurs</div>
            <div class="text-3xl font-extrabold">{{ $kpis['utilisateurs'] }}</div>
            <div class="mt-1 text-xs text-slate-500">comptes boutiques</div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-5">
        {{-- À traiter --}}
        <section class="card lg:col-span-3" aria-labelledby="todo-title">
            <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3 sm:px-5">
                <h2 id="todo-title" class="text-sm font-extrabold">À traiter en priorité</h2>
                <a href="{{ route('admin.licences.index') }}" class="text-xs font-bold text-brand-600">Toutes les licences →</a>
            </div>
            @forelse ($aSurveiller as $b)
                <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-4 py-3 last:border-0 sm:px-5">
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('admin.boutiques.show', $b) }}" class="block truncate text-sm font-bold hover:text-brand-600">{{ $b->nom }}</a>
                        <div class="truncate text-xs text-slate-500">{{ $b->nature?->name ?? 'Non classée' }} · {{ $b->creator?->name ?? '—' }}</div>
                    </div>
                    @include('admin.partials.state-badge', ['state' => $states[$b->id]])
                    <button type="button" class="btn btn-success btn-sm" data-open="prolong-dialog"
                        data-action="{{ route('admin.boutiques.prolonger-licence', $b) }}" data-fill-nom="{{ $b->nom }}">
                        <i class="bi bi-clock-history"></i> Prolonger
                    </button>
                </div>
            @empty
                <div class="px-5 py-10 text-center text-sm text-slate-500">
                    <i class="bi bi-check2-circle text-3xl text-emerald-500"></i>
                    <p class="mt-2 font-semibold">Tout est en règle. Aucune licence à traiter.</p>
                </div>
            @endforelse
        </section>

        {{-- Répartition par nature --}}
        <section class="card lg:col-span-2" aria-labelledby="nat-title">
            <div class="border-b border-slate-100 px-4 py-3 sm:px-5">
                <h2 id="nat-title" class="text-sm font-extrabold">Réseaux par nature</h2>
            </div>
            <ul class="divide-y divide-slate-100">
                @forelse ($parNature as $nom => $row)
                    <li class="flex items-center justify-between gap-3 px-4 py-3 sm:px-5">
                        <a href="{{ route('admin.boutiques.index') }}" class="truncate text-sm font-bold">{{ $nom }}</a>
                        <span class="flex items-center gap-2 text-xs">
                            <span class="badge tone-indigo">{{ $row['reseaux'] }} réseau(x)</span>
                            @if ($row['filiales'] > 0)<span class="badge tone-slate">{{ $row['filiales'] }} filiale(s)</span>@endif
                        </span>
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-sm text-slate-500">Aucun réseau pour le moment.</li>
                @endforelse
            </ul>
        </section>
    </div>

    {{-- Derniers réseaux --}}
    <section class="card" aria-labelledby="last-title">
        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3 sm:px-5">
            <h2 id="last-title" class="text-sm font-extrabold">Derniers réseaux créés</h2>
            <a href="{{ route('admin.boutiques.index') }}" class="text-xs font-bold text-brand-600">Voir le réseau →</a>
        </div>
        <div class="grid gap-3 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
            @forelse ($derniers as $b)
                <a href="{{ route('admin.boutiques.show', $b) }}" class="rounded-xl border border-slate-200 p-3 hover:border-brand-300 hover:bg-brand-50/40">
                    <div class="truncate text-sm font-bold">{{ $b->nom }}</div>
                    <div class="mt-0.5 truncate text-xs text-slate-500">{{ $b->nature?->name ?? 'Non classée' }} · créé le {{ $b->created_at?->format('d/m/Y') }}</div>
                    <div class="mt-2">@include('admin.partials.state-badge', ['state' => $states[$b->id]])</div>
                </a>
            @empty
                <p class="text-sm text-slate-500">Aucun réseau.</p>
            @endforelse
        </div>
    </section>
</div>

@include('admin.partials.dialog-create-network')
@include('admin.partials.dialog-prolong')
@endsection
