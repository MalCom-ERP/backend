<?php

namespace App\Http\Controllers;

use App\Models\Boutique;
use App\Models\DetailVente;
use App\Models\Inventaire;
use App\Models\Marque;
use App\Models\Produit;
use App\Models\ProduitAuditLog;
use App\Models\ProduitBarcode;
use App\Models\Rayon;
use App\Models\Stock;
use App\Models\StockLot;
use App\Services\BoutiqueCacheService;
use App\Support\BarcodeSvgGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Extension catalogue, douchette HID, multi-codes-barres, conditionnements,
 * audit produits et étiquettes PDF pour la nature Superette & Supermarché.
 */
class SuperetteCatalogueController extends Controller
{
    private function resolveContext(): array
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $user = Auth::user();
        $isAdmin = $user && method_exists($user, 'isAdminRole') ? $user->isAdminRole() : false;
        $canViewMargins = $user ? $user->hasPermission('can_view_margins') : false;
        $canEditProducts = $user && method_exists($user, 'canEditProducts') ? $user->canEditProducts() : $isAdmin;
        $canChangePrices = $user ? ($isAdmin || $user->hasPermission('can_change_prices')) : false;

        return [
            'boutique_id' => $boutiqueId,
            'user' => $user,
            'is_admin' => $isAdmin,
            'can_view_margins' => $canViewMargins,
            'can_edit_products' => $canEditProducts,
            'can_change_prices' => $canChangePrices,
        ];
    }

    private function findBarcodeConflict(
        int $boutiqueId,
        string $code,
        ?int $excludeProduitId = null,
        ?int $excludeBarcodeId = null
    ): ?array {
        $clean = trim($code);
        if ($clean === '') {
            return null;
        }

        $bcQuery = ProduitBarcode::with('produit:id,nom,reference')
            ->where('boutique_id', $boutiqueId)
            ->where('code', $clean);
        if ($excludeBarcodeId !== null) {
            $bcQuery->where('id', '!=', $excludeBarcodeId);
        }
        if ($excludeProduitId !== null) {
            $bcQuery->where('produit_id', '!=', $excludeProduitId);
        }
        $bc = $bcQuery->first();
        if ($bc && $bc->produit) {
            return [
                'code' => $clean,
                'source' => 'produit_barcodes',
                'barcode_id' => $bc->id,
                'produit_id' => $bc->produit->id,
                'produit_nom' => $bc->produit->nom,
                'reference' => $bc->produit->reference,
            ];
        }

        $prodQuery = Produit::where('code_barre', $clean)
            ->whereHas('stock', fn ($q) => $q->where('boutique_id', $boutiqueId));
        if ($excludeProduitId !== null) {
            $prodQuery->where('id', '!=', $excludeProduitId);
        }
        $prod = $prodQuery->first(['id', 'nom', 'reference']);
        if ($prod) {
            return [
                'code' => $clean,
                'source' => 'produits',
                'barcode_id' => null,
                'produit_id' => $prod->id,
                'produit_nom' => $prod->nom,
                'reference' => $prod->reference,
            ];
        }

        return null;
    }

    private function storeUploadedProductImage($file): string
    {
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $slug = Str::slug($originalName) ?: 'produit';
        $fileName = time() . '_' . Str::random(4) . '_' . $slug . '.' . $ext;
        $chemin = $file->storeAs('produit', $fileName, 'public');

        return '/api/media/' . ltrim($chemin, '/');
    }

    private function logAudit(int $boutiqueId, int $produitId, ?int $userId, string $action, array $changes): void
    {
        if (!Schema::hasTable('produit_audit_logs')) {
            return;
        }
        ProduitAuditLog::create([
            'boutique_id' => $boutiqueId,
            'produit_id' => $produitId,
            'user_id' => $userId,
            'action' => $action,
            'changements_json' => $changes,
            'created_at' => now(),
        ]);
    }

    /**
     * Fiche détaillée complète d'un produit Superette.
     */
    public function productShow(int $id)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $produit = Produit::with([
            'categorie:id,nom',
            'marque:id,nom',
        ])->find($id);

        if (!$produit) {
            return response()->json(['message' => 'Produit introuvable.'], 404);
        }

        $stock = Stock::with('rayon:id,nom,code,couleur,icone')
            ->where('boutique_id', $boutiqueId)
            ->where('produit_id', $produit->id)
            ->first();

        if (!$stock) {
            return response()->json(['message' => 'Ce produit n’appartient pas à cette boutique.'], 404);
        }

        $barcodes = ProduitBarcode::where('boutique_id', $boutiqueId)
            ->where('produit_id', $produit->id)
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();

        $lotsFefo = [];
        if (Schema::hasTable('stock_lots')) {
            $lotsFefo = StockLot::with('rayon:id,nom,code,couleur')
                ->where('boutique_id', $boutiqueId)
                ->where('produit_id', $produit->id)
                ->orderByRaw('CASE WHEN date_expiration IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('date_expiration')
                ->get();
        }

        $recentMovements = Inventaire::with('user:id,name')
            ->where('boutique_id', $boutiqueId)
            ->where('produit_id', $produit->id)
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $auditLogs = Schema::hasTable('produit_audit_logs')
            ? ProduitAuditLog::with('user:id,name')
                ->where('boutique_id', $boutiqueId)
                ->where('produit_id', $produit->id)
                ->orderByDesc('id')
                ->limit(25)
                ->get()
            : collect();

        $start30 = Carbon::today()->subDays(29)->format('Y-m-d');
        $salesQuery = DetailVente::where('produit_id', $produit->id)
            ->whereHas('vente', function ($q) use ($boutiqueId, $start30) {
                $q->where('boutique_id', $boutiqueId)
                  ->where('date_vente', '>=', $start30)
                  ->whereNotIn('statut', ['annulee', 'annule', 'proforma']);
            });
        $qteVendue30 = (float) $salesQuery->sum('quantite');
        $ca30 = (float) $salesQuery->sum('montant_total');

        if (!$ctx['can_view_margins']) {
            $produit->makeHidden(['prix_achat']);
            $stock->makeHidden(['prix_achat']);
            $barcodes->each(fn ($bc) => $bc->makeHidden(['prix_achat_override']));
            $recentMovements->each(fn ($mv) => $mv->makeHidden(['prix_achat']));
            foreach ($lotsFefo as $lot) {
                $lot->makeHidden(['prix_achat_unitaire']);
            }
        }

        return response()->json([
            'produit' => $produit,
            'stock' => $stock,
            'barcodes' => $barcodes,
            'lots_fefo' => $lotsFefo,
            'recent_movements' => $recentMovements,
            'audit_logs' => $auditLogs,
            'sales_stats_30d' => [
                'qte_vendue' => round($qteVendue30, 3),
                'ca_30j' => $ctx['can_view_margins'] ? round($ca30, 2) : null,
            ],
            'permissions' => [
                'can_view_margins' => $ctx['can_view_margins'],
                'can_edit_products' => $ctx['can_edit_products'],
                'can_change_prices' => $ctx['can_change_prices'],
            ],
        ], 200);
    }

    /**
     * Création rapide de produit en 6 zones (douchette HID, multi-codes-barres,
     * conditionnements, rayon, stock initial, lot DLC/DDM) — compatible mode série.
     */
    public function quickScanStore(Request $request)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        // Accepter barcodes en tableau JSON ou en chaîne JSON (FormData avec image)
        $rawBarcodes = $request->input('barcodes');
        if (is_string($rawBarcodes)) {
            $decoded = json_decode($rawBarcodes, true);
            $request->merge(['barcodes' => is_array($decoded) ? $decoded : []]);
        }

        $validated = $request->validate([
            // Zone 1 & 2 : Identification & Informations produit
            'nom' => 'required|string|max:255',
            'categorie_id' => 'required|exists:categories,id',
            'marque_id' => 'nullable|integer|exists:marques,id',
            'rayon_id' => 'nullable|integer|exists:rayons,id',
            'reference' => 'nullable|string|max:80',
            'code_barre' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:2000',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:10048',
            // Zone 3 : Tarification
            'prix_achat' => 'nullable|numeric|min:0',
            'prix_vente' => 'required|numeric|min:0',
            'prix_detail' => 'nullable|numeric|min:0',
            'prix_demi_gros' => 'nullable|numeric|min:0',
            'seuil_demi_gros' => 'nullable|integer|min:1',
            'prix_master' => 'nullable|numeric|min:0',
            'seuil_gros' => 'nullable|integer|min:1',
            'tva_taux' => 'nullable|numeric|min:0|max:100',
            'unite_base' => 'nullable|string|max:40',
            // Zone 4 : Conditionnements / Multi-codes-barres
            'barcodes' => 'nullable|array|max:30',
            'barcodes.*.code' => 'required|string|max:120',
            'barcodes.*.format' => 'nullable|string|max:20',
            'barcodes.*.is_internal' => 'nullable|boolean',
            'barcodes.*.is_primary' => 'nullable|boolean',
            'barcodes.*.libelle_conditionnement' => 'nullable|string|max:60',
            'barcodes.*.facteur_conversion' => 'nullable|numeric|gt:0|max:100000',
            'barcodes.*.prix_vente_override' => 'nullable|numeric|min:0',
            'barcodes.*.prix_achat_override' => 'nullable|numeric|min:0',
            // Zone 5 : Stock initial
            'quantite' => 'nullable|numeric|min:0',
            'seuil_alerte' => 'nullable|numeric|min:0',
            'stock_min' => 'nullable|numeric|min:0',
            'stock_max' => 'nullable|numeric|min:0',
            'emplacement' => 'nullable|string|max:120',
            'emplacement_secondaire' => 'nullable|string|max:120',
            // Zone 6 : Traçabilité
            'numero_lot' => 'nullable|string|max:100',
            'date_fabrication' => 'nullable|date',
            'date_expiration' => 'nullable|date',
            'type_date' => 'nullable|in:DLC,DDM',
        ]);

        // Vérifier l'unicité des codes-barres dans le payload + en base sur cette boutique
        $primaryCode = trim((string) ($validated['code_barre'] ?? ''));
        $barcodesInput = is_array($validated['barcodes'] ?? null) ? $validated['barcodes'] : [];

        $seenPayload = [];
        $codesToCheck = [];
        if ($primaryCode !== '') {
            $codesToCheck[] = $primaryCode;
        }
        foreach ($barcodesInput as $bcRow) {
            $c = trim((string) ($bcRow['code'] ?? ''));
            if ($c === '') {
                continue;
            }
            $lower = strtolower($c);
            if (isset($seenPayload[$lower])) {
                return response()->json([
                    'message' => "Le code-barres « {$c} » est saisi plusieurs fois dans ce formulaire.",
                    'conflict' => ['code' => $c, 'source' => 'payload'],
                ], 409);
            }
            $seenPayload[$lower] = true;
            $codesToCheck[] = $c;
        }

        foreach (array_unique($codesToCheck) as $code) {
            $conflict = $this->findBarcodeConflict($boutiqueId, $code);
            if ($conflict) {
                return response()->json([
                    'message' => "Conflit : le code-barres « {$code} » est déjà associé au produit « {$conflict['produit_nom']} ».",
                    'conflict' => $conflict,
                ], 409);
            }
        }

        // Vérifier que rayon_id et marque_id appartiennent à cette boutique si fournis
        $rayonId = !empty($validated['rayon_id']) ? (int) $validated['rayon_id'] : null;
        if ($rayonId && !Rayon::where('boutique_id', $boutiqueId)->where('id', $rayonId)->exists()) {
            return response()->json(['message' => 'Rayon introuvable dans cette boutique.'], 422);
        }
        $marqueId = !empty($validated['marque_id']) ? (int) $validated['marque_id'] : null;
        if ($marqueId && !Marque::where('boutique_id', $boutiqueId)->where('id', $marqueId)->exists()) {
            return response()->json(['message' => 'Marque introuvable dans cette boutique.'], 422);
        }

        $imagePath = $request->hasFile('image')
            ? $this->storeUploadedProductImage($request->file('image'))
            : null;

        $uniteBase = trim((string) ($validated['unite_base'] ?? '')) ?: 'Unité';
        $prixAchat = round((float) ($validated['prix_achat'] ?? 0), 2);
        $prixVente = round((float) $validated['prix_vente'], 2);
        $prixDetail = isset($validated['prix_detail']) && $validated['prix_detail'] !== null
            ? round((float) $validated['prix_detail'], 2)
            : $prixVente;
        $qteInit = round((float) ($validated['quantite'] ?? 0), 3);
        $seuilAlerte = isset($validated['seuil_alerte']) ? round((float) $validated['seuil_alerte'], 3) : 5;
        $stockMin = isset($validated['stock_min']) ? round((float) $validated['stock_min'], 3) : null;
        $stockMax = isset($validated['stock_max']) ? round((float) $validated['stock_max'], 3) : null;
        $numeroLot = trim((string) ($validated['numero_lot'] ?? '')) ?: null;
        $dateExp = !empty($validated['date_expiration']) ? $validated['date_expiration'] : null;
        $dateFab = !empty($validated['date_fabrication']) ? $validated['date_fabrication'] : null;
        $typeDate = !empty($validated['type_date']) ? $validated['type_date'] : 'DLC';

        // Si le code principal est vide mais barcodes[] en fournit un marqué primary ou en 1re position
        if ($primaryCode === '' && !empty($barcodesInput)) {
            $primaryCandidate = collect($barcodesInput)->first(fn ($b) => !empty($b['is_primary'])) ?? $barcodesInput[0];
            $primaryCode = trim((string) ($primaryCandidate['code'] ?? ''));
        }

        $produit = DB::transaction(function () use (
            $validated, $boutiqueId, $ctx, $imagePath, $uniteBase, $prixAchat, $prixVente, $prixDetail,
            $qteInit, $seuilAlerte, $stockMin, $stockMax, $rayonId, $marqueId, $primaryCode,
            $barcodesInput, $numeroLot, $dateExp, $dateFab, $typeDate
        ) {
            $prod = Produit::create([
                'nom' => trim($validated['nom']),
                'reference' => trim((string) ($validated['reference'] ?? '')) ?: null,
                'code_barre' => $primaryCode !== '' ? $primaryCode : null,
                'description' => $validated['description'] ?? null,
                'image' => $imagePath,
                'categorie_id' => (int) $validated['categorie_id'],
                'marque_id' => $marqueId,
                'tva_taux' => isset($validated['tva_taux']) ? round((float) $validated['tva_taux'], 2) : null,
                'unite_base' => $uniteBase,
                'prix_detail' => $prixDetail,
                'prix_demi_gros' => isset($validated['prix_demi_gros']) ? round((float) $validated['prix_demi_gros'], 2) : null,
                'seuil_demi_gros' => $validated['seuil_demi_gros'] ?? null,
                'prix_master' => isset($validated['prix_master']) ? round((float) $validated['prix_master'], 2) : null,
                'seuil_gros' => $validated['seuil_gros'] ?? null,
                'numero_lot' => $numeroLot,
                'date_peremption' => $dateExp,
            ]);

            Stock::create([
                'produit_id' => $prod->id,
                'boutique_id' => $boutiqueId,
                'rayon_id' => $rayonId,
                'quantite' => $qteInit,
                'seuil_alerte' => $seuilAlerte,
                'stock_min' => $stockMin,
                'stock_max' => $stockMax,
                'emplacement' => trim((string) ($validated['emplacement'] ?? '')) ?: null,
                'emplacement_secondaire' => trim((string) ($validated['emplacement_secondaire'] ?? '')) ?: null,
                'numero_lot' => $numeroLot,
                'date_peremption' => $dateExp,
                'date_reapprovisionnement' => now()->format('Y-m-d'),
                'prix_achat' => $prixAchat,
                'prix_vente' => $prixVente,
                'prix_demi_gros' => isset($validated['prix_demi_gros']) ? round((float) $validated['prix_demi_gros'], 2) : null,
                'prix_gros' => isset($validated['prix_master']) ? round((float) $validated['prix_master'], 2) : null,
                'description' => $validated['description'] ?? 'Création rapide Superette',
            ]);

            Inventaire::create([
                'produit_id' => $prod->id,
                'boutique_id' => $boutiqueId,
                'user_id' => $ctx['user']?->id,
                'quantite' => $qteInit,
                'type' => 'ajout',
                'prix_achat' => $prixAchat,
                'prix_vente' => $prixVente,
                'remise' => 0,
                'description' => 'Initialisation produit Superette : ' . $prod->nom,
                'date' => now()->format('Y-m-d'),
            ]);

            // Créer les lignes produit_barcodes
            $createdCodes = [];
            $hasPrimaryRow = false;
            foreach ($barcodesInput as $bcRow) {
                $code = trim((string) ($bcRow['code'] ?? ''));
                if ($code === '') {
                    continue;
                }
                $fmt = !empty($bcRow['format']) ? strtoupper(trim($bcRow['format'])) : BarcodeSvgGenerator::detectFormat($code);
                $isInternal = isset($bcRow['is_internal']) ? (bool) $bcRow['is_internal'] : ($fmt === 'INTERNE');
                $isPrimary = !empty($bcRow['is_primary']) || ($primaryCode !== '' && strtolower($code) === strtolower($primaryCode));
                if ($isPrimary) {
                    $hasPrimaryRow = true;
                }
                ProduitBarcode::create([
                    'boutique_id' => $boutiqueId,
                    'produit_id' => $prod->id,
                    'code' => $code,
                    'format' => $fmt,
                    'is_internal' => $isInternal,
                    'is_primary' => $isPrimary,
                    'libelle_conditionnement' => trim((string) ($bcRow['libelle_conditionnement'] ?? '')) ?: $uniteBase,
                    'facteur_conversion' => max(0.001, round((float) ($bcRow['facteur_conversion'] ?? 1), 3)),
                    'prix_vente_override' => isset($bcRow['prix_vente_override']) && $bcRow['prix_vente_override'] !== '' && $bcRow['prix_vente_override'] !== null
                        ? round((float) $bcRow['prix_vente_override'], 2)
                        : null,
                    'prix_achat_override' => isset($bcRow['prix_achat_override']) && $bcRow['prix_achat_override'] !== '' && $bcRow['prix_achat_override'] !== null
                        ? round((float) $bcRow['prix_achat_override'], 2)
                        : null,
                    'is_active' => true,
                ]);
                $createdCodes[] = strtolower($code);
            }

            if ($primaryCode !== '' && !in_array(strtolower($primaryCode), $createdCodes, true)) {
                $fmt = BarcodeSvgGenerator::detectFormat($primaryCode);
                ProduitBarcode::create([
                    'boutique_id' => $boutiqueId,
                    'produit_id' => $prod->id,
                    'code' => $primaryCode,
                    'format' => $fmt,
                    'is_internal' => ($fmt === 'INTERNE'),
                    'is_primary' => !$hasPrimaryRow,
                    'libelle_conditionnement' => $uniteBase,
                    'facteur_conversion' => 1,
                    'is_active' => true,
                ]);
            }

            // Enregistrer le lot initial si renseigné
            if (Schema::hasTable('stock_lots') && ($numeroLot || $dateExp)) {
                StockLot::create([
                    'boutique_id' => $boutiqueId,
                    'produit_id' => $prod->id,
                    'numero_lot' => $numeroLot ?: ('LOT-' . now()->format('Ymd') . '-' . $prod->id),
                    'date_fabrication' => $dateFab,
                    'date_expiration' => $dateExp,
                    'type_date' => $typeDate,
                    'quantite_initiale' => $qteInit,
                    'quantite_restante' => $qteInit,
                    'prix_achat_unitaire' => $prixAchat,
                    'emplacement' => trim((string) ($validated['emplacement'] ?? '')) ?: null,
                    'rayon_id' => $rayonId,
                    'statut' => 'actif',
                ]);
            }

            $this->logAudit($boutiqueId, $prod->id, $ctx['user']?->id, 'creation', [
                'nom' => $prod->nom,
                'code_barre' => $prod->code_barre,
                'prix_vente' => $prixVente,
                'prix_achat' => $prixAchat,
                'quantite_initiale' => $qteInit,
                'nb_codes_barres' => max(count($barcodesInput), $primaryCode !== '' ? 1 : 0),
                'rayon_id' => $rayonId,
            ]);

            return $prod;
        });

        BoutiqueCacheService::bump($boutiqueId, ['produits', 'dashboard']);

        $produit->load([
            'categorie:id,nom',
            'marque:id,nom',
            'barcodes' => fn ($q) => $q->where('boutique_id', $boutiqueId)->orderByDesc('is_primary'),
            'stock' => fn ($q) => $q->where('boutique_id', $boutiqueId)->with('rayon:id,nom,code,couleur'),
        ]);

        return response()->json([
            'message' => "Produit « {$produit->nom} » enregistré avec succès.",
            'produit' => $produit,
        ], 201);
    }

    /**
     * Mise à jour produit + stock Superette avec audit avant/après et contrôle conflit code-barres.
     */
    public function quickUpdate(Request $request, int $id)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }
        if (!$ctx['can_edit_products']) {
            return response()->json(['message' => 'Accès refusé : permission de modification produit requise.'], 403);
        }

        $produit = Produit::find($id);
        $stock = Stock::where('boutique_id', $boutiqueId)->where('produit_id', $id)->first();
        if (!$produit || !$stock) {
            return response()->json(['message' => 'Produit introuvable dans cette boutique.'], 404);
        }

        $validated = $request->validate([
            'nom' => 'sometimes|string|max:255',
            'categorie_id' => 'sometimes|exists:categories,id',
            'marque_id' => 'nullable|integer|exists:marques,id',
            'rayon_id' => 'nullable|integer|exists:rayons,id',
            'reference' => 'nullable|string|max:80',
            'code_barre' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:2000',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:10048',
            'prix_achat' => 'nullable|numeric|min:0',
            'prix_vente' => 'nullable|numeric|min:0',
            'prix_detail' => 'nullable|numeric|min:0',
            'prix_demi_gros' => 'nullable|numeric|min:0',
            'seuil_demi_gros' => 'nullable|integer|min:1',
            'prix_master' => 'nullable|numeric|min:0',
            'seuil_gros' => 'nullable|integer|min:1',
            'tva_taux' => 'nullable|numeric|min:0|max:100',
            'unite_base' => 'nullable|string|max:40',
            'seuil_alerte' => 'nullable|numeric|min:0',
            'stock_min' => 'nullable|numeric|min:0',
            'stock_max' => 'nullable|numeric|min:0',
            'emplacement' => 'nullable|string|max:120',
            'emplacement_secondaire' => 'nullable|string|max:120',
            'numero_lot' => 'nullable|string|max:100',
            'date_peremption' => 'nullable|date',
        ]);

        // Vérification conflit code-barres principal si modifié
        if (array_key_exists('code_barre', $validated)) {
            $newCode = trim((string) ($validated['code_barre'] ?? ''));
            if ($newCode !== '' && $newCode !== (string) $produit->code_barre) {
                $conflict = $this->findBarcodeConflict($boutiqueId, $newCode, $produit->id);
                if ($conflict) {
                    return response()->json([
                        'message' => "Conflit : le code-barres « {$newCode} » appartient déjà à « {$conflict['produit_nom']} ».",
                        'conflict' => $conflict,
                    ], 409);
                }
            }
        }

        // Vérification permission de changement de prix
        if (!$ctx['can_change_prices']) {
            if (array_key_exists('prix_vente', $validated) && (float) $validated['prix_vente'] !== (float) $stock->prix_vente) {
                return response()->json(['message' => 'Permission requise pour modifier le prix de vente.'], 403);
            }
            if (array_key_exists('prix_achat', $validated) && (float) $validated['prix_achat'] !== (float) $stock->prix_achat) {
                return response()->json(['message' => 'Permission requise pour modifier le prix d’achat.'], 403);
            }
        }

        $diff = [];
        $prodUpdates = [];
        $stockUpdates = [];

        foreach (['nom', 'categorie_id', 'marque_id', 'reference', 'code_barre', 'description', 'tva_taux', 'unite_base', 'prix_detail', 'prix_demi_gros', 'seuil_demi_gros', 'prix_master', 'seuil_gros', 'numero_lot', 'date_peremption'] as $field) {
            if (array_key_exists($field, $validated)) {
                $oldVal = $produit->getAttribute($field);
                $newVal = is_string($validated[$field]) ? (trim($validated[$field]) ?: null) : $validated[$field];
                if ($field === 'nom' && $newVal === null) {
                    continue;
                }
                if ((string) $oldVal !== (string) $newVal) {
                    $diff[$field] = ['avant' => $oldVal, 'apres' => $newVal];
                }
                $prodUpdates[$field] = $newVal;
            }
        }

        if ($request->hasFile('image')) {
            $imgUrl = $this->storeUploadedProductImage($request->file('image'));
            $prodUpdates['image'] = $imgUrl;
            $diff['image'] = ['avant' => 'modifiée', 'apres' => $imgUrl];
        }

        foreach (['rayon_id', 'prix_achat', 'prix_vente', 'prix_demi_gros', 'seuil_alerte', 'stock_min', 'stock_max', 'emplacement', 'emplacement_secondaire', 'numero_lot', 'date_peremption'] as $sField) {
            if (array_key_exists($sField, $validated)) {
                $oldVal = $stock->getAttribute($sField);
                $newVal = is_string($validated[$sField]) ? (trim($validated[$sField]) ?: null) : $validated[$sField];
                if ((string) $oldVal !== (string) $newVal) {
                    $diff['stock.' . $sField] = ['avant' => $oldVal, 'apres' => $newVal];
                }
                $stockUpdates[$sField] = $newVal;
            }
        }
        if (array_key_exists('prix_master', $validated)) {
            $stockUpdates['prix_gros'] = $validated['prix_master'];
        }

        DB::transaction(function () use ($produit, $stock, $prodUpdates, $stockUpdates, $diff, $boutiqueId, $ctx) {
            if (!empty($prodUpdates)) {
                $produit->update($prodUpdates);
            }
            if (!empty($stockUpdates)) {
                $stock->update($stockUpdates);
            }
            if (!empty($diff)) {
                $this->logAudit($boutiqueId, $produit->id, $ctx['user']?->id, 'modification', $diff);
            }
        });

        BoutiqueCacheService::bump($boutiqueId, ['produits', 'dashboard']);

        return response()->json([
            'message' => 'Fiche produit mise à jour.',
            'produit' => $produit->fresh(['categorie:id,nom', 'marque:id,nom']),
            'stock' => $stock->fresh(['rayon:id,nom,code,couleur']),
        ], 200);
    }

    /**
     * Registre paginé de tous les codes-barres et conditionnements de la boutique.
     */
    public function barcodesIndex(Request $request)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $perPage = min(100, max(10, (int) $request->input('per_page', 30)));
        $search = trim((string) $request->input('q', ''));
        $format = strtoupper(trim((string) $request->input('format', '')));
        $isInternal = (string) $request->input('is_internal', 'all');

        $query = ProduitBarcode::with([
            'produit:id,nom,reference,image,unite_base,prix_detail',
            'produit.stock' => fn ($q) => $q->where('boutique_id', $boutiqueId)->with('rayon:id,nom,code,couleur'),
        ])->where('boutique_id', $boutiqueId);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('libelle_conditionnement', 'like', "%{$search}%")
                  ->orWhereHas('produit', function ($pq) use ($search) {
                      $pq->where('nom', 'like', "%{$search}%")
                         ->orWhere('reference', 'like', "%{$search}%");
                  });
            });
        }
        if ($format !== '' && $format !== 'ALL') {
            $query->where('format', $format);
        }
        if ($isInternal === '1' || $isInternal === 'true') {
            $query->where('is_internal', true);
        } elseif ($isInternal === '0' || $isInternal === 'false') {
            $query->where('is_internal', false);
        }
        if ($request->filled('produit_id')) {
            $query->where('produit_id', (int) $request->input('produit_id'));
        }

        $paginated = $query->orderByDesc('id')->paginate($perPage);

        if (!$ctx['can_view_margins']) {
            $paginated->getCollection()->transform(function ($bc) {
                $bc->makeHidden(['prix_achat_override']);
                if ($bc->produit && $bc->produit->stock) {
                    $bc->produit->stock->makeHidden(['prix_achat']);
                }
                return $bc;
            });
        }

        return response()->json($paginated, 200);
    }

    /**
     * Associer un code-barres & conditionnement à un produit existant.
     */
    public function barcodeStore(Request $request, int $produitId)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $produit = Produit::find($produitId);
        if (!$produit || !Stock::where('boutique_id', $boutiqueId)->where('produit_id', $produitId)->exists()) {
            return response()->json(['message' => 'Produit introuvable dans cette boutique.'], 404);
        }

        $validated = $request->validate([
            'code' => 'required|string|max:120',
            'format' => 'nullable|string|max:20',
            'is_internal' => 'nullable|boolean',
            'is_primary' => 'nullable|boolean',
            'libelle_conditionnement' => 'nullable|string|max:60',
            'facteur_conversion' => 'nullable|numeric|gt:0|max:100000',
            'prix_vente_override' => 'nullable|numeric|min:0',
            'prix_achat_override' => 'nullable|numeric|min:0',
        ]);

        $code = trim($validated['code']);
        $conflict = $this->findBarcodeConflict($boutiqueId, $code, $produitId);
        if ($conflict) {
            return response()->json([
                'message' => "Conflit : le code-barres « {$code} » est déjà associé à « {$conflict['produit_nom']} ».",
                'conflict' => $conflict,
            ], 409);
        }

        // Vérifier doublon sur ce même produit
        $dupSame = ProduitBarcode::where('boutique_id', $boutiqueId)
            ->where('code', $code)
            ->first();
        if ($dupSame) {
            return response()->json([
                'message' => "Ce code-barres « {$code} » est déjà enregistré pour ce produit.",
                'conflict' => ['code' => $code, 'produit_id' => $produitId, 'produit_nom' => $produit->nom],
            ], 409);
        }

        $format = !empty($validated['format']) ? strtoupper(trim($validated['format'])) : BarcodeSvgGenerator::detectFormat($code);
        $isInternal = isset($validated['is_internal']) ? (bool) $validated['is_internal'] : ($format === 'INTERNE');
        $isPrimary = !empty($validated['is_primary']);

        $bc = DB::transaction(function () use ($boutiqueId, $produit, $code, $format, $isInternal, $isPrimary, $validated, $ctx) {
            if ($isPrimary) {
                ProduitBarcode::where('boutique_id', $boutiqueId)
                    ->where('produit_id', $produit->id)
                    ->update(['is_primary' => false]);
                $produit->update(['code_barre' => $code]);
            } elseif (empty($produit->code_barre)) {
                $isPrimary = true;
                $produit->update(['code_barre' => $code]);
            }

            $created = ProduitBarcode::create([
                'boutique_id' => $boutiqueId,
                'produit_id' => $produit->id,
                'code' => $code,
                'format' => $format,
                'is_internal' => $isInternal,
                'is_primary' => $isPrimary,
                'libelle_conditionnement' => trim((string) ($validated['libelle_conditionnement'] ?? '')) ?: ($produit->unite_base ?: 'Unité'),
                'facteur_conversion' => max(0.001, round((float) ($validated['facteur_conversion'] ?? 1), 3)),
                'prix_vente_override' => isset($validated['prix_vente_override']) ? round((float) $validated['prix_vente_override'], 2) : null,
                'prix_achat_override' => isset($validated['prix_achat_override']) ? round((float) $validated['prix_achat_override'], 2) : null,
                'is_active' => true,
            ]);

            $this->logAudit($boutiqueId, $produit->id, $ctx['user']?->id, 'barcode_ajoute', [
                'code' => $code,
                'format' => $format,
                'libelle_conditionnement' => $created->libelle_conditionnement,
                'facteur_conversion' => $created->facteur_conversion,
            ]);

            return $created;
        });

        BoutiqueCacheService::bump($boutiqueId, ['produits']);

        return response()->json([
            'message' => 'Code-barres associé avec succès.',
            'barcode' => $bc,
        ], 201);
    }

    /**
     * Modifier un code-barres / conditionnement existant.
     */
    public function barcodeUpdate(Request $request, int $barcodeId)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        $bc = ProduitBarcode::where('boutique_id', $boutiqueId)->find($barcodeId);
        if (!$bc) {
            return response()->json(['message' => 'Code-barres introuvable.'], 404);
        }

        $validated = $request->validate([
            'code' => 'sometimes|string|max:120',
            'format' => 'nullable|string|max:20',
            'is_internal' => 'nullable|boolean',
            'is_primary' => 'nullable|boolean',
            'libelle_conditionnement' => 'nullable|string|max:60',
            'facteur_conversion' => 'nullable|numeric|gt:0|max:100000',
            'prix_vente_override' => 'nullable|numeric|min:0',
            'prix_achat_override' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        if (isset($validated['code'])) {
            $newCode = trim($validated['code']);
            if ($newCode !== $bc->code) {
                $conflict = $this->findBarcodeConflict($boutiqueId, $newCode, $bc->produit_id, $bc->id);
                if ($conflict) {
                    return response()->json([
                        'message' => "Conflit : le code-barres « {$newCode} » appartient déjà à « {$conflict['produit_nom']} ».",
                        'conflict' => $conflict,
                    ], 409);
                }
                $dupSame = ProduitBarcode::where('boutique_id', $boutiqueId)
                    ->where('id', '!=', $bc->id)
                    ->where('code', $newCode)
                    ->exists();
                if ($dupSame) {
                    return response()->json(['message' => "Ce code-barres « {$newCode} » existe déjà."], 409);
                }
            }
            $validated['code'] = $newCode;
            if (empty($validated['format'])) {
                $validated['format'] = BarcodeSvgGenerator::detectFormat($newCode);
            }
        }

        $old = $bc->only(['code', 'libelle_conditionnement', 'facteur_conversion', 'prix_vente_override', 'is_primary', 'is_active']);

        DB::transaction(function () use ($bc, $validated, $boutiqueId, $old, $ctx) {
            if (!empty($validated['is_primary'])) {
                ProduitBarcode::where('boutique_id', $boutiqueId)
                    ->where('produit_id', $bc->produit_id)
                    ->where('id', '!=', $bc->id)
                    ->update(['is_primary' => false]);
                Produit::where('id', $bc->produit_id)->update([
                    'code_barre' => $validated['code'] ?? $bc->code,
                ]);
            }
            $bc->update($validated);

            $this->logAudit($boutiqueId, $bc->produit_id, $ctx['user']?->id, 'barcode_modifie', [
                'avant' => $old,
                'apres' => $bc->only(['code', 'libelle_conditionnement', 'facteur_conversion', 'prix_vente_override', 'is_primary', 'is_active']),
            ]);
        });

        BoutiqueCacheService::bump($boutiqueId, ['produits']);

        return response()->json([
            'message' => 'Code-barres mis à jour.',
            'barcode' => $bc->fresh(),
        ], 200);
    }

    /**
     * Supprimer un code-barres associé.
     */
    public function barcodeDestroy(int $barcodeId)
    {
        $ctx = $this->resolveContext();
        $boutiqueId = $ctx['boutique_id'];
        $bc = ProduitBarcode::where('boutique_id', $boutiqueId)->find($barcodeId);
        if (!$bc) {
            return response()->json(['message' => 'Code-barres introuvable.'], 404);
        }

        $produitId = $bc->produit_id;
        $wasPrimary = (bool) $bc->is_primary;
        $deletedCode = $bc->code;

        DB::transaction(function () use ($bc, $boutiqueId, $produitId, $wasPrimary, $deletedCode, $ctx) {
            $bc->delete();

            if ($wasPrimary) {
                $next = ProduitBarcode::where('boutique_id', $boutiqueId)
                    ->where('produit_id', $produitId)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->first();
                if ($next) {
                    $next->update(['is_primary' => true]);
                    Produit::where('id', $produitId)->update(['code_barre' => $next->code]);
                } else {
                    Produit::where('id', $produitId)->where('code_barre', $deletedCode)->update(['code_barre' => null]);
                }
            }

            $this->logAudit($boutiqueId, $produitId, $ctx['user']?->id, 'barcode_supprime', [
                'code' => $deletedCode,
            ]);
        });

        BoutiqueCacheService::bump($boutiqueId, ['produits']);

        return response()->json(['message' => 'Code-barres supprimé.'], 200);
    }

    /**
     * Génère un code-barres INTERNE garanti unique pour cette boutique
     * (EAN-13 interne GS1 magasin préfixe 20 ou Code 128 préfixe MC-).
     */
    public function generateInternalBarcode(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $type = strtolower((string) $request->input('type', 'ean13'));
        $baseSeq = (int) ProduitBarcode::where('boutique_id', $boutiqueId)->count() + 1;

        $code = '';
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $seq = $baseSeq + $attempt + ($attempt > 5 ? random_int(10, 9999) : 0);
            $candidate = $type === 'code128'
                ? sprintf('MC-%d-%05d', $boutiqueId, $seq)
                : BarcodeSvgGenerator::generateInternalEan13($boutiqueId, $seq);

            if (!$this->findBarcodeConflict($boutiqueId, $candidate)) {
                $code = $candidate;
                break;
            }
        }

        if ($code === '') {
            $code = 'MC-' . $boutiqueId . '-' . strtoupper(Str::random(6));
        }

        $format = $type === 'code128' ? 'CODE128' : 'EAN13';

        return response()->json([
            'code' => $code,
            'format' => $format,
            'is_internal' => true,
            'svg' => BarcodeSvgGenerator::toSvg($code, $format, 44, true),
        ], 200);
    }

    /**
     * Journal paginé des modifications catalogue (produit_audit_logs).
     */
    public function auditLogsIndex(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $perPage = min(100, max(10, (int) $request->input('per_page', 25)));
        $query = ProduitAuditLog::with([
            'produit:id,nom,reference,code_barre',
            'user:id,name',
        ])->where('boutique_id', $boutiqueId);

        if ($request->filled('produit_id')) {
            $query->where('produit_id', (int) $request->input('produit_id'));
        }
        if ($request->filled('action') && $request->input('action') !== 'all') {
            $query->where('action', (string) $request->input('action'));
        }
        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->input('to'));
        }
        if ($request->filled('q')) {
            $search = trim((string) $request->input('q'));
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                  ->orWhereHas('produit', function ($pq) use ($search) {
                      $pq->where('nom', 'like', "%{$search}%")
                         ->orWhere('reference', 'like', "%{$search}%")
                         ->orWhere('code_barre', 'like', "%{$search}%");
                  });
            });
        }

        return response()->json($query->orderByDesc('id')->paginate($perPage), 200);
    }

    /**
     * Génère une planche PDF A4 d'étiquettes code-barres (4 formats Retail).
     */
    public function labelsPdf(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'format' => 'required|in:petite_rayon,standard,produit,promo',
            'items' => 'required|array|min:1|max:80',
            'items.*.produit_id' => 'required|integer|exists:produits,id',
            'items.*.code' => 'nullable|string|max:120',
            'items.*.quantite' => 'required|integer|min:1|max:100',
            'items.*.prix_promo' => 'nullable|numeric|min:0',
            'items.*.libelle' => 'nullable|string|max:60',
        ]);

        $boutique = Boutique::findOrFail($boutiqueId);
        $devise = $boutique->devise ?: 'FCFA';
        $format = $validated['format'];

        $totalLabels = 0;
        $labels = [];

        foreach ($validated['items'] as $entry) {
            $qty = (int) $entry['quantite'];
            if ($totalLabels + $qty > 240) {
                $qty = max(0, 240 - $totalLabels);
            }
            if ($qty <= 0) {
                break;
            }

            $produit = Produit::with([
                'barcodes' => fn ($q) => $q->where('boutique_id', $boutiqueId)->orderByDesc('is_primary'),
                'stock' => fn ($q) => $q->where('boutique_id', $boutiqueId)->with('rayon:id,nom,code'),
            ])->find($entry['produit_id']);

            if (!$produit || !$produit->stock) {
                continue;
            }

            $chosenCode = trim((string) ($entry['code'] ?? ''));
            $matchedBc = null;
            if ($chosenCode !== '') {
                $matchedBc = $produit->barcodes->first(fn ($b) => strtolower($b->code) === strtolower($chosenCode));
            } else {
                $matchedBc = $produit->barcodes->first();
                $chosenCode = $matchedBc?->code ?: ($produit->code_barre ?: ($produit->reference ?: 'MC-' . $boutiqueId . '-' . $produit->id));
            }

            $bcFormat = $matchedBc?->format ?: BarcodeSvgGenerator::detectFormat($chosenCode);
            $isInternal = $matchedBc ? (bool) $matchedBc->is_internal : ($bcFormat === 'INTERNE' || str_starts_with(strtoupper($chosenCode), 'MC-'));
            $prixBase = (float) ($produit->stock->prix_vente ?? $produit->prix_detail ?? 0);
            if ($matchedBc && $matchedBc->prix_vente_override !== null && $matchedBc->prix_vente_override > 0) {
                $prixBase = (float) $matchedBc->prix_vente_override;
            } elseif ($matchedBc && $matchedBc->facteur_conversion > 1) {
                $prixBase = round($prixBase * $matchedBc->facteur_conversion, 2);
            }

            $svgHeight = match ($format) {
                'petite_rayon' => 30,
                'produit' => 32,
                'promo' => 48,
                default => 38,
            };

            $labelData = [
                'nom' => $produit->nom,
                'reference' => $produit->reference ?: '',
                'rayon' => $produit->stock->rayon?->nom ?: '',
                'libelle' => trim((string) ($entry['libelle'] ?? '')) ?: ($matchedBc?->libelle_conditionnement ?: ($produit->unite_base ?: '')),
                'code' => $chosenCode,
                'format_code' => $bcFormat,
                'is_internal' => $isInternal,
                'prix' => $prixBase,
                'prix_promo' => isset($entry['prix_promo']) && $entry['prix_promo'] !== null ? (float) $entry['prix_promo'] : null,
                'devise' => $devise,
                'svg_uri' => BarcodeSvgGenerator::toSvgDataUri($chosenCode, $bcFormat, $svgHeight, true),
            ];

            for ($i = 0; $i < $qty; $i++) {
                $labels[] = $labelData;
                $totalLabels++;
            }
        }

        if (empty($labels)) {
            return response()->json(['message' => 'Aucune étiquette valide à générer pour cette boutique.'], 422);
        }

        $cols = match ($format) {
            'promo' => 2,
            'standard' => 3,
            default => 4,
        };

        $pdf = Pdf::loadView('pdf.superette_labels', [
            'boutique' => $boutique,
            'format' => $format,
            'cols' => $cols,
            'rows' => array_chunk($labels, $cols),
            'totalLabels' => count($labels),
            'generatedAt' => now()->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait');

        return $pdf->download('etiquettes-' . $format . '-' . date('Ymd-His') . '.pdf');
    }
}
