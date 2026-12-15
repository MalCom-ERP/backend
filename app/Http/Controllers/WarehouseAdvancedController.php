<?php

namespace App\Http\Controllers;

use App\Models\BonEnlevement;
use App\Models\Inventaire;
use App\Models\InventairePhysique;
use App\Models\InventairePhysiqueLigne;
use App\Models\Stock;
use App\Models\StockLot;
use App\Services\BoutiqueCacheService;
use App\Services\ComptaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class WarehouseAdvancedController extends Controller
{
    public function __construct(protected ComptaService $comptaService)
    {
    }

    // ─── Lots & Traçabilité FEFO ─────────────────────────────────
    public function lotsIndex(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) return response()->json(['message' => 'Établissement non identifié.'], 400);

        $query = StockLot::with('produit:id,nom,reference,unite_base')
            ->where('boutique_id', $boutiqueId);

        if ($request->filled('statut') && $request->input('statut') !== 'tous') {
            $query->where('statut', $request->input('statut'));
        } else {
            $query->where('quantite_restante', '>', 0);
        }

        if ($request->filled('produit_id')) {
            $query->where('produit_id', (int) $request->input('produit_id'));
        }

        if ($request->filled('expiring_days')) {
            $limit = Carbon::today()->addDays((int) $request->input('expiring_days'))->format('Y-m-d');
            $query->whereNotNull('date_expiration')->where('date_expiration', '<=', $limit);
        }

        $lots = $query
            ->orderByRaw('CASE WHEN date_expiration IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('date_expiration', 'asc')
            ->orderBy('id', 'asc')
            ->limit(250)
            ->get();

        return response()->json($lots, 200);
    }

    public function lotStore(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) return response()->json(['message' => 'Établissement non identifié.'], 400);

        $data = $request->validate([
            'produit_id' => 'required|integer|exists:produits,id',
            'numero_lot' => 'required|string|max:80',
            'date_expiration' => 'nullable|date',
            'quantite_initiale' => 'required|numeric|min:0.001',
            'prix_achat_unitaire' => 'nullable|numeric|min:0',
            'emplacement' => 'nullable|string|max:100',
            'fournisseur_id' => 'nullable|integer',
        ]);

        $qte = round((float) $data['quantite_initiale'], 3);
        $statut = (!empty($data['date_expiration']) && Carbon::parse($data['date_expiration'])->lt(Carbon::today()))
            ? 'expire'
            : 'actif';

        $lot = StockLot::create([
            'boutique_id' => $boutiqueId,
            'produit_id' => (int) $data['produit_id'],
            'numero_lot' => trim($data['numero_lot']),
            'date_expiration' => $data['date_expiration'] ?? null,
            'quantite_initiale' => $qte,
            'quantite_restante' => $qte,
            'prix_achat_unitaire' => round((float) ($data['prix_achat_unitaire'] ?? 0), 2),
            'emplacement' => $data['emplacement'] ?? null,
            'fournisseur_id' => $data['fournisseur_id'] ?? null,
            'statut' => $statut,
        ]);

        return response()->json(['message' => 'Lot enregistré en traçabilité FEFO.', 'lot' => $lot->load('produit:id,nom,reference,unite_base')], 201);
    }

    public function sortirFefo(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) return response()->json(['message' => 'Établissement non identifié.'], 400);

        $data = $request->validate([
            'produit_id' => 'required|integer|exists:produits,id',
            'quantite' => 'required|numeric|min:0.001',
        ]);

        $produitId = (int) $data['produit_id'];
        $aPrelever = round((float) $data['quantite'], 3);

        return DB::transaction(function () use ($boutiqueId, $produitId, $aPrelever) {
            $lots = StockLot::where('boutique_id', $boutiqueId)
                ->where('produit_id', $produitId)
                ->where('quantite_restante', '>', 0)
                ->orderByRaw('CASE WHEN date_expiration IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('date_expiration', 'asc')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            $dispoLots = round((float) $lots->sum('quantite_restante'), 3);
            if (($dispoLots + 0.0005) < $aPrelever) {
                return response()->json([
                    'message' => "Quantité disponible dans les lots insuffisante ({$dispoLots} disponible, {$aPrelever} demandé)."
                ], 422);
            }

            $reste = $aPrelever;
            $prelevements = [];
            foreach ($lots as $lot) {
                if ($reste <= 0) break;
                $take = min($reste, round((float) $lot->quantite_restante, 3));
                if ($take <= 0) continue;

                $lot->quantite_restante = max(0, round((float) $lot->quantite_restante - $take, 3));
                if ($lot->quantite_restante <= 0.0005) {
                    $lot->quantite_restante = 0;
                    $lot->statut = 'epuise';
                }
                $lot->save();

                $prelevements[] = [
                    'lot_id' => $lot->id,
                    'numero_lot' => $lot->numero_lot,
                    'date_expiration' => $lot->date_expiration?->format('Y-m-d'),
                    'emplacement' => $lot->emplacement,
                    'quantite_prelevee' => $take,
                ];
                $reste = round($reste - $take, 3);
            }

            return response()->json([
                'message' => 'Prélèvement FEFO effectué avec succès.',
                'prelevements' => $prelevements,
            ], 200);
        });
    }

    // ─── Picking List Entrepôt ───────────────────────────────────
    public function pickingList($bonId)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $bon = BonEnlevement::with(['boutiqueEmettrice:id,nom', 'entrepot:id,nom', 'client:id,nom,telephone', 'details.produit:id,nom,reference,unite_base'])
            ->findOrFail($bonId);

        $entrepotId = (int) ($bon->entrepot_id ?: $boutiqueId);
        $lignes = [];

        foreach ($bon->details as $d) {
            $reste = max(0, round((float) $d->quantite_commandee - (float) $d->quantite_livree, 3));
            if ($reste <= 0) continue;

            $stock = Stock::where('boutique_id', $entrepotId)->where('produit_id', $d->produit_id)->first();
            $lots = StockLot::where('boutique_id', $entrepotId)
                ->where('produit_id', $d->produit_id)
                ->where('quantite_restante', '>', 0)
                ->orderByRaw('CASE WHEN date_expiration IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('date_expiration', 'asc')
                ->limit(3)
                ->get(['id', 'numero_lot', 'date_expiration', 'quantite_restante', 'emplacement']);

            $lignes[] = [
                'detail_id' => $d->id,
                'produit_id' => $d->produit_id,
                'produit_nom' => $d->produit?->nom ?? ('Produit #' . $d->produit_id),
                'reference' => $d->produit?->reference,
                'unite_base' => $d->produit?->unite_base ?: 'u',
                'quantite_a_prelever' => $reste,
                'zone_stockage' => $stock?->zone_stockage ?: 'ZZ',
                'emplacement' => $d->emplacement ?: ($stock?->emplacement ?: 'Non assigné'),
                'lots_fefo' => $lots,
            ];
        }

        usort($lignes, fn ($a, $b) => strcmp($a['zone_stockage'] . '|' . $a['emplacement'] . '|' . $a['produit_nom'], $b['zone_stockage'] . '|' . $b['emplacement'] . '|' . $b['produit_nom']));

        return response()->json([
            'bon' => $bon,
            'entrepot' => $bon->entrepot,
            'lignes' => $lignes,
        ], 200);
    }

    // ─── Inventaire Physique Formalisé (Comptage à l'aveugle) ───
    public function inventairesIndex()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) return response()->json(['message' => 'Établissement non identifié.'], 400);

        $user = Auth::user();
        $isAdmin = in_array(strtolower((string) ($user?->role ?? '')), ['admin', 'admin1', 'super_admin'], true);

        $sessions = InventairePhysique::with(['lignes.produit:id,nom,reference,unite_base', 'creePar:id,name', 'validePar:id,name'])
            ->where('boutique_id', $boutiqueId)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        // Masquer les quantités théoriques aux non-admins tant que l'inventaire n'est pas validé (comptage à l'aveugle)
        if (!$isAdmin) {
            foreach ($sessions as $s) {
                if ($s->statut !== 'valide') {
                    foreach ($s->lignes as $l) {
                        $l->makeHidden(['quantite_theorique', 'ecart', 'valeur_ecart', 'cout_unitaire']);
                    }
                }
            }
        }

        return response()->json($sessions, 200);
    }

    public function inventaireStore(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) return response()->json(['message' => 'Établissement non identifié.'], 400);

        $data = $request->validate([
            'zone' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:500',
        ]);

        $zone = !empty($data['zone']) ? trim($data['zone']) : null;

        return DB::transaction(function () use ($boutiqueId, $zone, $data) {
            $stocksQ = Stock::with('produit:id,nom')->where('boutique_id', $boutiqueId);
            if ($zone) {
                $stocksQ->where(function ($q) use ($zone) {
                    $q->where('zone_stockage', 'like', "%{$zone}%")
                      ->orWhere('emplacement', 'like', "%{$zone}%");
                });
            }
            $stocks = $stocksQ->get();
            if ($stocks->isEmpty()) {
                return response()->json(['message' => 'Aucun article trouvé pour créer cette session de comptage.'], 422);
            }

            $ref = 'INV-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid((string) $boutiqueId, true)), 0, 5));
            $session = InventairePhysique::create([
                'boutique_id' => $boutiqueId,
                'reference' => $ref,
                'zone' => $zone,
                'statut' => 'en_cours',
                'cree_par_user_id' => Auth::id(),
                'note' => $data['note'] ?? null,
            ]);

            foreach ($stocks as $st) {
                InventairePhysiqueLigne::create([
                    'inventaire_physique_id' => $session->id,
                    'produit_id' => $st->produit_id,
                    'emplacement' => $st->emplacement ?: $st->zone_stockage,
                    'quantite_theorique' => round((float) $st->quantite, 3),
                    'cout_unitaire' => round((float) ($st->prix_achat ?? 0), 2),
                ]);
            }

            return response()->json([
                'message' => 'Session d’inventaire à l’aveugle créée (' . $stocks->count() . ' articles).',
                'inventaire' => $session->load('lignes.produit:id,nom,reference,unite_base'),
            ], 201);
        });
    }

    public function inventaireCompter(Request $request, $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $session = InventairePhysique::where('boutique_id', $boutiqueId)->findOrFail($id);
        if ($session->statut === 'valide') {
            return response()->json(['message' => 'Cet inventaire a déjà été validé.'], 422);
        }

        $data = $request->validate([
            'lignes' => 'required|array|min:1',
            'lignes.*.ligne_id' => 'required|integer|exists:inventaire_physique_lignes,id',
            'lignes.*.quantite_comptee' => 'required|numeric|min:0',
            'lignes.*.motif' => 'nullable|string|max:255',
        ]);

        foreach ($data['lignes'] as $row) {
            $l = InventairePhysiqueLigne::where('inventaire_physique_id', $session->id)->find($row['ligne_id']);
            if (!$l) continue;
            $qteComptee = round((float) $row['quantite_comptee'], 3);
            $ecart = round($qteComptee - (float) $l->quantite_theorique, 3);
            $l->quantite_comptee = $qteComptee;
            $l->ecart = $ecart;
            $l->valeur_ecart = round($ecart * (float) $l->cout_unitaire, 2);
            $l->motif = $row['motif'] ?? $l->motif;
            $l->save();
        }

        $session->statut = 'soumis';
        $session->valeur_ecart_total = round((float) $session->lignes()->sum('valeur_ecart'), 2);
        $session->save();

        return response()->json(['message' => 'Comptage physique enregistré et soumis à validation.', 'inventaire' => $session->load('lignes.produit:id,nom,reference,unite_base')], 200);
    }

    public function inventaireValider($id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $user = Auth::user();

        return DB::transaction(function () use ($boutiqueId, $id, $user) {
            $session = InventairePhysique::with('lignes')
                ->where('boutique_id', $boutiqueId)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($session->statut === 'valide') {
                return response()->json(['message' => 'Inventaire déjà validé.'], 422);
            }

            $valeurNette = 0.0;
            foreach ($session->lignes as $l) {
                if ($l->quantite_comptee === null) continue;
                $stock = Stock::where('boutique_id', $boutiqueId)->where('produit_id', $l->produit_id)->lockForUpdate()->first();
                if (!$stock) continue;

                $qteAvant = round((float) $stock->quantite, 3);
                $qteApres = round((float) $l->quantite_comptee, 3);
                $ecartReel = round($qteApres - $qteAvant, 3);

                if (abs($ecartReel) > 0.0005) {
                    $stock->quantite = $qteApres;
                    if ((float) $stock->quantite_reserve > $qteApres) {
                        $stock->quantite_reserve = $qteApres;
                    }
                    $stock->save();

                    $pa = (float) ($stock->prix_achat ?? 0);
                    $valEcart = round($ecartReel * $pa, 2);
                    $valeurNette += $valEcart;

                    $l->quantite_theorique = $qteAvant;
                    $l->ecart = $ecartReel;
                    $l->valeur_ecart = $valEcart;
                    $l->save();

                    Inventaire::create([
                        'produit_id' => $l->produit_id,
                        'boutique_id' => $boutiqueId,
                        'user_id' => $user?->id,
                        'quantite' => abs($ecartReel),
                        'type' => $ecartReel > 0 ? 'ajustement_plus' : 'ajustement_moins',
                        'prix_achat' => $pa,
                        'prix_vente' => (float) ($stock->prix_vente ?? 0),
                        'description' => "Inventaire physique {$session->reference}" . ($l->motif ? " — {$l->motif}" : ''),
                        'date' => now()->format('Y-m-d'),
                    ]);
                }
            }

            $valeurNette = round($valeurNette, 2);
            if (abs($valeurNette) > 0.01) {
                $sens = $valeurNette > 0 ? 'surplus' : 'perte';
                $this->comptaService->enregistrerAjustementStock(
                    $boutiqueId,
                    "Régularisation inventaire physique {$session->reference}",
                    abs($valeurNette),
                    $sens,
                    $user?->id
                );
            }

            $session->statut = 'valide';
            $session->valide_par_user_id = $user?->id;
            $session->valide_at = now();
            $session->valeur_ecart_total = $valeurNette;
            $session->save();

            BoutiqueCacheService::bump($boutiqueId, ['produits', 'dashboard']);

            return response()->json([
                'message' => 'Inventaire validé, stocks ajustés et écart comptabilisé (6031/311).',
                'inventaire' => $session->load('lignes.produit:id,nom,reference,unite_base'),
            ], 200);
        });
    }
}
