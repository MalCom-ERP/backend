<?php

namespace App\Http\Middleware;

use App\Models\AdminAccessKey;
use App\Models\AdminTrustedBrowser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vérifie que le navigateur courant est reconnu (cookie HMAC vérifié en base + signature plateforme).
 * Si le navigateur est inconnu, bloque l'accès aux pages d'administration et exige la clé secrète.
 */
class EnsureTrustedAdminBrowser
{
    public function handle(Request $request, Closure $next): Response
    {
        $trusted = AdminTrustedBrowser::resolveFromRequest($request);

        if ($trusted) {
            // Rafraîchir périodiquement l'activité sans surcharger chaque requête
            if ($trusted->last_used_at === null || $trusted->last_used_at->lt(now()->subMinutes(15))) {
                $trusted->last_used_at = now();
                $trusted->ip_address = $request->ip();
                $trusted->save();
            }

            $request->attributes->set('admin_trusted_browser', $trusted);
            return $next($request);
        }

        if ($request->expectsJson() && !$request->isMethod('GET')) {
            return response()->json([
                'message' => 'Navigateur non reconnu. Vérification par clé d\'accès requise.',
            ], 403);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            $path = '/' . ltrim($request->path(), '/');
            if (!in_array($path, ['/security-gate', '/security-gate/verify'], true) && $request->hasSession()) {
                $request->session()->put('admin_gate.intended', $request->fullUrl());
            }
        }

        $hasActiveKey = AdminAccessKey::where('is_active', true)->exists();
        $status = ($request->isMethod('GET') || $request->isMethod('HEAD')) ? 200 : 403;

        /** @var Response $response */
        $response = response()->view('admin.security.gate', [
            'hasActiveKey' => $hasActiveKey,
            'gateError' => ($status === 403)
                ? 'Session de navigateur non vérifiée. Veuillez saisir votre clé de sécurité.'
                : null,
        ], $status);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet, noimageindex');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
