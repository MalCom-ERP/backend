<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('database.default') === 'sqlite') {
            try {
                \Illuminate\Support\Facades\DB::statement('PRAGMA journal_mode = WAL;');
                \Illuminate\Support\Facades\DB::statement('PRAGMA synchronous = NORMAL;');
                \Illuminate\Support\Facades\DB::statement('PRAGMA cache_size = -16000;');
                \Illuminate\Support\Facades\DB::statement('PRAGMA temp_store = MEMORY;');

                // Compatibilité MySQL -> SQLite pour les migrations ou requêtes utilisant CHAR_LENGTH()
                $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
                if ($pdo instanceof \PDO && method_exists($pdo, 'sqliteCreateFunction')) {
                    $pdo->sqliteCreateFunction(
                        'CHAR_LENGTH',
                        static fn ($value) => $value === null ? 0 : (function_exists('mb_strlen') ? mb_strlen((string) $value, 'UTF-8') : strlen((string) $value)),
                        1
                    );
                }
            } catch (\Throwable $e) {
                // Ignorer si la base SQLite n'est pas encore initialisée
            }
        }
        // Partage la liste des boutiques principales classées par nature pour le sélecteur rapide de supervision (⌘K).
        \Illuminate\Support\Facades\View::composer('layouts.admin', function ($view) {
            try {
                $quickRoots = \App\Models\Boutique::with(['nature', 'creator'])
                    ->whereNull('parent_id')
                    ->orderBy('nom')
                    ->get();
                $quickParNature = $quickRoots->groupBy(fn ($b) => $b->nature?->name ?? 'Non classée');
                $view->with('quickSuperviseParNature', $quickParNature);
                $view->with('quickSuperviseTotal', $quickRoots->count());
            } catch (\Throwable $e) {
                $view->with('quickSuperviseParNature', collect());
                $view->with('quickSuperviseTotal', 0);
            }
        });
    }
}
