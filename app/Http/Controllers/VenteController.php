<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Models\Vente;
use App\Models\Client;
use App\Models\Expense;
use App\Models\Facture;
use App\Models\Produit;
use App\Models\Boutique;
use App\Models\Inventaire;
use App\Models\DetailVente;
use App\Models\FactureVente;
use App\Models\BonEnlevement;
use App\Models\BonEnlevementDetail;
use App\Models\Personnel;
use App\Models\SuiviLivraison;
use App\Models\SuiviLivraisonLigne;
use Illuminate\Http\Request;
use App\Models\PaiementCredit;
use App\Services\BoutiqueCacheService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class VenteController extends Controller
{
    private function getYearRawExpr($column = 'date_vente')
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y', {$column})"
            : "YEAR({$column})";
    }

    private function getMonthRawExpr($column = 'date_vente')
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', {$column}) AS INTEGER)"
            : "MONTH({$column})";
    }

    private function getDayRawExpr($column = 'date_vente')
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%d', {$column}) AS INTEGER)"
            : "DAY({$column})";
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $boutique_id = $this->getBoutiqueId();
        $ventes = Vente::with(['user', 'detailVentes.produit'])
            ->where('boutique_id', $boutique_id)
            ->orderBy('created_at', 'desc')
            ->get();
        return response()->json($ventes, 200);
    }

    public function topVente()
    {
        $boutique_id = $this->getBoutiqueId();
        $topVente = DetailVente::with('produit')
            ->whereHas('produit')
            ->whereHas('vente', function ($q) use ($boutique_id) {
                $q->where('boutique_id', $boutique_id)
                    ->whereIn('statut', ['validee', 'payee', 'credit']);
            })
            ->selectRaw('produit_id, prix_unitaire, SUM(quantite) as total_quantite, SUM(montant_total) as total_montant')
            ->groupBy('produit_id', 'prix_unitaire')
            ->orderByDesc('total_quantite')
            ->limit(5)
            ->get();
        return response()->json($topVente, 200);
    }

    public function topVenteByLimit($limit)
    {
        $boutique_id = $this->getBoutiqueId();
        $topVente = DetailVente::with('produit')
            ->whereHas('produit')
            ->whereHas('vente', function ($q) use ($boutique_id) {
                $q->where('boutique_id', $boutique_id)
                    ->whereIn('statut', ['validee', 'payee', 'credit']);
            })
            ->selectRaw('produit_id, prix_unitaire, SUM(quantite) as total_quantite, SUM(montant_total) as total_montant')
            ->groupBy('produit_id', 'prix_unitaire')
            ->orderByDesc('total_quantite')
            ->limit($limit)
            ->get();
        return response()->json($topVente, 200);
    }

    public function modifierVente(Request $request)
    {
        $request->validate([
            'vente_id' => 'required|integer',
            'produits' => 'required|array',
            'remise' => 'nullable|numeric|min:0',
            'date_vente' => 'nullable|date',
        ]);

        $venteId = (int) $request->vente_id;
        $user = Auth::user();
        $boutique_id = $this->getBoutiqueId();

        if (!$boutique_id) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $vente = Vente::where('boutique_id', $boutique_id)->findOrFail($venteId);
        $boutiqueObj = Boutique::with('nature')->find($boutique_id);
        $fefoService = class_exists(\App\Services\SuperetteFefoService::class)
            ? app(\App\Services\SuperetteFefoService::class)
            : null;
        $fefoCfg = $fefoService
            ? $fefoService->isSuperetteFefoActive($boutiqueObj)
            : ['active' => false, 'enable_lots_fefo' => false, 'expired_sale_policy' => 'allow'];
        $isAdminForOverride = $user && method_exists($user, 'isAdminRole') ? $user->isAdminRole() : false;
        $allowExpiredOverride = $request->boolean('allow_expired_override', false);

        $ancienMontantTotal = (float) $vente->montant_total;
        $ancienSurplusTotal = (float) ($vente->surplus ?? 0);
        $oldDateVente = $vente->date_vente ? \Carbon\Carbon::parse($vente->date_vente)->format('Y-m-d') : now()->format('Y-m-d');
        $newDateVente = $request->filled('date_vente')
            ? \Carbon\Carbon::parse($request->input('date_vente'))->format('Y-m-d')
            : null;
        $effectiveDate = $newDateVente ?: $oldDateVente;

        $nouveauMontantBrut = 0.0;
        $nouvelleRemiseTotale = (float) $request->input('remise', 0);

        DB::beginTransaction();
        try {
            if ($newDateVente !== null && $newDateVente !== $oldDateVente) {
                $vente->date_vente = $newDateVente;
                Inventaire::where('boutique_id', $boutique_id)
                    ->where('vente_id', $vente->id)
                    ->update(['date' => $newDateVente]);
                \App\Models\EcritureComptable::where('boutique_id', $boutique_id)
                    ->where('source_type', 'Vente')
                    ->where('source_id', $vente->id)
                    ->update(['date_ecriture' => $newDateVente]);
            }

            $existingDetails = DetailVente::where('vente_id', $venteId)->get()->keyBy('id');
            $handledDetailIds = [];
            $suiviTouched = false;

            foreach ($request->produits as $produitData) {
                $detailId = !empty($produitData['detail_id'])
                    ? (int) $produitData['detail_id']
                    : (!empty($produitData['id']) ? (int) $produitData['id'] : null);
                $produitId = (int) ($produitData['produit']['id'] ?? ($produitData['produit_id'] ?? 0));
                $isHorsStock = !empty($produitData['is_hors_stock']) || ($produitId <= 0);
                $nouvelleQte = round((float) ($produitData['quantite'] ?? 0), 3);
                $nouveauPrixU = isset($produitData['prix_unitaire']) ? max(0, round((float) $produitData['prix_unitaire'], 2)) : null;
                $nouvelleRemiseLigne = max(0, round((float) ($produitData['remise'] ?? 0), 2));

                // Résoudre la ligne existante (par detail_id d'abord, puis par produit_id non encore traité)
                $detailVente = null;
                if ($detailId && $existingDetails->has($detailId) && !in_array($detailId, $handledDetailIds, true)) {
                    $detailVente = $existingDetails->get($detailId);
                } elseif (!$isHorsStock && $produitId > 0) {
                    $detailVente = $existingDetails->first(function ($d) use ($produitId, $handledDetailIds) {
                        return (int) $d->produit_id === $produitId && !in_array($d->id, $handledDetailIds, true);
                    });
                }

                if ($detailVente) {
                    $handledDetailIds[] = $detailVente->id;
                    $ancienneQte = (float) $detailVente->quantite;
                    $ancienPrixU = (float) $detailVente->prix_unitaire;
                    $ancienneRemiseLigne = (float) $detailVente->remise;
                    $facteur = max(0.001, (float) ($detailVente->quantite_conditionnement ?? 1));

                    $difference = round($ancienneQte - $nouvelleQte, 3);
                    $diffStock = round($difference * $facteur, 3);
                    $diffRemise = $ancienneRemiseLigne - $nouvelleRemiseLigne;
                    $diffPrix = ($nouveauPrixU !== null) ? ($nouveauPrixU - $ancienPrixU) : 0;

                    if ($detailVente->produit_id) {
                        $lineProduitId = (int) $detailVente->produit_id;
                        $stock = null;

                        if ($diffStock != 0) {
                            $stock = Stock::where('produit_id', $lineProduitId)
                                ->where('boutique_id', $boutique_id)
                                ->lockForUpdate()
                                ->first();
                            $pNom = $detailVente->designation ?: ($detailVente->produit?->nom ?? "Produit #{$lineProduitId}");

                            if ($diffStock < 0) {
                                // Augmentation de la quantité vendue : vérifier & déduire le stock
                                $needed = abs($diffStock);
                                $dispo = $stock ? (float) $stock->quantite_disponible : 0.0;
                                if (!$stock || ($dispo + 0.0005) < $needed) {
                                    throw new \Exception("Stock insuffisant pour {$pNom} (disponible : {$dispo}).");
                                }
                                if ($fefoCfg['active']) {
                                    $fefoService->checkExpiredPolicy(
                                        (int) $boutique_id,
                                        $lineProduitId,
                                        $needed,
                                        $fefoCfg,
                                        $allowExpiredOverride,
                                        $isAdminForOverride,
                                        $pNom
                                    );
                                    if ($fefoCfg['enable_lots_fefo']) {
                                        $fefoService->deductFefoLots(
                                            (int) $boutique_id,
                                            $lineProduitId,
                                            $needed,
                                            $fefoCfg['expired_sale_policy'] !== 'block'
                                        );
                                    }
                                }
                                $stock->quantite = max(0, round((float) $stock->quantite - $needed, 3));
                                if ((float) $stock->quantite_reserve > $stock->quantite) {
                                    $stock->quantite_reserve = $stock->quantite;
                                }
                                $stock->save();
                            } else {
                                // Retour / réduction de quantité : réintégrer en stock
                                if ($stock) {
                                    $stock->quantite = round((float) $stock->quantite + $diffStock, 3);
                                    $stock->save();
                                }
                            }
                        }

                        if ($diffStock != 0 || $diffRemise != 0 || $diffPrix != 0) {
                            if (!$stock) {
                                $stock = Stock::where('produit_id', $lineProduitId)
                                    ->where('boutique_id', $boutique_id)
                                    ->first();
                            }
                            $histPrixAchat = Inventaire::where('vente_id', $vente->id)
                                ->where('produit_id', $lineProduitId)
                                ->where('type', 'retrait')
                                ->value('prix_achat');
                            $prixAchatHistorique = $histPrixAchat !== null ? (float) $histPrixAchat : ($stock ? (float) $stock->prix_achat : 0);

                            $remiseAudit = $diffRemise + ($diffPrix * $nouvelleQte);
                            $itemSurplusUnit = (float) ($detailVente->surplus_unitaire ?? 0);

                            Inventaire::create([
                                'produit_id' => $lineProduitId,
                                'boutique_id' => $boutique_id,
                                'user_id' => $user->id,
                                'vente_id' => $vente->id,
                                'quantite' => abs($diffStock),
                                'type' => $diffStock >= 0 ? 'ajout' : 'retrait',
                                'prix_achat' => $prixAchatHistorique,
                                'prix_vente' => $nouveauPrixU ?? $detailVente->prix_unitaire,
                                'remise' => $remiseAudit,
                                'surplus' => max(0, $difference * $itemSurplusUnit),
                                'description' => ($diffStock > 0 ? 'Retour Client (Audit)' : ($diffStock < 0 ? 'Ajustement Vente (+qté)' : 'Correction Prix/Remise')) . ' sur Vente #' . $venteId,
                                'date' => $effectiveDate,
                            ]);
                        }
                    }

                    if ($nouvelleQte <= 0) {
                        if ($detailVente->suivi_livraison_ligne_id && $difference > 0) {
                            $sLine = SuiviLivraisonLigne::find($detailVente->suivi_livraison_ligne_id);
                            if ($sLine) {
                                $sLine->annulation = round((float) $sLine->annulation + $difference, 3);
                                $sLine->quantite_nette = round(max(0, (float) $sLine->quantite - (float) $sLine->annulation), 3);
                                $sLine->montant = round((float) $sLine->quantite_nette * (float) $sLine->prix_unitaire, 2);
                                $sLine->save();
                                $suiviTouched = true;
                            }
                        } elseif ($difference > 0) {
                            $vente->total_qte_annulee = round((float) ($vente->total_qte_annulee ?? 0) + $difference, 3);
                        }
                        $detailVente->delete();
                    } else {
                        if ($detailVente->suivi_livraison_ligne_id && $difference != 0) {
                            $sLine = SuiviLivraisonLigne::find($detailVente->suivi_livraison_ligne_id);
                            if ($sLine) {
                                if ($difference > 0) {
                                    $sLine->annulation = round((float) $sLine->annulation + $difference, 3);
                                } else {
                                    $inc = abs($difference);
                                    $reductAnnul = min((float) $sLine->annulation, $inc);
                                    $sLine->annulation = round(max(0, (float) $sLine->annulation - $reductAnnul), 3);
                                    $extraQty = $inc - $reductAnnul;
                                    if ($extraQty > 0) {
                                        $sLine->quantite = round((float) $sLine->quantite + $extraQty, 3);
                                    }
                                }
                                $sLine->quantite_nette = round(max(0, (float) $sLine->quantite - (float) $sLine->annulation), 3);
                                if ($nouveauPrixU !== null) {
                                    $sLine->prix_unitaire = $nouveauPrixU;
                                }
                                $sLine->montant = round((float) $sLine->quantite_nette * (float) $sLine->prix_unitaire, 2);
                                $sLine->save();
                                $suiviTouched = true;
                            }
                        } elseif ($difference > 0) {
                            $detailVente->quantite_annulee = round((float) ($detailVente->quantite_annulee ?? 0) + $difference, 3);
                        }
                        if (isset($produitData['designation']) && trim((string) $produitData['designation']) !== '') {
                            $detailVente->designation = trim((string) $produitData['designation']);
                        }
                        $detailVente->quantite = $nouvelleQte;
                        $detailVente->quantite_restante = $nouvelleQte;
                        $detailVente->prix_unitaire = $nouveauPrixU ?? $detailVente->prix_unitaire;
                        $detailVente->remise = $nouvelleRemiseLigne;

                        $surplusUnit = (float) ($detailVente->surplus_unitaire ?? 0);
                        if ($surplusUnit > 0) {
                            $detailVente->surplus = round($surplusUnit * $nouvelleQte, 2);
                        } else {
                            $basePrice = (float) ($detailVente->prix_base ?? $detailVente->prix_unitaire);
                            if ($detailVente->prix_unitaire > $basePrice) {
                                $detailVente->surplus_unitaire = round($detailVente->prix_unitaire - $basePrice, 2);
                                $detailVente->surplus = round($detailVente->surplus_unitaire * $nouvelleQte, 2);
                            } else {
                                $detailVente->surplus = 0;
                            }
                        }

                        $detailVente->montant = round($detailVente->prix_unitaire * $nouvelleQte, 2);
                        $detailVente->montant_total = $detailVente->montant;
                        $detailVente->montant_paye = max(0, $detailVente->montant - $nouvelleRemiseLigne);
                        $detailVente->save();

                        $nouveauMontantBrut += $detailVente->montant;
                    }
                } else {
                    // NOUVEL article ajouté dans le modal retour / rectification
                    if ($nouvelleQte <= 0) {
                        continue;
                    }
                    $prixU = $nouveauPrixU ?? 0.0;
                    $montantLigne = round($prixU * $nouvelleQte, 2);
                    $refLibre = isset($produitData['reference_libre']) && trim((string) $produitData['reference_libre']) !== ''
                        ? trim((string) $produitData['reference_libre'])
                        : null;

                    $lineVendeurId = !empty($produitData['vendeur_id']) ? (int) $produitData['vendeur_id'] : ($vente->personnel_id ? (int) $vente->personnel_id : null);
                    $lineLivreurId = !empty($produitData['livreur_id']) ? (int) $produitData['livreur_id'] : ($vente->livreur_id ? (int) $vente->livreur_id : null);
                    $lineVendeurNom = $lineVendeurId ? Personnel::where('id', $lineVendeurId)->value('nom') : null;
                    $lineLivreurNom = $lineLivreurId ? Personnel::where('id', $lineLivreurId)->value('nom') : null;
                    $newSuiviLineId = null;

                    if ($isHorsStock) {
                        $designation = trim((string) ($produitData['designation'] ?? ($produitData['nom'] ?? '')));
                        if ($designation === '') {
                            throw new \Exception("La désignation est requise pour un article hors stock.");
                        }
                        $prixAchatU = max(0, round((float) ($produitData['prix_achat_unitaire'] ?? ($produitData['prix_achat'] ?? 0)), 2));

                        if ($vente->suivi_livraison_id) {
                            $newSuiviLine = SuiviLivraisonLigne::create([
                                'suivi_livraison_id' => $vente->suivi_livraison_id,
                                'boutique_id' => $boutique_id,
                                'ordre' => ((int) SuiviLivraisonLigne::where('suivi_livraison_id', $vente->suivi_livraison_id)->max('ordre')) + 1,
                                'produit_id' => null,
                                'libelle' => $designation,
                                'quantite' => $nouvelleQte,
                                'annulation' => 0,
                                'quantite_nette' => $nouvelleQte,
                                'prix_unitaire' => $prixU,
                                'montant' => $montantLigne,
                                'vendeur_id' => $lineVendeurId,
                                'vendeur_nom' => $lineVendeurNom,
                                'livreur_id' => $lineLivreurId,
                                'livreur_nom' => $lineLivreurNom,
                            ]);
                            $newSuiviLineId = $newSuiviLine->id;
                            $suiviTouched = true;
                        }

                        DetailVente::create([
                            'vente_id' => $vente->id,
                            'produit_id' => null,
                            'vendeur_id' => $lineVendeurId,
                            'vendeur_nom' => $lineVendeurNom,
                            'livreur_id' => $lineLivreurId,
                            'livreur_nom' => $lineLivreurNom,
                            'suivi_livraison_ligne_id' => $newSuiviLineId,
                            'designation' => $designation,
                            'reference_libre' => $refLibre,
                            'prix_achat_unitaire' => $prixAchatU,
                            'quantite' => $nouvelleQte,
                            'quantite_restante' => $nouvelleQte,
                            'quantite_annulee' => 0,
                            'prix_base' => $prixU,
                            'surplus_unitaire' => 0,
                            'surplus' => 0,
                            'prix_unitaire' => $prixU,
                            'montant' => $montantLigne,
                            'remise' => $nouvelleRemiseLigne,
                            'montant_total' => $montantLigne,
                            'montant_paye' => max(0, $montantLigne - $nouvelleRemiseLigne),
                            'unite_vente' => $produitData['unite_vente'] ?? 'Unité',
                            'quantite_conditionnement' => 1,
                            'mode_tarif' => $produitData['mode_tarif'] ?? 'detail',
                        ]);
                    } else {
                        $produitModel = Produit::findOrFail($produitId);
                        $facteur = max(0.001, (float) ($produitData['facteur_conversion'] ?? ($produitData['quantite_conditionnement'] ?? 1)));
                        $qteStock = round($nouvelleQte * $facteur, 3);

                        $stock = Stock::where('produit_id', $produitId)
                            ->where('boutique_id', $boutique_id)
                            ->lockForUpdate()
                            ->first();
                        $dispo = $stock ? (float) $stock->quantite_disponible : 0.0;
                        if (!$stock || ($dispo + 0.0005) < $qteStock) {
                            throw new \Exception("Stock insuffisant pour {$produitModel->nom} (disponible : {$dispo}).");
                        }

                        $numeroLot = null;
                        $datePeremption = null;
                        if ($fefoCfg['active']) {
                            $fefoService->checkExpiredPolicy(
                                (int) $boutique_id,
                                $produitId,
                                $qteStock,
                                $fefoCfg,
                                $allowExpiredOverride,
                                $isAdminForOverride,
                                $produitModel->nom
                            );
                            if ($fefoCfg['enable_lots_fefo']) {
                                $fefoDeduct = $fefoService->deductFefoLots(
                                    (int) $boutique_id,
                                    $produitId,
                                    $qteStock,
                                    $fefoCfg['expired_sale_policy'] !== 'block'
                                );
                                $numeroLot = $fefoDeduct['numero_lot'] ?? null;
                                $datePeremption = $fefoDeduct['date_expiration'] ?? null;
                            }
                        }

                        $stock->quantite = max(0, round((float) $stock->quantite - $qteStock, 3));
                        if ((float) $stock->quantite_reserve > $stock->quantite) {
                            $stock->quantite_reserve = $stock->quantite;
                        }
                        $stock->save();

                        $basePrice = (float) ($stock->prix_vente ?? $prixU);
                        $surplusU = max(0, round($prixU - $basePrice, 2));
                        $surplusLigne = round($surplusU * $nouvelleQte, 2);
                        $designation = trim((string) ($produitData['designation'] ?? '')) ?: $produitModel->nom;

                        if ($vente->suivi_livraison_id) {
                            $newSuiviLine = SuiviLivraisonLigne::create([
                                'suivi_livraison_id' => $vente->suivi_livraison_id,
                                'boutique_id' => $boutique_id,
                                'ordre' => ((int) SuiviLivraisonLigne::where('suivi_livraison_id', $vente->suivi_livraison_id)->max('ordre')) + 1,
                                'produit_id' => $produitId,
                                'libelle' => $designation,
                                'quantite' => $nouvelleQte,
                                'annulation' => 0,
                                'quantite_nette' => $nouvelleQte,
                                'prix_unitaire' => $prixU,
                                'montant' => $montantLigne,
                                'vendeur_id' => $lineVendeurId,
                                'vendeur_nom' => $lineVendeurNom,
                                'livreur_id' => $lineLivreurId,
                                'livreur_nom' => $lineLivreurNom,
                            ]);
                            $newSuiviLineId = $newSuiviLine->id;
                            $suiviTouched = true;
                        }

                        DetailVente::create([
                            'vente_id' => $vente->id,
                            'produit_id' => $produitId,
                            'vendeur_id' => $lineVendeurId,
                            'vendeur_nom' => $lineVendeurNom,
                            'livreur_id' => $lineLivreurId,
                            'livreur_nom' => $lineLivreurNom,
                            'suivi_livraison_ligne_id' => $newSuiviLineId,
                            'designation' => $designation,
                            'reference_libre' => $refLibre,
                            'quantite' => $nouvelleQte,
                            'quantite_restante' => $nouvelleQte,
                            'quantite_annulee' => 0,
                            'prix_base' => $basePrice,
                            'surplus_unitaire' => $surplusU,
                            'surplus' => $surplusLigne,
                            'prix_unitaire' => $prixU,
                            'montant' => $montantLigne,
                            'remise' => $nouvelleRemiseLigne,
                            'montant_total' => $montantLigne,
                            'montant_paye' => max(0, $montantLigne - $nouvelleRemiseLigne),
                            'unite_vente' => $produitData['unite_vente'] ?? ($produitModel->unite_base ?? 'Unité'),
                            'quantite_conditionnement' => $facteur,
                            'mode_tarif' => $produitData['mode_tarif'] ?? 'detail',
                            'numero_lot' => $numeroLot,
                            'date_peremption' => $datePeremption,
                        ]);

                        Inventaire::create([
                            'produit_id' => $produitId,
                            'boutique_id' => $boutique_id,
                            'user_id' => $user->id,
                            'vente_id' => $vente->id,
                            'quantite' => $qteStock,
                            'type' => 'retrait',
                            'prix_achat' => (float) ($stock->prix_achat ?? 0),
                            'prix_vente' => $prixU,
                            'remise' => $nouvelleRemiseLigne,
                            'surplus' => $surplusLigne,
                            'description' => "Ajout article sur Vente #{$venteId}",
                            'date' => $effectiveDate,
                        ]);
                    }

                    $nouveauMontantBrut += $montantLigne;
                }
            }

            // Lignes existantes totalement retirées du tableau (non présentes dans $handledDetailIds)
            foreach ($existingDetails as $existingId => $removedDetail) {
                if (in_array($existingId, $handledDetailIds, true)) {
                    continue;
                }
                if ($removedDetail->produit_id) {
                    $facteur = max(0.001, (float) ($removedDetail->quantite_conditionnement ?? 1));
                    $qteRestaurer = round((float) $removedDetail->quantite * $facteur, 3);
                    $stock = Stock::where('produit_id', $removedDetail->produit_id)
                        ->where('boutique_id', $boutique_id)
                        ->lockForUpdate()
                        ->first();
                    if ($stock) {
                        $stock->quantite = round((float) $stock->quantite + $qteRestaurer, 3);
                        $stock->save();
                    }
                    $histPrixAchat = Inventaire::where('vente_id', $vente->id)
                        ->where('produit_id', $removedDetail->produit_id)
                        ->where('type', 'retrait')
                        ->value('prix_achat');
                    Inventaire::create([
                        'produit_id' => $removedDetail->produit_id,
                        'boutique_id' => $boutique_id,
                        'user_id' => $user->id,
                        'vente_id' => $vente->id,
                        'quantite' => $qteRestaurer,
                        'type' => 'ajout',
                        'prix_achat' => $histPrixAchat !== null ? (float) $histPrixAchat : ($stock ? (float) $stock->prix_achat : 0),
                        'prix_vente' => (float) $removedDetail->prix_unitaire,
                        'remise' => (float) ($removedDetail->remise ?? 0),
                        'surplus' => (float) ($removedDetail->surplus ?? 0),
                        'description' => "Retour Client (Audit) sur Vente #{$venteId}",
                        'date' => $effectiveDate,
                    ]);
                }
                if ($removedDetail->suivi_livraison_ligne_id) {
                    $sLine = SuiviLivraisonLigne::find($removedDetail->suivi_livraison_ligne_id);
                    if ($sLine) {
                        $sLine->annulation = round((float) $sLine->annulation + (float) $removedDetail->quantite, 3);
                        $sLine->quantite_nette = round(max(0, (float) $sLine->quantite - (float) $sLine->annulation), 3);
                        $sLine->montant = round((float) $sLine->quantite_nette * (float) $sLine->prix_unitaire, 2);
                        $sLine->save();
                        $suiviTouched = true;
                    }
                } else {
                    $vente->total_qte_annulee = round((float) ($vente->total_qte_annulee ?? 0) + (float) $removedDetail->quantite, 3);
                }
                $removedDetail->delete();
            }

            // Delta for the Global Extra Reduction
            $ancienneRemiseTotale = (float) $vente->remise;
            $diffRemiseGlobale = $ancienneRemiseTotale - $nouvelleRemiseTotale;

            if ($diffRemiseGlobale != 0) {
                Inventaire::create([
                    'produit_id' => null,
                    'boutique_id' => $boutique_id,
                    'user_id' => $user->id,
                    'vente_id' => $vente->id,
                    'quantite' => 0,
                    'type' => $diffRemiseGlobale >= 0 ? 'ajout' : 'retrait',
                    'prix_achat' => 0,
                    'prix_vente' => 0,
                    'remise' => $diffRemiseGlobale,
                    'surplus' => 0,
                    'description' => 'Ajustement Remise Globale (Audit Vente #' . $venteId . ')',
                    'date' => $effectiveDate,
                ]);
            }

            // Recalculate Global Sale Total and Surplus
            $montantFinalApresRemise = max(0, round($nouveauMontantBrut - $nouvelleRemiseTotale, 2));
            $nouveauSurplusTotal = (float) DetailVente::where('vente_id', $venteId)->sum('surplus');
            $newFactureStatut = 'payée';

            if ($nouveauMontantBrut <= 0) {
                app(\App\Services\ComptaService::class)->enregistrerAnnulationVente($vente);

                if ($vente->type_paiement == 'credit') {
                    $credits = PaiementCredit::where('vente_id', $venteId)->get();
                    $montant_total_paye = (float) $credits->sum('montant') + (float) ($vente->montant_avance ?? 0);
                    if ($montant_total_paye > 0) {
                        $refundExpense = Expense::create([
                            'type' => "Remboursement Retour",
                            'boutique_id' => $boutique_id,
                            'user_id' => $user->id,
                            'montant' => $montant_total_paye,
                            'date' => $effectiveDate,
                            'description' => "Remboursement suite au retour complet de la vente #" . $venteId,
                        ]);
                        app(\App\Services\ComptaService::class)->enregistrerDepense($refundExpense);
                    }
                    $vente->montant_restant = 0;
                    $vente->statut = 'Credit annule';
                } else {
                    $vente->statut = 'annulee';
                }
                $vente->montant_total = 0;
                $vente->remise = 0;
                $vente->surplus = 0;
                $vente->save();
                $newFactureStatut = 'annulée';
            } else {
                if ($vente->type_paiement == 'credit') {
                    $ancienNet = (float) $vente->montant_total;
                    $valeurRetour = $ancienNet - $montantFinalApresRemise;
                    $ancienRestant = (float) $vente->montant_restant;

                    if ($valeurRetour > $ancienRestant) {
                        $surplusRemb = $valeurRetour - $ancienRestant;
                        $refundExpense = Expense::create([
                            'type' => "Remboursement Retour",
                            'boutique_id' => $boutique_id,
                            'user_id' => $user->id,
                            'montant' => $surplusRemb,
                            'date' => $effectiveDate,
                            'description' => "Remboursement surplus audit sur vente #" . $venteId,
                        ]);
                        app(\App\Services\ComptaService::class)->enregistrerDepense($refundExpense);
                        $vente->montant_restant = 0;
                        $vente->statut = 'payee';
                    } else {
                        $vente->montant_restant = max(0, round($ancienRestant - $valeurRetour, 2));
                        $vente->statut = ($vente->montant_restant <= 0) ? 'payee' : 'credit';
                    }
                    $newFactureStatut = ($vente->montant_restant > 0) ? 'en attente' : 'payée';
                }
                $vente->montant_total = $montantFinalApresRemise;
                $vente->remise = $nouvelleRemiseTotale;
                $vente->surplus = $nouveauSurplusTotal;
                $vente->save();

                app(\App\Services\ComptaService::class)->enregistrerCorrectionVente(
                    $vente,
                    $ancienMontantTotal,
                    $montantFinalApresRemise,
                    $ancienSurplusTotal,
                    $nouveauSurplusTotal
                );
            }

            // Synchroniser les factures associées (montant, date, statut)
            $factureIds = FactureVente::where('vente_id', $venteId)->pluck('facture_id');
            if ($factureIds->isNotEmpty()) {
                Facture::whereIn('id', $factureIds)->update([
                    'montant_total' => $montantFinalApresRemise,
                    'date_facturation' => $vente->date_vente,
                    'statut' => $newFactureStatut,
                ]);
            }

            if ($suiviTouched && $vente->suivi_livraison_id) {
                $this->recalculateSuiviTotals((int) $vente->suivi_livraison_id);
            }
            if ($vente->isDirty('total_qte_annulee')) {
                $vente->save();
            }

            DB::commit();
            BoutiqueCacheService::bump($boutique_id, ['ventes', 'produits', 'dashboard', 'clients']);
            \App\Services\AuditLogService::record('ventes', 'update', "Rectification de la vente #{$vente->id} (nouveau montant : {$montantFinalApresRemise})", [
                'boutique_id' => (int) $boutique_id,
                'entity_type' => 'Vente',
                'entity_id' => $vente->id,
                'new_values' => ['montant_total' => $montantFinalApresRemise, 'date_vente' => $vente->date_vente],
            ]);

            return response()->json([
                'message' => 'Vente rectifiée avec succès et comptabilisée',
                'nouveau_montant' => $montantFinalApresRemise,
                'nouveau_surplus' => $nouveauSurplusTotal,
                'date_vente' => $vente->date_vente,
                'facture_id' => $factureIds->first(),
                'vente' => $vente->fresh(['client', 'personnel', 'livreur', 'suiviLivraison', 'detailVentes.produit', 'detailVentes.vendeur', 'detailVentes.livreur', 'user']),
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    public function supprimerVente($id)
    {
        $boutique_id = $this->getBoutiqueId();
        $vente = Vente::with('detailVentes')->where('id', $id)
            ->where('boutique_id', $boutique_id)
            ->firstOrFail();

        if ($vente->statut === 'annulee') {
            return response()->json(['message' => 'Cette vente est déjà annulée'], 400);
        }

        if (!$vente->is_volee) {
            foreach ($vente->detailVentes as $detail) {
                if (!$detail->produit_id) {
                    continue;
                }
                $stock = Stock::where('produit_id', $detail->produit_id)
                    ->where('boutique_id', $boutique_id)
                    ->first();
                if ($stock) {
                    $stock->quantite += $detail->quantite;
                    $stock->save();
                }

                $histPrixAchat = Inventaire::where('vente_id', $vente->id)
                    ->where('produit_id', $detail->produit_id)
                    ->where('type', 'retrait')
                    ->value('prix_achat');
                $prixAchatHistorique = $histPrixAchat !== null ? (float)$histPrixAchat : ($stock ? (float)$stock->prix_achat : 0);

                Inventaire::create([
                    'produit_id' => $detail->produit_id,
                    'boutique_id' => $boutique_id,
                    'user_id' => Auth::id(),
                    'vente_id' => $vente->id,
                    'quantite' => $detail->quantite,
                    'type' => 'ajout',
                    'prix_achat' => $prixAchatHistorique,
                    'prix_vente' => $detail->prix_unitaire,
                    'remise' => 0, // Reset remise on total cancellation
                    'surplus' => $detail->surplus ?? 0,
                    'description' => 'Annulation de Vente #' . $vente->id,
                    'date' => now()->format('Y-m-d')
                ]);
            }
        }

        // SYSCOHADA : Contre-passation de la vente annulée AVANT remise à zéro des montants
        app(\App\Services\ComptaService::class)->enregistrerAnnulationVente($vente);

        if ($vente->type_paiement === 'credit') {
            $credits = PaiementCredit::where('vente_id', $vente->id)
                ->where('boutique_id', $boutique_id)
                ->get();
            $montant_total_paye = (float)$credits->sum('montant') + (float)($vente->montant_avance ?? 0);
            if ($montant_total_paye > 0) {
                $refundExpense = Expense::create([
                    'type' => "Remboursement Retour",
                    'boutique_id' => $boutique_id,
                    'user_id' => Auth::id() ?? $vente->user_id,
                    'montant' => $montant_total_paye,
                    'date' => now()->format('Y-m-d'),
                    'description' => "Remboursement suite à l'annulation de la vente à crédit #" . $vente->id,
                ]);
                app(\App\Services\ComptaService::class)->enregistrerDepense($refundExpense);
            }
            $vente->montant_restant = 0;
        }

        $vente->statut = 'annulee';
        $vente->montant_total = 0;
        $vente->remise = 0;
        $vente->surplus = 0;
        $vente->save();

        foreach ($vente->detailVentes as $d) {
            if ($d->suivi_livraison_ligne_id) {
                $sLine = SuiviLivraisonLigne::find($d->suivi_livraison_ligne_id);
                if ($sLine) {
                    $sLine->annulation = (float) $sLine->quantite;
                    $sLine->quantite_nette = 0;
                    $sLine->montant = 0;
                    $sLine->save();
                }
            } else {
                $d->quantite_annulee = round((float) ($d->quantite_annulee ?? 0) + (float) $d->quantite, 3);
                $d->save();
            }
        }
        if ($vente->suivi_livraison_id) {
            $this->recalculateSuiviTotals((int) $vente->suivi_livraison_id);
        }

        BoutiqueCacheService::bump($boutique_id, ['ventes', 'produits', 'dashboard']);
        \App\Services\AuditLogService::record('ventes', 'cancel', "Annulation de la vente #{$vente->id}", [
            'boutique_id' => (int) $boutique_id,
            'entity_type' => 'Vente',
            'entity_id' => $vente->id,
        ]);

        return response()->json(['message' => 'Vente annulée avec succès'], 200);
    }

    public function annuleVente($id)
    {
        $user = Auth::user();
        $boutique_id = $this->getBoutiqueId();

        $vente = Vente::with('detailVentes')->where('id', $id)
            ->where('boutique_id', $boutique_id)
            ->firstOrFail();

        if ($vente->statut === 'annulee') {
            return response()->json(['message' => 'Cette vente est déjà annulée'], 400);
        }

        DB::beginTransaction();
        try {
            $originalRemise = (float)$vente->remise;
            $sumLineRemises = 0;

            if (!$vente->is_volee) {
                foreach ($vente->detailVentes as $detail) {
                    if (!$detail->produit_id) {
                        continue;
                    }
                    $stock = Stock::where('produit_id', $detail->produit_id)
                        ->where('boutique_id', $boutique_id)
                        ->first();

                    $facteurAnnul = max(0.001, (float) ($detail->quantite_conditionnement ?: 1));
                    $qteStockRestauree = round((float) $detail->quantite * $facteurAnnul, 3);

                    if ($stock) {
                        $stock->quantite = round((float) $stock->quantite + $qteStockRestauree, 3);
                        $stock->save();
                    }

                    $histPrixAchat = Inventaire::where('vente_id', $vente->id)
                        ->where('produit_id', $detail->produit_id)
                        ->where('type', 'retrait')
                        ->value('prix_achat');
                    $prixAchatHistorique = $histPrixAchat !== null ? (float)$histPrixAchat : ($stock ? (float)$stock->prix_achat : 0);

                    $produit = Produit::find($detail->produit_id);
                    $lineRemise = (float)($detail->remise ?? 0);
                    $sumLineRemises += $lineRemise;

                    Inventaire::create([
                        'produit_id' => $detail->produit_id,
                        'boutique_id' => $boutique_id,
                        'user_id' => $user->id,
                        'vente_id' => $vente->id,
                        'quantite' => $qteStockRestauree,
                        'type' => 'ajout',
                        'prix_achat' => $prixAchatHistorique,
                        'prix_vente' => $facteurAnnul > 0 && $facteurAnnul != 1.0
                            ? round((float) $detail->prix_unitaire / $facteurAnnul, 2)
                            : $detail->prix_unitaire,
                        'remise' => $lineRemise, // FIXED: Correct line reduction
                        'surplus' => $detail->surplus ?? 0,
                        'description' => 'Annulation de Vente #' . $vente->id . ' (' . ($produit ? $produit->nom : 'Produit inconnu') . ')',
                        'date' => now()->format('Y-m-d')
                    ]);
                }

                // Global discount cancellation
                $extraReduction = $originalRemise - $sumLineRemises;
                if ($extraReduction != 0) {
                    Inventaire::create([
                        'produit_id' => null,
                        'boutique_id' => $boutique_id,
                        'user_id' => $user->id,
                        'vente_id' => $vente->id,
                        'quantite' => 0,
                        'type' => 'ajout',
                        'prix_achat' => 0,
                        'prix_vente' => 0,
                        'remise' => $extraReduction,
                        'surplus' => 0,
                        'description' => 'Annulation Remise Globale (Vente #' . $vente->id . ')',
                        'date' => now()->format('Y-m-d')
                    ]);
                }
            }

            // SYSCOHADA : Contre-passation de la vente annulée AVANT remise à zéro des montants
            app(\App\Services\ComptaService::class)->enregistrerAnnulationVente($vente);

            // Gestion des paiements si c'est une vente à crédit
            if ($vente->type_paiement === 'credit') {
                $credits = PaiementCredit::where('vente_id', $vente->id)
                    ->where('boutique_id', $boutique_id)
                    ->get();
                
                $montant_total_paye = (float)$credits->sum('montant') + (float)($vente->montant_avance ?? 0);
                
                if ($montant_total_paye > 0) {
                    $refundExpense = Expense::create([
                        'type' => "Remboursement Retour",
                        'boutique_id' => $boutique_id,
                        'user_id' => $user->id,
                        'montant' => $montant_total_paye,
                        'date' => now()->format('Y-m-d'),
                        'description' => "Remboursement suite à l'annulation de la vente à crédit #" . $vente->id,
                    ]);
                    app(\App\Services\ComptaService::class)->enregistrerDepense($refundExpense);
                }
                $vente->montant_restant = 0;
            }

            $vente->montant_total = 0;
            $vente->remise = 0;
            $vente->surplus = 0;
            $vente->statut = 'annulee';
            $vente->save();

            foreach ($vente->detailVentes as $d) {
                if ($d->suivi_livraison_ligne_id) {
                    $sLine = SuiviLivraisonLigne::find($d->suivi_livraison_ligne_id);
                    if ($sLine) {
                        $sLine->annulation = (float) $sLine->quantite;
                        $sLine->quantite_nette = 0;
                        $sLine->montant = 0;
                        $sLine->save();
                    }
                } else {
                    $d->quantite_annulee = round((float) ($d->quantite_annulee ?? 0) + (float) $d->quantite, 3);
                    $d->save();
                }
            }
            if ($vente->suivi_livraison_id) {
                $this->recalculateSuiviTotals((int) $vente->suivi_livraison_id);
            }

            DB::commit();
            BoutiqueCacheService::bump($boutique_id, ['ventes', 'produits', 'dashboard', 'clients']);
            \App\Services\AuditLogService::record('ventes', 'cancel', "Annulation complète de la vente #{$vente->id}", [
                'boutique_id' => (int) $boutique_id,
                'entity_type' => 'Vente',
                'entity_id' => $vente->id,
            ]);
            return response()->json(["message" => "Vente Annulée avec succès"], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(["message" => "Erreur lors de l'annulation: " . $e->getMessage()], 500);
        }
    }

    public function historiqueVente(Request $request)
    {
        $boutique_id = $this->getBoutiqueId();
        /** @var \App\Models\User|null $authUser */
        $authUser = Auth::user();
        $canSeeProfit = $authUser ? $authUser->isAdminRole() : false;

        $ventes = $this->fetchFilteredHistorique((int) $boutique_id, $request, $canSeeProfit);

        return response()->json($ventes, 200);
    }

    /**
     * Charge et enrichit les ventes filtrées pour l'historique et les exports PDF / Ticket Z.
     * Les marges et coûts d'achat sont strictement réservés aux rôles administrateur.
     */
    public function fetchFilteredHistorique(int $boutiqueId, Request $request, bool $canSeeProfit)
    {
        $statusFilter = strtolower(trim((string) ($request->input('status') ?: $request->input('statut', ''))));
        $startDate = trim((string) $request->input('start_date', ''));
        $endDate = trim((string) $request->input('end_date', ''));
        $annee = trim((string) $request->input('annee', ''));
        $search = trim((string) $request->input('search', ''));
        $vendeurFilter = trim((string) $request->input('vendeur_id', ''));
        $moyenFilter = strtolower(trim((string) $request->input('moyen_paiement', '')));
        $includeVolee = $request->boolean('include_volee', false);

        $query = Vente::with([
            'detailVentes.produit',
            'detailVentes.vendeur:id,nom,fonction',
            'detailVentes.livreur:id,nom,fonction',
            'user',
            'personnel',
            'livreur:id,nom,fonction',
            'suiviLivraison:id,reference,date_suivi',
            'client',
            'bonEnlevement.entrepot',
        ])->where('boutique_id', $boutiqueId);

        if (!$includeVolee) {
            $query->where('is_volee', false);
        }

        if ($statusFilter === 'payee' || $statusFilter === 'validee') {
            $query->whereIn('statut', ['payee', 'validee']);
        } elseif ($statusFilter === 'credit') {
            $query->where('statut', 'credit');
        } elseif ($statusFilter === 'proforma') {
            $query->where('statut', 'proforma');
        } else {
            $query->whereIn('statut', ['validee', 'payee', 'credit']);
        }

        if ($vendeurFilter !== '') {
            if (str_starts_with($vendeurFilter, 'user:')) {
                $uid = (int) substr($vendeurFilter, 5);
                if ($uid > 0) {
                    $query->where('user_id', $uid);
                }
            } elseif (str_starts_with($vendeurFilter, 'personnel:')) {
                $pid = (int) substr($vendeurFilter, 10);
                if ($pid > 0) {
                    $pers = \App\Models\Personnel::where('boutique_id', $boutiqueId)->find($pid);
                    $query->where(function ($vq) use ($pid, $pers) {
                        $vq->where('personnel_id', $pid)
                            ->orWhereHas('detailVentes', fn ($dq) => $dq->where('vendeur_id', $pid));
                        if ($pers && $pers->user_id) {
                            $vq->orWhere(function ($q2) use ($pers) {
                                $q2->whereNull('personnel_id')->where('user_id', $pers->user_id);
                            });
                        }
                    });
                }
            } elseif (ctype_digit($vendeurFilter)) {
                $query->where('user_id', (int) $vendeurFilter);
            }
        }

        if ($moyenFilter !== '') {
            if ($moyenFilter === 'credit') {
                $query->where(function ($mq) {
                    $mq->where('statut', 'credit')
                        ->orWhere('type_paiement', 'credit')
                        ->orWhere('moyen_paiement', 'credit')
                        ->orWhere('details_paiement->credit', '>', 0);
                });
            } elseif ($moyenFilter === 'especes') {
                $query->where(function ($mq) {
                    $mq->whereIn('moyen_paiement', ['especes', 'espece', 'cash', 'contant', 'comptant'])
                        ->orWhere(function ($sub) {
                            $sub->whereNull('moyen_paiement')
                                ->where('statut', '!=', 'credit')
                                ->where('type_paiement', '!=', 'credit');
                        })
                        ->orWhere('details_paiement->especes', '>', 0);
                });
            } elseif ($moyenFilter === 'mixte') {
                $query->where('moyen_paiement', 'mixte');
            } else {
                $query->where(function ($mq) use ($moyenFilter) {
                    $mq->where('moyen_paiement', $moyenFilter)
                        ->orWhere("details_paiement->{$moyenFilter}", '>', 0);
                });
            }
        }

        if ($startDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $startDate)) {
            $query->whereDate('date_vente', '>=', substr($startDate, 0, 10));
        }

        if ($endDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $endDate)) {
            $query->whereDate('date_vente', '<=', substr($endDate, 0, 10));
        }

        if ($annee !== '' && ctype_digit($annee)) {
            $query->whereYear('date_vente', (int) $annee);
        }

        if ($search !== '') {
            $cleanId = ltrim($search, '#0');
            if (preg_match('/^(?:FAC|PRO|CRD|BL)[-\s]*(?:\d{4}[-\s]*)?0*(\d+)$/i', $search, $matches)) {
                $cleanId = $matches[1];
            }
            $query->where(function ($q) use ($search, $cleanId) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($c) => $c->where('nom', 'like', "%{$search}%")->orWhere('telephone', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('detailVentes', function ($dv) use ($search) {
                        $dv->where('designation', 'like', "%{$search}%")
                            ->orWhere('reference_libre', 'like', "%{$search}%");
                    })
                    ->orWhereHas('detailVentes.produit', function ($p) use ($search) {
                        $p->where('nom', 'like', "%{$search}%")
                            ->orWhere('reference', 'like', "%{$search}%")
                            ->orWhere('code_barre', 'like', "%{$search}%");
                    });
                if ($cleanId !== '' && ctype_digit($cleanId)) {
                    $q->orWhere('id', (int) $cleanId);
                }
            });
        }

        $ventes = $query->orderBy('created_at', 'DESC')->get();

        // Coûts d'achat chargés uniquement si l'utilisateur a le rôle administrateur.
        $stocksPrixAchat = collect();
        $prixHistoriques = [];

        if ($canSeeProfit) {
            $stocksPrixAchat = Stock::where('boutique_id', $boutiqueId)->pluck('prix_achat', 'produit_id');
            foreach (array_chunk($ventes->pluck('id')->all(), 1000) as $chunk) {
                Inventaire::where('boutique_id', $boutiqueId)
                    ->whereIn('vente_id', $chunk)
                    ->where('type', 'retrait')
                    ->whereNotNull('produit_id')
                    ->get(['vente_id', 'produit_id', 'prix_achat'])
                    ->each(function ($inv) use (&$prixHistoriques) {
                        if ($inv->prix_achat !== null) {
                            $prixHistoriques[$inv->vente_id . ':' . $inv->produit_id] = (float) $inv->prix_achat;
                        }
                    });
            }
        }

        foreach ($ventes as $vente) {
            $articles = 0.0;
            $coutAchat = 0.0;

            foreach ($vente->detailVentes as $d) {
                $qte = (float) $d->quantite;
                $articles += $qte;

                if ($canSeeProfit) {
                    $facteur = max(0.001, (float) ($d->quantite_conditionnement ?: 1));
                    $qteBase = round($qte * $facteur, 3);
                    $prixAchatBase = $d->produit_id === null
                        ? (float) ($d->prix_achat_unitaire ?? 0)
                        : ($prixHistoriques[$vente->id . ':' . $d->produit_id]
                            ?? (float) ($stocksPrixAchat[$d->produit_id] ?? ($d->produit->prix_achat ?? 0)));
                    $coutLigne = round($qteBase * $prixAchatBase, 2);
                    $d->setAttribute('prix_achat_unitaire', $prixAchatBase);
                    $d->setAttribute('cout_achat_ligne', $coutLigne);
                    $coutAchat += $coutLigne;
                } elseif ($d->produit) {
                    // Ne jamais exposer le prix d'achat aux utilisateurs non-administrateurs.
                    $d->produit->makeHidden('prix_achat');
                }
            }

            $total = (float) $vente->montant_total;
            $estCredit = $vente->type_paiement === 'credit' || $vente->statut === 'credit';
            $montantAcquis = $estCredit
                ? max(0, round($total - max(0, (float) ($vente->montant_restant ?? 0)), 2))
                : round($total, 2);

            $vente->setAttribute('articles_vendus_qte', round($articles, 3));
            $vente->setAttribute('montant_acquis', $montantAcquis);
            $vente->setAttribute('is_suivi_sale', ($vente->source_type === 'suivi_livraison' || !empty($vente->suivi_livraison_id)));
            $vNames = $vente->detailVentes->map(fn ($dv) => $dv->vendeur_nom ?: $dv->vendeur?->nom)->filter()->unique()->values()->all();
            $lNames = $vente->detailVentes->map(fn ($dv) => $dv->livreur_nom ?: $dv->livreur?->nom)->filter()->unique()->values()->all();
            if (empty($vNames) && $vente->personnel?->nom) {
                $vNames = [$vente->personnel->nom];
            }
            if (empty($lNames) && $vente->livreur?->nom) {
                $lNames = [$vente->livreur->nom];
            }
            $vente->setAttribute('vendeurs_noms', implode(', ', $vNames));
            $vente->setAttribute('livreurs_noms', implode(', ', $lNames));

            if ($canSeeProfit) {
                $coutRounded = round($coutAchat, 0);
                $vente->setAttribute('cout_achat_total', $coutRounded);
                $vente->setAttribute('benefice_net', round($total - $coutRounded, 0));
            }
        }

        return $ventes;
    }

    /**
     * Agrège les KPIs d'une collection de ventes déjà enrichie.
     */
    public function summarizeHistorique($ventes, bool $canSeeProfit): array
    {
        $nombreVentes = 0;
        $ventesComptant = 0;
        $ventesCredit = 0;
        $articlesVendus = 0.0;
        $montantFacture = 0.0;
        $montantAcquis = 0.0;
        $coutAchat = 0.0;
        $beneficeNet = 0.0;
        $parMoyen = [];

        foreach ($ventes as $v) {
            $nombreVentes++;
            $estCredit = $v->type_paiement === 'credit' || $v->statut === 'credit';
            if ($estCredit) {
                $ventesCredit++;
            } else {
                $ventesComptant++;
            }

            $total = (float) $v->montant_total;
            $acq = (float) ($v->montant_acquis ?? $total);
            $articlesVendus += (float) ($v->articles_vendus_qte ?? $v->detailVentes->sum('quantite'));
            $montantFacture += $total;
            $montantAcquis += $acq;

            $rawMode = strtolower(trim((string) ($v->moyen_paiement ?: ($estCredit ? 'credit' : 'especes'))));
            $details = is_array($v->details_paiement) ? $v->details_paiement : [];
            if ($rawMode === 'mixte' && !empty($details)) {
                foreach ($details as $mk => $mv) {
                    $amt = (float) $mv;
                    if ($amt > 0) {
                        $label = match (strtolower((string) $mk)) {
                            'especes', 'espece', 'cash', 'contant', 'comptant' => 'Espèces',
                            'wave' => 'Wave',
                            'orange_money' => 'Orange Money',
                            'moov_money' => 'Moov Money',
                            'carte' => 'Carte Bancaire',
                            'virement' => 'Virement',
                            'cheque' => 'Chèque',
                            'credit' => 'Crédit',
                            default => ucfirst(str_replace('_', ' ', (string) $mk)),
                        };
                        $parMoyen[$label] = ($parMoyen[$label] ?? 0) + $amt;
                    }
                }
            } else {
                $label = match ($rawMode) {
                    'especes', 'espece', 'cash', 'contant', 'comptant' => 'Espèces',
                    'wave' => 'Wave',
                    'orange_money' => 'Orange Money',
                    'moov_money' => 'Moov Money',
                    'carte' => 'Carte Bancaire',
                    'virement' => 'Virement',
                    'cheque' => 'Chèque',
                    'credit' => 'Crédit',
                    default => ucfirst(str_replace('_', ' ', $rawMode)),
                };
                $parMoyen[$label] = ($parMoyen[$label] ?? 0) + ($rawMode === 'credit' ? $total : $acq);
            }

            if ($canSeeProfit) {
                $cout = (float) ($v->cout_achat_total ?? 0);
                $coutAchat += $cout;
                $beneficeNet += (float) ($v->benefice_net ?? ($total - $cout));
            }
        }

        $resteCredit = max(0, round($montantFacture - $montantAcquis, 2));
        $tauxMarge = ($canSeeProfit && $montantFacture > 0)
            ? round(($beneficeNet / $montantFacture) * 100, 1)
            : 0.0;

        return [
            'nombre_ventes' => $nombreVentes,
            'ventes_comptant' => $ventesComptant,
            'ventes_credit' => $ventesCredit,
            'articles_vendus' => round($articlesVendus, 3),
            'montant_facture' => round($montantFacture, 2),
            'montant_acquis' => round($montantAcquis, 2),
            'reste_credit' => $resteCredit,
            'cout_achat' => $canSeeProfit ? round($coutAchat, 0) : null,
            'benefice_net' => $canSeeProfit ? round($beneficeNet, 0) : null,
            'taux_marge' => $canSeeProfit ? $tauxMarge : null,
            'par_moyen_paiement' => $parMoyen,
        ];
    }

    /**
     * Liste des vendeurs (comptes utilisateurs ayant vendu + personnel vendeur) pour le filtre de l'historique.
     */
    public function historiqueVendeurs(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $result = [];
        $linkedUserIds = [];

        $personnels = \App\Models\Personnel::where('boutique_id', $boutiqueId)
            ->orderByDesc('actif')
            ->orderBy('nom')
            ->get(['id', 'nom', 'fonction', 'user_id', 'actif']);

        foreach ($personnels as $p) {
            if ($p->user_id) {
                $linkedUserIds[] = (int) $p->user_id;
            }
            if (in_array($p->fonction, ['vendeur', 'vendeur_livreur', 'caissier', 'autre'], true)) {
                $result[] = [
                    'key' => 'personnel:' . $p->id,
                    'id' => $p->id,
                    'type' => 'personnel',
                    'nom' => $p->nom,
                    'fonction' => $p->fonction,
                    'user_id' => $p->user_id,
                    'actif' => (bool) $p->actif,
                ];
            }
        }

        $saleUserIds = Vente::where('boutique_id', $boutiqueId)
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id')
            ->all();

        $shopUsers = \App\Models\User::where(function ($q) use ($boutiqueId, $saleUserIds) {
            $q->where('boutique_id', $boutiqueId);
            if (!empty($saleUserIds)) {
                $q->orWhereIn('id', $saleUserIds);
            }
        })
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        foreach ($shopUsers as $u) {
            if (in_array((int) $u->id, $linkedUserIds, true)) {
                continue;
            }
            $result[] = [
                'key' => 'user:' . $u->id,
                'id' => $u->id,
                'type' => 'user',
                'nom' => $u->name,
                'fonction' => $u->role,
                'user_id' => $u->id,
                'actif' => true,
            ];
        }

        return response()->json($result, 200);
    }

    public function getProformas(Request $request)
    {
        $boutique_id = $this->getBoutiqueId();
        $scope = strtolower(trim((string) $request->query('scope', '')));

        $query = Vente::with(['client', 'user', 'detailVentes.produit'])
            ->where('boutique_id', $boutique_id)
            ->where('statut', 'proforma');

        if ($scope === 'volee') {
            $query->where('is_volee', true);
        } elseif ($scope === 'stock') {
            $query->where('is_volee', false);
        }

        $proformas = $query->orderBy('created_at', 'desc')->get();
        return response()->json($proformas);
    }

    /**
     * Liste filtrée et synthèse des ventes à la volée (produits hors-stock).
     * Les coûts d'achat et bénéfices sont strictement réservés aux administrateurs.
     */
    public function indexVolee(Request $request)
    {
        $boutique_id = (int) $this->getBoutiqueId();
        if (!$boutique_id) {
            return response()->json(['message' => 'Boutique non identifiée.'], 400);
        }

        /** @var \App\Models\User|null $authUser */
        $authUser = Auth::user();
        $canSeeProfit = $authUser ? $authUser->isAdminRole() : false;

        $statusFilter = strtolower(trim((string) ($request->input('status') ?: $request->input('statut', ''))));
        $startDate = trim((string) $request->input('start_date', ''));
        $endDate = trim((string) $request->input('end_date', ''));
        $annee = trim((string) $request->input('annee', ''));
        $search = trim((string) $request->input('search', ''));

        $query = Vente::with(['detailVentes', 'user', 'client'])
            ->where('boutique_id', $boutique_id)
            ->where('is_volee', true);

        if ($statusFilter === 'payee' || $statusFilter === 'validee') {
            $query->whereIn('statut', ['payee', 'validee']);
        } elseif ($statusFilter === 'credit') {
            $query->where('statut', 'credit');
        } elseif ($statusFilter === 'proforma') {
            $query->where('statut', 'proforma');
        } elseif ($statusFilter === 'annulee') {
            $query->where('statut', 'annulee');
        } elseif ($statusFilter === 'all') {
            // tous statuts
        } else {
            $query->whereIn('statut', ['validee', 'payee', 'credit', 'annulee']);
        }

        if ($startDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $startDate)) {
            $query->whereDate('date_vente', '>=', substr($startDate, 0, 10));
        }

        if ($endDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $endDate)) {
            $query->whereDate('date_vente', '<=', substr($endDate, 0, 10));
        }

        if ($annee !== '' && ctype_digit($annee)) {
            $query->whereYear('date_vente', (int) $annee);
        }

        if ($search !== '') {
            $cleanId = ltrim($search, '#0');
            if (preg_match('/^(?:FAC|PRO|CRD|BL)[-\s]*(?:\d{4}[-\s]*)?0*(\d+)$/i', $search, $matches)) {
                $cleanId = $matches[1];
            }
            $query->where(function ($q) use ($search, $cleanId) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($c) => $c->where('nom', 'like', "%{$search}%")->orWhere('telephone', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('detailVentes', function ($d) use ($search) {
                        $d->where('designation', 'like', "%{$search}%")
                            ->orWhere('reference_libre', 'like', "%{$search}%");
                    });
                if ($cleanId !== '' && ctype_digit($cleanId)) {
                    $q->orWhere('id', (int) $cleanId);
                }
            });
        }

        $ventes = $query->orderBy('created_at', 'DESC')->get();

        $nombreVentes = 0;
        $ventesComptant = 0;
        $ventesCredit = 0;
        $articlesVendus = 0.0;
        $montantFacture = 0.0;
        $montantAcquis = 0.0;
        $coutAchatTotal = 0.0;
        $beneficeNetTotal = 0.0;

        foreach ($ventes as $vente) {
            $articles = 0.0;
            $coutVente = 0.0;

            foreach ($vente->detailVentes as $d) {
                $qte = (float) $d->quantite;
                $articles += $qte;

                if ($canSeeProfit) {
                    $pa = max(0, (float) ($d->prix_achat_unitaire ?? 0));
                    $coutLigne = round($qte * $pa, 2);
                    $d->setAttribute('cout_achat_ligne', $coutLigne);
                    $d->setAttribute('benefice_ligne', round((float) $d->montant_paye - $coutLigne, 2));
                    $coutVente += $coutLigne;
                } else {
                    $d->makeHidden('prix_achat_unitaire');
                }
            }

            $total = (float) $vente->montant_total;
            $estCredit = $vente->type_paiement === 'credit' || $vente->statut === 'credit';
            $estAnnulee = $vente->statut === 'annulee';
            $estProforma = $vente->statut === 'proforma';
            $montantAcquisVente = ($estAnnulee || $estProforma)
                ? 0.0
                : ($estCredit ? max(0, round($total - max(0, (float) ($vente->montant_restant ?? 0)), 2)) : round($total, 2));

            $vente->setAttribute('articles_vendus_qte', round($articles, 3));
            $vente->setAttribute('montant_acquis', $montantAcquisVente);

            if ($canSeeProfit) {
                $benefVente = ($estAnnulee || $estProforma) ? 0.0 : round($total - $coutVente, 2);
                $vente->setAttribute('cout_achat_total', ($estAnnulee || $estProforma) ? 0.0 : round($coutVente, 2));
                $vente->setAttribute('benefice_net', $benefVente);
            }

            if (!$estAnnulee && !$estProforma) {
                $nombreVentes++;
                if ($estCredit) {
                    $ventesCredit++;
                } else {
                    $ventesComptant++;
                }
                $articlesVendus += $articles;
                $montantFacture += $total;
                $montantAcquis += $montantAcquisVente;
                if ($canSeeProfit) {
                    $coutAchatTotal += $coutVente;
                    $beneficeNetTotal += round($total - $coutVente, 2);
                }
            }
        }

        return response()->json([
            'data' => $ventes,
            'summary' => [
                'nombre_ventes' => $nombreVentes,
                'ventes_comptant' => $ventesComptant,
                'ventes_credit' => $ventesCredit,
                'articles_vendus' => round($articlesVendus, 3),
                'montant_facture' => round($montantFacture, 2),
                'montant_acquis' => round($montantAcquis, 2),
                'reste_credit' => max(0, round($montantFacture - $montantAcquis, 2)),
                'cout_achat' => $canSeeProfit ? round($coutAchatTotal, 2) : null,
                'benefice_net' => $canSeeProfit ? round($beneficeNetTotal, 2) : null,
                'taux_marge' => ($canSeeProfit && $montantFacture > 0)
                    ? round(($beneficeNetTotal / $montantFacture) * 100, 1)
                    : ($canSeeProfit ? 0.0 : null),
            ],
        ], 200);
    }

    /**
     * Enregistre une vente à la volée (ou un pro-forma à la volée) pour des produits hors-stock.
     * Aucune création de produit ni mouvement de stock ; comptabilité SYSCOHADA complète (7019 / 411 / 571 / 6019).
     */
    public function storeVolee(Request $request)
    {
        $request->validate([
            'produits' => 'required|array|min:1',
            'produits.*.designation' => 'required|string|max:255',
            'produits.*.reference_libre' => 'nullable|string|max:100',
            'produits.*.unite_vente' => 'nullable|string|max:50',
            'produits.*.quantite' => 'required|numeric|gt:0',
            'produits.*.prix_achat' => 'nullable|numeric|min:0',
            'produits.*.prix_vendu' => 'required|numeric|min:0',
            'produits.*.remise_unitaire' => 'nullable|numeric|min:0',
            'date' => 'nullable|date',
            'remise' => 'nullable|numeric|min:0',
            'client_id' => 'nullable|integer|exists:clients,id',
            'client_nom' => 'nullable|string|max:191',
            'client_numero' => 'nullable|string|max:50',
            'adresse' => 'nullable|string|max:191',
            'is_proforma' => 'nullable|boolean',
            'deduire_cout_caisse' => 'nullable|boolean',
            'cout_moyen' => 'nullable|string|max:50',
        ]);

        $user = Auth::user();
        $boutique_id = (int) $this->getBoutiqueId();
        if (!$boutique_id) {
            return response()->json(['message' => 'Boutique non identifiée.'], 400);
        }

        $isProforma = $request->boolean('is_proforma', false);

        DB::beginTransaction();
        try {
            $client_id = $this->resolveOrCreateClient($request->all(), $boutique_id);

            $totalBrut = 0.0;
            $sumLineRemises = 0.0;
            $lignesNormalisees = [];

            foreach ($request->input('produits', []) as $item) {
                $qte = round((float) $item['quantite'], 3);
                $prixVendu = round((float) $item['prix_vendu'], 2);
                $prixAchat = round(max(0, (float) ($item['prix_achat'] ?? 0)), 2);
                $remiseU = round(max(0, (float) ($item['remise_unitaire'] ?? 0)), 2);
                $montantLigne = round($prixVendu * $qte, 2);
                $remiseLigne = min($montantLigne, round($remiseU * $qte, 2));

                $totalBrut += $montantLigne;
                $sumLineRemises += $remiseLigne;

                $lignesNormalisees[] = [
                    'designation' => trim((string) $item['designation']),
                    'reference_libre' => isset($item['reference_libre']) && trim((string) $item['reference_libre']) !== ''
                        ? trim((string) $item['reference_libre'])
                        : null,
                    'unite_vente' => isset($item['unite_vente']) && trim((string) $item['unite_vente']) !== ''
                        ? trim((string) $item['unite_vente'])
                        : 'Unité',
                    'quantite' => $qte,
                    'prix_achat_unitaire' => $prixAchat,
                    'prix_unitaire' => $prixVendu,
                    'montant' => $montantLigne,
                    'remise' => $remiseLigne,
                    'montant_paye' => max(0, round($montantLigne - $remiseLigne, 2)),
                ];
            }

            $remiseDemandee = round(max(0, (float) $request->input('remise', 0)), 2);
            $remiseGlobale = max($remiseDemandee, $sumLineRemises);
            if ($request->filled('remise_globale_extra')) {
                $remiseGlobale = round($sumLineRemises + max(0, (float) $request->input('remise_globale_extra')), 2);
            }
            $montantTotal = max(0, round($totalBrut - $remiseGlobale, 2));

            $vente = new Vente();
            $vente->client_id = $client_id;
            $vente->boutique_id = $boutique_id;
            $vente->user_id = $user->id;
            $vente->is_volee = true;
            $vente->montant_total = $montantTotal;
            $vente->surplus = 0;
            $vente->remise = $remiseGlobale;

            $this->applyPaymentDetails($vente, $request->all(), $isProforma);

            if (!$isProforma && $request->boolean('deduire_cout_caisse', false)) {
                $dp = is_array($vente->details_paiement) ? $vente->details_paiement : [];
                $dp['cout_sorti_caisse'] = true;
                $dp['cout_moyen'] = trim((string) $request->input('cout_moyen', 'especes')) ?: 'especes';
                $vente->details_paiement = $dp;
            }

            $vente->date_vente = $request->input('date', now()->format('Y-m-d'));
            $vente->save();

            foreach ($lignesNormalisees as $ligne) {
                $detail = new DetailVente();
                $detail->vente_id = $vente->id;
                $detail->produit_id = null;
                $detail->designation = $ligne['designation'];
                $detail->reference_libre = $ligne['reference_libre'];
                $detail->unite_vente = $ligne['unite_vente'];
                $detail->quantite = $ligne['quantite'];
                $detail->quantite_restante = $ligne['quantite'];
                $detail->quantite_conditionnement = 1;
                $detail->mode_tarif = 'volee';
                $detail->prix_base = $ligne['prix_unitaire'];
                $detail->prix_unitaire = $ligne['prix_unitaire'];
                $detail->prix_achat_unitaire = $ligne['prix_achat_unitaire'];
                $detail->surplus_unitaire = 0;
                $detail->surplus = 0;
                $detail->montant = $ligne['montant'];
                $detail->remise = $ligne['remise'];
                $detail->montant_total = $ligne['montant'];
                $detail->montant_paye = $ligne['montant_paye'];
                $detail->save();
            }

            $facture = null;
            if (!$isProforma) {
                $facture = Facture::create([
                    'client_id' => $client_id,
                    'boutique_id' => $boutique_id,
                    'montant_total' => $vente->montant_total,
                    'date_facturation' => $vente->date_vente,
                    'statut' => ($vente->type_paiement === 'credit' ? 'en attente' : 'payée'),
                    'description' => 'Facture Vente à la volée #' . $vente->id,
                ]);

                FactureVente::create([
                    'facture_id' => $facture->id,
                    'vente_id' => $vente->id,
                ]);

                // Comptabilité automatique SYSCOHADA (7019 / 411 / 571 / optionnel 6019)
                app(\App\Services\ComptaService::class)->enregistrerVente($vente);
            }

            DB::commit();
            BoutiqueCacheService::bump($boutique_id, ['ventes', 'dashboard', 'clients']);

            $vente->load(['client', 'user', 'detailVentes']);
            if (!$user->isAdminRole()) {
                $vente->detailVentes->each->makeHidden('prix_achat_unitaire');
            }

            return response()->json([
                'message' => $isProforma ? 'Pro-forma à la volée généré' : 'Vente à la volée enregistrée',
                'venteID' => $vente->id,
                'factID' => $facture?->id,
                'vente' => $vente,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    public function historiqueVenteSelected($id)
    {
        $boutique_id = $this->getBoutiqueId();
        $ventes = Vente::with([
            'detailVentes.produit',
            'detailVentes.vendeur:id,nom,fonction',
            'detailVentes.livreur:id,nom,fonction',
            'client',
            'user',
            'personnel',
            'livreur:id,nom,fonction',
            'suiviLivraison:id,reference,date_suivi',
        ])->where('id', $id)
            ->where('boutique_id', $boutique_id)
            ->get();
        return response()->json($ventes, 200);
    }

    private function recalculateSuiviTotals(int $suiviId): void
    {
        $suivi = SuiviLivraison::with('lignes')->find($suiviId);
        if (!$suivi) {
            return;
        }
        $totalMontant = 0.0;
        $totalQteNette = 0.0;
        $totalAnnul = 0.0;
        foreach ($suivi->lignes as $l) {
            $totalMontant += (float) $l->montant;
            $totalQteNette += (float) $l->quantite_nette;
            $totalAnnul += (float) $l->annulation;
        }
        $suivi->total_montant = round($totalMontant, 2);
        $suivi->total_quantite_nette = round($totalQteNette, 3);
        $suivi->total_annulations = round($totalAnnul, 3);
        $suivi->statut = $totalQteNette <= 0 ? 'annule' : ($suivi->vente_id ? 'converti' : 'valide');
        $suivi->save();
    }

    public function chiffre(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$user || !$user->hasPermission('can_view_ca')) {
            return response()->json([
                'error' => "Accès refusé. Vous n'êtes pas autorisé à consulter le Chiffre d'Affaires."
            ], 403);
        }

        $boutique_id = $this->getBoutiqueId();

        // 1. All synced years for this boutique from Annees table (multi-exercices)
        $anneesBoutique = \App\Models\Annee::syncAndList($boutique_id ? (int) $boutique_id : null);

        // 2. Any additional years with recorded stock sales (is_volee exclu du CA stock)
        $yearCol = $this->getYearRawExpr('date_vente');
        $anneesVentes = Vente::where('boutique_id', $boutique_id)
            ->where('is_volee', false)
            ->whereIn('statut', ['validee', 'payee', 'credit'])
            ->selectRaw("{$yearCol} as annee, SUM(montant_total) as ca")
            ->groupByRaw($yearCol)
            ->get()
            ->keyBy('annee');

        // Combined distinct years
        $allYears = $anneesBoutique->pluck('annee')->merge($anneesVentes->keys())->unique()->sortDesc()->values();
        if ($allYears->isEmpty()) {
            $allYears = collect([\App\Models\Annee::resolveActiveYear($boutique_id ? (int) $boutique_id : null)]);
        }

        $parAnnee = [];
        foreach ($allYears as $y) {
            $anneeModel = $anneesBoutique->first(function($item) use ($y) {
                return (int)$item->annee === (int)$y;
            });
            $venteModel = $anneesVentes->get((int)$y);
            $parAnnee[] = [
                'annee' => (int)$y,
                'ca' => $venteModel ? (float)$venteModel->ca : 0,
                'is_active' => $anneeModel ? (bool)$anneeModel->is_active : false,
            ];
        }

        // Active / target year
        $activeYearModel = $anneesBoutique->firstWhere('is_active', true);
        $defaultYear = $activeYearModel ? (int)$activeYearModel->annee : (int)$allYears->first();
        $targetYear = $request->has('annee') && $request->annee ? (int)$request->annee : $defaultYear;

        // Date and Month filtering
        $dateDebut = $request->query('date_debut');
        $dateFin = $request->query('date_fin');
        $mois = $request->query('mois');

        // Calculate movements (stock uniquement)
        $movQuery = Inventaire::with(['produit.stock', 'vente'])
            ->where('boutique_id', $boutique_id)
            ->whereNotNull('vente_id')
            ->whereHas('vente', function($q) {
                $q->where('is_volee', false)
                  ->whereIn('statut', ['validee', 'payee', 'credit']);
            });

        if ($dateDebut && $dateFin) {
            $movQuery->whereBetween('date', [$dateDebut, $dateFin]);
        } elseif ($mois) {
            $movQuery->whereYear('date', $targetYear)->whereMonth('date', (int)$mois);
        } else {
            $movQuery->whereYear('date', $targetYear);
        }

        $mouvements = $movQuery->get();

        $statsMensuelles = [];
        for ($i = 1; $i <= 12; $i++) {
            $statsMensuelles[$i] = [
                'mois_num' => $i,
                'ca' => 0,
                'qtv' => 0,
                'cout_achat' => 0,
                'ca_volee' => 0,
                'cout_volee' => 0,
                'qtv_volee' => 0,
                'benefice_volee' => 0,
                'benefice_stock' => 0,
                'benefice_net' => 0,
                'remises_traitees' => []
            ];
        }

        foreach ($mouvements as $mov) {
            $m = (int)\Carbon\Carbon::parse($mov->date)->month;
            $pxA = $mov->prix_achat !== null ? (float)$mov->prix_achat : ($mov->produit_id ? (float)($mov->produit->stock->prix_achat ?? 0) : 0);
            $pxV = $mov->prix_vente !== null ? (float)$mov->prix_vente : ($mov->produit_id ? (float)($mov->produit->stock->prix_vente ?? 0) : 0);
            
            if ($mov->type === 'retrait') {
                $statsMensuelles[$m]['ca'] += ($mov->quantite * $pxV);
                $statsMensuelles[$m]['qtv'] += $mov->quantite;
                $statsMensuelles[$m]['cout_achat'] += ($mov->quantite * $pxA);
            } else {
                $statsMensuelles[$m]['ca'] -= ($mov->quantite * $pxV);
                $statsMensuelles[$m]['qtv'] -= $mov->quantite;
                $statsMensuelles[$m]['cout_achat'] -= ($mov->quantite * $pxA);
            }
        }

        // Le Chiffre d'Affaires net mensuel doit refléter fidèlement le montant_total net des ventes en stock validées
        $ventesValidesQuery = Vente::where('boutique_id', $boutique_id)
            ->where('is_volee', false)
            ->whereIn('statut', ['validee', 'payee', 'credit']);

        if ($dateDebut && $dateFin) {
            $ventesValidesQuery->whereBetween('date_vente', [$dateDebut, $dateFin]);
        } elseif ($mois) {
            $ventesValidesQuery->whereYear('date_vente', $targetYear)->whereMonth('date_vente', (int)$mois);
        } else {
            $ventesValidesQuery->whereYear('date_vente', $targetYear);
        }

        $ventesValides = $ventesValidesQuery->get();
        // Réinitialiser 'ca' pour l'aligner exactement sur la somme des ventes nettes (montant_total)
        for ($i = 1; $i <= 12; $i++) {
            $statsMensuelles[$i]['ca'] = 0;
        }
        foreach ($ventesValides as $v) {
            $m = (int)\Carbon\Carbon::parse($v->date_vente)->month;
            $statsMensuelles[$m]['ca'] += (float)$v->montant_total;
        }

        // Ventes à la volée : seul le bénéfice net s'ajoute au bénéfice total du CA (hors CA stock)
        $ventesVoleeQuery = Vente::with('detailVentes')
            ->where('boutique_id', $boutique_id)
            ->where('is_volee', true)
            ->whereIn('statut', ['validee', 'payee', 'credit']);

        if ($dateDebut && $dateFin) {
            $ventesVoleeQuery->whereBetween('date_vente', [$dateDebut, $dateFin]);
        } elseif ($mois) {
            $ventesVoleeQuery->whereYear('date_vente', $targetYear)->whereMonth('date_vente', (int)$mois);
        } else {
            $ventesVoleeQuery->whereYear('date_vente', $targetYear);
        }

        foreach ($ventesVoleeQuery->get() as $vv) {
            $m = (int)\Carbon\Carbon::parse($vv->date_vente)->month;
            $coutVolee = 0.0;
            $qteVolee = 0.0;
            foreach ($vv->detailVentes as $dv) {
                $qteLigne = (float) $dv->quantite;
                $qteVolee += $qteLigne;
                $coutVolee += $qteLigne * max(0, (float) ($dv->prix_achat_unitaire ?? 0));
            }
            $caVolee = (float) $vv->montant_total;
            $benefVolee = round($caVolee - $coutVolee, 2);

            $statsMensuelles[$m]['ca_volee'] += $caVolee;
            $statsMensuelles[$m]['cout_volee'] += round($coutVolee, 2);
            $statsMensuelles[$m]['qtv_volee'] += round($qteVolee, 3);
            $statsMensuelles[$m]['benefice_volee'] += $benefVolee;
        }

        for ($i = 1; $i <= 12; $i++) {
            $statsMensuelles[$i]['benefice_stock'] = round($statsMensuelles[$i]['ca'] - $statsMensuelles[$i]['cout_achat'], 2);
            $statsMensuelles[$i]['benefice_net'] = round($statsMensuelles[$i]['benefice_stock'] + $statsMensuelles[$i]['benefice_volee'], 2);
        }

        $moisGlobal = array_values($statsMensuelles);

        if ($mois) {
            $mInt = (int)$mois;
            $tableMois = isset($statsMensuelles[$mInt]) ? [$statsMensuelles[$mInt]] : [];
        } elseif ($dateDebut && $dateFin) {
            $startM = (int)\Carbon\Carbon::parse($dateDebut)->month;
            $endM = (int)\Carbon\Carbon::parse($dateFin)->month;
            $tableMois = [];
            for ($i = min($startM, $endM); $i <= max($startM, $endM); $i++) {
                if (isset($statsMensuelles[$i])) {
                    $tableMois[] = $statsMensuelles[$i];
                }
            }
            usort($tableMois, function($a, $b) {
                return $b['mois_num'] - $a['mois_num'];
            });
        } else {
            $tableMois = array_values($statsMensuelles);
            usort($tableMois, function($a, $b) {
                return $b['mois_num'] - $a['mois_num'];
            });
        }

        $globalStats = [
            'total_ca' => 0,
            'total_qtv' => 0,
            'total_benefice' => 0,
            'total_benefice_stock' => 0,
            'total_benefice_volee' => 0,
            'total_ca_volee' => 0,
            'total_cout_volee' => 0,
            'total_qtv_volee' => 0,
            'total_cout_achat' => 0,
            'taux_marge' => 0
        ];

        foreach ($tableMois as $m) {
            $globalStats['total_ca'] += $m['ca'];
            $globalStats['total_qtv'] += $m['qtv'];
            $globalStats['total_cout_achat'] += $m['cout_achat'];
            $globalStats['total_benefice_stock'] += ($m['ca'] - $m['cout_achat']);
            $globalStats['total_benefice_volee'] += $m['benefice_volee'];
            $globalStats['total_ca_volee'] += $m['ca_volee'];
            $globalStats['total_cout_volee'] += $m['cout_volee'];
            $globalStats['total_qtv_volee'] += $m['qtv_volee'];
            $globalStats['total_benefice'] += ($m['ca'] - $m['cout_achat']) + $m['benefice_volee'];
        }

        if ($globalStats['total_ca'] > 0) {
            $globalStats['taux_marge'] = round(($globalStats['total_benefice'] / $globalStats['total_ca']) * 100, 1);
        }

        return response()->json([
            'par_annee' => $parAnnee,
            'par_mois' => $tableMois,
            'mois_global' => $moisGlobal,
            'annual_stats' => $globalStats,
            'annee_actuelle' => $targetYear,
            'date_debut' => $dateDebut,
            'date_fin' => $dateFin,
            'mois_selectionne' => $mois ? (int)$mois : null
        ], 200);
    }

    public function chiffreAffiare()
    {
        $boutique_id = $this->getBoutiqueId();
        $yearCol = $this->getYearRawExpr('date_vente');
        $chiffre = Vente::where('boutique_id', $boutique_id)
            ->whereIn('statut', ['validee', 'payee', 'credit'])
            ->selectRaw("{$yearCol} as annee, SUM(montant_total) as total")
            ->groupByRaw($yearCol)
            ->orderByRaw($yearCol)
            ->get();
        return response()->json($chiffre, 200);
    }

    public function getAnneeVente()
    {
        $boutique_id = $this->getBoutiqueId();
        $yearCol = $this->getYearRawExpr('date_vente');
        $annee = Vente::where('boutique_id', $boutique_id)
            ->whereIn('statut', ['validee', 'payee', 'credit'])
            ->selectRaw("{$yearCol} as annee")
            ->groupByRaw($yearCol)
            ->orderByRaw("{$yearCol} DESC")
            ->get();
        return response()->json($annee, 200);
    }

    public function getVenteByAnnee(Request $request, $annee)
    {
        $request->merge(['annee' => (int) $annee]);
        return $this->chiffre($request);
    }

    public function getVenteByMois($annee, $mois)
    {
        $boutique_id = $this->getBoutiqueId();
        $dayCol = $this->getDayRawExpr('date_vente');
        $venteAnneeMois = Vente::where('boutique_id', $boutique_id)
            ->where('is_volee', false)
            ->whereIn('statut', ['validee', 'payee', 'credit'])
            ->whereYear('date_vente', (int)$annee)
            ->whereMonth('date_vente', (int)$mois)
            ->selectRaw("{$dayCol} as jour, SUM(montant_total) as total")
            ->groupByRaw($dayCol)
            ->orderByRaw($dayCol)
            ->get();
        return response()->json($venteAnneeMois, 200);
    }

    public function nBventeDateJour($year, $month, $day)
    {
        $boutique_id = $this->getBoutiqueId();
        $targetDate = sprintf('%04d-%02d-%02d', (int)$year, (int)$month, (int)$day);
        
        $ventesJour = DB::table('ventes')
            ->where('boutique_id', $boutique_id)
            ->where('is_volee', false)
            ->whereIn('statut', ['validee', 'payee', 'credit'])
            ->whereDate('date_vente', $targetDate)
            ->get(['montant_total', 'created_at', 'date_vente']);

        $nombre = $ventesJour->count();
        $total = (float)$ventesJour->sum('montant_total');

        // Distribution horaire pour le graphique
        $labels = ['08:00', '10:00', '12:00', '14:00', '16:00', '18:00', '20:00'];
        $chartMontant = [0, 0, 0, 0, 0, 0, 0];
        $chartNombre = [0, 0, 0, 0, 0, 0, 0];

        foreach ($ventesJour as $v) {
            $hour = $v->created_at ? (int)\Carbon\Carbon::parse($v->created_at)->format('H') : 12;
            if ($hour < 9) $idx = 0;
            elseif ($hour < 11) $idx = 1;
            elseif ($hour < 13) $idx = 2;
            elseif ($hour < 15) $idx = 3;
            elseif ($hour < 17) $idx = 4;
            elseif ($hour < 19) $idx = 5;
            else $idx = 6;

            $chartMontant[$idx] += (float)$v->montant_total;
            $chartNombre[$idx] += 1;
        }

        $results = (object)[
            'nombre' => $nombre,
            'total' => $total,
            'chart_labels' => $labels,
            'chart_montant' => $chartMontant,
            'chart_nombre' => $chartNombre,
        ];

        return response()->json([$results], 200);
    }

    public function nBventeDateMois($year, $month)
    {
        $boutique_id = $this->getBoutiqueId();
        $daysInMonth = \Carbon\Carbon::createFromDate((int)$year, (int)$month, 1)->daysInMonth;

        $ventesMois = DB::table('ventes')
            ->where('boutique_id', $boutique_id)
            ->where('is_volee', false)
            ->whereIn('statut', ['validee', 'payee', 'credit'])
            ->whereYear('date_vente', (int)$year)
            ->whereMonth('date_vente', (int)$month)
            ->get(['montant_total', 'date_vente']);

        $nombre = $ventesMois->count();
        $total = (float)$ventesMois->sum('montant_total');

        // Distribution par jour du mois (J1 .. J31)
        $labels = [];
        $chartMontant = [];
        $chartNombre = [];

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $labels[] = 'J' . $d;
            $chartMontant[$d] = 0;
            $chartNombre[$d] = 0;
        }

        foreach ($ventesMois as $v) {
            $dayNum = (int)\Carbon\Carbon::parse($v->date_vente)->day;
            if (isset($chartMontant[$dayNum])) {
                $chartMontant[$dayNum] += (float)$v->montant_total;
                $chartNombre[$dayNum] += 1;
            }
        }

        $results = (object)[
            'nombre' => $nombre,
            'total' => $total,
            'chart_labels' => $labels,
            'chart_montant' => array_values($chartMontant),
            'chart_nombre' => array_values($chartNombre),
        ];

        return response()->json([$results], 200);
    }

    public function nBventeDateAnnee($year)
    {
        $boutique_id = $this->getBoutiqueId();
        $ventesAnnee = DB::table('ventes')
            ->where('boutique_id', $boutique_id)
            ->where('is_volee', false)
            ->whereIn('statut', ['validee', 'payee', 'credit'])
            ->whereYear('date_vente', (int)$year)
            ->get(['montant_total', 'date_vente']);

        $nombre = $ventesAnnee->count();
        $total = (float)$ventesAnnee->sum('montant_total');

        $labels = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];
        $chartMontant = array_fill(0, 12, 0);
        $chartNombre = array_fill(0, 12, 0);

        foreach ($ventesAnnee as $v) {
            $mNum = (int)\Carbon\Carbon::parse($v->date_vente)->month;
            if ($mNum >= 1 && $mNum <= 12) {
                $chartMontant[$mNum - 1] += (float)$v->montant_total;
                $chartNombre[$mNum - 1] += 1;
            }
        }

        $results = (object)[
            'nombre' => $nombre,
            'total' => $total,
            'chart_labels' => $labels,
            'chart_montant' => $chartMontant,
            'chart_nombre' => $chartNombre,
        ];

        return response()->json([$results], 200);
    }

    public function clientCount()
    {
        $boutique_id = $this->getBoutiqueId();
        $count = DB::table('ventes')
            ->where('boutique_id', $boutique_id)
            ->whereIn('statut', ['validee', 'payee', 'credit'])
            ->distinct('client_id')
            ->count('client_id');

        return response()->json(['count' => $count], 200);
    }

    public function getSummary()
    {
        $boutique_id = $this->getBoutiqueId();

        $produitCount = DB::table('stocks')
            ->where('boutique_id', $boutique_id)
            ->where('quantite', '>', 0)
            ->count();

        $categorieCount = DB::table('categories')->count();

        $totalStock = DB::table('stocks')
            ->where('boutique_id', $boutique_id)
            ->sum('quantite');

        $ventesJour = DB::table('ventes')
            ->where('boutique_id', $boutique_id)
            ->whereIn('statut', ['validee', 'payee', 'credit'])
            ->whereRaw("date_vente = ?", [now()->format('Y-m-d')])
            ->count();

        return response()->json([
            'produit_count' => $produitCount,
            'categorie_count' => $categorieCount,
            'total_stock' => $totalStock,
            'ventes_jour' => $ventesJour,
            'annee_active' => \App\Models\Annee::resolveActiveYear($boutique_id ? (int) $boutique_id : null)
        ], 200);
    }

    public function recentVente()
    {
        $boutique_id = $this->getBoutiqueId();
        $ventes = DetailVente::with(['produit.categorie'])
            ->whereHas('produit')
            ->whereHas('vente', function ($q) use ($boutique_id) {
                $q->where('boutique_id', $boutique_id)
                    ->whereIn('statut', ['validee', 'payee', 'credit']);
            })
            ->selectRaw('detail_ventes.*,SUM(quantite) as quantite')
            ->groupBy('produit_id')
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();
        return response()->json($ventes, 200);
    }

    private function resolveOrCreateClient(array $data, ?int $boutiqueId = null): int
    {
        $boutiqueId = $boutiqueId ?: ($this->getBoutiqueId() ? (int) $this->getBoutiqueId() : null);
        $client_nom = strtoupper(trim((string) ($data['client_nom'] ?? '')));
        $client_numero = !empty($data['client_numero']) ? trim((string) $data['client_numero']) : null;
        $adresse = !empty($data['adresse']) ? trim((string) $data['adresse']) : null;

        $scopedClientQuery = function () use ($boutiqueId) {
            return Client::whereRaw("UPPER(TRIM(COALESCE(nom, ''))) <> 'ANONYME'")
                ->when($boutiqueId, function ($q) use ($boutiqueId) {
                    $q->where(function ($sub) use ($boutiqueId) {
                        $sub->where('boutique_id', $boutiqueId)
                            ->orWhere(function ($legacy) use ($boutiqueId) {
                                $legacy->whereNull('boutique_id')
                                       ->whereHas('ventes', fn ($vq) => $vq->where('boutique_id', $boutiqueId));
                            });
                    });
                });
        };

        if (!empty($data['client_id']) && is_numeric($data['client_id']) && (int) $data['client_id'] > 0) {
            $client = Client::find((int) $data['client_id']);
            $belongsToBoutique = $client && (
                !$boutiqueId
                || (int) $client->boutique_id === (int) $boutiqueId
                || strtoupper(trim((string) $client->nom)) === 'ANONYME'
                || (
                    is_null($client->boutique_id)
                    && !Vente::where('client_id', $client->id)->where('boutique_id', '!=', $boutiqueId)->exists()
                )
            );
            if ($belongsToBoutique) {
                if (is_null($client->boutique_id) && strtoupper(trim((string) $client->nom)) !== 'ANONYME' && $boutiqueId) {
                    $client->boutique_id = $boutiqueId;
                }
                if ($client_numero && empty($client->telephone)) {
                    $phoneUsed = $scopedClientQuery()
                        ->where('telephone', $client_numero)
                        ->where('id', '!=', $client->id)
                        ->exists();
                    if (!$phoneUsed) {
                        $client->telephone = $client_numero;
                    }
                }
                if ($adresse && empty($client->adresse)) {
                    $client->adresse = $adresse;
                }
                if ($client->isDirty()) {
                    $client->save();
                }
                return $client->id;
            }
        }

        if ($client_nom === '' || $client_nom === 'ANONYME') {
            return Client::whereRaw('UPPER(TRIM(nom)) = ?', ['ANONYME'])->value('id') ?? 1;
        }

        $client = null;
        if ($client_numero) {
            $client = $scopedClientQuery()->where('telephone', $client_numero)->first();
        }
        if (!$client) {
            $client = $scopedClientQuery()->whereRaw('UPPER(TRIM(nom)) = ?', [$client_nom])->first();
        }

        if ($client) {
            if ($client_numero && empty($client->telephone)) {
                $phoneUsed = $scopedClientQuery()
                    ->where('telephone', $client_numero)
                    ->where('id', '!=', $client->id)
                    ->exists();
                if (!$phoneUsed) {
                    $client->telephone = $client_numero;
                }
            }
            if ($adresse && empty($client->adresse)) {
                $client->adresse = $adresse;
            }
            if ($client->isDirty()) {
                $client->save();
            }
            return $client->id;
        }

        $client = Client::create([
            'boutique_id' => $boutiqueId,
            'nom' => $client_nom,
            'telephone' => $client_numero,
            'adresse' => $adresse,
            'plafond_credit' => 0,
            'points_fidelite' => 0,
        ]);

        return $client->id;
    }

    public function store(Request $request)
    {
        $request->validate([
            'produits' => 'required|array',
            'montant_total' => 'required|numeric',
            'date' => 'date',
            'remise' => 'nullable|numeric',
            'client_id' => 'nullable|integer|exists:clients,id',
            'client_nom' => 'nullable|string|max:191',
            'client_numero' => 'nullable|string|max:50',
            'adresse' => 'nullable|string|max:191',
            'generer_bon_enlevement' => 'nullable|boolean',
            'entrepot_enlevement_id' => 'nullable|integer|exists:boutiques,id',
            'recepteur_nom' => 'nullable|string|max:150',
            'chauffeur_immatriculation' => 'nullable|string|max:100',
        ]);

        $user = Auth::user();
        $boutique_id = $this->getBoutiqueId();

        if (!$boutique_id) {
            return response()->json(['message' => 'Boutique non identifiée.'], 400);
        }

        $is_proforma = $request->input('is_proforma', false);
        $genererBon = !$is_proforma && $request->boolean('generer_bon_enlevement', false);
        $entrepotEnlevementId = ($genererBon && $request->filled('entrepot_enlevement_id'))
            ? (int) $request->input('entrepot_enlevement_id')
            : (int) $boutique_id;
        $enlevementAutreDepot = $genererBon && ($entrepotEnlevementId !== (int) $boutique_id);

        DB::beginTransaction();
        try {
            $client_id = $this->resolveOrCreateClient($request->all(), (int) $boutique_id);

            $vente = new Vente();
            $vente->client_id = $client_id;
            $vente->boutique_id = $boutique_id;
            $vente->user_id = $user->id;
            $vente->montant_total = $request->montant_total;

            // Calcul du surplus total si non fourni explicitement
            $sumLineSurplus = 0;
            if (is_array($request->produits)) {
                foreach ($request->produits as $item) {
                    $surplusU = (float)($item['surplus_unitaire'] ?? 0);
                    $sumLineSurplus += ($surplusU * (float)($item['quantite'] ?? 1));
                }
            }
            $vente->surplus = $request->input('surplus', $sumLineSurplus);
            $vente->remise = $request->remise ?? 0;

            $this->applyPaymentDetails($vente, $request->all(), $is_proforma);

            $vente->date_vente = $request->input('date', now()->format('Y-m-d'));
            $vente->save();

            $sumLineRemises = 0;
            $totalConsigne = 0;
            $produitsCache = [];
            $bonDetailsData = [];

            foreach ($request->produits as $item) {
                $pId = (int) ($item['produits']['id'] ?? ($item['produit_id'] ?? 0));
                $isHorsStock = !empty($item['is_hors_stock']) || $pId <= 0;

                if ($isHorsStock) {
                    $designation = trim((string) ($item['designation'] ?? ($item['produits']['nom'] ?? ($item['nom'] ?? ''))));
                    if ($designation === '') {
                        throw new \Exception("La désignation est requise pour un article hors stock.");
                    }
                    $qteLigne = round((float) ($item['quantite'] ?? 0), 3);
                    if ($qteLigne <= 0) {
                        throw new \Exception("Quantité invalide pour {$designation}.");
                    }
                    $prixAchatU = max(0, round((float) ($item['prix_achat_unitaire'] ?? ($item['prix_achat'] ?? ($item['produits']['stock']['prix_achat'] ?? 0))), 2));
                    $basePrice = max(0, round((float) ($item['prix'] ?? ($item['prix_vendu'] ?? ($item['prix_unitaire'] ?? 0))), 2));
                    $surplusUnitaire = (float) ($item['surplus_unitaire'] ?? 0);
                    $surplusLine = $surplusUnitaire * $qteLigne;
                    $prixU = max(0, round((float) ($item['prix_vendu'] ?? ($item['prix_unitaire'] ?? ($basePrice + $surplusUnitaire))), 2));
                    $remiseLine = (float) ($item['remise_unitaire'] ?? 0) * $qteLigne;
                    $sumLineRemises += $remiseLine;

                    $detail = new DetailVente();
                    $detail->vente_id = $vente->id;
                    $detail->produit_id = null;
                    $detail->designation = $designation;
                    $detail->reference_libre = isset($item['reference_libre']) && trim((string) $item['reference_libre']) !== ''
                        ? trim((string) $item['reference_libre'])
                        : null;
                    $detail->prix_achat_unitaire = $prixAchatU;
                    $detail->quantite = $qteLigne;
                    $detail->quantite_restante = $qteLigne;
                    $detail->prix_base = $basePrice;
                    $detail->surplus_unitaire = $surplusUnitaire;
                    $detail->surplus = $surplusLine;
                    $detail->prix_unitaire = $prixU;
                    $detail->montant = round($prixU * $qteLigne, 2);
                    $detail->remise = $remiseLine;
                    $detail->montant_total = $detail->montant;
                    $detail->montant_paye = $detail->montant - $remiseLine;
                    $detail->unite_vente = $item['unite_vente'] ?? 'Unité';
                    $detail->quantite_conditionnement = 1;
                    $detail->mode_tarif = $item['mode_tarif'] ?? 'detail';
                    $detail->save();
                    continue;
                }

                if ($pId && !array_key_exists($pId, $produitsCache)) {
                    $produitsCache[$pId] = Produit::find($pId);
                }
                $produitModel = $produitsCache[$pId] ?? null;

                // if (!$pId) {
                //     throw new \Exception("ID produit manquant dans la requête");
                // }

                $pNom = isset($item['produits']['nom']) ? $item['produits']['nom'] : ($item['nom'] ?? "Produit #$pId");

                $stock = Stock::where('produit_id', $pId)
                    ->where('boutique_id', $boutique_id)
                    ->first();

                $stockForPricing = $stock;
                $emplacementDepot = $stock?->emplacement;

                $qteLigne = round((float) ($item['quantite'] ?? 0), 3);
                if ($qteLigne <= 0) {
                    throw new \Exception("Quantité invalide pour $pNom.");
                }
                $hasExplicitFactor = isset($item['facteur_conversion']) || isset($item['quantite_conditionnement']);
                $facteurConversion = $hasExplicitFactor
                    ? round((float) ($item['facteur_conversion'] ?? $item['quantite_conditionnement']), 3)
                    : 1.0;
                if ($facteurConversion <= 0) {
                    $facteurConversion = 1.0;
                }
                $qteStockADeduire = round($qteLigne * $facteurConversion, 3);

                if (!$is_proforma) {
                    if ($enlevementAutreDepot) {
                        $stockEntrepot = Stock::where('produit_id', $pId)
                            ->where('boutique_id', $entrepotEnlevementId)
                            ->lockForUpdate()
                            ->first();
                        $dispoDepot = $stockEntrepot ? $stockEntrepot->quantite_disponible : 0.0;
                        if (!$stockEntrepot || ($dispoDepot + 0.0005) < $qteStockADeduire) {
                            throw new \Exception("Stock disponible insuffisant dans l'entrepôt sélectionné pour $pNom (disponible : $dispoDepot).");
                        }
                        $stockEntrepot->quantite_reservee = round((float) $stockEntrepot->quantite_reservee + $qteStockADeduire, 3);
                        $stockEntrepot->save();
                        $stockForPricing = $stockEntrepot ?: $stock;
                        $emplacementDepot = $stockEntrepot->emplacement;
                    } else {
                        $stockLocked = Stock::where('produit_id', $pId)
                            ->where('boutique_id', $boutique_id)
                            ->lockForUpdate()
                            ->first();
                        $dispoLocal = $stockLocked ? $stockLocked->quantite_disponible : 0.0;
                        if (!$stockLocked || ($dispoLocal + 0.0005) < $qteStockADeduire) {
                            throw new \Exception("Stock insuffisant pour $pNom (disponible : $dispoLocal).");
                        }
                        $stockLocked->quantite = max(0, round((float) $stockLocked->quantite - $qteStockADeduire, 3));
                        if ((float) $stockLocked->quantite_reserve > $stockLocked->quantite) {
                            $stockLocked->quantite_reserve = $stockLocked->quantite;
                        }
                        $stockLocked->save();
                        $stock = $stockLocked;
                    }

                    // Mise à jour automatique de l'index compteur pour les pompes carburant
                    if ($produitModel && is_array($produitModel->config) && (isset($produitModel->config['type_carburant']) || isset($item['sale_mode']))) {
                        $config = $produitModel->config;
                        if (($item['sale_mode'] ?? '') === 'index' && isset($item['index_fin'])) {
                            $config['compteur_initial'] = (float) $item['index_fin'];
                        } else {
                            $config['compteur_initial'] = round((float) ($config['compteur_initial'] ?? 0) + $qteLigne, 2);
                        }
                        $produitModel->config = $config;
                        $produitModel->save();
                    }
                }

                $detail = new DetailVente();
                $detail->vente_id = $vente->id;
                $detail->produit_id = $pId;
                $detail->quantite = $qteLigne;

                // Custom prices, surplus and discounts
                $basePrice = $item['prix'] ?? ($item['produits']['stock']['prix_vente'] ?? ($stockForPricing->prix_vente ?? 0));
                $surplusUnitaire = (float)($item['surplus_unitaire'] ?? 0);
                $surplusLine = $surplusUnitaire * $qteLigne;

                $prixU = $item['prix_vendu'] ?? ($basePrice + $surplusUnitaire);
                $remiseLine = ($item['remise_unitaire'] ?? 0) * $qteLigne;
                $sumLineRemises += $remiseLine;

                $detail->prix_base = $basePrice;
                $detail->surplus_unitaire = $surplusUnitaire;
                $detail->surplus = $surplusLine;
                $detail->prix_unitaire = $prixU;
                $detail->montant = round($prixU * $qteLigne, 2);
                $detail->remise = $remiseLine;
                $detail->montant_total = $detail->montant;
                $detail->montant_paye = $detail->montant - $remiseLine;
                $detail->quantite_restante = $qteLigne;
                $trace = $this->resolveLineTraceability($item, $produitModel, $stockForPricing, !$is_proforma);
                $totalConsigne += $trace['montant_consigne'];

                $detail->unite_vente = $item['unite_vente'] ?? ($item['produits']['unite_base'] ?? ($produitModel?->unite_base ?? 'Unité'));
                $detail->quantite_conditionnement = $facteurConversion;
                $detail->mode_tarif = $item['mode_tarif'] ?? 'detail';
                $detail->numero_lot = $trace['numero_lot'];
                $detail->date_peremption = $trace['date_peremption'];
                $detail->numeros_serie = !empty($trace['numeros_serie']) ? json_encode($trace['numeros_serie']) : null;
                $detail->garantie_mois = $trace['garantie_mois'];
                $detail->quantite_consigne = $trace['quantite_consigne'];
                $detail->montant_consigne = $trace['montant_consigne'];
                $detail->statut_consigne = $trace['statut_consigne'];
                $detail->save();

                if ($genererBon) {
                    $bonDetailsData[] = [
                        'produit_id' => $pId,
                        'quantite_commandee' => round($qteStockADeduire, 3),
                        'emplacement' => $emplacementDepot,
                    ];
                }

                if (!$is_proforma && !$enlevementAutreDepot) {
                    Inventaire::create([
                        'produit_id' => $pId,
                        'boutique_id' => $boutique_id,
                        'user_id' => $user->id,
                        'vente_id' => $vente->id,
                        'quantite' => $qteStockADeduire,
                        'type' => 'retrait',
                        'prix_achat' => $stockForPricing ? $stockForPricing->prix_achat : 0,
                        'prix_vente' => $qteStockADeduire > 0 ? round($detail->montant / $qteStockADeduire, 2) : $prixU,
                        'remise' => $remiseLine,
                        'surplus' => $surplusLine,
                        'description' => ($vente->statut == 'credit' ? "Produit " . $pNom . " vendu a credit " : "Vente du produit # " . (isset($item['produits']['reference']) ? $item['produits']['reference'] : ($item['reference'] ?? "Produit #$pId"))) . ($facteurConversion != 1.0 ? " [{$qteLigne} × {$detail->unite_vente}]" : '') . ($surplusLine > 0 ? " [Surplus: +" . number_format($surplusLine, 0, ',', ' ') . " F]" : ""),
                        'date' => $vente->date_vente
                    ]);
                }
            }

            // Enregistrer le total des consignes calculé (ou transmis) sur la vente
            $vente->montant_consigne_total = round($totalConsigne > 0 ? $totalConsigne : (float) $request->input('montant_consigne_total', 0), 2);
            $vente->save();

            // Create virtual Inventaire record for the extra global reduction
            if (!$is_proforma && !$enlevementAutreDepot) {
                $extraReduction = (float)$vente->remise - $sumLineRemises;
                if ($extraReduction != 0) {
                    Inventaire::create([
                        'produit_id' => null,
                        'boutique_id' => $boutique_id,
                        'user_id' => $user->id,
                        'vente_id' => $vente->id,
                        'quantite' => 0,
                        'type' => 'retrait',
                        'prix_achat' => 0,
                        'prix_vente' => 0,
                        'remise' => $extraReduction,
                        'description' => 'Remise Globale Additionnelle (Vente #' . $vente->id . ')',
                        'date' => $vente->date_vente
                    ]);
                }
            }

            $bonEnlevement = null;
            if (!$is_proforma) {
                $facture = Facture::create([
                    'client_id' => $client_id,
                    'boutique_id' => $boutique_id,
                    'montant_total' => $vente->montant_total,
                    'date_facturation' => $vente->date_vente,
                    'statut' => ($vente->type_paiement === 'credit' ? 'en attente' : 'payée'),
                    'description' => 'Facture Vente #' . $vente->id
                ]);

                FactureVente::create([
                    'facture_id' => $facture->id,
                    'vente_id' => $vente->id
                ]);

                // Génération de l'écriture comptable automatique SYSCOHADA
                app(\App\Services\ComptaService::class)->enregistrerVente($vente);

                if ($genererBon && !empty($bonDetailsData)) {
                    $bonEnlevement = BonEnlevement::create([
                        'reference' => BonEnlevementController::generateReference(),
                        'vente_id' => $vente->id,
                        'boutique_emettrice_id' => $boutique_id,
                        'entrepot_id' => $entrepotEnlevementId,
                        'client_id' => $client_id,
                        'user_id' => $user->id,
                        'statut' => 'en_attente',
                        'stock_deja_deduit' => !$enlevementAutreDepot,
                        'recepteur_nom' => $request->input('recepteur_nom') ?: ($request->filled('client_nom') && strtoupper($request->input('client_nom')) !== 'ANONYME' ? $request->input('client_nom') : null),
                        'recepteur_telephone' => $request->input('client_numero'),
                        'chauffeur_immatriculation' => $request->input('chauffeur_immatriculation'),
                        'date_emission' => now(),
                    ]);

                    foreach ($bonDetailsData as $bd) {
                        BonEnlevementDetail::create([
                            'bon_enlevement_id' => $bonEnlevement->id,
                            'produit_id' => $bd['produit_id'],
                            'quantite_commandee' => $bd['quantite_commandee'],
                            'quantite_livree' => 0,
                            'emplacement' => $bd['emplacement'],
                        ]);
                    }
                }
            }

            DB::commit();
            BoutiqueCacheService::bump($boutique_id, ['ventes', 'produits', 'dashboard', 'clients']);
            \App\Services\AuditLogService::record('ventes', 'create', "Nouvelle vente #{$vente->id} ({$vente->montant_total})", [
                'boutique_id' => (int) $boutique_id,
                'entity_type' => 'Vente',
                'entity_id' => $vente->id,
                'new_values' => ['montant_total' => $vente->montant_total, 'mode_paiement' => $vente->mode_paiement],
            ]);
            if ($enlevementAutreDepot && $entrepotEnlevementId) {
                BoutiqueCacheService::bump($entrepotEnlevementId, ['produits', 'dashboard']);
            }
            return response()->json([
                'message' => $is_proforma ? 'Pro-forma généré' : 'Vente effectuée',
                'venteID' => $vente->id,
                'factID' => isset($facture) ? $facture->id : null,
                'bonEnlevementID' => $bonEnlevement?->id,
                'bonEnlevement' => $bonEnlevement ? $bonEnlevement->load(['entrepot', 'boutiqueEmettrice', 'details.produit']) : null,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    /**
     * Synchronisation par lot des ventes créées en mode hors-ligne (Offline-First)
     */
    public function syncOffline(Request $request)
    {
        $request->validate([
            'ventes' => 'required|array|min:1',
        ]);

        $user = Auth::user();
        $boutique_id = $this->getBoutiqueId();

        if (!$boutique_id) {
            return response()->json(['message' => 'Boutique non identifiée.'], 400);
        }

        $synced = [];
        $errors = [];

        foreach ($request->ventes as $vData) {
            $offlineId = $vData['offline_id'] ?? null;
            try {
                // Idempotence : éviter de recréer deux fois une vente déjà synchronisée
                if ($offlineId) {
                    $existingFac = Facture::where('boutique_id', $boutique_id)
                        ->where('description', 'like', '%[' . $offlineId . ']%')
                        ->first();
                    if ($existingFac) {
                        $linkedVenteId = FactureVente::where('facture_id', $existingFac->id)->value('vente_id');
                        $synced[] = [
                            'offline_id' => $offlineId,
                            'server_id' => $linkedVenteId,
                            'facture_id' => $existingFac->id,
                            'already_synced' => true,
                        ];
                        continue;
                    }
                }

                // Traiter chaque vente dans une transaction individuelle
                DB::beginTransaction();

                $client_id = $this->resolveOrCreateClient($vData, (int) $boutique_id);

                $vente = new Vente();
                $vente->client_id = $client_id;
                $vente->boutique_id = $boutique_id;
                $vente->user_id = $user->id;
                $vente->montant_total = $vData['montant_total'];
                $vente->remise = $vData['remise'] ?? 0;
                $sumOfflineSurplus = 0;
                if (!empty($vData['produits']) && is_array($vData['produits'])) {
                    foreach ($vData['produits'] as $item) {
                        $surplusU = (float)($item['surplus_unitaire'] ?? 0);
                        $sumOfflineSurplus += ($surplusU * (float)($item['quantite'] ?? 1));
                    }
                }
                $vente->surplus = $vData['surplus'] ?? $sumOfflineSurplus;
                $this->applyPaymentDetails($vente, $vData, false);
                $vente->date_echeance = ($vente->type_paiement === 'credit' && !empty($vData['date_echeance']))
                    ? substr((string) $vData['date_echeance'], 0, 10)
                    : null;
                $vente->date_vente = !empty($vData['date']) ? $vData['date'] : now()->format('Y-m-d');
                $vente->save();

                $totalOfflineConsigne = 0;
                $offlineProduitsCache = [];

                foreach ($vData['produits'] as $item) {
                    $pId = (int) ($item['produits']['id'] ?? ($item['produit_id'] ?? ($item['id'] ?? 0)));
                    $isHorsStock = !empty($item['is_hors_stock']) || $pId <= 0;
                    $qte = (float) ($item['quantite'] ?? 0);

                    if ($isHorsStock) {
                        $designation = trim((string) ($item['designation'] ?? ($item['produits']['nom'] ?? ($item['nom'] ?? 'Article'))));
                        if ($designation === '') {
                            $designation = 'Article';
                        }
                        $refLibre = trim((string) ($item['reference_libre'] ?? ($item['reference'] ?? ''))) ?: null;
                        $prixAchatHors = (float) ($item['prix_achat_unitaire'] ?? ($item['prix_achat'] ?? 0));
                        $basePrice = (float) ($item['prix'] ?? ($item['prix_vendu'] ?? ($item['prix_unitaire'] ?? 0)));
                        $surplusUnitaire = (float) ($item['surplus_unitaire'] ?? 0);
                        $surplusLine = $surplusUnitaire * $qte;
                        $prixU = (float) ($item['prix_vendu'] ?? ($item['prix_unitaire'] ?? ($basePrice + $surplusUnitaire)));
                        $remiseLine = (float) ($item['remise_unitaire'] ?? 0) * $qte;

                        $detail = new DetailVente();
                        $detail->vente_id = $vente->id;
                        $detail->produit_id = null;
                        $detail->designation = $designation;
                        $detail->reference_libre = $refLibre;
                        $detail->prix_achat_unitaire = $prixAchatHors;
                        $detail->quantite = $qte;
                        $detail->prix_base = $basePrice;
                        $detail->surplus_unitaire = $surplusUnitaire;
                        $detail->surplus = $surplusLine;
                        $detail->prix_unitaire = $prixU;
                        $detail->montant = $prixU * $qte;
                        $detail->remise = $remiseLine;
                        $detail->montant_total = $detail->montant;
                        $detail->montant_paye = $detail->montant - $remiseLine;
                        $detail->quantite_restante = $qte;
                        $detail->unite_vente = $item['unite_vente'] ?? 'Unité';
                        $detail->quantite_conditionnement = 1;
                        $detail->mode_tarif = $item['mode_tarif'] ?? 'detail';
                        $detail->save();
                        continue;
                    }

                    if ($pId && !array_key_exists($pId, $offlineProduitsCache)) {
                        $offlineProduitsCache[$pId] = Produit::find($pId);
                    }
                    $produitModel = $offlineProduitsCache[$pId] ?? null;

                    $stock = Stock::where('produit_id', $pId)
                        ->where('boutique_id', $boutique_id)
                        ->first();

                    $facteur = (float) ($item['facteur_conversion'] ?? ($item['quantite_conditionnement'] ?? 1));
                    if ($facteur <= 0) {
                        $facteur = 1;
                    }
                    $qteStock = round($qte * $facteur, 3);

                    if ($stock) {
                        $stock->quantite = max(0, $stock->quantite - $qteStock);
                        $stock->save();
                    }

                    $basePrice = $item['prix'] ?? ($item['produits']['stock']['prix_vente'] ?? ($stock->prix_vente ?? 0));
                    $surplusUnitaire = (float)($item['surplus_unitaire'] ?? 0);
                    $surplusLine = $surplusUnitaire * $qte;
                    $prixU = $item['prix_vendu'] ?? ($basePrice + $surplusUnitaire);
                    $remiseLine = ($item['remise_unitaire'] ?? 0) * $qte;

                    $detail = new DetailVente();
                    $detail->vente_id = $vente->id;
                    $detail->produit_id = $pId;
                    $detail->quantite = $qte;
                    $detail->prix_base = $basePrice;
                    $detail->surplus_unitaire = $surplusUnitaire;
                    $detail->surplus = $surplusLine;
                    $detail->prix_unitaire = $prixU;
                    $detail->montant = $prixU * $qte;
                    $detail->remise = $remiseLine;
                    $detail->montant_total = $detail->montant;
                    $detail->montant_paye = $detail->montant - $remiseLine;
                    $detail->quantite_restante = $qte;
                    $trace = $this->resolveLineTraceability($item, $produitModel, $stock, false);
                    $totalOfflineConsigne += $trace['montant_consigne'];

                    $detail->unite_vente = $item['unite_vente'] ?? ($item['produits']['unite_base'] ?? 'Unité');
                    $detail->quantite_conditionnement = max(1, (int)($item['quantite_conditionnement'] ?? ($item['produits']['quantite_conditionnement'] ?? 1)));
                    $detail->mode_tarif = $item['mode_tarif'] ?? 'detail';
                    $detail->numero_lot = $trace['numero_lot'];
                    $detail->date_peremption = $trace['date_peremption'];
                    $detail->numeros_serie = !empty($trace['numeros_serie']) ? json_encode($trace['numeros_serie']) : null;
                    $detail->garantie_mois = $trace['garantie_mois'];
                    $detail->quantite_consigne = $trace['quantite_consigne'];
                    $detail->montant_consigne = $trace['montant_consigne'];
                    $detail->statut_consigne = $trace['statut_consigne'];
                    $detail->save();

                    Inventaire::create([
                        'produit_id' => $pId,
                        'boutique_id' => $boutique_id,
                        'user_id' => $user->id,
                        'vente_id' => $vente->id,
                        'quantite' => $qteStock,
                        'type' => 'retrait',
                        'prix_achat' => $stock ? $stock->prix_achat : 0,
                        'prix_vente' => $prixU,
                        'remise' => $remiseLine,
                        'surplus' => $surplusLine,
                        'description' => "Vente hors-ligne synchronisée #" . $vente->id . ($surplusLine > 0 ? " [Surplus: +" . number_format($surplusLine, 0, ',', ' ') . " F]" : ""),
                        'date' => $vente->date_vente,
                    ]);
                }

                $vente->montant_consigne_total = round($totalOfflineConsigne > 0 ? $totalOfflineConsigne : (float) ($vData['montant_consigne_total'] ?? 0), 2);
                $vente->save();

                $facture = Facture::create([
                    'client_id' => $client_id,
                    'boutique_id' => $boutique_id,
                    'montant_total' => $vente->montant_total,
                    'date_facturation' => $vente->date_vente,
                    'statut' => ($vente->type_paiement === 'credit' ? 'en attente' : 'payée'),
                    'description' => 'Facture Vente Synchronisée #' . $vente->id . ($offlineId ? " [{$offlineId}]" : ''),
                ]);

                FactureVente::create([
                    'facture_id' => $facture->id,
                    'vente_id' => $vente->id,
                ]);

                // Écriture comptable SYSCOHADA
                app(\App\Services\ComptaService::class)->enregistrerVente($vente);

                DB::commit();

                $synced[] = [
                    'offline_id' => $offlineId,
                    'server_id' => $vente->id,
                    'facture_id' => $facture->id,
                ];
            } catch (\Exception $e) {
                DB::rollBack();
                $errors[] = [
                    'offline_id' => $offlineId,
                    'error' => $e->getMessage(),
                ];
            }
        }

        if (!empty($synced)) {
            BoutiqueCacheService::bump($boutique_id, ['ventes', 'produits', 'dashboard']);
        }

        return response()->json([
            'message' => count($synced) . ' vente(s) synchronisée(s) avec succès.',
            'synced' => $synced,
            'errors' => $errors,
        ], 200);
    }

    /**
     * Réajuste les articles (ajout/retrait stock et hors stock, quantités, prix, remise) d'une facture pro-forma avant conversion.
     */
    public function updateProforma(Request $request, $id)
    {
        $boutique_id = $this->getBoutiqueId();
        if (!$boutique_id) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'produits' => 'required|array|min:1',
            'remise' => 'nullable|numeric|min:0',
            'client_id' => 'nullable|integer|exists:clients,id',
            'client_nom' => 'nullable|string|max:191',
            'client_numero' => 'nullable|string|max:50',
            'adresse' => 'nullable|string|max:191',
        ]);

        $vente = Vente::with('detailVentes')
            ->where('id', $id)
            ->where('boutique_id', $boutique_id)
            ->where('statut', 'proforma')
            ->firstOrFail();

        DB::beginTransaction();
        try {
            if ($request->filled('client_id') || $request->filled('client_nom')) {
                $vente->client_id = $this->resolveOrCreateClient($request->all(), (int) $boutique_id);
            }

            DetailVente::where('vente_id', $vente->id)->delete();

            $totalBrut = 0.0;
            $totalSurplus = 0.0;
            $totalLineRemises = 0.0;

            foreach ($validated['produits'] as $item) {
                $pId = (int) ($item['produit_id'] ?? ($item['produits']['id'] ?? 0));
                $isHorsStock = !empty($item['is_hors_stock']) || $pId <= 0;

                $qte = round((float) ($item['quantite'] ?? 0), 3);
                if ($qte <= 0) {
                    throw new \Exception('La quantité de chaque article doit être supérieure à 0.');
                }

                $prixU = max(0, round((float) ($item['prix_unitaire'] ?? ($item['prix_vendu'] ?? ($item['prix'] ?? 0))), 2));
                $remiseLigne = max(0, round((float) ($item['remise'] ?? 0), 2));
                $surplusU = (float) ($item['surplus_unitaire'] ?? 0);
                $surplusLigne = round($surplusU * $qte, 2);
                $montantLigne = round($prixU * $qte, 2);

                $designation = trim((string) ($item['designation'] ?? ($item['produits']['nom'] ?? ($item['nom'] ?? ''))));
                if (!$isHorsStock && $designation === '') {
                    $prod = Produit::find($pId);
                    $designation = $prod?->nom ?? ('Article #' . $pId);
                }
                if ($isHorsStock && $designation === '') {
                    throw new \Exception('La désignation est requise pour chaque article hors stock.');
                }

                $prixAchatU = max(0, round((float) ($item['prix_achat_unitaire'] ?? ($item['prix_achat'] ?? 0)), 2));

                DetailVente::create([
                    'vente_id' => $vente->id,
                    'produit_id' => $isHorsStock ? null : $pId,
                    'designation' => $designation,
                    'reference_libre' => isset($item['reference_libre']) && trim((string) $item['reference_libre']) !== ''
                        ? trim((string) $item['reference_libre'])
                        : null,
                    'prix_achat_unitaire' => $isHorsStock ? $prixAchatU : 0,
                    'quantite' => $qte,
                    'quantite_restante' => $qte,
                    'prix_base' => $prixU,
                    'surplus_unitaire' => $surplusU,
                    'surplus' => $surplusLigne,
                    'prix_unitaire' => $prixU,
                    'montant' => $montantLigne,
                    'remise' => $remiseLigne,
                    'montant_total' => $montantLigne,
                    'montant_paye' => max(0, $montantLigne - $remiseLigne),
                    'unite_vente' => $item['unite_vente'] ?? 'Unité',
                    'quantite_conditionnement' => max(0.001, (float) ($item['quantite_conditionnement'] ?? 1)),
                    'mode_tarif' => $item['mode_tarif'] ?? 'detail',
                ]);

                $totalBrut += $montantLigne;
                $totalSurplus += $surplusLigne;
                $totalLineRemises += $remiseLigne;
            }

            $remiseGlobale = $request->has('remise') ? max(0, round((float) $request->input('remise'), 2)) : $totalLineRemises;
            $vente->remise = $remiseGlobale;
            $vente->surplus = round($totalSurplus, 2);
            $vente->montant_total = max(0, round($totalBrut - $remiseGlobale, 2));
            $vente->save();

            DB::commit();
            BoutiqueCacheService::bump((int) $boutique_id, ['ventes', 'clients']);

            return response()->json([
                'message' => 'Pro-forma mis à jour avec succès.',
                'proforma' => $vente->fresh(['client', 'detailVentes.produit', 'user']),
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    public function convertProformaToSale(Request $request, $id)
    {
        $boutique_id = $this->getBoutiqueId();
        $vente = Vente::with('detailVentes')->where('id', $id)
            ->where('boutique_id', $boutique_id)
            ->where('statut', 'proforma')
            ->firstOrFail();

        $user = Auth::user();
        $type_paiement = $request->input('type_paiement', 'contant');
        $montant_avance = $request->input('montant_avance', 0);

        DB::beginTransaction();
        try {
            $isVolee = (bool) $vente->is_volee;

            // 1. Stock Check & Deduction (ignoré pour les ventes à la volée / lignes hors-stock)
            if (!$isVolee) {
                foreach ($vente->detailVentes as $detail) {
                    if (!$detail->produit_id) {
                        continue;
                    }
                    $stock = Stock::where('produit_id', $detail->produit_id)
                        ->where('boutique_id', $boutique_id)
                        ->first();

                    if (!$stock || $stock->quantite < $detail->quantite) {
                        $pNom = Produit::find($detail->produit_id)->nom ?? 'Produit inconnu';
                        $dispo = $stock ? $stock->quantite : 0;
                        throw new \Exception("Stock insuffisant pour $pNom ($dispo disponible)");
                    }

                    $stock->quantite -= $detail->quantite;
                    $stock->save();

                    $lineRemise = (float)($detail->remise ?? 0);
                    $lineSurplus = (float)($detail->surplus ?? 0);

                    // Log Inventory
                    Inventaire::create([
                        'produit_id' => $detail->produit_id,
                        'boutique_id' => $boutique_id,
                        'user_id' => $user->id,
                        'vente_id' => $vente->id,
                        'quantite' => $detail->quantite,
                        'type' => 'retrait',
                        'prix_achat' => $stock ? $stock->prix_achat : 0,
                        'prix_vente' => $detail->prix_unitaire,
                        'remise' => $lineRemise,
                        'surplus' => $lineSurplus,
                        'description' => 'Conversion Pro-forma #' . $vente->id . ' vers Vente',
                        'date' => now()->format('Y-m-d')
                    ]);
                }

                // Virtual record for extra reduction in conversion too
                $totalLineRemises = (float)$vente->detailVentes->sum('remise');
                $totalBrut = (float)$vente->detailVentes->sum('montant');
                $venteRemise = $request->has('remise') ? (float)$request->input('remise') : (float)$vente->remise;
                $extraReduction = $venteRemise - $totalLineRemises;
                
                if ($extraReduction != 0) {
                    Inventaire::create([
                        'produit_id' => null,
                        'boutique_id' => $boutique_id,
                        'user_id' => $user->id,
                        'vente_id' => $vente->id,
                        'quantite' => 0,
                        'type' => 'retrait',
                        'prix_achat' => 0,
                        'prix_vente' => 0,
                        'remise' => $extraReduction,
                        'surplus' => 0,
                        'description' => 'Remise Globale (Conversion pro-forma #' . $vente->id . ')',
                        'date' => now()->format('Y-m-d')
                    ]);
                }
            } else {
                $totalBrut = (float)$vente->detailVentes->sum('montant');
                $venteRemise = $request->has('remise') ? (float)$request->input('remise') : (float)$vente->remise;
            }

            // 2. Update Vente Identity
            $vente->remise = $venteRemise;
            $vente->surplus = (float)$vente->detailVentes->sum('surplus');
            $vente->montant_total = max(0, $totalBrut - $venteRemise);
            $this->applyPaymentDetails($vente, $request->all(), false);
            if ($isVolee && $request->boolean('deduire_cout_caisse', false)) {
                $dp = is_array($vente->details_paiement) ? $vente->details_paiement : [];
                $dp['cout_sorti_caisse'] = true;
                $dp['cout_moyen'] = trim((string) $request->input('cout_moyen', 'especes')) ?: 'especes';
                $vente->details_paiement = $dp;
            }
            $vente->date_vente = now()->format('Y-m-d');
            $vente->save();

            // 3. Generate Facture
            $facture = Facture::create([
                'client_id' => $vente->client_id,
                'boutique_id' => $boutique_id,
                'montant_total' => $vente->montant_total,
                'date_facturation' => now()->format('Y-m-d'),
                'statut' => ($vente->type_paiement === 'credit' ? 'en attente' : 'payée'),
                'description' => ($isVolee ? 'Facture Vente à la volée issue de Pro-forma #' : 'Facture issue de Pro-forma #') . $vente->id
            ]);

            FactureVente::create([
                'facture_id' => $facture->id,
                'vente_id' => $vente->id
            ]);

            // Génération de l'écriture comptable automatique SYSCOHADA (car c'est maintenant une vraie vente)
            app(\App\Services\ComptaService::class)->enregistrerVente($vente);

            DB::commit();
            BoutiqueCacheService::bump($boutique_id, ['ventes', 'produits', 'dashboard', 'clients']);
            \App\Services\AuditLogService::record('ventes', 'convert', "Conversion pro-forma en vente #{$vente->id} ({$vente->montant_total})", [
                'boutique_id' => (int) $boutique_id,
                'entity_type' => 'Vente',
                'entity_id' => $vente->id,
            ]);
            return response()->json([
                'message' => 'Conversion réussie',
                'venteID' => $vente->id,
                'factID' => $facture->id
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    public function destroy(Vente $vente)
    {
        return $this->supprimerVente($vente->id);
    }

    /**
     * Normalise et applique les informations de paiement simple ou mixte (Espèces + Mobile Money + Carte + Crédit)
     * sur une instance de Vente (après définition de montant_total).
     */
    private function applyPaymentDetails(Vente $vente, array $input, bool $isProforma = false): void
    {
        $montantTotal = max(0, (float) ($vente->montant_total ?? 0));

        $rawEcheance = $input['date_echeance'] ?? null;
        $dateEcheance = null;
        if (is_string($rawEcheance) && trim($rawEcheance) !== '') {
            try {
                $dateEcheance = \Carbon\Carbon::parse(trim($rawEcheance))->format('Y-m-d');
            } catch (\Throwable $e) {
                $dateEcheance = null;
            }
        }

        if ($isProforma) {
            $vente->type_paiement = 'proforma';
            $vente->moyen_paiement = 'proforma';
            $vente->statut = 'proforma';
            $vente->montant_avance = 0;
            $vente->montant_recu = 0;
            $vente->monnaie_rendue = 0;
            $vente->montant_restant = $montantTotal;
            $vente->details_paiement = null;
            $vente->reference_paiement = null;
            $vente->date_echeance = null;
            return;
        }

        $rawType = $input['type_paiement'] ?? 'contant';
        $normalizedType = in_array($rawType, ['proforma', 'credit', 'contant']) ? $rawType : 'contant';
        $moyenPaiement = $input['moyen_paiement'] ?? ($normalizedType === 'credit' ? 'credit' : $rawType);
        $referencePaiement = $input['reference_paiement'] ?? null;

        $rawDetails = $input['details_paiement'] ?? null;
        if (is_string($rawDetails)) {
            $rawDetails = json_decode($rawDetails, true);
        }

        if ($moyenPaiement === 'mixte' && is_array($rawDetails)) {
            $dp = [
                'especes' => max(0, round((float) ($rawDetails['especes'] ?? 0), 2)),
                'wave' => max(0, round((float) ($rawDetails['wave'] ?? 0), 2)),
                'orange_money' => max(0, round((float) ($rawDetails['orange_money'] ?? 0), 2)),
                'moov_money' => max(0, round((float) ($rawDetails['moov_money'] ?? 0), 2)),
                'carte' => max(0, round((float) ($rawDetails['carte'] ?? 0), 2)),
                'credit' => 0,
            ];

            $totalEncaisseBrut = round(
                $dp['especes'] + $dp['wave'] + $dp['orange_money'] + $dp['moov_money'] + $dp['carte'],
                2
            );

            $vente->moyen_paiement = 'mixte';
            $vente->reference_paiement = $referencePaiement;

            if ($totalEncaisseBrut >= $montantTotal) {
                $monnaieRendue = round($totalEncaisseBrut - $montantTotal, 2);
                $dp['especes'] = max(0, round($dp['especes'] - min($dp['especes'], $monnaieRendue), 2));
                $dp['credit'] = 0;

                $vente->type_paiement = 'contant';
                $vente->statut = 'payee';
                $vente->montant_recu = $totalEncaisseBrut;
                $vente->monnaie_rendue = $monnaieRendue;
                $vente->montant_avance = 0;
                $vente->montant_restant = 0;
                $vente->date_echeance = null;
            } else {
                $reliquatCredit = round($montantTotal - $totalEncaisseBrut, 2);
                $dp['credit'] = $reliquatCredit;

                $vente->type_paiement = 'credit';
                $vente->statut = 'credit';
                $vente->montant_recu = $totalEncaisseBrut;
                $vente->monnaie_rendue = 0;
                $vente->montant_avance = $totalEncaisseBrut;
                $vente->montant_restant = $reliquatCredit;
                $vente->date_echeance = $dateEcheance;
            }

            $vente->details_paiement = $dp;
            return;
        }

        $vente->type_paiement = $normalizedType;
        $vente->moyen_paiement = $moyenPaiement;
        $vente->details_paiement = is_array($rawDetails) ? $rawDetails : null;
        $vente->reference_paiement = $referencePaiement;
        $vente->montant_recu = round((float) ($input['montant_recu'] ?? 0), 2);
        $vente->monnaie_rendue = round((float) ($input['monnaie_rendue'] ?? 0), 2);
        $vente->montant_avance = round((float) ($input['montant_avance'] ?? 0), 2);
        $vente->statut = ($normalizedType === 'credit') ? 'credit' : 'payee';
        $vente->montant_restant = ($normalizedType === 'credit')
            ? max(0, round($montantTotal - $vente->montant_avance, 2))
            : 0;
        $vente->date_echeance = ($normalizedType === 'credit') ? $dateEcheance : null;
    }

    /**
     * Extrait et valide les métadonnées Module 5 (lot, péremption, IMEI/série, garantie, consigne) d'une ligne de vente.
     */
    private function resolveLineTraceability(array $item, ?Produit $produit, ?Stock $stock, bool $enforceImei = true): array
    {
        $rawImeis = !empty($item['numeros_serie']) ? $item['numeros_serie'] : ($item['imeis'] ?? []);
        if (is_string($rawImeis)) {
            $rawImeis = preg_split('/[\r\n,;]+/', trim($rawImeis)) ?: [];
        }
        $imeis = array_values(array_unique(array_filter(array_map(
            fn($v) => trim((string) $v),
            is_array($rawImeis) ? $rawImeis : []
        ))));

        $nomProduit = $item['produits']['nom'] ?? ($item['nom'] ?? $produit?->nom ?? 'Produit');
        if ($enforceImei && $produit && $produit->exige_imei_serie && empty($imeis)) {
            throw new \Exception("Le produit « {$nomProduit} » exige au moins un numéro IMEI ou N° de série.");
        }

        $qteVendue = max(1, (int) ($item['quantite'] ?? 1));
        $inclureConsigne = array_key_exists('inclure_consigne', $item)
            ? filter_var($item['inclure_consigne'], FILTER_VALIDATE_BOOLEAN)
            : (bool) ($produit?->est_consignable);

        $qteConsigne = 0;
        $montantConsigne = 0.0;
        $statutConsigne = null;

        if ($produit && $produit->est_consignable) {
            if ($inclureConsigne) {
                $qteConsigne = array_key_exists('quantite_consigne', $item)
                    ? max(0, (int) $item['quantite_consigne'])
                    : $qteVendue;
                $consigneU = (float) ($item['montant_consigne_unitaire'] ?? $produit->montant_consigne_unitaire ?? 0);
                $montantConsigne = (array_key_exists('montant_consigne', $item) && $item['montant_consigne'] !== null && (float) $item['montant_consigne'] > 0)
                    ? round((float) $item['montant_consigne'], 2)
                    : round($qteConsigne * $consigneU, 2);
                $statutConsigne = ($qteConsigne > 0 && $montantConsigne > 0)
                    ? ($item['statut_consigne'] ?? 'en_cours')
                    : 'rendue';
            } else {
                $statutConsigne = 'rendue';
            }
        } elseif (!empty($item['montant_consigne']) && (float) $item['montant_consigne'] > 0) {
            $qteConsigne = max(1, (int) ($item['quantite_consigne'] ?? $qteVendue));
            $montantConsigne = round((float) $item['montant_consigne'], 2);
            $statutConsigne = $item['statut_consigne'] ?? 'en_cours';
        }

        $rawPeremption = !empty($item['date_peremption'])
            ? $item['date_peremption']
            : ($stock?->date_peremption ?: $produit?->date_peremption);

        return [
            'numero_lot' => !empty($item['numero_lot'])
                ? trim((string) $item['numero_lot'])
                : ($stock?->numero_lot ?: $produit?->numero_lot),
            'date_peremption' => $rawPeremption
                ? \Carbon\Carbon::parse($rawPeremption)->format('Y-m-d')
                : null,
            'numeros_serie' => $imeis,
            'garantie_mois' => isset($item['garantie_mois'])
                ? max(0, (int) $item['garantie_mois'])
                : (int) ($produit?->duree_garantie_mois ?? 0),
            'quantite_consigne' => $qteConsigne,
            'montant_consigne' => $montantConsigne,
            'statut_consigne' => $statutConsigne,
        ];
    }
}
