<?php

namespace App\Models;

use App\Services\BoutiqueCacheService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Annee extends Model
{
    use HasFactory;

    protected $fillable = ['annee', 'is_active', 'boutique_id'];

    protected $casts = [
        'annee' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Expression SQL compatible SQLite & MySQL pour extraire l'année d'une colonne date.
     */
    public static function yearSqlExpr(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', {$column}) AS INTEGER)"
            : "YEAR({$column})";
    }

    /**
     * Retourne les IDs d'établissements du groupe (boutique principale + filiales/entrepôts).
     */
    private static function groupIdsFor(?int $boutiqueId): array
    {
        if (!$boutiqueId) {
            return [];
        }
        $boutique = Boutique::find($boutiqueId);
        return $boutique ? $boutique->getRootBoutique()->getGroupBoutiqueIds() : [$boutiqueId];
    }

    /**
     * Résout l'exercice fiscal actif pour une boutique (ou son groupe),
     * avec repli sécurisé sur l'année civile courante.
     */
    public static function resolveActiveYear(?int $boutiqueId): int
    {
        if ($boutiqueId) {
            $direct = static::where('boutique_id', $boutiqueId)
                ->where('is_active', true)
                ->orderByDesc('annee')
                ->value('annee');
            if ($direct && (int) $direct >= 2000 && (int) $direct <= 2100) {
                return (int) $direct;
            }

            $groupIds = self::groupIdsFor($boutiqueId);
            if (!empty($groupIds)) {
                $groupActive = static::whereIn('boutique_id', $groupIds)
                    ->where('is_active', true)
                    ->orderByDesc('annee')
                    ->value('annee');
                if ($groupActive && (int) $groupActive >= 2000 && (int) $groupActive <= 2100) {
                    return (int) $groupActive;
                }
            }
        }

        $globalActive = static::whereNull('boutique_id')
            ->where('is_active', true)
            ->orderByDesc('annee')
            ->value('annee');
        if ($globalActive && (int) $globalActive >= 2000 && (int) $globalActive <= 2100) {
            return (int) $globalActive;
        }

        return (int) now()->year;
    }

    /**
     * Découvre les années présentes dans les données métier (ventes, achats, dépenses, exercices)
     * et synchronise la table `annees` de manière non destructive.
     */
    public static function syncAndList(?int $boutiqueId): Collection
    {
        $boutique = $boutiqueId ? Boutique::find($boutiqueId) : null;
        $groupIds = $boutique ? $boutique->getRootBoutique()->getGroupBoutiqueIds() : ($boutiqueId ? [$boutiqueId] : []);

        // 1. Synchroniser les années de la boutique principale vers la filiale
        if ($boutique) {
            $root = $boutique->getRootBoutique();
            if ($root->id !== $boutique->id) {
                $rootAnnees = static::where('boutique_id', $root->id)->get();
                foreach ($rootAnnees as $ra) {
                    static::firstOrCreate(
                        ['annee' => (int) $ra->annee, 'boutique_id' => $boutique->id],
                        ['is_active' => (bool) $ra->is_active]
                    );
                }
            }
        }

        // 2. Découverte automatique multi-années depuis les tables métier
        $discovered = [(int) now()->year];
        $collectYears = function (string $table, string $column, ?array $scopeIds = null) use (&$discovered) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                return;
            }
            $expr = self::yearSqlExpr($column);
            $q = DB::table($table)->whereNotNull($column);
            if ($scopeIds !== null && !empty($scopeIds) && Schema::hasColumn($table, 'boutique_id')) {
                $q->whereIn('boutique_id', $scopeIds);
            }
            $years = $q->selectRaw("DISTINCT {$expr} as yr")->pluck('yr');
            foreach ($years as $y) {
                $yi = (int) $y;
                if ($yi >= 2000 && $yi <= 2100) {
                    $discovered[] = $yi;
                }
            }
        };

        $scopeIds = !empty($groupIds) ? $groupIds : null;
        $collectYears('ventes', 'date_vente', $scopeIds);
        $collectYears('commandes_achats', 'date_commande', $scopeIds);
        $collectYears('expenses', 'date', $scopeIds);

        if (Schema::hasTable('exercices_comptables')) {
            $exQ = DB::table('exercices_comptables');
            if (!empty($groupIds)) {
                $exQ->whereIn('boutique_id', $groupIds);
            }
            foreach ($exQ->pluck('code') as $code) {
                $yr = (int) substr((string) $code, 0, 4);
                if ($yr >= 2000 && $yr <= 2100) {
                    $discovered[] = $yr;
                }
            }
        }

        // Inclure aussi les années déjà présentes dans `annees` pour le groupe
        $existingYearsQuery = static::query();
        if ($boutiqueId) {
            $existingYearsQuery->where(function ($q) use ($groupIds) {
                $q->whereNull('boutique_id')->orWhereIn('boutique_id', $groupIds);
            });
        } else {
            $existingYearsQuery->whereNull('boutique_id');
        }
        $existingRows = $existingYearsQuery->get();
        foreach ($existingRows as $row) {
            $yi = (int) $row->annee;
            if ($yi >= 2000 && $yi <= 2100) {
                $discovered[] = $yi;
            }
        }

        $discovered = array_values(array_unique($discovered));
        sort($discovered);

        // 3. Créer les années manquantes sans jamais écraser l'état actif existant
        foreach ($discovered as $yr) {
            static::firstOrCreate(
                ['annee' => $yr, 'boutique_id' => $boutiqueId],
                ['is_active' => false]
            );
        }

        // 4. Garantir qu'au moins un exercice est actif pour la boutique courante
        $hasActive = static::where('boutique_id', $boutiqueId)->where('is_active', true)->exists();
        if (!$hasActive) {
            $fallbackYear = self::resolveActiveYear($boutiqueId);
            static::updateOrCreate(
                ['annee' => $fallbackYear, 'boutique_id' => $boutiqueId],
                ['is_active' => true]
            );
        }

        // 5. Retourner la liste dédupliquée (priorité aux lignes de la boutique courante)
        $rows = static::where(function ($q) use ($boutiqueId) {
            $q->where('boutique_id', $boutiqueId)->orWhereNull('boutique_id');
        })
            ->orderByDesc('annee')
            ->get()
            ->sortBy(fn (Annee $a) => $a->boutique_id === $boutiqueId ? 0 : 1)
            ->unique('annee')
            ->sortByDesc('annee')
            ->values();

        return $rows;
    }

    /**
     * Retourne uniquement la liste triée décroissante des années disponibles (entiers).
     *
     * @return array<int>
     */
    public static function listAvailableYears(?int $boutiqueId, bool $scopeGroup = false): array
    {
        $rows = static::syncAndList($boutiqueId);
        $years = $rows->pluck('annee')->map(fn ($y) => (int) $y)->all();
        $years[] = static::resolveActiveYear($boutiqueId);
        $years[] = (int) now()->year;

        if ($scopeGroup && $boutiqueId) {
            $groupIds = self::groupIdsFor($boutiqueId);
            if (!empty($groupIds) && Schema::hasTable('commandes_achats')) {
                $expr = self::yearSqlExpr('date_commande');
                $extra = DB::table('commandes_achats')
                    ->whereIn('boutique_id', $groupIds)
                    ->whereNotNull('date_commande')
                    ->selectRaw("DISTINCT {$expr} as yr")
                    ->pluck('yr');
                foreach ($extra as $y) {
                    $yi = (int) $y;
                    if ($yi >= 2000 && $yi <= 2100) {
                        $years[] = $yi;
                    }
                }
            }
        }

        $years = array_values(array_unique(array_filter($years, fn ($y) => $y >= 2000 && $y <= 2100)));
        rsort($years);
        return $years;
    }

    /**
     * Active de façon exclusive une année d'exercice sur tout le groupe,
     * crée l'ExerciceComptable SYSCOHADA correspondant si absent et invalide les caches.
     */
    public static function activateForGroup(?int $boutiqueId, int $targetYear): ?self
    {
        if ($targetYear < 2000 || $targetYear > 2100) {
            throw new \InvalidArgumentException("L'année d'exercice doit être comprise entre 2000 et 2100.");
        }

        return DB::transaction(function () use ($boutiqueId, $targetYear) {
            $groupIds = self::groupIdsFor($boutiqueId);
            $activeRow = null;

            if (!empty($groupIds)) {
                foreach ($groupIds as $gid) {
                    static::where('boutique_id', $gid)
                        ->where('annee', '!=', $targetYear)
                        ->where('is_active', true)
                        ->update(['is_active' => false]);

                    $row = static::updateOrCreate(
                        ['annee' => $targetYear, 'boutique_id' => $gid],
                        ['is_active' => true]
                    );

                    if (Schema::hasTable('exercices_comptables')) {
                        ExerciceComptable::firstOrCreate(
                            ['boutique_id' => $gid, 'code' => (string) $targetYear],
                            [
                                'libelle' => "Exercice Comptable {$targetYear}",
                                'date_debut' => "{$targetYear}-01-01",
                                'date_fin' => "{$targetYear}-12-31",
                                'statut' => 'ouvert',
                            ]
                        );
                    }

                    BoutiqueCacheService::bump((int) $gid, ['dashboard', 'produits', 'ventes', 'factures', 'fournisseurs']);

                    if ((int) $gid === (int) $boutiqueId) {
                        $activeRow = $row;
                    }
                }
            } else {
                static::whereNull('boutique_id')
                    ->where('annee', '!=', $targetYear)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);

                $activeRow = static::updateOrCreate(
                    ['annee' => $targetYear, 'boutique_id' => null],
                    ['is_active' => true]
                );
                BoutiqueCacheService::bump(0, ['dashboard', 'produits', 'ventes', 'factures', 'fournisseurs']);
            }

            return $activeRow ?: static::where('annee', $targetYear)->when($boutiqueId, fn ($q) => $q->where('boutique_id', $boutiqueId))->first();
        });
    }
}
