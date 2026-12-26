<?php

namespace App\Http\Controllers;

use App\Models\CommandeAchat;
use App\Models\CommandeAchatDetail;
use App\Models\DailyReport;
use App\Models\Inventaire;
use App\Models\InventairePhysique;
use App\Models\InventairePhysiqueLigne;
use App\Models\PaiementFournisseur;
use App\Models\Produit;
use App\Models\Rayon;
use App\Models\Stock;
use App\Models\StockLot;
use App\Models\StockPerte;
use App\Models\Vente;
use App\Services\BoutiqueCacheService;
use App\Services\ComptaService;
use App\Services\SuperetteFefoService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Opérations avancées Superette (Lot 4) :
 * - Réception fournisseurs par douchette HID (comparatif, écarts, lots/DLC, rayons)
 * - Inventaire physique à l'aveugle par douchette (par rayon, zone ou magasin entier)
 * - Lots & péremptions FEFO + mouvements internes
 * - Gestion des pertes & invendus (valorisation + écriture 603/311)
 * - Rapports & analyse commerciale Superette
 */
class SuperetteOperationsController extends Controller
{
    private function resolveContext(): array
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $user = Auth::user();
        $isAdmin = $user && method_exists($user, 'isAdminRole') ? $user->isAdminRole() : false;
        $canViewCa = $user ? $user->hasPermission('can_view_ca') : false;
        $canViewMargins = $user ? $user->hasPermission('can_view_margins') : false;

