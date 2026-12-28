<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Register the CheckUserActiveStatus middleware for API routes
        $middleware->alias([
            'check.user.active' => \App\Http\Middleware\CheckUserActiveStatus::class,
            'check.boutique.active' => \App\Http\Middleware\EnsureBoutiqueIsActive::class,
            'role' => \App\Http\Middleware\CheckRole::class,
            'detect.nature' => \App\Http\Middleware\DetectShopNature::class,
            'superadmin' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'admin.noindex' => \App\Http\Middleware\AdminNoIndexHeaders::class,
            'admin.trusted.browser' => \App\Http\Middleware\EnsureTrustedAdminBrowser::class,
        ]);

        // Garantir que la vérification navigateur et les en-têtes noindex s'exécutent
        // après les cookies/session mais avant l'authentification (/loginAdmin / auth).
        $middleware->priority([
            \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\AdminNoIndexHeaders::class,
            \App\Http\Middleware\EnsureTrustedAdminBrowser::class,
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
            \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Auth\Middleware\Authorize::class,
        ]);
        
        $middleware->appendToGroup('api', [
            \App\Http\Middleware\DetectShopNature::class,
            \App\Http\Middleware\TrackServerTraffic::class,
        ]);

        $middleware->redirectGuestsTo(function (\Illuminate\Http\Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }

            return route('admin.loginPage');
        });
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->reportable(function (\Throwable $e) {
            try {
                app(\App\Services\TelegramAlertService::class)->notifyException($e);
            } catch (\Throwable) {
                // Ne jamais masquer l'exception originale
            }
        });

        $exceptions->shouldRenderJsonWhen(function ($request, $e) {
            if ($request->is('api/*')) {
                return true;
            }

            return $request->expectsJson();
        });
    })->create();

// Mode Standalone (desktop) : stockage inscriptible dans AppData plutôt que dans Program Files
if ($storagePath = env('LARAVEL_STORAGE_PATH')) {
    $app->useStoragePath($storagePath);
}

// Windows : Laravel ne reconnaît comme absolus que les chemins commençant par "/" ou "\".
// Les chemins "C:\..." des APP_*_CACHE seraient sinon préfixés par le basePath.
$hasWindowsCachePath = false;
foreach (['APP_PACKAGES_CACHE', 'APP_SERVICES_CACHE', 'APP_CONFIG_CACHE', 'APP_ROUTES_CACHE', 'APP_EVENTS_CACHE'] as $cacheEnv) {
    $value = env($cacheEnv);
    if (is_string($value) && preg_match('#^[A-Za-z]:[/\x5C]#', $value)) {
        $app->addAbsoluteCachePathPrefix(substr($value, 0, 3));
        $hasWindowsCachePath = true;
    }
}

// PackageManifest est instancié dans le constructeur : on le recrée avec le bon chemin.
if ($hasWindowsCachePath) {
    $app->instance(
        \Illuminate\Foundation\PackageManifest::class,
        new \Illuminate\Foundation\PackageManifest(
            new \Illuminate\Filesystem\Filesystem, $app->basePath(), $app->getCachedPackagesPath()
        )
    );
}

return $app;
