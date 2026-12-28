@extends('layouts.admin')
@section('title', "Vue d'ensemble")

@section('content')
<div class="space-y-6">
    <!-- En-tête exécutif -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <div class="inline-flex items-center gap-2 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-indigo-700 mb-2">
                <span class="h-1.5 w-1.5 rounded-full bg-indigo-600"></span> Pilotage central · Données commerciales masquées
            </div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">Vue d'ensemble</h1>
            <p class="mt-1 text-sm text-slate-500">Supervision technique du réseau de boutiques, suivi des licences et santé infrastructure.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn btn-supervise" data-open="quick-supervise-dialog">
                <i class="bi bi-shield-check text-indigo-300"></i> Superviser une boutique
            </button>
            <button type="button" class="btn btn-primary" data-open="create-network">
                <i class="bi bi-plus-lg"></i> Nouveau réseau
            </button>
        </div>
    </div>

    <!-- Canvas Topologie Workflow Live (Style n8n) -->
    <section class="n8n-canvas p-4 sm:p-5 overflow-hidden" aria-label="Topologie serveur temps réel">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-[#ff6d5a]/15 text-[#ff6d5a]"><i class="bi bi-diagram-3-fill"></i></span>
                <div>
                    <h2 class="text-sm font-extrabold n8n-title leading-none">Topologie Serveur en Direct</h2>
                    <p class="text-[11px] n8n-muted mt-0.5">Flux d'exécution API → Laravel → MySQL → Alertes Telegram (actualisé toutes les 5 s)</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span class="badge {{ $telemetry['status_5xx_24h'] > 0 ? 'tone-rose' : 'tone-emerald' }}" id="dash-health-badge">
                    <span class="h-1.5 w-1.5 rounded-full {{ $telemetry['status_5xx_24h'] > 0 ? 'bg-rose-500' : 'bg-emerald-500' }} animate-pulse"></span>
                    {{ $telemetry['success_rate'] }}% disponibilité
                </span>
                <a href="{{ route('admin.monitoring.index') }}" class="btn btn-ghost btn-sm">
                    <i class="bi bi-telegram text-sky-400"></i> Configurer Telegram →
                </a>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-5 items-center relative">
            <!-- Nœud 1 : Clients -->
            <div class="n8n-node">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-500/15 text-indigo-400"><i class="bi bi-laptop"></i></span>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold n8n-title truncate">Clients Web / App</div>
                        <div class="text-[10px] n8n-muted">Trigger HTTP</div>
                    </div>
                </div>
                <div class="mt-2.5 flex items-center justify-between text-[11px]">
                    <span class="n8n-muted">Réseaux</span>
                    <strong class="font-mono n8n-title">{{ $kpis['reseaux'] }} (+{{ $kpis['filiales'] }})</strong>
                </div>
                <span class="n8n-port n8n-port-right hidden md:block"></span>
            </div>

            <!-- Nœud 2 : Trafic API -->
            <a href="{{ route('admin.monitoring.index') }}" class="n8n-node block">
                <span class="n8n-port n8n-port-left hidden md:block"></span>
                <div class="flex items-center gap-2.5">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#ff6d5a]/15 text-[#ff6d5a]"><i class="bi bi-activity"></i></span>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold n8n-title truncate">API Gateway</div>
                        <div class="text-[10px] n8n-muted">Trafic en direct</div>
                    </div>
                </div>
                <div class="mt-2.5 flex items-baseline justify-between">
                    <span id="dash-rpm" class="text-xl font-extrabold font-mono text-[#ff6d5a]">{{ $telemetry['rpm_current'] }}</span>
                    <span class="text-[10px] n8n-muted">req/min · <span id="dash-24h">{{ $telemetry['total_24h'] }}</span>/24h</span>
                </div>
                <span class="n8n-port n8n-port-right hidden md:block"></span>
            </a>

            <!-- Nœud 3 : Laravel Engine -->
            <a href="{{ route('admin.diagnostics.index') }}" class="n8n-node block">
                <span class="n8n-port n8n-port-left hidden md:block"></span>
                <div class="flex items-center gap-2.5">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-amber-400"><i class="bi bi-cpu-fill"></i></span>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold n8n-title truncate">Moteur Laravel</div>
                        <div class="text-[10px] n8n-muted">PHP {{ $telemetry['system']['php_version'] }}</div>
                    </div>
                </div>
                <div class="mt-2.5 flex items-center justify-between text-[11px]">
                    <span class="n8n-muted">Latence moy.</span>
                    <strong class="font-mono n8n-title"><span id="dash-lat">{{ $telemetry['avg_latency_ms'] }}</span> ms</strong>
                </div>
                <span class="n8n-port n8n-port-right hidden md:block"></span>
            </a>

            <!-- Nœud 4 : MySQL & Backups -->
            <a href="{{ route('admin.backups.index') }}" class="n8n-node block">
                <span class="n8n-port n8n-port-left hidden md:block"></span>
                <div class="flex items-center gap-2.5">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-400"><i class="bi bi-database-check"></i></span>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold n8n-title truncate">MySQL &amp; Drive</div>
                        <div class="text-[10px] n8n-muted">Ping <span id="dash-dbping">{{ $telemetry['system']['db_ping_ms'] }}</span> ms</div>
                    </div>
                </div>
                <div class="mt-2.5 flex items-center justify-between text-[11px]">
                    <span class="n8n-muted">Backup</span>
                    <strong class="font-mono {{ $systemHealth['backup_fresh'] ? 'text-emerald-400' : 'text-amber-400' }}">{{ $systemHealth['backup_fresh'] ? 'À jour' : 'À vérifier' }}</strong>
                </div>
                <span class="n8n-port n8n-port-right hidden md:block"></span>
            </a>

            <!-- Nœud 5 : Bot Telegram -->
            <a href="{{ route('admin.monitoring.index') }}" class="n8n-node block">
                <span class="n8n-port n8n-port-left hidden md:block"></span>
                <div class="flex items-center gap-2.5">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-sky-400"><i class="bi bi-telegram"></i></span>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold n8n-title truncate">Alertes Telegram</div>
                        <div class="text-[10px] n8n-muted">Erreurs 500</div>
                    </div>
                </div>
                <div class="mt-2.5 flex items-center justify-between text-[11px]">
                    <span class="badge {{ $telemetry['telegram']['configured'] ? 'tone-emerald' : 'tone-amber' }} !text-[10px]">
                        {{ $telemetry['telegram']['configured'] ? 'ACTIF' : 'OFF' }}
                    </span>
                    <strong class="font-mono n8n-title">{{ $telemetry['telegram']['sent_24h'] }} / 24h</strong>
                </div>
            </a>
        </div>
    </section>

    <script>
        (function(){
            const url = @json(route('admin.telemetry.live'));
            setInterval(async () => {
                try {
                    const r = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!r.ok) return;
                    const d = await r.json();
                    const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
                    set('dash-rpm', d.rpm_current ?? 0);
                    set('dash-24h', d.total_24h ?? 0);
                    set('dash-lat', d.avg_latency_ms ?? 0);
                    set('dash-dbping', d.system?.db_ping_ms ?? 0);
                } catch(e) {}
            }, 5000);
        })();
    </script>

    <!-- KPIs Exécutifs -->
    <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <div class="kpi-card">
            <div class="flex items-center justify-between">
                <span class="label !mb-0">Réseaux actifs</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600"><i class="bi bi-diagram-3-fill"></i></span>
            </div>
            <div class="mt-2 text-3xl font-extrabold text-slate-900 font-mono">{{ $kpis['reseaux'] }}</div>
            <div class="mt-1 text-xs font-medium text-slate-500">+ {{ $kpis['filiales'] }} filiale(s) rattachée(s)</div>
        </div>

        <div class="kpi-card">
            <div class="flex items-center justify-between">
                <span class="label !mb-0">Licences en règle</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600"><i class="bi bi-patch-check-fill"></i></span>
            </div>
            <div class="mt-2 text-3xl font-extrabold text-emerald-600 font-mono">{{ $kpis['actives'] }}</div>
            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                <span>{{ $kpis['bientot'] }} à renouveler</span>
                @if (($kpis['critiques_j3'] ?? 0) > 0)<span class="badge tone-rose">{{ $kpis['critiques_j3'] }} J-3</span>@endif
                @if (($kpis['alertes_j7'] ?? 0) > 0)<span class="badge tone-amber">{{ $kpis['alertes_j7'] }} J-7</span>@endif
            </div>
        </div>

        <div class="kpi-card">
            <div class="flex items-center justify-between">
                <span class="label !mb-0">Expirées / suspendues</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-rose-50 text-rose-600"><i class="bi bi-exclamation-octagon-fill"></i></span>
            </div>
            <div class="mt-2 text-3xl font-extrabold font-mono {{ ($kpis['expirees'] + $kpis['suspendues']) > 0 ? 'text-rose-600' : 'text-slate-900' }}">
                {{ $kpis['expirees'] + $kpis['suspendues'] }}
            </div>
            <div class="mt-1 text-xs font-medium text-slate-500">{{ $kpis['expirees'] }} expirée(s) · {{ $kpis['suspendues'] }} suspendue(s)</div>
        </div>

        <div class="kpi-card">
            <div class="flex items-center justify-between">
                <span class="label !mb-0">Comptes utilisateurs</span>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-slate-700"><i class="bi bi-people-fill"></i></span>
            </div>
            <div class="mt-2 text-3xl font-extrabold text-slate-900 font-mono">{{ $kpis['utilisateurs'] }}</div>
            <div class="mt-1 text-xs font-medium text-slate-500">rattachés aux boutiques</div>
        </div>
    </div>

    <!-- Santé Serveur & Sauvegardes -->
    <section class="card overflow-hidden" aria-labelledby="health-title">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 bg-slate-50/70 px-5 py-3.5">
            <div class="flex items-center gap-2">
                <i class="bi bi-hdd-rack-fill text-brand-600"></i>
                <h2 id="health-title" class="text-sm font-extrabold text-slate-900">Santé Serveur, Sauvegardes &amp; Erreurs</h2>
            </div>
            <div class="flex items-center gap-3 text-xs font-bold">
                <a href="{{ route('admin.diagnostics.index') }}" class="text-slate-600 hover:text-brand-600">Diagnostic complet →</a>
                <a href="{{ route('admin.backups.index') }}" class="text-brand-600 hover:underline">Sauvegardes &amp; Drive →</a>
            </div>
        </div>
        <div class="grid gap-3.5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-4">
            <div class="rounded-xl border border-slate-200/90 bg-slate-50/50 p-3.5 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="label !mb-0">Disque VPS</span>
                    <span class="badge {{ $systemHealth['disk_used_pct'] >= 80 ? 'tone-rose' : ($systemHealth['disk_used_pct'] >= 65 ? 'tone-amber' : 'tone-emerald') }}">
                        {{ $systemHealth['disk_used_pct'] }} %
                    </span>
                </div>
                <div class="text-lg font-extrabold font-mono text-slate-900">{{ $systemHealth['disk_free_gb'] }} Go libres</div>
                <div class="h-1.5 w-full rounded-full bg-slate-200 overflow-hidden">
                    <div class="h-full rounded-full {{ $systemHealth['disk_used_pct'] >= 80 ? 'bg-rose-500' : 'bg-emerald-500' }}"
                        style="width: {{ min(100, $systemHealth['disk_used_pct']) }}%"></div>
                </div>
                <div class="text-[11px] text-slate-500">{{ $systemHealth['disk_used_gb'] }} / {{ $systemHealth['disk_total_gb'] }} Go utilisés</div>
            </div>

            <div class="rounded-xl border border-slate-200/90 bg-slate-50/50 p-3.5 space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="label !mb-0">Archive locale (.sql.gz)</span>
                    <span class="badge {{ $systemHealth['backup_fresh'] ? 'tone-emerald' : 'tone-amber' }}">
                        {{ $systemHealth['backup_fresh'] ? 'À jour' : 'À vérifier' }}
                    </span>
                </div>
                <div class="text-lg font-extrabold font-mono text-slate-900">{{ $systemHealth['backups_mb'] }} Mo</div>
                <div class="text-[11px] text-slate-500">Dernière : {{ $systemHealth['last_backup_formatted'] ?? 'Aucune' }}</div>
            </div>

            <div class="rounded-xl border border-slate-200/90 bg-slate-50/50 p-3.5 space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="label !mb-0">Google Drive</span>
                    <span class="badge {{ $systemHealth['drive_connected'] ? ($systemHealth['drive_last_status'] === 'error' ? 'tone-rose' : 'tone-emerald') : 'tone-slate' }}">
                        {{ $systemHealth['drive_connected'] ? ($systemHealth['drive_last_status'] === 'error' ? 'Erreur' : 'Connecté') : 'Inactif' }}
                    </span>
                </div>
                <div class="truncate text-sm font-bold text-slate-900">{{ $systemHealth['drive_email'] ?? 'Non connecté' }}</div>
                <div class="text-[11px] text-slate-500 truncate">
                    {{ $systemHealth['drive_last_sync'] ? 'Synchro : ' . $systemHealth['drive_last_sync'] : 'Configurer dans Sauvegardes' }}
                </div>
            </div>

            <a href="{{ route('admin.diagnostics.index') }}" class="rounded-xl border border-slate-200/90 bg-slate-50/50 p-3.5 space-y-1.5 hover:border-brand-300 transition-colors">
                <div class="flex items-center justify-between">
                    <span class="label !mb-0">Erreurs API (aujourd'hui)</span>
                    <span class="badge {{ $systemHealth['errors_today'] > 0 ? 'tone-rose' : 'tone-emerald' }}">
                        {{ $systemHealth['errors_today'] === 0 ? 'RAS' : $systemHealth['errors_today'] . ' alerte(s)' }}
                    </span>
                </div>
                <div class="text-lg font-extrabold font-mono {{ $systemHealth['errors_today'] > 0 ? 'text-rose-600' : 'text-emerald-700' }}">
                    {{ $systemHealth['errors_today'] }}
                </div>
                <div class="text-[11px] text-brand-600 font-bold">Ouvrir le journal Laravel →</div>
            </a>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-5">
        <!-- Licences à traiter -->
        <section class="card lg:col-span-3 overflow-hidden" aria-labelledby="todo-title">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 bg-slate-50/70 px-5 py-3.5">
                <div class="flex items-center gap-2">
                    <h2 id="todo-title" class="text-sm font-extrabold text-slate-900">Réseaux à traiter en priorité</h2>
                    @if (($kpis['critiques_j3'] ?? 0) > 0)
                        <span class="badge tone-rose">{{ $kpis['critiques_j3'] }} critique(s) &le; 3j</span>
                    @endif
                </div>
                <a href="{{ route('admin.licences.index') }}" class="text-xs font-bold text-brand-600 hover:underline">Toutes les licences →</a>
            </div>
            @forelse ($aSurveiller as $b)
                <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3.5 last:border-0 hover:bg-slate-50/70">
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('admin.boutiques.show', $b) }}" class="block truncate text-sm font-bold text-slate-900 hover:text-brand-600">{{ $b->nom }}</a>
                        <div class="truncate text-xs text-slate-500">{{ $b->nature?->name ?? 'Non classée' }} · {{ $b->creator?->name ?? '—' }}</div>
                    </div>
                    @include('admin.partials.state-badge', ['state' => $states[$b->id]])
                    <div class="flex items-center gap-1.5">
                        <form method="POST" action="{{ route('admin.boutiques.superviser', $b) }}" target="_blank">
                            @csrf
                            <button type="submit" class="btn btn-supervise btn-sm" title="Se connecter dans cette boutique pour supervision">
                                <i class="bi bi-eye-fill text-indigo-300"></i>
                            </button>
                        </form>
                        <button type="button" class="btn btn-success btn-sm" data-open="prolong-dialog"
                            data-action="{{ route('admin.boutiques.prolonger-licence', $b) }}" data-fill-nom="{{ $b->nom }}">
                            <i class="bi bi-clock-history"></i> Prolonger
                        </button>
                    </div>
                </div>
            @empty
                <div class="px-5 py-10 text-center text-sm text-slate-500">
                    <i class="bi bi-check2-circle text-3xl text-emerald-500"></i>
                    <p class="mt-2 font-semibold">Tout est en règle. Aucune licence critique.</p>
                </div>
            @endforelse
        </section>

        <!-- Répartition par nature -->
        <section class="card lg:col-span-2 overflow-hidden" aria-labelledby="nat-title">
            <div class="border-b border-slate-200/80 bg-slate-50/70 px-5 py-3.5">
                <h2 id="nat-title" class="text-sm font-extrabold text-slate-900">Réseaux par nature</h2>
            </div>
            <ul class="divide-y divide-slate-100">
                @forelse ($parNature as $nom => $row)
                    <li class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50/70">
                        <a href="{{ route('admin.boutiques.index') }}" class="truncate text-sm font-bold text-slate-800 hover:text-brand-600">{{ $nom }}</a>
                        <span class="flex items-center gap-1.5 text-xs shrink-0">
                            <span class="badge tone-indigo">{{ $row['reseaux'] }} réseau(x)</span>
                            @if ($row['filiales'] > 0)<span class="badge tone-slate">+{{ $row['filiales'] }} fil.</span>@endif
                        </span>
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-sm text-slate-500">Aucun réseau pour le moment.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <!-- Derniers réseaux avec accès supervision -->
    <section class="card overflow-hidden" aria-labelledby="last-title">
        <div class="flex items-center justify-between border-b border-slate-200/80 bg-slate-50/70 px-5 py-3.5">
            <h2 id="last-title" class="text-sm font-extrabold text-slate-900">Derniers réseaux créés</h2>
            <a href="{{ route('admin.boutiques.index') }}" class="text-xs font-bold text-brand-600 hover:underline">Voir tout le réseau →</a>
        </div>
        <div class="grid gap-3.5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
            @forelse ($derniers as $b)
                <div class="rounded-xl border border-slate-200 p-4 flex flex-col justify-between gap-3 hover:border-brand-300 transition-colors bg-white">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <a href="{{ route('admin.boutiques.show', $b) }}" class="truncate text-sm font-extrabold text-slate-900 hover:text-brand-600">{{ $b->nom }}</a>
                            @include('admin.partials.state-badge', ['state' => $states[$b->id]])
                        </div>
                        <div class="mt-1 truncate text-xs text-slate-500">{{ $b->nature?->name ?? 'Non classée' }} · créé le {{ $b->created_at?->format('d/m/Y') }}</div>
                    </div>
                    <div class="flex items-center gap-2 pt-2 border-t border-slate-100">
                        <a href="{{ route('admin.boutiques.show', $b) }}" class="btn btn-ghost btn-sm flex-1">Fiche réseau</a>
                        <form method="POST" action="{{ route('admin.boutiques.superviser', $b) }}" target="_blank" class="flex-1">
                            @csrf
                            <button type="submit" class="btn btn-supervise btn-sm w-full">
                                <i class="bi bi-eye-fill text-indigo-300"></i> Superviser
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-500">Aucun réseau.</p>
            @endforelse
        </div>
    </section>
</div>

@include('admin.partials.dialog-create-network')
@include('admin.partials.dialog-prolong')
@endsection
