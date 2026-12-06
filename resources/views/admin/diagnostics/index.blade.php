@extends('layouts.admin')
@section('title', 'Diagnostic & Logs')

@section('content')
<div class="space-y-6">
    {{-- En-tête --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Diagnostic serveur &amp; Journaux</h1>
            <p class="mt-1 text-sm text-slate-500">
                Inspection des exceptions Laravel, santé disque/sauvegardes et ouverture directe d'une session client pour reproduire un incident.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.diagnostics.clear-cache') }}">
                @csrf
                <button type="submit" class="btn btn-ghost">
                    <i class="bi bi-arrow-repeat"></i> Vider les caches Laravel
                </button>
            </form>
            <form method="POST" action="{{ route('admin.diagnostics.clear-log') }}"
                onsubmit="return confirmSubmit(event, 'Purger laravel.log ?', 'Toutes les entrées actuelles du journal seront supprimées sur le serveur.', 'Purger le journal')">
                @csrf
                <button type="submit" class="btn btn-soft-danger">
                    <i class="bi bi-trash3"></i> Purger laravel.log
                </button>
            </form>
        </div>
    </div>

    {{-- KPIs Santé Serveur --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Erreurs aujourd’hui</p>
                    <p class="mt-2 text-3xl font-extrabold {{ ($errorsToday ?? 0) > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                        {{ $errorsToday ?? 0 }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">ERROR / CRITICAL / EMERGENCY</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ ($errorsToday ?? 0) > 0 ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600' }}">
                    <i class="bi {{ ($errorsToday ?? 0) > 0 ? 'bi-exclamation-triangle-fill' : 'bi-shield-check' }} text-lg"></i>
                </span>
            </div>
        </div>

        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Taille laravel.log</p>
                    <p class="mt-2 text-3xl font-extrabold text-slate-900">{{ number_format($logSizeMb ?? 0, 2) }} <span class="text-base font-bold text-slate-400">Mo</span></p>
                    <p class="mt-1 text-xs text-slate-500">{{ count($entries ?? []) }} entrée(s) affichée(s)</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-700">
                    <i class="bi bi-file-earmark-text text-lg"></i>
                </span>
            </div>
        </div>

        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="label">Disque serveur</p>
                    <p class="mt-2 text-3xl font-extrabold {{ ($systemHealth['disk_used_pct'] ?? 0) > 85 ? 'text-rose-600' : 'text-slate-900' }}">
                        {{ $systemHealth['disk_used_pct'] ?? 0 }}<span class="text-base font-bold text-slate-400">%</span>
                    </p>
                    <p class="mt-1 text-xs text-slate-500">{{ $systemHealth['disk_free_gb'] ?? 0 }} Go libres / {{ $systemHealth['disk_total_gb'] ?? 0 }} Go</p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <i class="bi bi-hdd-stack text-lg"></i>
                </span>
            </div>
        </div>

        <div class="kpi-card">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="label">Google Drive &amp; Backups</p>
                    <p class="mt-2 text-lg font-extrabold {{ !empty($systemHealth['drive_connected']) ? 'text-emerald-700' : 'text-amber-600' }}">
                        {{ !empty($systemHealth['drive_connected']) ? 'Connecté' : 'Non connecté' }}
                    </p>
                    <p class="mt-1 truncate text-xs text-slate-500" title="{{ $systemHealth['drive_email'] ?? '' }}">
                        {{ $systemHealth['last_backup_formatted'] ?? 'Aucune sauvegarde récente' }} ({{ $systemHealth['backups_mb'] ?? 0 }} Mo)
                    </p>
                </div>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ !empty($systemHealth['backup_fresh']) ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600' }}">
                    <i class="bi bi-cloud-check text-lg"></i>
                </span>
            </div>
        </div>
    </div>

    @if (!empty($systemHealth['drive_last_error']))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            <span class="font-bold">Dernière alerte synchronisation Drive :</span> {{ $systemHealth['drive_last_error'] }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        {{-- Journal Laravel --}}
        <section class="card card-pad xl:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900">Journaux d’erreurs Laravel</h2>
                    <p class="text-xs text-slate-500">Exceptions récentes capturées par le serveur API.</p>
                </div>
                <form method="GET" action="{{ route('admin.diagnostics.index') }}" class="flex flex-wrap items-center gap-2">
                    <select name="level" class="field !min-h-[2.25rem] !w-auto !py-1 !text-xs">
                        <option value="" @selected(($levelFilter ?? '') === '')>Tous niveaux</option>
                        <option value="ERROR" @selected(($levelFilter ?? '') === 'ERROR')>ERROR</option>
                        <option value="CRITICAL" @selected(($levelFilter ?? '') === 'CRITICAL')>CRITICAL</option>
                        <option value="WARNING" @selected(($levelFilter ?? '') === 'WARNING')>WARNING</option>
                        <option value="INFO" @selected(($levelFilter ?? '') === 'INFO')>INFO</option>
                    </select>
                    <input type="search" name="q" value="{{ $search ?? '' }}" placeholder="Filtrer message, route, boutique..." class="field !min-h-[2.25rem] !w-52 !py-1 !text-xs">
                    <button type="submit" class="btn btn-primary btn-sm">Filtrer</button>
                </form>
            </div>

            <div class="mt-4 space-y-3">
                @forelse ($entries ?? [] as $entry)
                    @php
                        $lvl = strtoupper($entry['level'] ?? 'INFO');
                        $lvlClass = match ($lvl) {
                            'EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR' => 'tone-rose',
                            'WARNING' => 'tone-amber',
                            default => 'tone-slate',
                        };
                    @endphp
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="badge {{ $lvlClass }} font-mono">{{ $lvl }}</span>
                                <span class="font-mono text-xs font-semibold text-slate-500">{{ $entry['timestamp'] ?? '-' }}</span>
                            </div>
                        </div>
                        <p class="mt-2 break-words font-mono text-xs font-semibold text-slate-900">{{ $entry['headline'] ?? '' }}</p>

                        @if (!empty($entry['trace']))
                            <details class="mt-2">
                                <summary class="cursor-pointer select-none text-xs font-bold text-brand-700 hover:underline">
                                    Afficher la stack trace complète
                                </summary>
                                <pre class="mt-2 max-h-72 overflow-auto rounded-xl bg-slate-900 p-3 font-mono text-[11px] leading-relaxed text-slate-100">{{ trim(($entry['full'] ?? '') . "\n" . ($entry['trace'] ?? '')) }}</pre>
                            </details>
                        @endif
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed border-slate-200 py-12 text-center">
                        <p class="text-sm font-bold text-slate-700">Aucune entrée de journal correspondant aux filtres.</p>
                        <p class="mt-1 text-xs text-slate-500">Le fichier laravel.log est vide ou sain.</p>
                    </div>
                @endforelse
            </div>
        </section>

        {{-- Accès rapide Supervision --}}
        <aside class="card card-pad h-fit">
            <div class="border-b border-slate-100 pb-4">
                <h2 class="text-base font-extrabold text-slate-900">Supervision client directe</h2>
                <p class="text-xs text-slate-500">Ouvrez instantanément la session d’une boutique principale pour reproduire un ticket support.</p>
            </div>

            <div class="mt-4 space-y-4">
                @forelse ($rootsParNature ?? [] as $natureNom => $principales)
                    <div>
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">{{ $natureNom }}</span>
                            <span class="badge tone-slate">{{ $principales->count() }}</span>
                        </div>
                        <div class="space-y-1.5">
                            @foreach ($principales as $b)
                                <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 bg-slate-50/80 px-3 py-2">
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.boutiques.show', $b) }}" class="block truncate text-xs font-bold text-slate-900 hover:text-brand-700">
                                            {{ $b->nom }}
                                        </a>
                                        <p class="truncate text-[11px] text-slate-500">
                                            {{ $b->filiales_count ?? 0 }} filiale(s) · {{ $b->users_count ?? 0 }} util.
                                        </p>
                                    </div>
                                    <form method="POST" action="{{ route('admin.boutiques.superviser', $b) }}" target="_blank" class="shrink-0">
                                        @csrf
                                        <button type="submit" class="btn btn-supervise btn-sm">
                                            <i class="bi bi-eye"></i> Superviser
                                        </button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Aucune boutique principale enregistrée.</p>
                @endforelse
            </div>
        </aside>
    </div>
</div>
@endsection
