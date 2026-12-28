<?php

namespace App\Services;

use App\Http\Middleware\TrackServerTraffic;
use App\Models\ActivityLog;
use App\Models\ApiTrafficBucket;
use App\Models\Boutique;
use App\Models\TelegramAlertLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ServerTelemetryService
{
    public function getLiveSnapshot(): array
    {
        $now = now()->startOfMinute();
        $buckets = [];

        // Charger les 24 dernières heures depuis la base
        if (Schema::hasTable('api_traffic_buckets')) {
            $dbRows = ApiTrafficBucket::where('bucket_at', '>=', $now->copy()->subHours(24))
                ->orderBy('bucket_at')
                ->get();
            foreach ($dbRows as $row) {
                $key = Carbon::parse($row->bucket_at)->format('YmdHi');
                $buckets[$key] = [
                    'bucket_at' => Carbon::parse($row->bucket_at)->toDateTimeString(),
                    'total' => (int) $row->total_requests,
                    's2xx' => (int) $row->status_2xx,
                    's4xx' => (int) $row->status_4xx,
                    's5xx' => (int) $row->status_5xx,
                    'latency_sum' => (int) $row->total_latency_ms,
                    'latency_max' => (int) $row->max_latency_ms,
                    'routes' => is_array($row->top_routes) ? $row->top_routes : [],
                    'boutiques' => is_array($row->top_boutiques) ? $row->top_boutiques : [],
                ];
            }
        }

        // Fusionner les 60 dernières minutes depuis le cache (plus frais que la DB)
        for ($i = 59; $i >= 0; $i--) {
            $dt = $now->copy()->subMinutes($i);
            $key = $dt->format('YmdHi');
            $cached = Cache::get("mc_traffic_min_{$key}");
            if ($cached && is_array($cached)) {
                $buckets[$key] = $cached;
            }
        }

        ksort($buckets);

        // Construire la série 30 dernières minutes
        $series30m = [];
        $rpmCurrent = 0;
        $rpmAvg5m = 0;
        $sum5m = 0;
        for ($i = 29; $i >= 0; $i--) {
            $dt = $now->copy()->subMinutes($i);
            $key = $dt->format('YmdHi');
            $b = $buckets[$key] ?? null;
            $tot = (int) ($b['total'] ?? 0);
            $s5 = (int) ($b['s5xx'] ?? 0);
            $s4 = (int) ($b['s4xx'] ?? 0);
            $latAvg = $tot > 0 ? (int) round(($b['latency_sum'] ?? 0) / $tot) : 0;

            if ($i === 0) {
                $rpmCurrent = $tot;
            }
            if ($i < 5) {
                $sum5m += $tot;
            }

            $series30m[] = [
                'label' => $dt->format('H:i'),
                'total' => $tot,
                's2xx' => (int) ($b['s2xx'] ?? 0),
                's4xx' => $s4,
                's5xx' => $s5,
                'avg_ms' => $latAvg,
            ];
        }
        $rpmAvg5m = (int) round($sum5m / 5);

        // Agrégats 24h + top routes + top boutiques actives
        $total24h = 0;
        $s2xx24h = 0;
        $s4xx24h = 0;
        $s5xx24h = 0;
        $latSum24h = 0;
        $latMax24h = 0;
        $routesAgg = [];
        $boutiquesAgg = [];

        foreach ($buckets as $b) {
            $total24h += (int) ($b['total'] ?? 0);
            $s2xx24h += (int) ($b['s2xx'] ?? 0);
            $s4xx24h += (int) ($b['s4xx'] ?? 0);
            $s5xx24h += (int) ($b['s5xx'] ?? 0);
            $latSum24h += (int) ($b['latency_sum'] ?? 0);
            $latMax24h = max($latMax24h, (int) ($b['latency_max'] ?? 0));

            foreach (($b['routes'] ?? []) as $route => $cnt) {
                $routesAgg[$route] = ($routesAgg[$route] ?? 0) + (int) $cnt;
            }
            foreach (($b['boutiques'] ?? []) as $bid => $cnt) {
                $boutiquesAgg[$bid] = ($boutiquesAgg[$bid] ?? 0) + (int) $cnt;
            }
        }

        arsort($routesAgg);
        $topRoutes = [];
        foreach (array_slice($routesAgg, 0, 8, true) as $route => $cnt) {
            $topRoutes[] = [
                'route' => $route,
                'count' => $cnt,
                'pct' => $total24h > 0 ? round(($cnt / $total24h) * 100, 1) : 0,
            ];
        }

        arsort($boutiquesAgg);
        $topBoutiqueIds = array_map('intval', array_keys(array_slice($boutiquesAgg, 0, 6, true)));
        $boutiqueNames = empty($topBoutiqueIds)
            ? collect()
            : Boutique::whereIn('id', $topBoutiqueIds)->pluck('nom', 'id');

        $topBoutiques = [];
        foreach (array_slice($boutiquesAgg, 0, 6, true) as $bid => $cnt) {
            $topBoutiques[] = [
                'id' => (int) $bid,
                'nom' => (string) ($boutiqueNames[(int) $bid] ?? "Boutique #{$bid}"),
                'requests' => $cnt,
                'pct' => $total24h > 0 ? round(($cnt / $total24h) * 100, 1) : 0,
            ];
        }

        $avgLatency = $total24h > 0 ? (int) round($latSum24h / $total24h) : 0;
        $successRate = $total24h > 0 ? round((($total24h - $s5xx24h) / $total24h) * 100, 2) : 100.0;

        // Métriques système légères
        $sys = $this->getSystemMetrics();

        // État DB
        $dbOk = true;
        $dbPingMs = 0;
        try {
            $t0 = microtime(true);
            DB::select('SELECT 1');
            $dbPingMs = (int) round((microtime(true) - $t0) * 1000);
        } catch (\Throwable) {
            $dbOk = false;
        }

        $telegramCfg = app(TelegramAlertService::class)->getConfig();
        $recentAlerts = Schema::hasTable('telegram_alert_logs')
            ? TelegramAlertLog::orderByDesc('created_at')->limit(10)->get()
            : collect();
        $recentAudits = Schema::hasTable('activity_logs')
            ? ActivityLog::orderByDesc('created_at')->limit(12)->get()
            : collect();

        return [
            'timestamp' => now()->format('H:i:s'),
            'rpm_current' => $rpmCurrent,
            'rpm_avg_5m' => $rpmAvg5m,
            'total_24h' => $total24h,
            'status_2xx_24h' => $s2xx24h,
            'status_4xx_24h' => $s4xx24h,
            'status_5xx_24h' => $s5xx24h,
            'avg_latency_ms' => $avgLatency,
            'max_latency_ms' => $latMax24h,
            'success_rate' => $successRate,
            'series_30m' => $series30m,
            'top_routes' => $topRoutes,
            'top_boutiques' => $topBoutiques,
            'live_events' => array_slice(Cache::get(TrackServerTraffic::LIVE_EVENTS_KEY, []), 0, 15),
            'system' => array_merge($sys, [
                'db_ok' => $dbOk,
                'db_ping_ms' => $dbPingMs,
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
            ]),
            'telegram' => [
                'enabled' => $telegramCfg['enabled'],
                'has_token' => $telegramCfg['has_token'],
                'configured' => $telegramCfg['enabled'] && $telegramCfg['has_token'] && $telegramCfg['chat_id'] !== '',
                'sent_24h' => Schema::hasTable('telegram_alert_logs')
                    ? TelegramAlertLog::where('created_at', '>=', now()->subHours(24))->where('delivered', true)->count()
                    : 0,
            ],
            'recent_alerts' => $recentAlerts,
            'recent_audits' => $recentAudits,
        ];
    }

    protected function getSystemMetrics(): array
    {
        $load = function_exists('sys_getloadavg') ? (sys_getloadavg() ?: [0, 0, 0]) : [0, 0, 0];

        $diskTotal = @disk_total_space(base_path()) ?: 1;
        $diskFree = @disk_free_space(base_path()) ?: 0;
        $diskUsedPct = round((($diskTotal - $diskFree) / $diskTotal) * 100, 1);

        $ramTotalMb = null;
        $ramUsedMb = null;
        $ramUsedPct = null;
        if (is_readable('/proc/meminfo')) {
            $meminfo = @file_get_contents('/proc/meminfo') ?: '';
            preg_match('/MemTotal:\s+(\d+)\s+kB/', $meminfo, $mt);
            preg_match('/MemAvailable:\s+(\d+)\s+kB/', $meminfo, $ma);
            if (!empty($mt[1])) {
                $totalKb = (int) $mt[1];
                $availKb = (int) ($ma[1] ?? 0);
                $ramTotalMb = (int) round($totalKb / 1024);
                $ramUsedMb = (int) round(($totalKb - $availKb) / 1024);
                $ramUsedPct = round((($totalKb - $availKb) / $totalKb) * 100, 1);
            }
        }

        return [
            'load_1m' => round((float) ($load[0] ?? 0), 2),
            'load_5m' => round((float) ($load[1] ?? 0), 2),
            'load_15m' => round((float) ($load[2] ?? 0), 2),
            'disk_used_pct' => $diskUsedPct,
            'disk_free_gb' => round($diskFree / 1073741824, 1),
            'disk_total_gb' => round($diskTotal / 1073741824, 1),
            'ram_total_mb' => $ramTotalMb,
            'ram_used_mb' => $ramUsedMb,
            'ram_used_pct' => $ramUsedPct,
            'memory_php_mb' => round(memory_get_usage(true) / 1048576, 1),
        ];
    }
}
