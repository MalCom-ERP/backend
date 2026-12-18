<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AdminTrustedBrowser extends Model
{
    public const COOKIE_NAME = 'malcom_admin_device';
    public const DEFAULT_TTL_DAYS = 180;

    protected $table = 'admin_trusted_browsers';

    protected $guarded = [];

    protected $hidden = [
        'token_hash',
        'platform_signature',
        'user_agent_encrypted',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function accessKey()
    {
        return $this->belongsTo(AdminAccessKey::class, 'admin_access_key_id');
    }

    public static function hashToken(string $rawToken): string
    {
        return hash_hmac('sha256', $rawToken, (string) config('app.key'));
    }

    /**
     * Déduit la famille navigateur + OS (insensible aux mises à jour mineures de version,
     * mais rejette tout changement de navigateur, d'OS ou de robot/CLI).
     */
    public static function extractPlatformTuple(Request $request): array
    {
        $ua = strtolower((string) $request->userAgent());

        $browser = 'Inconnu';
        if (str_contains($ua, 'edg/') || str_contains($ua, 'edga/') || str_contains($ua, 'edgios/')) {
            $browser = 'Edge';
        } elseif (str_contains($ua, 'opr/') || str_contains($ua, 'opera')) {
            $browser = 'Opera';
        } elseif (str_contains($ua, 'crios/') || str_contains($ua, 'chrome/') || str_contains($ua, 'chromium/')) {
            $browser = 'Chrome';
        } elseif (str_contains($ua, 'fxios/') || str_contains($ua, 'firefox/')) {
            $browser = 'Firefox';
        } elseif (str_contains($ua, 'safari/') && !str_contains($ua, 'chrome')) {
            $browser = 'Safari';
        } elseif (str_contains($ua, 'curl') || str_contains($ua, 'bot') || str_contains($ua, 'spider') || str_contains($ua, 'crawler')) {
            $browser = 'Bot/CLI';
        }

        $os = 'Autre';
        if (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') || str_contains($ua, 'ipod')) {
            $os = 'iOS';
        } elseif (str_contains($ua, 'android')) {
            $os = 'Android';
        } elseif (str_contains($ua, 'mac os x') || str_contains($ua, 'macintosh')) {
            $os = 'macOS';
        } elseif (str_contains($ua, 'windows')) {
            $os = 'Windows';
        } elseif (str_contains($ua, 'linux')) {
            $os = 'Linux';
        }

        return [$browser, $os];
    }

    public static function browserLabel(Request $request): string
    {
        [$browser, $os] = static::extractPlatformTuple($request);
        return "{$browser} · {$os}";
    }

    public static function platformSignature(Request $request): string
    {
        [$browser, $os] = static::extractPlatformTuple($request);
        return hash_hmac('sha256', $browser . '|' . $os, (string) config('app.key'));
    }

    public static function resolveFromRequest(Request $request): ?self
    {
        $rawToken = $request->cookie(self::COOKIE_NAME);
        if (!is_string($rawToken) || strlen($rawToken) < 32) {
            return null;
        }

        $record = static::where('token_hash', static::hashToken($rawToken))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if (!$record) {
            return null;
        }

        $expectedSignature = static::platformSignature($request);
        if (!hash_equals((string) $record->platform_signature, $expectedSignature)) {
            return null;
        }

        return $record;
    }
}
