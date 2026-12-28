<?php

namespace App\Services;

use App\Models\Boutique;
use App\Models\SystemSetting;
use App\Models\TelegramAlertLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TelegramAlertService
{
    public function normalizeToken(?string $token): string
    {
        $t = trim((string) $token);
        if ($t === '') {
            return '';
        }
        // Retire une éventuelle URL complète https://api.telegram.org/bot...
        if (preg_match('#api\.telegram\.org/bot([^/\s?]+)#i', $t, $m)) {
            $t = $m[1];
        }
        // Retire un éventuel préfixe "bot" collé devant le token numérique
        if (preg_match('#^bot(\d+:[A-Za-z0-9_-]+)$#i', $t, $m)) {
            $t = $m[1];
        }
        return trim($t);
    }

    public function getConfig(): array
    {
        $token = $this->normalizeToken((string) SystemSetting::getValue('telegram_bot_token', env('TELEGRAM_BOT_TOKEN', '')));
        $chatId = (string) SystemSetting::getValue('telegram_chat_id', env('TELEGRAM_CHAT_ID', ''));
        $enabled = SystemSetting::getValue('telegram_enabled', null);
        $isEnabled = $enabled !== null
            ? in_array(strtolower((string) $enabled), ['1', 'true', 'yes', 'on'], true)
            : ($token !== '' && $chatId !== '');

        return [
            'enabled' => $isEnabled,
            'bot_token' => trim($token),
            'bot_token_masked' => $this->maskToken($token),
            'has_token' => trim($token) !== '',
            'chat_id' => trim($chatId),
            'notify_500' => SystemSetting::getBool('telegram_notify_500', true),
            'notify_backup_fail' => SystemSetting::getBool('telegram_notify_backup_fail', true),
            'notify_admin_login' => SystemSetting::getBool('telegram_notify_admin_login', false),
        ];
    }

    public function isConfigured(): bool
    {
        $cfg = $this->getConfig();
        return $cfg['enabled'] && $cfg['bot_token'] !== '' && $cfg['chat_id'] !== '';
    }

    public function maskToken(?string $token): string
    {
        $t = trim((string) $token);
        if ($t === '') {
            return '';
        }
        $len = strlen($t);
        if ($len <= 10) {
            return str_repeat('•', $len);
        }
        return substr($t, 0, 6) . str_repeat('•', 8) . substr($t, -4);
    }

    public function shouldReportException(\Throwable $e): bool
    {
        if (
            $e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof AuthorizationException
            || $e instanceof ModelNotFoundException
        ) {
            return false;
        }

        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
            return false;
        }

        return true;
    }

    public function notifyException(\Throwable $e, ?Request $request = null): bool
    {
        if (!$this->shouldReportException($e)) {
            return false;
        }

        $cfg = $this->getConfig();
        if (!$cfg['enabled'] || !$cfg['notify_500'] || $cfg['bot_token'] === '' || $cfg['chat_id'] === '') {
            return false;
        }

        $dedupKey = 'tg_dedup_' . sha1(get_class($e) . '|' . $e->getFile() . '|' . $e->getLine() . '|' . substr($e->getMessage(), 0, 140));
        if (!Cache::add($dedupKey, 1, 60)) {
            return false;
        }

        $req = $request;
        if (!$req && app()->bound('request')) {
            $candidate = app('request');
            if ($candidate instanceof Request) {
                $req = $candidate;
            }
        }

        $user = Auth::user();
        $boutiqueId = null;
        $boutiqueNom = '—';
        if ($req) {
            $boutiqueId = $req->header('X-Boutique-ID')
                ?: $req->header('x-boutique-id')
                ?: $req->input('boutique_id')
                ?: $user?->boutique_id;
        } else {
            $boutiqueId = $user?->boutique_id;
        }
        if ($boutiqueId && is_numeric($boutiqueId)) {
            try {
                $b = Boutique::select('id', 'nom')->find((int) $boutiqueId);
                if ($b) {
                    $boutiqueNom = "{$b->nom} (#{$b->id})";
                }
            } catch (\Throwable) {
                $boutiqueNom = "Boutique #{$boutiqueId}";
            }
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
        $method = $req ? strtoupper($req->method()) : 'CLI';
        $url = $req ? $req->fullUrl() : 'Console / Artisan';
        $routePath = $req ? '/' . ltrim($req->path(), '/') : 'cli';
        $ip = $req ? ($req->ip() ?? '—') : '127.0.0.1';
        $userLabel = $user ? "{$user->name} (#{$user->id} · {$user->role})" : 'Anonyme / Non authentifié';
        $fileShort = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $e->getFile());

        $traceLines = [];
        foreach (explode("\n", $e->getTraceAsString()) as $line) {
            if (str_contains($line, DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR)) {
                $traceLines[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', trim($line));
            }
            if (count($traceLines) >= 5) {
                break;
            }
        }
        if (empty($traceLines)) {
            $traceLines = array_slice(array_map(
                fn ($l) => str_replace(base_path() . DIRECTORY_SEPARATOR, '', trim($l)),
                explode("\n", $e->getTraceAsString())
            ), 0, 5);
        }

        $html = implode("\n", [
            "🚨 <b>ERREUR {$status} · MalCom ERP</b>",
            "━━━━━━━━━━━━━━━━━━━━",
            "🌍 <b>Env :</b> " . $this->esc(config('app.env', 'production')) . " · <code>" . $this->esc(gethostname() ?: 'server') . "</code>",
            "🕒 <b>Date :</b> " . now()->format('d/m/Y H:i:s'),
            "🔗 <b>Route :</b> <code>" . $this->esc("{$method} {$url}") . "</code>",
            "🏪 <b>Boutique :</b> " . $this->esc($boutiqueNom),
            "👤 <b>Utilisateur :</b> " . $this->esc($userLabel),
            "🌐 <b>IP :</b> <code>" . $this->esc($ip) . "</code>",
            "",
            "💥 <b>Exception :</b> <code>" . $this->esc(class_basename($e)) . "</code>",
            "📝 <b>Message :</b> " . $this->esc(mb_substr($e->getMessage() ?: '(aucun message)', 0, 600)),
            "📍 <b>Source :</b> <code>" . $this->esc("{$fileShort}:{$e->getLine()}") . "</code>",
            "",
            "<b>Stack trace :</b>",
            "<pre>" . $this->esc(mb_substr(implode("\n", $traceLines), 0, 1200)) . "</pre>",
        ]);

        $res = $this->dispatchMessage($cfg['bot_token'], $cfg['chat_id'], $html);

        $this->logAlert([
            'level' => 'error',
            'event_type' => 'exception_500',
            'title' => mb_substr(class_basename($e) . ': ' . ($e->getMessage() ?: 'Erreur 500'), 0, 250),
            'http_status' => $status,
            'route' => mb_substr("{$method} {$routePath}", 0, 250),
            'boutique_id' => is_numeric($boutiqueId) ? (int) $boutiqueId : null,
            'user_id' => $user?->id,
            'delivered' => $res['ok'],
            'response_summary' => $res['message'],
        ]);

        return $res['ok'];
    }

    public function sendCustomAlert(string $eventType, string $title, array $fields = [], string $level = 'info', bool $force = false): array
    {
        $cfg = $this->getConfig();
        if (!$force && (!$cfg['enabled'] || $cfg['bot_token'] === '' || $cfg['chat_id'] === '')) {
            return ['ok' => false, 'message' => 'Alertes Telegram désactivées ou non configurées.'];
        }
        if ($cfg['bot_token'] === '' || $cfg['chat_id'] === '') {
            return ['ok' => false, 'message' => 'Veuillez renseigner le Token du Bot et le Chat ID Telegram.'];
        }

        $icon = match ($level) {
            'error', 'critical' => '🚨',
            'warning' => '⚠️',
            'success' => '✅',
            default => 'ℹ️',
        };

        $lines = [
            "{$icon} <b>" . $this->esc($title) . "</b>",
            "━━━━━━━━━━━━━━━━━━━━",
            "🌍 <b>Env :</b> " . $this->esc(config('app.env', 'production')),
            "🕒 <b>Date :</b> " . now()->format('d/m/Y H:i:s'),
        ];

        foreach ($fields as $label => $value) {
            $lines[] = "• <b>" . $this->esc((string) $label) . " :</b> " . $this->esc((string) $value);
        }

        $res = $this->dispatchMessage($cfg['bot_token'], $cfg['chat_id'], implode("\n", $lines));

        $this->logAlert([
            'level' => $level,
            'event_type' => $eventType,
            'title' => mb_substr($title, 0, 250),
            'http_status' => null,
            'route' => null,
            'boutique_id' => null,
            'user_id' => Auth::id(),
            'delivered' => $res['ok'],
            'response_summary' => $res['message'],
        ]);

        return $res;
    }

    public function sendTestAlert(?User $admin = null): array
    {
        return $this->sendCustomAlert(
            'test',
            'Test de connexion Telegram · MalCom SuperAdmin',
            [
                'Statut' => 'Bot connecté et opérationnel',
                'SuperAdmin' => $admin ? "{$admin->name} ({$admin->email})" : 'Test manuel',
                'Serveur' => gethostname() ?: 'localhost',
                'PHP' => PHP_VERSION,
            ],
            'success',
            true
        );
    }

    protected function dispatchMessage(string $token, string $chatId, string $html): array
    {
        try {
            $response = Http::timeout(4)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => mb_substr($html, 0, 4000),
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);

            if ($response->successful() && $response->json('ok') === true) {
                return ['ok' => true, 'message' => 'Alerte envoyée sur Telegram avec succès.'];
            }

            $status = $response->status();
            $desc = (string) ($response->json('description') ?: "HTTP {$status}");
            $descLower = strtolower($desc);
            if ($status === 404 || str_contains($descLower, 'not found')) {
                return [
                    'ok' => false,
                    'message' => "Bot Token introuvable côté Telegram (404). Vérifiez le jeton exact fourni par @BotFather au format 123456789:AAH... (sans préfixe 'bot').",
                ];
            }
            if ($status === 400 && str_contains($descLower, 'chat not found')) {
                return [
                    'ok' => false,
                    'message' => "Chat ID introuvable : assurez-vous d'avoir envoyé /start à votre bot sur Telegram avant de tester.",
                ];
            }
            return ['ok' => false, 'message' => "Refus Telegram : {$desc}"];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Erreur réseau Telegram : ' . mb_substr($e->getMessage(), 0, 220)];
        }
    }

    protected function logAlert(array $data): void
    {
        try {
            if (!Schema::hasTable('telegram_alert_logs')) {
                return;
            }
            TelegramAlertLog::create(array_merge($data, [
                'created_at' => now(),
            ]));
        } catch (\Throwable) {
            // Ne jamais interrompre le cycle de requête sur un échec de log
        }
    }

    protected function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
