@extends('layouts.admin')
@section('title', 'Trafic & Telegram')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <div class="inline-flex items-center gap-2 rounded-full border border-[#ff6d5a]/30 bg-[#ff6d5a]/10 px-3 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-[#ff6d5a] mb-2">
                <span class="h-1.5 w-1.5 rounded-full bg-[#ff6d5a] animate-ping"></span> Observabilité Temps Réel · Flux Serveur &amp; Bot Telegram
            </div>
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl n8n-title">Trafic Serveur &amp; Alertes Telegram</h1>
            <p class="mt-1 text-sm n8n-muted">Surveillez les requêtes API en direct et recevez chaque erreur 500 détaillée instantanément sur Telegram.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span id="mon-live-pill" class="badge {{ $telemetry['telegram']['configured'] ? 'tone-emerald' : 'tone-amber' }}">
                <i class="bi bi-telegram"></i>
                {{ $telemetry['telegram']['configured'] ? 'Telegram Actif' : 'Telegram Inactif' }}
            </span>
            <button type="button" id="btn-refresh-telemetry" class="btn btn-ghost btn-sm">
                <i class="bi bi-arrow-clockwise"></i> Actualiser
            </button>
        </div>
    </div>

    <!-- KPI Strip -->
    <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-5">
        <div class="kpi-card">
            <span class="label !mb-1">Trafic Live</span>
            <div class="flex items-baseline gap-1.5">
                <span id="mon-rpm" class="text-3xl font-extrabold font-mono text-[#ff6d5a]">{{ $telemetry['rpm_current'] }}</span>
                <span class="text-xs font-semibold n8n-muted">req/min</span>
            </div>
            <div class="mt-1 text-[11px] n8n-muted">Moy. 5 min : <strong id="mon-rpm5">{{ $telemetry['rpm_avg_5m'] }}</strong></div>
        </div>

        <div class="kpi-card">
            <span class="label !mb-1">Requêtes (24h)</span>
            <div id="mon-total24" class="text-3xl font-extrabold font-mono n8n-title">{{ $telemetry['total_24h'] }}</div>
            <div class="mt-1 text-[11px] text-emerald-500 font-semibold">Succès : <span id="mon-rate">{{ $telemetry['success_rate'] }}</span>%</div>
        </div>

        <div class="kpi-card">
            <span class="label !mb-1">Erreurs 5xx (24h)</span>
            <div id="mon-5xx" class="text-3xl font-extrabold font-mono {{ $telemetry['status_5xx_24h'] > 0 ? 'text-rose-500' : 'text-emerald-500' }}">{{ $telemetry['status_5xx_24h'] }}</div>
            <div class="mt-1 text-[11px] n8n-muted">4xx : <span id="mon-4xx">{{ $telemetry['status_4xx_24h'] }}</span></div>
        </div>

        <div class="kpi-card">
            <span class="label !mb-1">Latence API</span>
            <div class="flex items-baseline gap-1">
                <span id="mon-lat" class="text-3xl font-extrabold font-mono n8n-title">{{ $telemetry['avg_latency_ms'] }}</span>
                <span class="text-xs n8n-muted">ms</span>
            </div>
            <div class="mt-1 text-[11px] n8n-muted">Pic : <span id="mon-latmax">{{ $telemetry['max_latency_ms'] }}</span> ms</div>
        </div>

        <div class="kpi-card col-span-2 lg:col-span-1">
            <span class="label !mb-1">Charge Serveur</span>
            <div class="text-3xl font-extrabold font-mono n8n-title">{{ $telemetry['system']['load_1m'] }}</div>
            <div class="mt-1 text-[11px] n8n-muted">
                DB {{ $telemetry['system']['db_ping_ms'] }} ms · Disque {{ $telemetry['system']['disk_used_pct'] }}%
            </div>
        </div>
    </div>

    <!-- Graphe Trafic 30 dernières minutes + Config Telegram -->
    <div class="grid gap-6 xl:grid-cols-5">
        <!-- Colonne gauche : Graphe & Routes -->
        <div class="space-y-6 xl:col-span-3">
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between gap-2 border-b n8n-divider px-5 py-3.5">
                    <div class="flex items-center gap-2">
                        <i class="bi bi-graph-up text-[#ff6d5a]"></i>
                        <h2 class="text-sm font-extrabold n8n-title">Trafic des 30 dernières minutes</h2>
                    </div>
                    <span class="text-[11px] font-mono n8n-muted" id="mon-ts">Mis à jour : {{ $telemetry['timestamp'] }}</span>
                </div>
                <div class="p-5">
                    <div id="mon-chart" class="flex h-44 items-end gap-1">
                        @php $max30 = max(1, collect($telemetry['series_30m'])->max('total')); @endphp
                        @foreach ($telemetry['series_30m'] as $pt)
                            @php $h = $pt['total'] > 0 ? max(8, round(($pt['total'] / $max30) * 100)) : 3; @endphp
                            <div class="group relative flex-1 flex flex-col items-center justify-end h-full" title="{{ $pt['label'] }} · {{ $pt['total'] }} req · {{ $pt['s5xx'] }} err 5xx">
                                <div class="w-full rounded-t-md transition-all {{ $pt['s5xx'] > 0 ? 'bg-rose-500' : 'bg-[#ff6d5a]' }}"
                                    style="height: {{ $h }}%; opacity: {{ $pt['total'] > 0 ? 0.9 : 0.2 }};"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-2 flex items-center justify-between text-[10px] font-mono n8n-muted">
                        <span>{{ $telemetry['series_30m'][0]['label'] ?? '' }}</span>
                        <span class="inline-flex items-center gap-3">
                            <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-[#ff6d5a]"></span> Requêtes</span>
                            <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-rose-500"></span> Erreurs 5xx</span>
                        </span>
                        <span>{{ $telemetry['series_30m'][count($telemetry['series_30m'])-1]['label'] ?? '' }}</span>
                    </div>
                </div>
            </section>

            <!-- Top Routes & Flux Live -->
            <div class="grid gap-5 md:grid-cols-2">
                <section class="card overflow-hidden">
                    <div class="border-b n8n-divider px-5 py-3.5">
                        <h2 class="text-sm font-extrabold n8n-title flex items-center gap-2">
                            <i class="bi bi-signpost-split text-indigo-400"></i> Top Routes API (24h)
                        </h2>
                    </div>
                    <div id="mon-top-routes" class="divide-y n8n-divide">
                        @forelse ($telemetry['top_routes'] as $rt)
                            <div class="px-4 py-2.5 space-y-1">
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="font-mono font-semibold truncate n8n-title">{{ $rt['route'] }}</span>
                                    <span class="font-mono font-bold text-[#ff6d5a] shrink-0">{{ $rt['count'] }}</span>
                                </div>
                                <div class="h-1.5 w-full rounded-full n8n-track overflow-hidden">
                                    <div class="h-full rounded-full bg-[#ff6d5a]" style="width: {{ min(100, $rt['pct']) }}%"></div>
                                </div>
                            </div>
                        @empty
                            <div class="p-6 text-center text-xs n8n-muted">Aucune requête API enregistrée pour l'instant.</div>
                        @endforelse
                    </div>
                </section>

                <section class="card overflow-hidden">
                    <div class="border-b n8n-divider px-5 py-3.5">
                        <h2 class="text-sm font-extrabold n8n-title flex items-center gap-2">
                            <i class="bi bi-shop text-emerald-400"></i> Boutiques les plus actives
                        </h2>
                    </div>
                    <div id="mon-top-boutiques" class="divide-y n8n-divide">
                        @forelse ($telemetry['top_boutiques'] as $bt)
                            <div class="flex items-center justify-between gap-3 px-4 py-2.5 text-xs">
                                <span class="font-bold truncate n8n-title">{{ $bt['nom'] }}</span>
                                <span class="badge tone-emerald font-mono">{{ $bt['requests'] }} req</span>
                            </div>
                        @empty
                            <div class="p-6 text-center text-xs n8n-muted">Trafic par boutique visible dès les prochains appels API.</div>
                        @endforelse
                    </div>
                </section>
            </div>

            <!-- Flux temps réel des requêtes -->
            <section class="card overflow-hidden">
                <div class="border-b n8n-divider px-5 py-3.5 flex items-center justify-between">
                    <h2 class="text-sm font-extrabold n8n-title flex items-center gap-2">
                        <i class="bi bi-broadcast text-emerald-400"></i> Flux d'événements API en direct
                    </h2>
                    <span class="badge tone-slate text-[10px]">15 derniers</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b n8n-divider text-[10px] uppercase tracking-wider n8n-muted">
                                <th class="px-4 py-2">Heure</th>
                                <th class="px-4 py-2">Route</th>
                                <th class="px-4 py-2">Statut</th>
                                <th class="px-4 py-2 text-right">Latence</th>
                            </tr>
                        </thead>
                        <tbody id="mon-live-events" class="divide-y n8n-divide font-mono text-[11px]">
                            @forelse ($telemetry['live_events'] as $ev)
                                <tr>
                                    <td class="px-4 py-2 n8n-muted">{{ $ev['time'] }}</td>
                                    <td class="px-4 py-2 n8n-title truncate max-w-[260px]">
                                        <span class="font-bold text-[#ff6d5a]">{{ $ev['method'] }}</span> {{ $ev['route'] }}
                                    </td>
                                    <td class="px-4 py-2">
                                        <span class="badge {{ $ev['status'] >= 500 ? 'tone-rose' : ($ev['status'] >= 400 ? 'tone-amber' : 'tone-emerald') }}">{{ $ev['status'] }}</span>
                                    </td>
                                    <td class="px-4 py-2 text-right n8n-muted">{{ $ev['ms'] }} ms</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-6 text-center n8n-muted font-sans">En attente d'événements API…</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <!-- Colonne droite : Connexion Bot Telegram & Historique -->
        <div class="space-y-6 xl:col-span-2">
            <section class="card overflow-hidden">
                <div class="border-b n8n-divider px-5 py-3.5 flex items-center justify-between">
                    <h2 class="text-sm font-extrabold n8n-title flex items-center gap-2">
                        <i class="bi bi-telegram text-sky-500 text-base"></i> Alertes Bot Telegram
                    </h2>
                    <span class="badge {{ $telegramCfg['enabled'] && $telegramCfg['has_token'] ? 'tone-emerald' : 'tone-amber' }}">
                        {{ $telegramCfg['enabled'] && $telegramCfg['has_token'] ? 'Connecté' : 'À configurer' }}
                    </span>
                </div>

                <div class="p-5 space-y-4">
                    <!-- Guide rapide -->
                    <div class="rounded-xl border border-sky-500/25 bg-sky-500/10 p-3.5 text-xs space-y-1.5">
                        <div class="font-extrabold text-sky-400">Connexion rapide en 3 étapes :</div>
                        <ol class="list-decimal list-inside space-y-1 n8n-muted">
                            <li>Sur Telegram, ouvrez <strong>@BotFather</strong> → <code>/newbot</code> → copiez le <strong>Bot Token</strong>.</li>
                            <li>Envoyez <code>/start</code> à votre nouveau bot.</li>
                            <li>Récupérez votre <strong>Chat ID</strong> via <strong>@userinfobot</strong> et collez-le ci-dessous.</li>
                        </ol>
                    </div>

                    <form method="POST" action="{{ route('admin.monitoring.telegram.save') }}" class="space-y-3.5">
                        @csrf
                        <div>
                            <label class="label">Bot Token Telegram (chiffré en BDD)</label>
                            <input type="password" name="telegram_bot_token" class="field font-mono text-xs"
                                placeholder="{{ $telegramCfg['has_token'] ? 'Actuel : ' . $telegramCfg['bot_token_masked'] . ' (laisser vide pour conserver)' : '123456789:AAH...' }}">
                        </div>

                        <div>
                            <label class="label">Chat ID destinataire (ou groupe admin)</label>
                            <input type="text" name="telegram_chat_id" value="{{ $telegramCfg['chat_id'] }}" class="field font-mono text-xs" placeholder="Ex: 987654321 ou -1001234567890">
                        </div>

                        <div class="space-y-2 pt-1">
                            <label class="flex items-center justify-between gap-3 rounded-xl border n8n-divider p-3 cursor-pointer text-xs">
                                <span class="font-bold n8n-title">Activer les notifications Telegram</span>
                                <input type="checkbox" name="telegram_enabled" value="1" {{ $telegramCfg['enabled'] ? 'checked' : '' }} class="h-4 w-4 accent-[#ff6d5a]">
                            </label>
                            <label class="flex items-center justify-between gap-3 rounded-xl border n8n-divider p-3 cursor-pointer text-xs">
                                <span><strong class="n8n-title block">Erreurs 500 &amp; Exceptions</strong><span class="n8n-muted">URL, boutique, user, IP, fichier:ligne &amp; trace</span></span>
                                <input type="checkbox" name="telegram_notify_500" value="1" {{ $telegramCfg['notify_500'] ? 'checked' : '' }} class="h-4 w-4 accent-[#ff6d5a]">
                            </label>
                            <label class="flex items-center justify-between gap-3 rounded-xl border n8n-divider p-3 cursor-pointer text-xs">
                                <span><strong class="n8n-title block">Échecs de sauvegarde / Drive</strong><span class="n8n-muted">Alerte si le backup quotidien échoue</span></span>
                                <input type="checkbox" name="telegram_notify_backup_fail" value="1" {{ $telegramCfg['notify_backup_fail'] ? 'checked' : '' }} class="h-4 w-4 accent-[#ff6d5a]">
                            </label>
                            <label class="flex items-center justify-between gap-3 rounded-xl border n8n-divider p-3 cursor-pointer text-xs">
                                <span><strong class="n8n-title block">Connexions SuperAdmin</strong><span class="n8n-muted">Notifier chaque connexion à /admin</span></span>
                                <input type="checkbox" name="telegram_notify_admin_login" value="1" {{ $telegramCfg['notify_admin_login'] ? 'checked' : '' }} class="h-4 w-4 accent-[#ff6d5a]">
                            </label>
                        </div>

                        <div class="flex flex-wrap gap-2 pt-2">
                            <button type="submit" class="btn btn-primary flex-1">
                                <i class="bi bi-check2-circle"></i> Enregistrer Telegram
                            </button>
                        </div>
                    </form>

                    <form method="POST" action="{{ route('admin.monitoring.telegram.test') }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost w-full">
                            <i class="bi bi-send-fill text-sky-500"></i> Envoyer une alerte test sur Telegram
                        </button>
                    </form>
                </div>
            </section>

            <!-- Historique alertes Telegram -->
            <section class="card overflow-hidden">
                <div class="border-b n8n-divider px-5 py-3.5">
                    <h2 class="text-sm font-extrabold n8n-title flex items-center gap-2">
                        <i class="bi bi-bell-fill text-amber-400"></i> Dernières alertes envoyées
                    </h2>
                </div>
                <div class="divide-y n8n-divide">
                    @forelse ($telemetry['recent_alerts'] as $al)
                        <div class="p-3.5 text-xs space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold n8n-title truncate">{{ $al->title }}</span>
                                <span class="badge {{ $al->delivered ? 'tone-emerald' : 'tone-rose' }}">{{ $al->delivered ? 'Envoyée' : 'Échec' }}</span>
                            </div>
                            <div class="text-[11px] font-mono n8n-muted">
                                {{ $al->created_at?->format('d/m H:i:s') }} · {{ $al->event_type }} {{ $al->route ? '· ' . $al->route : '' }}
                            </div>
                            @if (!$al->delivered && $al->response_summary)
                                <div class="text-[11px] text-rose-400">{{ $al->response_summary }}</div>
                            @endif
                        </div>
                    @empty
                        <div class="p-6 text-center text-xs n8n-muted">Aucune alerte Telegram envoyée pour l'instant.</div>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</div>

<script>
(() => {
    const endpoint = @json(route('admin.telemetry.live'));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    async function refreshTelemetry() {
        try {
            const res = await fetch(endpoint, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) return;
            const d = await res.json();
            document.getElementById('mon-rpm').textContent = d.rpm_current ?? 0;
            document.getElementById('mon-rpm5').textContent = d.rpm_avg_5m ?? 0;
            document.getElementById('mon-total24').textContent = d.total_24h ?? 0;
            document.getElementById('mon-rate').textContent = d.success_rate ?? 100;
            document.getElementById('mon-5xx').textContent = d.status_5xx_24h ?? 0;
            document.getElementById('mon-4xx').textContent = d.status_4xx_24h ?? 0;
            document.getElementById('mon-lat').textContent = d.avg_latency_ms ?? 0;
            document.getElementById('mon-latmax').textContent = d.max_latency_ms ?? 0;
            document.getElementById('mon-ts').textContent = 'Mis à jour : ' + (d.timestamp || '');

            const chart = document.getElementById('mon-chart');
            if (chart && Array.isArray(d.series_30m)) {
                const max = Math.max(1, ...d.series_30m.map(p => p.total || 0));
                chart.innerHTML = d.series_30m.map(p => {
                    const h = p.total > 0 ? Math.max(8, Math.round((p.total / max) * 100)) : 3;
                    const cls = p.s5xx > 0 ? 'bg-rose-500' : 'bg-[#ff6d5a]';
                    const op = p.total > 0 ? 0.9 : 0.2;
                    return `<div class="group relative flex-1 flex flex-col items-center justify-end h-full" title="${esc(p.label)} · ${p.total} req · ${p.s5xx} err 5xx"><div class="w-full rounded-t-md transition-all ${cls}" style="height:${h}%;opacity:${op}"></div></div>`;
                }).join('');
            }

            const routes = document.getElementById('mon-top-routes');
            if (routes && Array.isArray(d.top_routes) && d.top_routes.length) {
                routes.innerHTML = d.top_routes.map(rt => `
                    <div class="px-4 py-2.5 space-y-1">
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <span class="font-mono font-semibold truncate n8n-title">${esc(rt.route)}</span>
                            <span class="font-mono font-bold text-[#ff6d5a] shrink-0">${rt.count}</span>
                        </div>
                        <div class="h-1.5 w-full rounded-full n8n-track overflow-hidden">
                            <div class="h-full rounded-full bg-[#ff6d5a]" style="width:${Math.min(100, rt.pct)}%"></div>
                        </div>
                    </div>`).join('');
            }

            const evEl = document.getElementById('mon-live-events');
            if (evEl && Array.isArray(d.live_events) && d.live_events.length) {
                evEl.innerHTML = d.live_events.map(ev => {
                    const tone = ev.status >= 500 ? 'tone-rose' : (ev.status >= 400 ? 'tone-amber' : 'tone-emerald');
                    return `<tr>
                        <td class="px-4 py-2 n8n-muted">${esc(ev.time)}</td>
                        <td class="px-4 py-2 n8n-title truncate max-w-[260px]"><span class="font-bold text-[#ff6d5a]">${esc(ev.method)}</span> ${esc(ev.route)}</td>
                        <td class="px-4 py-2"><span class="badge ${tone}">${ev.status}</span></td>
                        <td class="px-4 py-2 text-right n8n-muted">${ev.ms} ms</td>
                    </tr>`;
                }).join('');
            }
        } catch {}
    }

    document.getElementById('btn-refresh-telemetry')?.addEventListener('click', refreshTelemetry);
    setInterval(refreshTelemetry, 5000);
})();
</script>
@endsection
