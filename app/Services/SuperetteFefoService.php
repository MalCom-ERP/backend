<?php

namespace App\Services;

use App\Models\Boutique;
use App\Models\Produit;
use App\Models\StockLot;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Service FEFO (First Expired, First Out) et contrôle des produits périmés
 * pour les boutiques de nature Superette & Supermarché.
 */
class SuperetteFefoService
{
    public function isSuperetteFefoActive(?Boutique $boutique): array
    {
        if (!$boutique) {
            return [
                'active' => false,
                'enable_lots_fefo' => false,
                'expired_sale_policy' => 'allow',
            ];
        }

        $natureSlug = $boutique->relationLoaded('nature')
            ? ($boutique->nature?->slug ?? '')
            : ($boutique->nature()->value('slug') ?? '');

        $hasConfig = is_array($boutique->superette_config) && !empty($boutique->superette_config);
        $isSuperette = ($natureSlug === 'superette') || $hasConfig;

        if (!$isSuperette) {
            return [
                'active' => false,
                'enable_lots_fefo' => false,
                'expired_sale_policy' => 'allow',
            ];
        }

        $settings = $boutique->getSuperetteSettings();
        $policy = in_array($settings['expired_sale_policy'] ?? 'block', ['block', 'warn_admin', 'allow'], true)
            ? $settings['expired_sale_policy']
            : 'block';

        return [
            'active' => true,
            'enable_lots_fefo' => (bool) ($settings['enable_lots_fefo'] ?? true),
            'expired_sale_policy' => $policy,
        ];
    }

    /**
     * Vérifie si la vente d'une quantité donnée consommerait un lot ou produit périmé.
     * Lève \RuntimeException si la politique boutique bloque la vente.
     */
    public function checkExpiredPolicy(
        int $boutiqueId,
        int $produitId,
        float $qteStockADeduire,
        array $policyCfg,
        bool $allowExpiredOverride,
        bool $isAdmin,
        string $produitNom
    ): array {
        if (empty($policyCfg['active']) || ($policyCfg['expired_sale_policy'] ?? 'allow') === 'allow') {
            return ['ok' => true, 'expired_consumed' => false];
        }

        $todayStr = Carbon::today()->format('Y-m-d');
        $expiredConsumed = false;

        if (Schema::hasTable('stock_lots')) {
            $lots = StockLot::where('boutique_id', $boutiqueId)
                ->where('produit_id', $produitId)
                ->where('quantite_restante', '>', 0)
                ->get(['id', 'date_expiration', 'quantite_restante']);

            if ($lots->isNotEmpty()) {
                $nonExpiredQty = 0.0;
                $expiredQty = 0.0;
                foreach ($lots as $lot) {
                    if ($lot->date_expiration && Carbon::parse($lot->date_expiration)->format('Y-m-d') < $todayStr) {
                        $expiredQty += (float) $lot->quantite_restante;
                    } else {
                        $nonExpiredQty += (float) $lot->quantite_restante;
                    }
                }
                if ($expiredQty > 0 && ($nonExpiredQty + 0.0005) < $qteStockADeduire) {
                    $expiredConsumed = true;
                }
            } else {
                $prodExp = Produit::where('id', $produitId)->value('date_peremption');
                if ($prodExp && Carbon::parse($prodExp)->format('Y-m-d') < $todayStr) {
                    $expiredConsumed = true;
                }
            }
        } else {
            $prodExp = Produit::where('id', $produitId)->value('date_peremption');
            if ($prodExp && Carbon::parse($prodExp)->format('Y-m-d') < $todayStr) {
                $expiredConsumed = true;
            }
        }

        if ($expiredConsumed) {
            $policy = $policyCfg['expired_sale_policy'];
            if ($policy === 'block') {
                throw new \RuntimeException(
                    "Vente bloquée : le produit « {$produitNom} » est périmé (politique Superette)."
                );
            }
            if ($policy === 'warn_admin' && !($allowExpiredOverride && $isAdmin)) {
                throw new \RuntimeException(
                    "Autorisation administrateur requise pour vendre le produit périmé « {$produitNom} »."
                );
            }
        }

        return ['ok' => true, 'expired_consumed' => $expiredConsumed];
    }

    /**
     * Déduit automatiquement les lots actifs selon la stratégie FEFO :
     * 1) lots non périmés par date_expiration ASC
     * 2) lots sans date_expiration
     * 3) lots périmés (uniquement si $includeExpired = true)
     */
    public function deductFefoLots(
        int $boutiqueId,
        int $produitId,
        float $qteStockADeduire,
        bool $includeExpired = false
    ): array {
        if (!Schema::hasTable('stock_lots') || $qteStockADeduire <= 0) {
            return ['numero_lot' => null, 'date_expiration' => null, 'prelevements' => []];
        }

        $todayStr = Carbon::today()->format('Y-m-d');

        $lots = StockLot::where('boutique_id', $boutiqueId)
            ->where('produit_id', $produitId)
            ->where('quantite_restante', '>', 0)
            ->lockForUpdate()
            ->get();

        if ($lots->isEmpty()) {
            return ['numero_lot' => null, 'date_expiration' => null, 'prelevements' => []];
        }

        $validDated = [];
        $undated = [];
        $expired = [];

        foreach ($lots as $lot) {
            if ($lot->date_expiration) {
                $expStr = Carbon::parse($lot->date_expiration)->format('Y-m-d');
                if ($expStr >= $todayStr) {
                    $validDated[] = $lot;
                } elseif ($includeExpired) {
                    $expired[] = $lot;
                }
            } else {
                $undated[] = $lot;
            }
        }

        usort($validDated, fn ($a, $b) => strcmp(
            Carbon::parse($a->date_expiration)->format('Y-m-d'),
            Carbon::parse($b->date_expiration)->format('Y-m-d')
        ) ?: ($a->id <=> $b->id));

        usort($undated, fn ($a, $b) => $a->id <=> $b->id);

        usort($expired, fn ($a, $b) => strcmp(
            Carbon::parse($a->date_expiration)->format('Y-m-d'),
            Carbon::parse($b->date_expiration)->format('Y-m-d')
        ) ?: ($a->id <=> $b->id));

        $ordered = array_merge($validDated, $undated, $expired);

        $reste = round($qteStockADeduire, 3);
        $prelevements = [];
        $firstLot = null;

        foreach ($ordered as $lot) {
            if ($reste <= 0.0005) {
                break;
            }
            $dispo = round((float) $lot->quantite_restante, 3);
            if ($dispo <= 0) {
                continue;
            }
            $take = min($reste, $dispo);
            $lot->quantite_restante = max(0, round($dispo - $take, 3));
            if ($lot->quantite_restante <= 0.0005) {
                $lot->quantite_restante = 0;
                $lot->statut = 'epuise';
            }
            $lot->save();

            if ($firstLot === null) {
                $firstLot = $lot;
            }
            $prelevements[] = [
                'lot_id' => $lot->id,
                'numero_lot' => $lot->numero_lot,
                'date_expiration' => $lot->date_expiration ? Carbon::parse($lot->date_expiration)->format('Y-m-d') : null,
                'quantite_prelevee' => $take,
            ];
            $reste = round($reste - $take, 3);
        }

        return [
            'numero_lot' => $firstLot?->numero_lot,
            'date_expiration' => $firstLot?->date_expiration ? Carbon::parse($firstLot->date_expiration)->format('Y-m-d') : null,
            'prelevements' => $prelevements,
        ];
    }
}
