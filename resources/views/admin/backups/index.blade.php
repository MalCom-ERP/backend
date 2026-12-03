@extends('layouts.admin')
@section('title', 'Sauvegardes')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Sauvegardes &amp; dumps SQL</h1>
            <p class="mt-1 text-sm text-slate-500">
                Archives automatiques par compte principal (boutique principale + filiales) et export SQL complet à la demande.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.backups.run-now') }}">
                @csrf
                <button type="submit" class="btn btn-success"><i class="bi bi-arrow-repeat"></i> Sauvegarder maintenant</button>
            </form>
            <a href="{{ route('admin.backups.dump-global') }}" class="btn btn-primary">
                <i class="bi bi-cloud-arrow-down-fill"></i> Dump global SQL
            </a>
        </div>
    </div>

    {{-- Statut planification --}}
    <div class="card card-pad flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-2.5 text-sm font-bold">
            <span class="badge tone-emerald"><i class="bi bi-clock-fill"></i> Planifié (02h00 UTC · rotation quotidienne : seule la dernière sauvegarde est conservée)</span>
            <span class="text-slate-600">{{ $principalAccounts->count() }} compte(s) principal(aux) couvert(s)</span>
        </div>
        <div class="text-xs font-semibold text-slate-500">
            Dernière exécution : <strong class="font-mono text-slate-800">{{ $lastBackupMeta['last_run_formatted'] ?? 'Aucune encore' }}</strong>
        </div>
    </div>

    {{-- Comptes principaux classés par nature --}}
    @forelse ($parNature as $natureNom => $accounts)
        <section class="card overflow-hidden" aria-labelledby="bk-{{ \Illuminate\Support\Str::slug($natureNom) }}">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-3 sm:px-5">
                <h2 id="bk-{{ \Illuminate\Support\Str::slug($natureNom) }}" class="text-sm font-extrabold">{{ $natureNom }}</h2>
                <span class="badge tone-indigo">{{ $accounts->count() }} réseau(x)</span>
            </div>

            <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="bk-{{ \Illuminate\Support\Str::slug($natureNom) }}">
                <table class="rtable">
                    <thead>
                        <tr>
                            <th>Réseau / Admin principal</th>
                            <th>Filiales</th>
                            <th>Dernière archive</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($accounts as $acc)
                            <tr>
                                <th>
                                    <a href="{{ route('admin.boutiques.show', $acc->principale) }}" class="font-extrabold hover:text-brand-600">
                                        {{ $acc->principale->nom }}
                                    </a>
                                    <div class="text-xs font-medium text-slate-500">{{ $acc->user->name }} · {{ $acc->user->email }}</div>
                                </th>
                                <td data-label="Filiales">
                                    <span class="badge {{ $acc->filiales_count > 0 ? 'tone-indigo' : 'tone-slate' }}">{{ $acc->filiales_count }} filiale(s)</span>
                                </td>
                                <td data-label="Dernière archive" class="text-xs text-slate-600">
                                    @if ($acc->latest_backup)
                                        <span class="font-mono font-bold text-slate-800">{{ $acc->latest_backup['date'] }}</span>
                                        <span class="text-slate-400">({{ $acc->latest_backup['size_kb'] }} Ko)</span>
                                    @else
                                        <span class="text-slate-400">Aucune archive disque</span>
                                    @endif
                                </td>
                                <td class="cell-actions">
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <a href="{{ route('admin.backups.dump-account', $acc->user) }}" class="btn btn-primary btn-sm">
                                            <i class="bi bi-download"></i> Dump SQL
                                        </a>
                                        @if ($acc->latest_backup)
                                            <a href="{{ route('admin.backups.download', ['file' => $acc->latest_backup['relative_path']]) }}" class="btn btn-ghost btn-sm" title="Télécharger dernière archive">
                                                <i class="bi bi-file-earmark-arrow-down"></i> Archive
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @empty
        <div class="card card-pad py-10 text-center text-sm text-slate-500">Aucun compte principal à sauvegarder.</div>
    @endforelse

    {{-- Archives globales sur disque --}}
    @if (!empty($globalBackups))
        <section class="card overflow-hidden" aria-labelledby="gb-title">
            <div class="border-b border-slate-200 bg-slate-50 px-4 py-3 sm:px-5">
                <h2 id="gb-title" class="text-sm font-extrabold">Archives globales sur le serveur ({{ count($globalBackups) }})</h2>
            </div>
            <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="gb-title">
                <table class="rtable">
                    <thead>
                        <tr>
                            <th>Fichier</th>
                            <th>Date</th>
                            <th>Taille</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($globalBackups as $file)
                            <tr>
                                <th class="font-mono text-xs">{{ $file['filename'] }}</th>
                                <td data-label="Date" class="text-xs text-slate-600">{{ $file['date'] }}</td>
                                <td data-label="Taille" class="font-mono text-xs">{{ $file['size_kb'] }} Ko</td>
                                <td class="cell-actions">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <a href="{{ route('admin.backups.download', ['file' => $file['relative_path']]) }}" class="btn btn-ghost btn-sm">Télécharger</a>
                                        <form method="POST" action="{{ route('admin.backups.delete') }}"
                                            onsubmit="return confirmSubmit(event, 'Supprimer cette archive ?', '{{ addslashes($file['filename']) }}', 'Supprimer')">
                                            @csrf @method('DELETE')
                                            <input type="hidden" name="file" value="{{ $file['relative_path'] }}">
                                            <button type="submit" class="btn btn-soft-danger btn-sm"><i class="bi bi-trash3"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
@endsection
