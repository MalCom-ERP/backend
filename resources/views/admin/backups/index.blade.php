@extends('layouts.admin')
@section('title', 'Sauvegardes')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Sauvegardes &amp; Google Drive</h1>
            <p class="mt-1 text-sm text-slate-500">
                Archives compressées (.sql.gz) par compte principal (boutique principale + filiales) et synchronisation hors-site Google Drive.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.backups.run-now') }}">
                @csrf
                <button type="submit" class="btn btn-success"><i class="bi bi-arrow-repeat"></i> Sauvegarder maintenant</button>
            </form>
            <a href="{{ route('admin.backups.dump-global', ['gzip' => 1]) }}" class="btn btn-primary">
                <i class="bi bi-file-earmark-zip-fill"></i> Dump global .sql.gz
            </a>
            <a href="{{ route('admin.backups.dump-global') }}" class="btn btn-ghost">
                <i class="bi bi-cloud-arrow-down-fill"></i> .sql brut
            </a>
        </div>
    </div>

    {{-- Statut planification --}}
    <div class="card card-pad flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap items-center gap-2.5 text-sm font-bold">
            <span class="badge tone-emerald"><i class="bi bi-clock-fill"></i> Planifié (02h00 UTC · .sql.gz · dernière sauvegarde uniquement)</span>
            <span class="text-slate-600">{{ $principalAccounts->count() }} compte(s) principal(aux) couvert(s)</span>
        </div>
        <div class="text-xs font-semibold text-slate-500">
            Dernière exécution : <strong class="font-mono text-slate-800">{{ $lastBackupMeta['last_run_formatted'] ?? 'Aucune encore' }}</strong>
        </div>
    </div>

    {{-- Sauvegarde hors-site Google Drive (.sql.gz) --}}
    <section class="card overflow-hidden" aria-labelledby="gdrive-title">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-3 sm:px-5">
            <div class="flex items-center gap-2.5">
                <i class="bi bi-google text-brand-600"></i>
                <h2 id="gdrive-title" class="text-sm font-extrabold">Copie hors-site Google Drive (.sql.gz)</h2>
            </div>
            @if ($driveConnected)
                <span class="badge tone-emerald">
                    <i class="bi bi-check-circle-fill"></i> Connecté {{ !empty($driveConfig['connected_email']) ? '· ' . $driveConfig['connected_email'] : '' }}
                </span>
            @elseif ($driveConfigured)
                <span class="badge tone-amber"><i class="bi bi-key-fill"></i> Identifiants prêts · Connexion OAuth requise</span>
            @else
                <span class="badge tone-slate"><i class="bi bi-cloud-slash"></i> Non configuré</span>
            @endif
        </div>

        <div class="p-4 sm:p-5 space-y-4">
            @if ($driveConnected)
                <div class="flex flex-col gap-3 rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="text-xs text-slate-700 space-y-1">
                        <div>
                            Dossier cible : <strong class="font-mono text-slate-900">{{ $driveConfig['folder_name'] ?? 'MalCom-Backups' }}</strong>
                            @if (!empty($driveConfig['folder_id']))
                                <span class="text-slate-400 font-mono">({{ $driveConfig['folder_id'] }})</span>
                            @endif
                        </div>
                        <div>
                            Dernière synchro :
                            <strong class="font-mono text-slate-900">
                                {{ !empty($driveConfig['last_sync_at']) ? \Illuminate\Support\Carbon::parse($driveConfig['last_sync_at'])->format('d/m/Y à H:i') : 'Pas encore envoyée' }}
                            </strong>
                            @if (!empty($driveConfig['last_uploaded_files']))
                                &bull; {{ count($driveConfig['last_uploaded_files']) }} fichier(s) .sql.gz envoyé(s)
                            @endif
                        </div>
                        @if (($driveConfig['last_sync_status'] ?? '') === 'error' && !empty($driveConfig['last_error']))
                            <div class="font-bold text-rose-700">Dernière erreur : {{ $driveConfig['last_error'] }}</div>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.backups.gdrive.sync') }}">
                            @csrf
                            <button type="submit" class="btn btn-success btn-sm">
                                <i class="bi bi-cloud-upload-fill"></i> Sauvegarder &amp; envoyer sur Drive
                            </button>
                        </form>
                        <form method="POST" action="{{ route('admin.backups.gdrive.disconnect') }}"
                            onsubmit="return confirmSubmit(event, 'Déconnecter Google Drive ?', 'Les futures sauvegardes resteront sur le VPS tant que Google Drive ne sera pas reconnecté.', 'Déconnecter')">
                            @csrf
                            <button type="submit" class="btn btn-soft-danger btn-sm">
                                <i class="bi bi-plug"></i> Déconnecter
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div class="text-xs text-slate-600">
                    <span class="font-bold text-slate-800">URI de redirection OAuth Google Cloud :</span>
                    <code class="ml-1 font-mono text-[11px] text-brand-700 break-all">{{ $driveRedirectUri }}</code>
                </div>
                <button type="button" class="btn btn-ghost btn-sm self-start sm:self-auto" onclick="copyText('{{ $driveRedirectUri }}', this)">
                    <i class="bi bi-clipboard"></i> Copier l'URI
                </button>
            </div>

            <form method="POST" action="{{ route('admin.backups.gdrive.config') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 items-end">
                @csrf
                <div>
                    <label class="label" for="gd-client-id">Client ID Google</label>
                    <input id="gd-client-id" type="text" name="client_id" class="field" required
                        value="{{ old('client_id', $driveConfig['client_id'] ?? '') }}" placeholder="xxxx.apps.googleusercontent.com">
                </div>
                <div>
                    <label class="label" for="gd-client-secret">Client Secret {{ !empty($driveConfig['client_secret']) ? '(laisser vide = conserver)' : '' }}</label>
                    <input id="gd-client-secret" type="password" name="client_secret" class="field"
                        placeholder="{{ !empty($driveConfig['client_secret']) ? '••••••••••••' : 'GOCSPX-...' }}">
                </div>
                <div>
                    <label class="label" for="gd-folder-name">Dossier Drive (ou ID optionnel)</label>
                    <input id="gd-folder-name" type="text" name="folder_name" class="field"
                        value="{{ old('folder_name', $driveConfig['folder_name'] ?? 'MalCom-Backups') }}" placeholder="MalCom-Backups">
                </div>
                <div class="flex flex-col gap-2">
                    <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                        <input type="checkbox" name="include_accounts" value="1" class="rounded border-slate-300 text-brand-600"
                            {{ !empty($driveConfig['include_accounts']) ? 'checked' : '' }}>
                        Inclure les archives par compte principal
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary btn-sm flex-1">
                            <i class="bi bi-save"></i> Enregistrer
                        </button>
                        @if ($driveConfigured)
                            <a href="{{ route('admin.backups.gdrive.connect') }}" class="btn btn-success btn-sm">
                                <i class="bi bi-google"></i> {{ $driveConnected ? 'Réautoriser' : 'Connecter Google Drive' }}
                            </a>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    </section>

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
                                        <a href="{{ route('admin.backups.dump-account', ['user' => $acc->user, 'gzip' => 1]) }}" class="btn btn-primary btn-sm">
                                            <i class="bi bi-download"></i> .sql.gz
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
