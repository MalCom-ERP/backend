<?php

namespace App\Services;

use App\Models\Boutique;
use App\Models\Client;
use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Models\Vente;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Moteur promotionnel Superette (en ligne & hors-ligne synchronisé) :
 * - pourcentage (% sur ligne)
 * - montant_fixe (remise fixe par palier quantite_min)
 * - prix_promo (prix unitaire promotionnel pendant la période)
 * - prix_lot (ex: 3 unités pour 1 000 FCFA)
 * - quantite_offerte (ex: 2 achetés = 1 offert)
 */
class SuperettePromotionService
{
    public function isClientVip(?int $clientId, int $boutiqueId): bool
    {
        if (!$clientId) {
            return false;
        }
        $client = Client::where('boutique_id', $boutiqueId)->find($clientId);
        if (!$client) {
            return false;
        }
        if ((int) ($client->points_fidelite ?? 0) >= 500) {
            return true;
        }
        $totalAchats = (float) Vente::where('boutique_id', $boutiqueId)
            ->where('client_id', $clientId)
            ->whereNotIn('statut', ['annulee', 'annule', 'proforma'])
            ->sum('montant_total');

        return $totalAchats >= 500000;
    }

    public function getActivePromotions(int $boutiqueId): Collection
    {
        if (!Schema::hasTable('promotions')) {
            return collect();
        }

        $now = Carbon::now();

        return Promotion::with(['produits:id,nom,reference', 'categories:id,nom'])
            ->where('boutique_id', $boutiqueId)
            ->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('date_debut')->orWhere('date_debut', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('date_fin')->orWhere('date_fin', '>=', $now);
            })
            ->where(function ($q) {
                $q->whereNull('limite_utilisations')
                  ->orWhereColumn('utilisations_actuelles', '<', 'limite_utilisations');
            })
            ->orderBy('priorite')
            ->orderBy('id')
            ->get();
    }

    public function evaluateCart(int $boutiqueId, array $lines, ?int $clientId = null): array
    {
        $boutique = Boutique::find($boutiqueId);
        $settings = $boutique ? $boutique->getSuperetteSettings() : [];
        $enablePromos = (bool) ($settings['enable_promotions'] ?? true);
        $allowCumulGlobal = (bool) ($settings['allow_promotion_cumul'] ?? false);

        if (!$enablePromos || empty($lines)) {
            return [
                'lines' => array_map(fn ($l) => [
                    'produit_id' => $l['produit_id'] ?? null,
                    'remise_promo' => 0.0,
                    'promotions' => [],
                ], $lines),
                'applied_promotions' => [],
                'total_remise_promo' => 0.0,
                'is_vip' => false,
            ];
        }

        $isVip = $this->isClientVip($clientId, $boutiqueId);
        $activePromos = $this->getActivePromotions($boutiqueId);

        $lineResults = [];
        $usageByPromo = [];
        $totalRemise = 0.0;

        foreach ($lines as $idx => $line) {
            $produitId = (int) ($line['produit_id'] ?? 0);
            $categorieId = (int) ($line['categorie_id'] ?? 0);
            $qty = max(0.0, (float) ($line['quantite'] ?? 0));
            $prixU = max(0.0, (float) ($line['prix_unitaire'] ?? 0));
            $lineBrut = round($qty * $prixU, 2);

            if ($produitId <= 0 || $qty <= 0 || $lineBrut <= 0) {
                $lineResults[$idx] = ['produit_id' => $produitId ?: null, 'remise_promo' => 0.0, 'promotions' => []];
                continue;
            }

            // Collecter les promotions éligibles pour cette ligne
            $candidates = [];
            foreach ($activePromos as $promo) {
                if ($promo->vip_uniquement && !$isVip) {
                    continue;
                }
                $prodIds = $promo->produits->pluck('id')->map(fn ($v) => (int) $v)->all();
                $catIds = $promo->categories->pluck('id')->map(fn ($v) => (int) $v)->all();
                $hasTargets = !empty($prodIds) || !empty($catIds);
                $matches = !$hasTargets
                    || ($produitId > 0 && in_array($produitId, $prodIds, true))
                    || ($categorieId > 0 && in_array($categorieId, $catIds, true));

                if (!$matches) {
                    continue;
                }

                $discount = $this->computeLineDiscount($promo, $qty, $prixU, $lineBrut);
                if ($discount <= 0) {
                    continue;
                }
                $candidates[] = ['promo' => $promo, 'discount' => $discount];
            }

            $appliedForLine = [];
            $lineDiscount = 0.0;

            if (!empty($candidates)) {
                if (!$allowCumulGlobal) {
                    // Priorité stricte (puis montant remise décroissant à priorité égale)
                    usort($candidates, function ($a, $b) {
                        $pDiff = $a['promo']->priorite <=> $b['promo']->priorite;
                        return $pDiff !== 0 ? $pDiff : ($b['discount'] <=> $a['discount']);
                    });
                    $best = $candidates[0];
                    $lineDiscount = min($lineBrut, $best['discount']);
                    $appliedForLine[] = [
                        'promotion_id' => $best['promo']->id,
                        'nom' => $best['promo']->nom,
                        'type' => $best['promo']->type,
                        'montant_remise' => $lineDiscount,
                    ];
                } else {
                    $remaining = $lineBrut;
                    $nonCumulApplied = false;
                    foreach ($candidates as $cand) {
                        if ($remaining <= 0) {
                            break;
                        }
                        if ($nonCumulApplied) {
                            break;
                        }
                        if (!$cand['promo']->cumulable && !empty($appliedForLine)) {
                            continue;
                        }
                        $take = min($remaining, $cand['discount']);
                        if ($take <= 0) {
                            continue;
                        }
                        $lineDiscount += $take;
                        $remaining = round($remaining - $take, 2);
                        $appliedForLine[] = [
                            'promotion_id' => $cand['promo']->id,
                            'nom' => $cand['promo']->nom,
                            'type' => $cand['promo']->type,
                            'montant_remise' => $take,
                        ];
                        if (!$cand['promo']->cumulable) {
                            $nonCumulApplied = true;
                        }
                    }
                }
            }

            $lineDiscount = round($lineDiscount, 2);
            $totalRemise = round($totalRemise + $lineDiscount, 2);

            foreach ($appliedForLine as $ap) {
                $pid = $ap['promotion_id'];
                if (!isset($usageByPromo[$pid])) {
                    $usageByPromo[$pid] = [
                        'promotion_id' => $pid,
                        'nom' => $ap['nom'],
                        'type' => $ap['type'],
                        'montant_remise' => 0.0,
                    ];
                }
                $usageByPromo[$pid]['montant_remise'] = round($usageByPromo[$pid]['montant_remise'] + $ap['montant_remise'], 2);
            }

            $lineResults[$idx] = [
                'produit_id' => $produitId,
                'remise_promo' => $lineDiscount,
                'promotions' => $appliedForLine,
            ];
        }

        return [
            'lines' => array_values($lineResults),
            'applied_promotions' => array_values($usageByPromo),
            'total_remise_promo' => $totalRemise,
            'is_vip' => $isVip,
        ];
    }

    private function computeLineDiscount(Promotion $promo, float $qty, float $prixU, float $lineBrut): float
    {
        $qMin = max(1.0, (float) ($promo->quantite_min ?: 1));
        $val = max(0.0, (float) $promo->valeur);

        return match ($promo->type) {
            'pourcentage' => $qty >= $qMin
                ? round($lineBrut * min(100.0, $val) / 100.0, 2)
                : 0.0,

            'montant_fixe' => $qty >= $qMin
                ? min($lineBrut, round($val * floor($qty / $qMin), 2))
                : 0.0,

            'prix_promo' => ($qty >= $qMin && $val < $prixU)
                ? round(($prixU - $val) * $qty, 2)
                : 0.0,

            'prix_lot' => ($qty >= $qMin && $qMin >= 2)
                ? (function () use ($qty, $qMin, $prixU, $val) {
                    $bundles = floor($qty / $qMin);
                    $bundleNormal = $qMin * $prixU;
                    return max(0.0, round(($bundleNormal - $val) * $bundles, 2));
                })()
                : 0.0,

            'quantite_offerte' => (function () use ($qty, $qMin, $promo, $prixU) {
                $offerte = max(0.0, (float) ($promo->quantite_offerte ?? 0));
                if ($offerte <= 0) {
                    return 0.0;
                }
                $bundleSize = $qMin + $offerte;
                $freeUnits = floor($qty / $bundleSize) * $offerte;
                return round($freeUnits * $prixU, 2);
            })(),

            default => 0.0,
        };
    }

    public function recordUsages(
        int $boutiqueId,
        int $venteId,
        ?int $clientId,
        ?int $userId,
        array $appliedPromotions
    ): void {
        if (!Schema::hasTable('promotion_usages') || !Schema::hasTable('promotions') || empty($appliedPromotions)) {
            return;
        }

        foreach ($appliedPromotions as $ap) {
            $promoId = (int) ($ap['promotion_id'] ?? 0);
            $montant = round(max(0.0, (float) ($ap['montant_remise'] ?? 0)), 2);
            if ($promoId <= 0 || $montant <= 0) {
                continue;
            }
            $promo = Promotion::where('boutique_id', $boutiqueId)->find($promoId);
            if (!$promo) {
                continue;
            }

            PromotionUsage::create([
                'promotion_id' => $promo->id,
                'boutique_id' => $boutiqueId,
                'vente_id' => $venteId,
                'client_id' => $clientId,
                'user_id' => $userId,
                'montant_remise' => $montant,
                'created_at' => now(),
            ]);

            $promo->increment('utilisations_actuelles');
        }
    }
}
