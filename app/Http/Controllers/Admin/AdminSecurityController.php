<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAccessKey;
use App\Models\AdminTrustedBrowser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class AdminSecurityController extends Controller
{
    /**
     * Affiche le portail de vérification de clé si le navigateur n'est pas encore reconnu.
     */
    public function showGate(Request $request)
    {
        if (AdminTrustedBrowser::resolveFromRequest($request)) {
            return redirect()->route(Auth::check() ? 'admin.dashboard' : 'admin.loginPage');
        }

        return response()->view('admin.security.gate', [
            'hasActiveKey' => AdminAccessKey::where('is_active', true)->exists(),
        ], 200);
    }

    /**
     * Vérifie la clé d'accès chiffrée en BDD, enregistre le navigateur et délivre le cookie de confiance.
     */
    public function verifyGate(Request $request)
    {
        if (AdminTrustedBrowser::resolveFromRequest($request)) {
            return redirect()->intended(route('admin.loginPage'));
        }

        $request->validate([
            'access_key' => ['required', 'string', 'max:120'],
        ], [
            'access_key.required' => 'Veuillez saisir votre clé d\'accès administrateur.',
        ]);

        $throttleKey = 'admin-browser-gate:' . sha1((string) $request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $minutes = max(1, (int) ceil($seconds / 60));

            return redirect()->route('admin.security.gate')->withErrors([
                'access_key' => "Trop de tentatives infructueuses. Réessayez dans {$minutes} minute(s).",
            ]);
        }

        $activeKeys = AdminAccessKey::where('is_active', true)->get();
        if ($activeKeys->isEmpty()) {
            return redirect()->route('admin.security.gate')->withErrors([
                'access_key' => 'Aucune clé d\'accès active n\'est configurée en base de données.',
            ]);
        }

        $submitted = trim((string) $request->input('access_key'));
        $matchedKey = null;
        foreach ($activeKeys as $candidate) {
            if ($candidate->matchesPlainKey($submitted)) {
                $matchedKey = $candidate;
                break;
            }
        }

        if (!$matchedKey) {
            RateLimiter::hit($throttleKey, 900);
            Log::warning('Admin browser security gate rejected invalid key', [
                'ip' => $request->ip(),
                'ua' => substr((string) $request->userAgent(), 0, 180),
            ]);

            return redirect()->route('admin.security.gate')->withErrors([
                'access_key' => 'Clé de sécurité invalide. Ce navigateur reste bloqué.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $matchedKey->update(['last_used_at' => now()]);

        $rememberBrowser = $request->boolean('trust_browser');
        $ttlMinutes = $rememberBrowser ? (60 * 24 * AdminTrustedBrowser::DEFAULT_TTL_DAYS) : 0;
        $expiresAt = $rememberBrowser ? now()->addDays(AdminTrustedBrowser::DEFAULT_TTL_DAYS) : now()->addHours(12);

        $rawToken = bin2hex(random_bytes(32));
        AdminTrustedBrowser::create([
            'admin_access_key_id' => $matchedKey->id,
            'token_hash' => AdminTrustedBrowser::hashToken($rawToken),
            'platform_signature' => AdminTrustedBrowser::platformSignature($request),
            'browser_label' => AdminTrustedBrowser::browserLabel($request),
            'user_agent_encrypted' => Crypt::encryptString(substr((string) $request->userAgent(), 0, 500)),
            'ip_address' => $request->ip(),
            'last_used_at' => now(),
            'expires_at' => $expiresAt,
        ]);

        $secureCookie = $this->shouldUseSecureCookie($request);
        $cookie = cookie(
            AdminTrustedBrowser::COOKIE_NAME,
            $rawToken,
            $ttlMinutes,
            '/',
            null,
            $secureCookie,
            true,
            false,
            'lax'
        );

        $intended = $request->hasSession()
            ? (string) $request->session()->pull('admin_gate.intended', route('admin.loginPage'))
            : route('admin.loginPage');

        if ($intended === '' || str_contains($intended, '/security-gate') || rtrim((string) parse_url($intended, PHP_URL_PATH), '/') === '') {
            $intended = route('admin.loginPage');
        }

        return redirect()->to($intended)
            ->withCookie($cookie)
            ->with('success', $rememberBrowser
                ? 'Navigateur vérifié et mémorisé pour cet appareil.'
                : 'Accès temporaire autorisé pour cette session navigateur.');
    }

    /**
     * Panneau SuperAdmin : gestion des navigateurs reconnus et rotation de la clé.
     */
    public function index(Request $request)
    {
        $activeKey = AdminAccessKey::where('is_active', true)->latest('id')->first();
        $currentBrowser = $request->attributes->get('admin_trusted_browser');

        $browsers = AdminTrustedBrowser::orderByRaw('revoked_at IS NOT NULL ASC')
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return view('admin.security.index', [
            'activeKey' => $activeKey,
            'currentBrowserId' => $currentBrowser?->id,
            'browsers' => $browsers,
        ]);
    }

    /**
     * Génère et chiffre une nouvelle clé d'accès dans la base de données.
     */
    public function rotateKey(Request $request)
    {
        $generated = AdminAccessKey::generateAndStore(
            'Clé maître navigateur SuperAdmin',
            Auth::id()
        );

        $currentBrowser = $request->attributes->get('admin_trusted_browser');
        if ($request->boolean('revoke_other_browsers', true)) {
            $q = AdminTrustedBrowser::whereNull('revoked_at');
            if ($currentBrowser) {
                $q->where('id', '!=', $currentBrowser->id);
            }
            $q->update(['revoked_at' => now()]);
        }

        return redirect()->route('admin.security.index')
            ->with('new_plain_key', $generated['plain_key'])
            ->with('success', 'Nouvelle clé générée et chiffrée en base de données. Copiez-la immédiatement.');
    }

    /**
     * Révoque immédiatement l'autorisation d'un navigateur enregistré.
     */
    public function revokeBrowser(Request $request, AdminTrustedBrowser $browser)
    {
        if (is_null($browser->revoked_at)) {
            $browser->update(['revoked_at' => now()]);
        }

        $currentBrowser = $request->attributes->get('admin_trusted_browser');
        if ($currentBrowser && (int) $currentBrowser->id === (int) $browser->id) {
            return $this->forgetCurrentBrowser($request);
        }

        return redirect()->route('admin.security.index')
            ->with('success', "Le navigateur « {$browser->browser_label} » a été révoqué.");
    }

    /**
     * Oublie le navigateur courant et verrouille immédiatement la session SuperAdmin.
     */
    public function forgetCurrentBrowser(Request $request)
    {
        $currentBrowser = AdminTrustedBrowser::resolveFromRequest($request);
        if ($currentBrowser && is_null($currentBrowser->revoked_at)) {
            $currentBrowser->update(['revoked_at' => now()]);
        }

        Auth::logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('admin.security.gate')
            ->withCookie(cookie()->forget(AdminTrustedBrowser::COOKIE_NAME, '/'))
            ->with('success', 'Ce navigateur a été verrouillé. La clé de sécurité sera demandée à la prochaine visite.');
    }

    private function shouldUseSecureCookie(Request $request): bool
    {
        if ($request->isSecure()) {
            return true;
        }

        return app()->environment('production')
            && !in_array($request->getHost(), ['localhost', '127.0.0.1'], true);
    }
}