        return [
            'boutique_id' => $boutiqueId,
            'user' => $user,
            'is_admin' => $isAdmin,
            'can_view_ca' => $canViewCa,
            'can_view_margins' => $canViewMargins,
        ];
    }

    // ─── 1. Réception fournisseurs par douchette ─────────────────────────────
    public function receptionsPending()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $relations = [
            'fournisseur:id,nom,telephone',
            'details.produit:id,nom,reference,code_barre,unite_base',
            'details.produit.barcodes' => fn ($q) => $q->where('boutique_id', $boutiqueId)->where('is_active', true),
            'details.produit.stock' => fn ($q) => $q->where('boutique_id', $boutiqueId)->with('rayon:id,nom,code,couleur'),
        ];

        $enCommande = CommandeAchat::with($relations)
            ->where('boutique_id', $boutiqueId)
            ->where('statut', 'en_commande')
            ->orderByDesc('date_commande')
            ->orderByDesc('id')
            ->get();

        $recentes = CommandeAchat::with(['fournisseur:id,nom', 'details:id,commande_achat_id,produit_id,quantite_commandee,quantite_recue'])
            ->where('boutique_id', $boutiqueId)
            ->where('statut', 'recu')
            ->orderByDesc('date_reception')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return response()->json([
            'en_commande' => $enCommande,
            'recentes' => $recentes,
        ], 200);
    }

    public function receptionValidateScan(Request $request, int $id)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $achat = CommandeAchat::with(['details.produit', 'fournisseur', 'paiements'])
            ->where('boutique_id', $boutiqueId)
            ->find($id);

        if (!$achat) {
            return response()->json(['message' => 'Commande fournisseur introuvable.'], 404);
        }
        if ($achat->statut === 'recu') {
            return response()->json(['message' => 'Cette commande a déjà été réceptionnée.'], 400);
        }
        if ($achat->statut === 'annule') {
            return response()->json(['message' => 'Impossible de réceptionner une commande annulée.'], 400);
        }

        $validated = $request->validate([
            'lignes' => 'required|array|min:1',
            'lignes.*.detail_id' => 'required|integer',
            'lignes.*.quantite_recue' => 'required|numeric|min:0',
            'lignes.*.numero_lot' => 'nullable|string|max:100',
            'lignes.*.date_fabrication' => 'nullable|date',
            'lignes.*.date_expiration' => 'nullable|date',
            'lignes.*.type_date' => 'nullable|in:DLC,DDM',
            'lignes.*.rayon_id' => 'nullable|integer|exists:rayons,id',
            'lignes.*.motif_ecart' => 'nullable|string|max:255',
            'valider_ecarts' => 'nullable|boolean',
            'note' => 'nullable|string|max:1000',
        ]);

        $linesByDetailId = [];
        foreach ($validated['lignes'] as $row) {
            $linesByDetailId[(int) $row['detail_id']] = $row;
        }

        $ecarts = [];
        foreach ($achat->details as $detail) {
            $row = $linesByDetailId[$detail->id] ?? null;
            $qteRecue = $row ? round((float) $row['quantite_recue'], 3) : 0.0;
            $qteCmd = round((float) $detail->quantite_commandee, 3);
            $ecart = round($qteRecue - $qteCmd, 3);
            if (abs($ecart) > 0.0005) {
                $ecarts[] = [
                    'detail_id' => $detail->id,
                    'produit_id' => $detail->produit_id,
                    'produit_nom' => $detail->produit?->nom ?? ('Produit #' . $detail->produit_id),
                    'commandee' => $qteCmd,
                    'recue' => $qteRecue,
                    'ecart' => $ecart,
                    'motif' => $row['motif_ecart'] ?? null,
                ];
            }
        }

        if (!empty($ecarts) && !$request->boolean('valider_ecarts')) {
            return response()->json([
                'requires_gap_confirmation' => true,
                'message' => 'Des écarts entre les quantités commandées et reçues ont été détectés. Confirmez pour valider la réception.',
                'ecarts' => $ecarts,
            ], 422);
        }

        $user = $ctx['user'];

        DB::transaction(function () use ($achat, $linesByDetailId, $ecarts, $validated, $boutiqueId, $user) {
            $newSousTotal = 0.0;
            $lotMetaByProduit = [];

            foreach ($achat->details as $detail) {
                $row = $linesByDetailId[$detail->id] ?? null;
                $qteRecue = $row ? round((float) $row['quantite_recue'], 3) : 0.0;
                $qteCmdOrig = round((float) $detail->quantite_commandee, 3);
                $paU = (float) $detail->prix_achat_unitaire;
                $lineTotal = round($qteRecue * $paU, 2);

                $updates = [
                    'quantite_recue' => $qteRecue,
                    'sous_total_ht' => $lineTotal,
                ];
                // Évite le fallback sur quantite_commandee dans appliquerReceptionStockEtCompta si non reçu
                if ($qteRecue <= 0 && $qteCmdOrig > 0) {
                    $updates['quantite_commandee'] = 0;
                }
                $detail->update($updates);
                $newSousTotal = round($newSousTotal + $lineTotal, 2);

                if ($row && $qteRecue > 0) {
                    $lotMetaByProduit[] = [
                        'produit_id' => $detail->produit_id,
                        'quantite_recue' => $qteRecue,
                        'cout_unitaire' => (float) ($detail->cout_revient_unitaire > 0 ? $detail->cout_revient_unitaire : $paU),
                        'numero_lot' => !empty($row['numero_lot']) ? trim((string) $row['numero_lot']) : null,
                        'date_fabrication' => $row['date_fabrication'] ?? null,
                        'date_expiration' => $row['date_expiration'] ?? null,
                        'type_date' => $row['type_date'] ?? 'DLC',
                        'rayon_id' => !empty($row['rayon_id']) ? (int) $row['rayon_id'] : null,
                    ];
                }
            }

            $totalFrais = (float) $achat->frais_transport + (float) $achat->frais_douane + (float) $achat->frais_manutention;
            $remise = (float) $achat->remise;
            $newTotal = max(0, round($newSousTotal + $totalFrais - $remise, 2));
            $montantPaye = min($newTotal, (float) $achat->montant_paye);
            $newRestant = max(0, round($newTotal - $montantPaye, 2));

            $log = is_array($achat->ajustements_log) ? $achat->ajustements_log : [];
            if (!empty($ecarts)) {
                $log[] = [
                    'type' => 'reception_scan_ecarts',
                    'date' => now()->toIso8601String(),
                    'user' => $user?->name ?? 'Système',
                    'ecarts' => $ecarts,
                ];
            }

            $achat->update([
                'statut' => 'recu',
                'date_reception' => now(),
                'sous_total_ht' => $newSousTotal,
                'montant_total' => $newTotal,
                'montant_paye' => $montantPaye,
                'montant_restant' => $newRestant,
                'note' => $validated['note'] ?? $achat->note,
                'ajustements_log' => !empty($log) ? $log : $achat->ajustements_log,
                'ajuste_at' => !empty($ecarts) ? now() : $achat->ajuste_at,
            ]);

            if ($montantPaye > 0 && $achat->paiements()->count() === 0) {
                PaiementFournisseur::create([
                    'commande_achat_id' => $achat->id,
                    'fournisseur_id' => $achat->fournisseur_id,
                    'boutique_id' => $boutiqueId,
                    'user_id' => $user?->id,
                    'montant' => $montantPaye,
                    'moyen_paiement' => $achat->moyen_paiement === 'credit' ? 'especes' : $achat->moyen_paiement,
                    'reference_paiement' => $achat->numero_facture_fournisseur,
                    'date_paiement' => now()->format('Y-m-d'),
                    'note' => $newRestant > 0 ? 'Acompte réception douchette' : 'Règlement comptant réception douchette',
                ]);
            }

            FournisseurController::appliquerReceptionStockEtCompta(
                $achat->fresh(['details.produit', 'fournisseur']),
                $user?->id
            );

            // Affectation rayon + création lots FEFO
            foreach ($lotMetaByProduit as $meta) {
                if ($meta['rayon_id']) {
                    Stock::where('boutique_id', $boutiqueId)
                        ->where('produit_id', $meta['produit_id'])
                        ->update(['rayon_id' => $meta['rayon_id']]);
                }

                if (Schema::hasTable('stock_lots') && ($meta['numero_lot'] || $meta['date_expiration'])) {
                    StockLot::create([
                        'boutique_id' => $boutiqueId,
                        'produit_id' => $meta['produit_id'],
                        'numero_lot' => $meta['numero_lot'] ?: ('REC-' . date('Ymd') . '-' . $meta['produit_id']),
                        'date_fabrication' => $meta['date_fabrication'],
                        'date_expiration' => $meta['date_expiration'],
                        'type_date' => $meta['type_date'],
                        'quantite_initiale' => $meta['quantite_recue'],
                        'quantite_restante' => $meta['quantite_recue'],
                        'prix_achat_unitaire' => $meta['cout_unitaire'],
                        'rayon_id' => $meta['rayon_id'],
                        'fournisseur_id' => $achat->fournisseur_id,
                        'statut' => 'actif',
                    ]);
                }
            }
        });

        BoutiqueCacheService::bump($boutiqueId, ['produits', 'dashboard']);

        return response()->json([
            'message' => 'Réception par douchette validée : stock, CUMP, lots FEFO et comptabilité 401/611 mis à jour.',
            'achat' => $achat->fresh(['fournisseur:id,nom', 'details.produit:id,nom,reference']),
            'ecarts_count' => count($ecarts),
        ], 200);
    }

    // ─── 2. Inventaire physique à l'aveugle par douchette ────────────────────
    public function inventairesIndex()
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $sessions = InventairePhysique::with([
            'rayon:id,nom,code,couleur',
            'creePar:id,name',
            'validePar:id,name',
            'lignes.produit:id,nom,reference,code_barre,unite_base',
            'lignes.produit.barcodes' => fn ($q) => $q->where('boutique_id', $boutiqueId)->where('is_active', true),
        ])
            ->where('boutique_id', $boutiqueId)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        // Respect strict du comptage à l'aveugle pour les non-admins tant que non validé
        if (!$ctx['is_admin']) {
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
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $data = $request->validate([
            'rayon_id' => 'nullable|integer|exists:rayons,id',
            'zone' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:500',
        ]);

        return DB::transaction(function () use ($boutiqueId, $data, $ctx) {
            $stocksQ = Stock::with('produit:id,nom')->where('boutique_id', $boutiqueId)->whereHas('produit');

            $rayonId = !empty($data['rayon_id']) ? (int) $data['rayon_id'] : null;
            $zone = !empty($data['zone']) ? trim($data['zone']) : null;

            if ($rayonId) {
                $stocksQ->where('rayon_id', $rayonId);
            } elseif ($zone) {
                $stocksQ->where(function ($q) use ($zone) {
                    $q->where('zone_stockage', 'like', "%{$zone}%")
                      ->orWhere('emplacement', 'like', "%{$zone}%");
                });
            }

            $stocks = $stocksQ->get();
            if ($stocks->isEmpty()) {
                return response()->json(['message' => 'Aucun article trouvé pour ce périmètre d’inventaire.'], 422);
            }

            $ref = 'INV-SP-' . date('Ymd') . '-' . strtoupper(Str::random(4));
            $session = InventairePhysique::create([
                'boutique_id' => $boutiqueId,
                'reference' => $ref,
                'zone' => $zone,
                'rayon_id' => $rayonId,
                'statut' => 'en_cours',
                'cree_par_user_id' => $ctx['user']?->id,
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

            $session->load([
                'rayon:id,nom,code,couleur',
                'lignes.produit:id,nom,reference,code_barre,unite_base',
                'lignes.produit.barcodes' => fn ($q) => $q->where('boutique_id', $boutiqueId)->where('is_active', true),
            ]);

            if (!$ctx['is_admin']) {
                foreach ($session->lignes as $l) {
                    $l->makeHidden(['quantite_theorique', 'ecart', 'valeur_ecart', 'cout_unitaire']);
                }
            }

            return response()->json([
                'message' => "Session d'inventaire à l'aveugle créée ({$stocks->count()} articles).",
                'inventaire' => $session,
            ], 201);
        });
    }

    public function inventaireScanSave(Request $request, int $id)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        $session = InventairePhysique::where('boutique_id', $boutiqueId)->find($id);
        if (!$session) {
            return response()->json(['message' => 'Session d’inventaire introuvable.'], 404);
        }
        if ($session->statut === 'valide') {
            return response()->json(['message' => 'Cet inventaire est déjà validé et clôturé.'], 422);
        }

        $validated = $request->validate([
            'lignes' => 'nullable|array',
            'lignes.*.ligne_id' => 'required|integer',
            'lignes.*.quantite_comptee' => 'required|numeric|min:0',
            'lignes.*.motif' => 'nullable|string|max:255',
            'codes_inconnus' => 'nullable|array',
            'codes_inconnus.*' => 'string|max:120',
            'submit' => 'nullable|boolean',
        ]);

        foreach (($validated['lignes'] ?? []) as $row) {
            $l = InventairePhysiqueLigne::where('inventaire_physique_id', $session->id)->find($row['ligne_id']);
            if (!$l) {
                continue;
            }
            $qteComptee = round((float) $row['quantite_comptee'], 3);
            $ecart = round($qteComptee - (float) $l->quantite_theorique, 3);
            $l->quantite_comptee = $qteComptee;
            $l->ecart = $ecart;
            $l->valeur_ecart = round($ecart * (float) $l->cout_unitaire, 2);
            if (array_key_exists('motif', $row)) {
                $l->motif = $row['motif'];
            }
            $l->save();
        }

        if (array_key_exists('codes_inconnus', $validated)) {
            $session->codes_inconnus_json = array_values(array_unique(array_filter(array_map('trim', $validated['codes_inconnus']))));
        }

        $session->valeur_ecart_total = round((float) $session->lignes()->sum('valeur_ecart'), 2);
        if ($request->boolean('submit')) {
            $session->statut = 'soumis';
        }
        $session->save();

        $session->load([
            'rayon:id,nom,code,couleur',
            'lignes.produit:id,nom,reference,code_barre,unite_base',
        ]);
        if (!$ctx['is_admin'] && $session->statut !== 'valide') {
            foreach ($session->lignes as $l) {
                $l->makeHidden(['quantite_theorique', 'ecart', 'valeur_ecart', 'cout_unitaire']);
            }
        }

        return response()->json([
            'message' => $request->boolean('submit')
                ? 'Inventaire soumis à validation administrateur.'
                : 'Progression du comptage enregistrée.',
            'inventaire' => $session,
        ], 200);
    }

    public function inventaireValidate(int $id)
    {
        return app(WarehouseAdvancedController::class)->inventaireValider($id);
    }

    // ─── 3. Lots, péremptions FEFO & mouvements internes ─────────────────────
    public function lotsExpiryDashboard(Request $request)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $today = Carbon::today();
        $search = strtolower(trim((string) $request->input('q', '')));
        $bucketFilter = (string) $request->input('bucket', 'all');
        $rayonFilter = $request->filled('rayon_id') ? (int) $request->input('rayon_id') : null;

        $counts = [
            'perime' => 0, 'j7' => 0, 'j15' => 0, 'j30' => 0, 'j60' => 0, 'sain' => 0, 'total' => 0,
        ];
        $valeurs = [
            'perime' => 0.0, 'j7' => 0.0, 'j15' => 0.0, 'j30' => 0.0, 'j60' => 0.0, 'sain' => 0.0, 'total' => 0.0,
        ];

        $items = [];
        if (Schema::hasTable('stock_lots')) {
            $lots = StockLot::with([
                'produit:id,nom,reference,code_barre,unite_base',
                'rayon:id,nom,code,couleur',
            ])
                ->where('boutique_id', $boutiqueId)
                ->where('quantite_restante', '>', 0)
                ->orderByRaw('CASE WHEN date_expiration IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('date_expiration')
                ->get();

            foreach ($lots as $lot) {
                if ($rayonFilter && (int) $lot->rayon_id !== $rayonFilter) {
                    continue;
                }
                if ($search !== '') {
                    $hay = strtolower(($lot->produit?->nom ?? '') . ' ' . ($lot->produit?->reference ?? '') . ' ' . ($lot->numero_lot ?? ''));
                    if (!str_contains($hay, $search)) {
                        continue;
                    }
                }

                $days = $lot->date_expiration
                    ? (int) $today->diffInDays(Carbon::parse($lot->date_expiration)->startOfDay(), false)
                    : null;

                $bucket = 'sain';
                if ($days !== null) {
                    if ($days < 0) $bucket = 'perime';
                    elseif ($days <= 7) $bucket = 'j7';
                    elseif ($days <= 15) $bucket = 'j15';
                    elseif ($days <= 30) $bucket = 'j30';
                    elseif ($days <= 60) $bucket = 'j60';
                }

                $val = round((float) $lot->quantite_restante * (float) ($lot->prix_achat_unitaire ?? 0), 2);
                $counts[$bucket]++;
                $counts['total']++;
                $valeurs[$bucket] = round($valeurs[$bucket] + $val, 2);
                $valeurs['total'] = round($valeurs['total'] + $val, 2);

                if ($bucketFilter !== 'all' && $bucketFilter !== $bucket) {
                    continue;
                }

                $items[] = [
                    'id' => $lot->id,
                    'produit_id' => $lot->produit_id,
                    'produit_nom' => $lot->produit?->nom ?? ('Produit #' . $lot->produit_id),
                    'reference' => $lot->produit?->reference,
                    'unite_base' => $lot->produit?->unite_base ?: 'Unité',
                    'numero_lot' => $lot->numero_lot,
                    'date_fabrication' => $lot->date_fabrication?->format('Y-m-d'),
                    'date_expiration' => $lot->date_expiration?->format('Y-m-d'),
                    'type_date' => $lot->type_date ?: 'DLC',
                    'jours_restants' => $days,
                    'bucket' => $bucket,
                    'quantite_initiale' => (float) $lot->quantite_initiale,
                    'quantite_restante' => (float) $lot->quantite_restante,
                    'valeur_stock' => $ctx['can_view_margins'] ? $val : null,
                    'rayon' => $lot->rayon ? [
                        'id' => $lot->rayon->id,
                        'nom' => $lot->rayon->nom,
                        'couleur' => $lot->rayon->couleur,
                    ] : null,
                    'emplacement' => $lot->emplacement,
                ];
            }
        }

        return response()->json([
            'counts' => $counts,
            'valeurs' => $ctx['can_view_margins'] ? $valeurs : null,
            'items' => $items,
            'can_view_margins' => $ctx['can_view_margins'],
        ], 200);
    }

    public function lotStore(Request $request)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'produit_id' => 'required|integer|exists:produits,id',
            'numero_lot' => 'required|string|max:100',
            'date_fabrication' => 'nullable|date',
            'date_expiration' => 'nullable|date',
            'type_date' => 'nullable|in:DLC,DDM',
            'quantite_initiale' => 'required|numeric|gt:0',
            'rayon_id' => 'nullable|integer|exists:rayons,id',
            'emplacement' => 'nullable|string|max:120',
        ]);

        $stock = Stock::where('boutique_id', $boutiqueId)->where('produit_id', $validated['produit_id'])->first();
        if (!$stock) {
            return response()->json(['message' => 'Ce produit n’existe pas dans cette boutique.'], 404);
        }

        $lot = StockLot::create([
            'boutique_id' => $boutiqueId,
            'produit_id' => (int) $validated['produit_id'],
            'numero_lot' => trim($validated['numero_lot']),
            'date_fabrication' => $validated['date_fabrication'] ?? null,
            'date_expiration' => $validated['date_expiration'] ?? null,
            'type_date' => $validated['type_date'] ?? 'DLC',
            'quantite_initiale' => round((float) $validated['quantite_initiale'], 3),
            'quantite_restante' => round((float) $validated['quantite_initiale'], 3),
            'prix_achat_unitaire' => (float) ($stock->prix_achat ?? 0),
            'rayon_id' => $validated['rayon_id'] ?? $stock->rayon_id,
            'emplacement' => $validated['emplacement'] ?? $stock->emplacement,
            'statut' => 'actif',
        ]);

        return response()->json([
            'message' => "Lot {$lot->numero_lot} enregistré.",
            'lot' => $lot,
        ], 201);
    }

    public function internalStockMove(Request $request)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'produit_id' => 'required|integer|exists:produits,id',
            'type' => 'required|in:reserve_vers_rayon,rayon_vers_reserve,rayon_vers_rayon',
            'quantite' => 'required|numeric|gt:0',
            'rayon_destination_id' => 'nullable|integer|exists:rayons,id',
            'note' => 'nullable|string|max:255',
        ]);

        $stock = Stock::with('rayon:id,nom')
            ->where('boutique_id', $boutiqueId)
            ->where('produit_id', $validated['produit_id'])
            ->first();
        if (!$stock) {
            return response()->json(['message' => 'Stock introuvable dans cette boutique.'], 404);
        }

        $qty = round((float) $validated['quantite'], 3);
        $oldRayon = $stock->rayon?->nom ?: 'Non affecté';
        $newRayonNom = $oldRayon;

        DB::transaction(function () use ($stock, $validated, $qty, $boutiqueId, $oldRayon, &$newRayonNom, $ctx) {
            if ($validated['type'] === 'reserve_vers_rayon') {
                $stock->quantite_reserve = max(0, round((float) $stock->quantite_reserve - $qty, 3));
            } elseif ($validated['type'] === 'rayon_vers_reserve') {
                $stock->quantite_reserve = min((float) $stock->quantite, round((float) $stock->quantite_reserve + $qty, 3));
            }

            if (!empty($validated['rayon_destination_id'])) {
                $dest = Rayon::where('boutique_id', $boutiqueId)->find($validated['rayon_destination_id']);
                if ($dest) {
                    $stock->rayon_id = $dest->id;
                    $newRayonNom = $dest->nom;
                }
            }
            $stock->save();

            Inventaire::create([
                'produit_id' => $stock->produit_id,
                'boutique_id' => $boutiqueId,
                'user_id' => $ctx['user']?->id,
                'quantite' => $qty,
                'type' => 'mouvement_interne',
                'prix_achat' => (float) ($stock->prix_achat ?? 0),
                'prix_vente' => (float) ($stock->prix_vente ?? 0),
                'description' => "Mouvement {$validated['type']} : {$oldRayon} → {$newRayonNom}" . (!empty($validated['note']) ? " ({$validated['note']})" : ''),
                'date' => now()->format('Y-m-d'),
            ]);
        });

        return response()->json([
            'message' => 'Mouvement interne enregistré avec succès.',
            'stock' => $stock->fresh('rayon:id,nom,couleur'),
        ], 200);
    }

    // ─── 4. Gestion des pertes et invendus ───────────────────────────────────
    public function pertesIndex(Request $request)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $query = StockPerte::with([
            'produit:id,nom,reference,unite_base',
            'stockLot:id,numero_lot,date_expiration',
            'rayon:id,nom,couleur',
            'user:id,name',
        ])->where('boutique_id', $boutiqueId);

        if ($request->filled('motif') && $request->input('motif') !== 'all') {
            $query->where('motif', (string) $request->input('motif'));
        }
        if ($request->filled('from')) {
            $query->whereDate('date_perte', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('date_perte', '<=', $request->input('to'));
        }
        if ($request->filled('q')) {
            $s = trim((string) $request->input('q'));
            $query->whereHas('produit', fn ($q) => $q->where('nom', 'like', "%{$s}%")->orWhere('reference', 'like', "%{$s}%"));
        }

        $summaryBase = clone $query;
        $allForSum = $summaryBase->get(['motif', 'quantite', 'cout_total']);
        $parMotif = [];
        foreach ($allForSum as $p) {
            $m = $p->motif;
            if (!isset($parMotif[$m])) {
                $parMotif[$m] = ['motif' => $m, 'count' => 0, 'quantite' => 0.0, 'cout_total' => 0.0];
            }
            $parMotif[$m]['count']++;
            $parMotif[$m]['quantite'] = round($parMotif[$m]['quantite'] + (float) $p->quantite, 3);
            $parMotif[$m]['cout_total'] = round($parMotif[$m]['cout_total'] + (float) $p->cout_total, 2);
        }
        if (!$ctx['can_view_margins']) {
            foreach ($parMotif as &$pm) {
                $pm['cout_total'] = null;
            }
        }

        $perPage = min(100, max(10, (int) $request->input('per_page', 25)));
        $paginated = $query->orderByDesc('date_perte')->orderByDesc('id')->paginate($perPage);

        if (!$ctx['can_view_margins']) {
            $paginated->getCollection()->each(fn ($item) => $item->makeHidden(['cout_unitaire', 'cout_total']));
        }

        return response()->json([
            'summary' => [
                'nb_declarations' => $allForSum->count(),
                'quantite_totale' => round((float) $allForSum->sum('quantite'), 3),
                'cout_total' => $ctx['can_view_margins'] ? round((float) $allForSum->sum('cout_total'), 2) : null,
                'par_motif' => array_values($parMotif),
            ],
            'data' => $paginated,
        ], 200);
    }

    public function perteStore(Request $request)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'produit_id' => 'required|integer|exists:produits,id',
            'quantite' => 'required|numeric|gt:0',
            'motif' => 'required|in:perime,endommage,casse,deteriore,perte_inconnue,erreur_reception,vol_disparition,retrait_sanitaire',
            'stock_lot_id' => 'nullable|integer|exists:stock_lots,id',
            'rayon_id' => 'nullable|integer|exists:rayons,id',
            'note' => 'nullable|string|max:1000',
            'date_perte' => 'nullable|date',
            'justificatif' => 'nullable|file|mimes:jpg,jpeg,png,pdf,webp|max:5120',
        ]);

        $justifPath = null;
        if ($request->hasFile('justificatif')) {
            $path = $request->file('justificatif')->store('pertes', 'public');
            $justifPath = '/api/media/' . ltrim($path, '/');
        }

        $qty = round((float) $validated['quantite'], 3);
        $datePerte = $validated['date_perte'] ?? now()->format('Y-m-d');

        $perte = DB::transaction(function () use ($boutiqueId, $validated, $qty, $datePerte, $justifPath, $ctx) {
            $stock = Stock::where('boutique_id', $boutiqueId)
                ->where('produit_id', $validated['produit_id'])
                ->lockForUpdate()
                ->first();

            if (!$stock) {
                abort(404, 'Produit introuvable dans cette boutique.');
            }
            if ((float) $stock->quantite + 0.0005 < $qty) {
                abort(422, "Stock insuffisant pour déclarer cette perte (disponible : {$stock->quantite}).");
            }

            $stock->quantite = max(0, round((float) $stock->quantite - $qty, 3));
            if ((float) $stock->quantite_reserve > $stock->quantite) {
                $stock->quantite_reserve = $stock->quantite;
            }
            $stock->save();

            // Déduire le lot ciblé ou via FEFO
            $usedLotId = $validated['stock_lot_id'] ?? null;
            if ($usedLotId && Schema::hasTable('stock_lots')) {
                $lot = StockLot::where('boutique_id', $boutiqueId)->lockForUpdate()->find($usedLotId);
                if ($lot) {
                    $lot->quantite_restante = max(0, round((float) $lot->quantite_restante - $qty, 3));
                    if ($lot->quantite_restante <= 0.0005) {
                        $lot->quantite_restante = 0;
                        $lot->statut = 'epuise';
                    }
                    $lot->save();
                }
            } elseif (Schema::hasTable('stock_lots')) {
                app(SuperetteFefoService::class)->deductFefoLots(
                    $boutiqueId,
                    (int) $validated['produit_id'],
                    $qty,
                    true
                );
            }

            $coutU = round((float) ($stock->prix_achat ?? 0), 2);
            $coutTotal = round($coutU * $qty, 2);
            $produitNom = Produit::where('id', $validated['produit_id'])->value('nom') ?? ('Produit #' . $validated['produit_id']);

            $perte = StockPerte::create([
                'boutique_id' => $boutiqueId,
                'produit_id' => (int) $validated['produit_id'],
                'stock_lot_id' => $usedLotId,
                'rayon_id' => $validated['rayon_id'] ?? $stock->rayon_id,
                'user_id' => $ctx['user']?->id,
                'quantite' => $qty,
                'cout_unitaire' => $coutU,
                'cout_total' => $coutTotal,
                'motif' => $validated['motif'],
                'note' => $validated['note'] ?? null,
                'justificatif_path' => $justifPath,
                'date_perte' => $datePerte,
            ]);

            Inventaire::create([
                'produit_id' => $perte->produit_id,
                'boutique_id' => $boutiqueId,
                'user_id' => $ctx['user']?->id,
                'quantite' => $qty,
                'type' => 'retrait',
                'prix_achat' => $coutU,
                'prix_vente' => (float) ($stock->prix_vente ?? 0),
                'description' => "Perte / Invendu ({$validated['motif']}) : {$produitNom}",
                'date' => $datePerte,
            ]);

            if ($coutTotal > 0) {
                app(ComptaService::class)->enregistrerAjustementStock(
                    $boutiqueId,
                    "Perte stock ({$validated['motif']}) — {$produitNom}",
                    $coutTotal,
                    'perte',
                    $ctx['user']?->id
                );
            }

            return $perte;
        });

        BoutiqueCacheService::bump($boutiqueId, ['produits', 'dashboard']);

        return response()->json([
            'message' => 'Perte enregistrée, stock déduit et régularisation comptabilisée.',
            'perte' => $perte->load(['produit:id,nom,reference', 'stockLot:id,numero_lot', 'rayon:id,nom']),
        ], 201);
    }

    // ─── 5. Rapports & analyse commerciale Superette ─────────────────────────
    public function analyticsReport(Request $request)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $period = (string) $request->input('period', 'month');
        $today = Carbon::today();
        if ($period === 'day') {
            $from = $today->copy();
            $to = $today->copy();
        } elseif ($period === 'week') {
            $from = $today->copy()->subDays(6);
            $to = $today->copy();
        } elseif ($period === 'custom' && $request->filled('from') && $request->filled('to')) {
            $from = Carbon::parse($request->input('from'))->startOfDay();
            $to = Carbon::parse($request->input('to'))->startOfDay();
        } else {
            $from = $today->copy()->startOfMonth();
            $to = $today->copy();
            $period = 'month';
        }

        $fromStr = $from->format('Y-m-d');
        $toStr = $to->format('Y-m-d');

        $ventes = Vente::with(['user:id,name', 'detailVentes.produit.categorie:id,nom'])
            ->where('boutique_id', $boutiqueId)
            ->whereBetween('date_vente', [$fromStr, $toStr])
            ->whereNotIn('statut', ['annulee', 'annule', 'proforma'])
            ->get();

        $caTotal = 0.0;
        $coutTotal = 0.0;
        $articlesTotal = 0.0;
        $byCashier = [];
        $byPayment = [];
        $byCategory = [];
        $byProduct = [];

        foreach ($ventes as $v) {
            $mt = (float) $v->montant_total;
            $caTotal += $mt;

            $cashierName = $v->user?->name ?: 'Caisse';
            if (!isset($byCashier[$cashierName])) {
                $byCashier[$cashierName] = ['nom' => $cashierName, 'tickets' => 0, 'articles' => 0.0, 'ca' => 0.0];
            }
            $byCashier[$cashierName]['tickets']++;
            $byCashier[$cashierName]['ca'] += $mt;

            $pm = strtolower((string) ($v->moyen_paiement ?: $v->type_paiement ?: 'especes'));
            $byPayment[$pm] = ($byPayment[$pm] ?? 0.0) + $mt;

            foreach ($v->detailVentes as $d) {
                $q = (float) $d->quantite;
                $articlesTotal += $q;
                $byCashier[$cashierName]['articles'] += $q;
                $lineCa = (float) ($d->montant_total ?? ($d->prix_unitaire * $q));
                $lineCost = (float) ($d->prix_achat_unitaire ?? 0) * $q;
                $coutTotal += $lineCost;

                $catName = $d->produit?->categorie?->nom ?: 'Divers';
                if (!isset($byCategory[$catName])) {
                    $byCategory[$catName] = ['categorie' => $catName, 'quantite' => 0.0, 'ca' => 0.0, 'marge' => 0.0];
                }
                $byCategory[$catName]['quantite'] += $q;
                $byCategory[$catName]['ca'] += $lineCa;
                $byCategory[$catName]['marge'] += ($lineCa - $lineCost);

                $pKey = $d->produit_id ?: ('hs_' . ($d->designation ?: 'libre'));
                if (!isset($byProduct[$pKey])) {
                    $byProduct[$pKey] = ['nom' => $d->produit?->nom ?: ($d->designation ?: 'Article libre'), 'quantite' => 0.0, 'ca' => 0.0];
                }
                $byProduct[$pKey]['quantite'] += $q;
                $byProduct[$pKey]['ca'] += $lineCa;
            }
        }

        $topProducts = array_values($byProduct);
        usort($topProducts, fn ($a, $b) => $b['quantite'] <=> $a['quantite']);
        $topProducts = array_slice($topProducts, 0, 15);

        $catArr = array_values($byCategory);
        usort($catArr, fn ($a, $b) => $b['ca'] <=> $a['ca']);

        // Stock par rayon
        $stocks = Stock::with('rayon:id,nom,couleur')->where('boutique_id', $boutiqueId)->get();
        $byRayon = [];
        foreach ($stocks as $st) {
            $rName = $st->rayon?->nom ?: 'Non affecté';
            if (!isset($byRayon[$rName])) {
                $byRayon[$rName] = ['rayon' => $rName, 'couleur' => $st->rayon?->couleur ?: '#64748B', 'references' => 0, 'quantite' => 0.0, 'valeur_vente' => 0.0, 'valeur_achat' => 0.0];
            }
            $byRayon[$rName]['references']++;
            $byRayon[$rName]['quantite'] += (float) $st->quantite;
            $byRayon[$rName]['valeur_vente'] += (float) $st->quantite * (float) ($st->prix_vente ?? 0);
            $byRayon[$rName]['valeur_achat'] += (float) $st->quantite * (float) ($st->prix_achat ?? 0);
        }

        // Pertes période
        $pertes = StockPerte::where('boutique_id', $boutiqueId)
            ->whereBetween('date_perte', [$fromStr, $toStr])
            ->get();
        $pertesTotal = (float) $pertes->sum('cout_total');
        $pertesQte = (float) $pertes->sum('quantite');

        // Achats fournisseurs période
        $achats = CommandeAchat::with('fournisseur:id,nom')
            ->where('boutique_id', $boutiqueId)
            ->whereBetween('date_commande', [$fromStr, $toStr])
            ->where('statut', '!=', 'annule')
            ->get();
        $achatsTotal = (float) $achats->sum('montant_total');
        $dettesAchats = (float) $achats->sum('montant_restant');

        // Clôtures de caisse période
        $caissesReports = DailyReport::where('boutique_id', $boutiqueId)
            ->whereBetween('date', [$fromStr, $toStr])
            ->orderByDesc('date')
            ->limit(20)
            ->get(['id', 'date', 'statut_cloture', 'total_ventes', 'nombre_ventes', 'ecart_caisse']);

        // Masquage financier strict selon permissions
        $cashierArr = array_values($byCashier);
        if (!$ctx['can_view_ca']) {
            foreach ($cashierArr as &$c) $c['ca'] = null;
            foreach ($catArr as &$cat) { $cat['ca'] = null; $cat['marge'] = null; }
            foreach ($topProducts as &$tp) $tp['ca'] = null;
            foreach ($byRayon as &$br) { $br['valeur_vente'] = null; $br['valeur_achat'] = null; }
        } elseif (!$ctx['can_view_margins']) {
            foreach ($catArr as &$cat) $cat['marge'] = null;
            foreach ($byRayon as &$br) $br['valeur_achat'] = null;
        }

        $margeTotale = round($caTotal - $coutTotal, 2);

        return response()->json([
            'period' => $period,
            'from' => $fromStr,
            'to' => $toStr,
            'permissions' => [
                'can_view_ca' => $ctx['can_view_ca'],
                'can_view_margins' => $ctx['can_view_margins'],
            ],
            'summary' => [
                'nb_tickets' => $ventes->count(),
                'articles_vendus' => round($articlesTotal, 3),
                'ca_total' => $ctx['can_view_ca'] ? round($caTotal, 2) : null,
                'panier_moyen' => $ctx['can_view_ca'] && $ventes->count() > 0 ? round($caTotal / $ventes->count(), 2) : null,
                'marge_commerciale' => $ctx['can_view_margins'] ? $margeTotale : null,
                'taux_marge' => $ctx['can_view_margins'] && $caTotal > 0 ? round(($margeTotale / $caTotal) * 100, 1) : null,
                'pertes_quantite' => round($pertesQte, 3),
                'pertes_valeur' => $ctx['can_view_margins'] ? round($pertesTotal, 2) : null,
                'achats_total' => $ctx['can_view_ca'] ? round($achatsTotal, 2) : null,
                'dettes_periode' => $ctx['can_view_ca'] ? round($dettesAchats, 2) : null,
            ],
            'by_cashier' => $cashierArr,
            'by_payment' => $ctx['can_view_ca'] ? collect($byPayment)->map(fn ($v, $k) => ['moyen' => $k, 'montant' => round($v, 2)])->values()->all() : [],
            'by_category' => $catArr,
            'by_product_top' => $topProducts,
            'by_rayon_stock' => array_values($byRayon),
            'pertes_summary' => [
                'nb' => $pertes->count(),
                'quantite' => round($pertesQte, 3),
                'valeur' => $ctx['can_view_margins'] ? round($pertesTotal, 2) : null,
            ],
            'achats_fournisseurs' => [
                'nb_commandes' => $achats->count(),
                'montant_total' => $ctx['can_view_ca'] ? round($achatsTotal, 2) : null,
                'reste_a_payer' => $ctx['can_view_ca'] ? round($dettesAchats, 2) : null,
            ],
            'caisses_reports' => $ctx['can_view_ca'] ? $caissesReports : [],
        ], 200);
    }
}
