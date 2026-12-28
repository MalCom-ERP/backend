<?php

namespace App\Http\Middleware;

use App\Models\ApiTrafficBucket;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware de télémétrie HTTP zéro-latence (s'exécute dans terminate() après l'envoi de la réponse).
 * Comptabilise les requêtes, codes 2xx/4xx/5xx, latences, routes et boutiques actives (sans données financières).
 */
class TrackServerTraffic
{
    public const LIVE_EVENTS_KEY = 'mc_traffic_live_events';
    public const FLUSH_QUEUE_KEY = 'mc_traffic_dirty_minutes';
    public const FLUSH_LOCK_KEY = 'mc_traffic_flush_lock';

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('_mc_start_ts', microtime(true));
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $path = ltrim($request->path(), '/');
            if ($path === '' || str_starts_with($path, 'admin/telemetry') || $path === 'up') {
                return;
            }

            $startTs = (float) $request->attributes->get('_mc_start_ts', microtime(true));
            $latencyMs = max(0, (int) round((microtime(true) - $startTs) * 1000));
            $status = $response->getStatusCode();
            $method = strtoupper($request->method());

            $normalizedRoute = $this->normalizeRoute($path);
            $minuteKey = now()->format('YmdHi');
            $cacheKey = "mc_traffic_min_{$minuteKey}";

            $bucket = Cache::get($cacheKey, [
                'bucket_at' => now()->startOfMinute()->toDateTimeString(),
                'total' => 0,
                's2xx' => 0,
                's4xx' => 0,
                's5xx' => 0,
                'latency_sum' => 0,
                'latency_max' => 0,
                'routes' => [],
                'boutiques' => [],
            ]);

            $bucket['total']++;
            if ($status >= 500) {
                $bucket['s5xx']++;
            } elseif ($status >= 400) {
                $bucket['s4xx']++;
            } else {
                $bucket['s2xx']++;
            }
            $bucket['latency_sum'] += $latencyMs;
            if ($latencyMs > $bucket['latency_max']) {
                $bucket['latency_max'] = $latencyMs;
            }

            $routeLabel = "{$method} /{$normalizedRoute}";
            $bucket['routes'][$routeLabel] = ($bucket['routes'][$routeLabel] ?? 0) + 1;

            $boutiqueId = $request->header('X-Boutique-ID')
                ?: $request->header('x-boutique-id')
                ?: Auth::user()?->boutique_id;
            if ($boutiqueId && is_numeric($boutiqueId)) {
                $bid = (string) (int) $boutiqueId;
                $bucket['boutiques'][$bid] = ($bucket['boutiques'][$bid] ?? 0) + 1;
            }

            // Garder au plus 25 entrées de routes / boutiques par bucket minute
            if (count($bucket['routes']) > 25) {
                arsort($bucket['routes']);
                $bucket['routes'] = array_slice($bucket['routes'], 0, 25, true);
            }
            if (count($bucket['boutiques']) > 25) {
                arsort($bucket['boutiques']);
                $bucket['boutiques'] = array_slice($bucket['boutiques'], 0, 25, true);
            }

            Cache::put($cacheKey, $bucket, now()->addHours(2));

            // Ajouter la minute dans la liste des buckets à persister
            $dirty = Cache::get(self::FLUSH_QUEUE_KEY, []);
            if (!in_array($minuteKey, $dirty, true)) {
                $dirty[] = $minuteKey;
                if (count($dirty) > 90) {
                    $dirty = array_slice($dirty, -90);
                }
                Cache::put(self::FLUSH_QUEUE_KEY, $dirty, now()->addHours(3));
            }

            // Flux temps réel (ring buffer des 25 derniers appels)
            $events = Cache::get(self::LIVE_EVENTS_KEY, []);
            array_unshift($events, [
                'time' => now()->format('H:i:s'),
                'method' => $method,
                'route' => '/' . $normalizedRoute,
                'status' => $status,
                'ms' => $latencyMs,
                'boutique_id' => is_numeric($boutiqueId) ? (int) $boutiqueId : null,
            ]);
            if (count($events) > 25) {
                $events = array_slice($events, 0, 25);
            }
            Cache::put(self::LIVE_EVENTS_KEY, $events, now()->addMinutes(30));

            // Flush périodique en DB (au plus 1 fois par 55 s)
            if (Cache::add(self::FLUSH_LOCK_KEY, 1, 55)) {
                $this->flushDirtyBuckets();
            }
        } catch (\Throwable) {
            // La télémétrie ne doit jamais perturber une requête API
        }
    }

    protected function normalizeRoute(string $path): string
    {
        $path = preg_replace('#/\d+(?=/|$)#', '/{id}', $path) ?? $path;
        return mb_substr($path, 0, 90);
    }

    protected function flushDirtyBuckets(): void
    {
        if (!Schema::hasTable('api_traffic_buckets')) {
            return;
        }

        $dirty = Cache::get(self::FLUSH_QUEUE_KEY, []);
        if (empty($dirty)) {
            return;
        }

        $remaining = [];
        $currentKey = now()->format('YmdHi');

        foreach ($dirty as $minuteKey) {
            $bucket = Cache::get("mc_traffic_min_{$minuteKey}");
            if (!$bucket || empty($bucket['total'])) {
                continue;
            }
            $bucketAt = Carbon::parse($bucket['bucket_at']);

            ApiTrafficBucket::updateOrCreate(
                ['bucket_at' => $bucketAt],
                [
                    'total_requests' => (int) $bucket['total'],
                    'status_2xx' => (int) $bucket['s2xx'],
                    'status_4xx' => (int) $bucket['s4xx'],
                    'status_5xx' => (int) $bucket['s5xx'],
                    'total_latency_ms' => (int) $bucket['latency_sum'],
                    'max_latency_ms' => (int) $bucket['latency_max'],
                    'top_routes' => $bucket['routes'],
                    'top_boutiques' => $bucket['boutiques'],
                ]
            );

            // Garder le bucket de la minute courante en dirty tant qu'il évolue
            if ($minuteKey === $currentKey) {
                $remaining[] = $minuteKey;
            }
        }

        Cache::put(self::FLUSH_QUEUE_KEY, $remaining, now()->addHours(3));
    }
}
