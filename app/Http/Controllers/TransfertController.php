<?php

namespace App\Http\Controllers;

use App\Models\BonEnlevement;
use App\Models\Boutique;
use App\Models\CommandeAchat;
use App\Models\Inventaire;
use App\Models\Produit;
use App\Models\Stock;
use App\Models\Transfert;
use App\Models\TransfertDetail;
use App\Services\BoutiqueCacheService;
use App\Services\ComptaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TransfertController extends Controller
{
    private const TRANSFERT_RELATIONS = [
        'boutiqueSource:id,nom,adresse,telephone,type_etablissement',
        'boutiqueDest:id,nom,adresse,telephone,type_etablissement',
        'auteur:id,name',
        'recepteur:id,name',
        'demandeur:id,name',
        'expediteur:id,name',
        'details.produit:id,nom,reference,unite_base,unite_conditionnement,quantite_conditionnement',
    ];

    /**
     * Génère une référence unique séquentielle TRF-YYYYMMDD-XXXX.
     */
    private static function generateReference(): string
    {
        $datePrefix = now()->format('Ymd');
        $seq = (Transfert::max('id') ?? 0) + 1;
        do {
            $ref = 'TRF-' . $datePrefix . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (Transfert::where('numero_transfert', $ref)->exists());

        return $ref;
    }

    /**
     * Retourne les IDs d'établissements appartenant au même groupe que l'établissement actif.
     */
    private function resolveGroupBoutiqueIds(int $currentBoutiqueId): array
    {
        $current = Boutique::find($currentBoutiqueId);
        if (!$current) {
            return [$currentBoutiqueId];
        }

        return $current->getRootBoutique()->getGroupBoutiqueIds();
    }

    /**
     * Applique une entrée de stock sur l'établissement cible avec calcul du CUMP et prise en charge Réserve (Hybride).
     */
    private function creditDestinationStock(
        int $produitId,
        int $destBoutiqueId,
        float $qte,
        float $prixAchat,
        float $prixVente,
        bool $versReserve,
        string $description,
        ?int $userId
    ): void {
        if ($qte <= 0) {
            return;
        }

        $destBoutique = Boutique::find($destBoutiqueId);
        $toReserveZone = $versReserve && $destBoutique && $destBoutique->type_etablissement === 'hybride';

        $stockDest = Stock::where('produit_id', $produitId)
            ->where('boutique_id', $destBoutiqueId)
            ->lockForUpdate()
            ->first();

        if (!$stockDest) {
            $stockDest = Stock::create([
                'produit_id' => $produitId,
                'boutique_id' => $destBoutiqueId,
                'quantite' => $qte,
                'quantite_reserve' => $toReserveZone ? $qte : 0,
                'prix_achat' => $prixAchat,
                'prix_vente' => $prixVente,
            ]);
        } else {
            $ancienStock = max(0, (float) $stockDest->quantite);
            $ancienPa = max(0, (float) $stockDest->prix_achat);
            $nouveauTotal = round($ancienStock + $qte, 3);

            if ($prixAchat > 0) {
                $stockDest->prix_achat = ($ancienStock > 0 && $ancienPa > 0)
                    ? round((($ancienStock * $ancienPa) + ($qte * $prixAchat)) / max(0.001, $nouveauTotal), 2)
                    : $prixAchat;
            }
            if ((!$stockDest->prix_vente || (float) $stockDest->prix_vente == 0) && $prixVente > 0) {
                $stockDest->prix_vente = $prixVente;
            }

            $stockDest->quantite = $nouveauTotal;
            if ($toReserveZone) {
                $stockDest->quantite_reserve = round((float) $stockDest->quantite_reserve + $qte, 3);
            }
            $stockDest->save();
        }

        Inventaire::create([
            'produit_id' => $produitId,
            'boutique_id' => $destBoutiqueId,
            'user_id' => $userId,
            'quantite' => $qte,
            'type' => 'transfert_entrant',
            'prix_achat' => $prixAchat,
            'prix_vente' => $prixVente > 0 ? $prixVente : (float) ($stockDest->prix_vente ?? 0),
            'description' => $description . ($toReserveZone ? ' [Zone Réserve]' : ''),
            'date' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Liste des transferts de la boutique courante (entrants et sortants).
     */
    public function index(Request $request)
    {
        $boutiqueId = $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $query = Transfert::with(self::TRANSFERT_RELATIONS)
            ->where(function ($q) use ($boutiqueId) {
                $q->where('boutique_source_id', $boutiqueId)
                  ->orWhere('boutique_dest_id', $boutiqueId);
            });

        if ($request->filled('type')) {
            if ($request->type === 'sortant') {
                $query->where('boutique_source_id', $boutiqueId);
            } elseif ($request->type === 'entrant') {
                $query->where('boutique_dest_id', $boutiqueId);
            }
        }

        if ($request->filled('statut')) {
            $statut = trim((string) $request->statut);
            if ($statut === 'ecart') {
                $query->where('statut', 'recu_avec_ecart');
            } else {
                $query->where('statut', $statut);
            }
        }

        $transferts = $query->orderByDesc('date_transfert')
            ->orderByDesc('id')
            ->paginate($request->input('per_page', 15));

        $transferts->getCollection()->transform(function ($t) use ($boutiqueId) {
            $t->direction = ($t->boutique_source_id == $boutiqueId) ? 'sortant' : 'entrant';
            $t->is_source = ($t->boutique_source_id == $boutiqueId);
            $t->is_dest = ($t->boutique_dest_id == $boutiqueId);
            return $t;
        });

        return response()->json($transferts, 200);
    }

    /**
     * Détail d'un transfert avec ses articles.
     */
    public function show($id)
    {
        $boutiqueId = $this->getBoutiqueId();
        $transfert = Transfert::with(self::TRANSFERT_RELATIONS)->findOrFail($id);

        if ($transfert->boutique_source_id != $boutiqueId && $transfert->boutique_dest_id != $boutiqueId) {
            $user = Auth::user();
            if (!in_array(strtolower((string) $user->role), ['admin', 'admin1', 'comptable'], true)) {
                return response()->json(['message' => 'Accès non autorisé à ce transfert'], 403);
            }
        }

        $transfert->direction = ($transfert->boutique_source_id == $boutiqueId) ? 'sortant' : 'entrant';
        $transfert->is_source = ($transfert->boutique_source_id == $boutiqueId);
        $transfert->is_dest = ($transfert->boutique_dest_id == $boutiqueId);

        return response()->json($transfert, 200);
    }

    /**
     * Crée un transfert en mode direct, transit (2 étapes) ou demande interne de réapprovisionnement.
     */
    public function store(Request $request)
    {
        $currentBoutiqueId = (int) $this->getBoutiqueId();
        if (!$currentBoutiqueId) {
            return response()->json(['message' => 'Établissement actif non identifié'], 400);
        }

        $request->validate([
            'mode' => 'nullable|in:direct,transit,demande',
            'boutique_dest_id' => 'nullable|integer|exists:boutiques,id',
            'boutique_source_id' => 'nullable|integer|exists:boutiques,id',
            'vers_reserve' => 'nullable|boolean',
            'articles' => 'required|array|min:1',
            'articles.*.produit_id' => 'required|integer|exists:produits,id',
            'articles.*.quantite' => 'required|numeric|min:0.001',
            'note' => 'nullable|string|max:500',
        ]);

        $mode = $request->input('mode', 'direct');
        $versReserve = $request->boolean('vers_reserve', false);
        $user = Auth::user();

        if ($mode === 'demande') {
            $sourceBoutiqueId = (int) ($request->input('boutique_source_id') ?: 0);
            $destBoutiqueId = $currentBoutiqueId;
            if (!$sourceBoutiqueId) {
                return response()->json(['message' => 'Veuillez sélectionner l\'entrepôt / établissement source à solliciter.'], 422);
            }
        } else {
            $sourceBoutiqueId = $currentBoutiqueId;
            $destBoutiqueId = (int) ($request->input('boutique_dest_id') ?: 0);
            if (!$destBoutiqueId) {
                return response()->json(['message' => 'Veuillez sélectionner l\'établissement de destination.'], 422);
            }
        }

        if ($sourceBoutiqueId === $destBoutiqueId) {
            return response()->json(['message' => 'La source et la destination doivent être différentes.'], 422);
        }

        $allowedIds = $this->resolveGroupBoutiqueIds($currentBoutiqueId);
        if (!in_array($sourceBoutiqueId, $allowedIds, true) || !in_array($destBoutiqueId, $allowedIds, true)) {
            return response()->json(['message' => 'Les deux établissements doivent appartenir au même groupe.'], 422);
        }

        $sourceBoutique = Boutique::findOrFail($sourceBoutiqueId);
        $destBoutique = Boutique::findOrFail($destBoutiqueId);

        DB::beginTransaction();
        try {
            $numeroTransfert = self::generateReference();
            $totalArticles = count($request->articles);
            $totalQuantite = 0.0;
            $valeurTotale = 0.0;

            $statut = match ($mode) {
                'demande' => 'demande',
                'transit' => 'en_transit',
                default => 'valide',
            };

            $transfert = Transfert::create([
                'numero_transfert' => $numeroTransfert,
                'boutique_source_id' => $sourceBoutiqueId,
                'boutique_dest_id' => $destBoutiqueId,
                'user_id' => $user->id,
                'demande_par_user_id' => $mode === 'demande' ? $user->id : null,
                'valide_expedition_user_id' => in_array($mode, ['direct', 'transit'], true) ? $user->id : null,
                'recepteur_user_id' => $mode === 'direct' ? $user->id : null,
                'statut' => $statut,
                'type_flux' => $mode,
                'date_transfert' => now(),
                'date_expedition' => in_array($mode, ['direct', 'transit'], true) ? now() : null,
                'date_reception' => $mode === 'direct' ? now() : null,
                'note' => $request->note,
                'total_articles' => $totalArticles,
                'total_quantite' => 0,
                'valeur_totale' => 0,
                'compta_imputee' => false,
            ]);

            foreach ($request->articles as $art) {
                $produitId = (int) $art['produit_id'];
                $qte = round((float) $art['quantite'], 3);
                if ($qte <= 0) {
                    continue;
                }

                $produit = Produit::find($produitId);
                $nomProd = $produit ? $produit->nom : "Produit #$produitId";

                $stockSource = Stock::where('produit_id', $produitId)
                    ->where('boutique_id', $sourceBoutiqueId)
                    ->lockForUpdate()
                    ->first();

                if ($mode === 'demande') {
                    // Demande de réapprovisionnement : on enregistre le coût de référence sans déduire la source encore
                    $prixAchat = (float) ($stockSource?->prix_achat ?: ($produit?->prix_achat ?? 0));
                    $prixVente = (float) ($stockSource?->prix_vente ?: ($produit?->prix_detail ?? $produit?->prix_vente ?? 0));

                    TransfertDetail::create([
                        'transfert_id' => $transfert->id,
                        'produit_id' => $produitId,
                        'quantite' => $qte,
                        'quantite_recue' => null,
                        'quantite_ecart' => 0,
                        'prix_achat' => $prixAchat,
                        'prix_vente' => $prixVente,
                    ]);

                    $totalQuantite = round($totalQuantite + $qte, 3);
                    $valeurTotale += ($prixAchat * $qte);
                    continue;
                }

                // Vérifier la quantité disponible (physique - réservée) en mode direct ou transit
                $dispoSource = $stockSource ? $stockSource->quantite_disponible : 0.0;
                if (!$stockSource || ($dispoSource + 0.0005) < $qte) {
                    throw new \Exception("Stock disponible insuffisant pour '{$nomProd}' dans {$sourceBoutique->nom}. Disponible : {$dispoSource}, Demandé : {$qte}.");
                }

                $prixAchat = (float) ($stockSource->prix_achat ?: 0);
                $prixVente = (float) ($stockSource->prix_vente ?: 0);

                // Décrémentation de la source
                $stockSource->quantite = max(0, round((float) $stockSource->quantite - $qte, 3));
                if ((float) $stockSource->quantite_reserve > $stockSource->quantite) {
                    $stockSource->quantite_reserve = $stockSource->quantite;
                }
                $stockSource->save();

                Inventaire::create([
                    'produit_id' => $produitId,
                    'boutique_id' => $sourceBoutiqueId,
                    'user_id' => $user->id,
                    'quantite' => $qte,
                    'type' => 'transfert_sortant',
                    'prix_achat' => $prixAchat,
                    'prix_vente' => $prixVente,
                    'description' => "Transfert sortant vers {$destBoutique->nom} ({$numeroTransfert})",
                    'date' => now()->format('Y-m-d H:i:s'),
                ]);

                if ($mode === 'direct') {
                    $this->creditDestinationStock(
                        $produitId,
                        $destBoutiqueId,
                        $qte,
                        $prixAchat,
                        $prixVente,
                        $versReserve,
                        "Transfert entrant depuis {$sourceBoutique->nom} ({$numeroTransfert})",
                        $user->id
                    );
                }

                TransfertDetail::create([
                    'transfert_id' => $transfert->id,
                    'produit_id' => $produitId,
                    'quantite' => $qte,
                    'quantite_recue' => $mode === 'direct' ? $qte : null,
                    'quantite_ecart' => 0,
                    'prix_achat' => $prixAchat,
                    'prix_vente' => $prixVente,
                ]);

                $totalQuantite = round($totalQuantite + $qte, 3);
                $valeurTotale += ($prixAchat * $qte);
            }

            $transfert->total_quantite = $totalQuantite;
            $transfert->valeur_totale = round($valeurTotale, 2);

            $compta = app(ComptaService::class);
            if ($mode === 'transit') {
                $compta->enregistrerTransfertSortant($transfert);
                $transfert->compta_imputee = true;
            } elseif ($mode === 'direct') {
                $compta->enregistrerTransfertSortant($transfert);
                $compta->enregistrerTransfertEntrant($transfert, $transfert->valeur_totale, 0);
                $transfert->compta_imputee = true;
            }
            $transfert->save();

            DB::commit();
            BoutiqueCacheService::bump($sourceBoutiqueId, ['produits', 'dashboard']);
            BoutiqueCacheService::bump($destBoutiqueId, ['produits', 'dashboard']);

            $msg = match ($mode) {
                'demande' => "Demande de réapprovisionnement {$numeroTransfert} envoyée à {$sourceBoutique->nom}.",
                'transit' => "Expédition {$numeroTransfert} mise en transit vers {$destBoutique->nom}.",
                default => "Transfert inter-établissements {$numeroTransfert} exécuté avec succès.",
            };

            return response()->json([
                'message' => $msg,
                'transfert' => $transfert->load(self::TRANSFERT_RELATIONS),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Valide et expédie une demande de transfert ('demande' -> 'en_transit') depuis l'entrepôt source.
     */
    public function expedier(Request $request, $id)
    {
        $currentBoutiqueId = (int) $this->getBoutiqueId();
        $user = Auth::user();

        DB::beginTransaction();
        try {
            $transfert = Transfert::with(['details.produit', 'boutiqueSource', 'boutiqueDest'])
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($transfert->statut !== 'demande') {
                throw new \Exception("Seule une demande en attente peut être expédiée (statut actuel : {$transfert->statut}).");
            }

            $role = strtolower((string) $user->role);
            if ($transfert->boutique_source_id != $currentBoutiqueId && !in_array($role, ['admin', 'admin1'], true)) {
                throw new \Exception("Seul l'établissement source ({$transfert->boutiqueSource?->nom}) ou l'administrateur peut expédier cette demande.");
            }

            $valeurTotale = 0.0;
            foreach ($transfert->details as $detail) {
                $qte = round((float) $detail->quantite, 3);
                $nomProd = $detail->produit?->nom ?? ('Produit #' . $detail->produit_id);

                $stockSource = Stock::where('produit_id', $detail->produit_id)
                    ->where('boutique_id', $transfert->boutique_source_id)
                    ->lockForUpdate()
                    ->first();

                $dispo = $stockSource ? $stockSource->quantite_disponible : 0.0;
                if (!$stockSource || ($dispo + 0.0005) < $qte) {
                    throw new \Exception("Stock insuffisant en entrepôt pour '{$nomProd}' (disponible : {$dispo}, demandé : {$qte}).");
                }

                $prixAchat = (float) ($stockSource->prix_achat ?: $detail->prix_achat ?: 0);
                $prixVente = (float) ($stockSource->prix_vente ?: $detail->prix_vente ?: 0);
                $detail->prix_achat = $prixAchat;
                $detail->prix_vente = $prixVente;
                $detail->save();

                $stockSource->quantite = max(0, round((float) $stockSource->quantite - $qte, 3));
                if ((float) $stockSource->quantite_reserve > $stockSource->quantite) {
                    $stockSource->quantite_reserve = $stockSource->quantite;
                }
                $stockSource->save();

                Inventaire::create([
                    'produit_id' => $detail->produit_id,
                    'boutique_id' => $transfert->boutique_source_id,
                    'user_id' => $user->id,
                    'quantite' => $qte,
                    'type' => 'transfert_sortant',
                    'prix_achat' => $prixAchat,
                    'prix_vente' => $prixVente,
                    'description' => "Expédition vers {$transfert->boutiqueDest?->nom} ({$transfert->numero_transfert})",
                    'date' => now()->format('Y-m-d H:i:s'),
                ]);

                $valeurTotale += ($prixAchat * $qte);
            }

            $transfert->statut = 'en_transit';
            $transfert->date_expedition = now();
            $transfert->valide_expedition_user_id = $user->id;
            $transfert->valeur_totale = round($valeurTotale, 2);
            $transfert->compta_imputee = true;
            if ($request->filled('note')) {
                $transfert->note = trim(($transfert->note ? $transfert->note . "\n" : '') . $request->note);
            }
            $transfert->save();

            app(ComptaService::class)->enregistrerTransfertSortant($transfert);

            DB::commit();
            BoutiqueCacheService::bump((int) $transfert->boutique_source_id, ['produits', 'dashboard']);
            BoutiqueCacheService::bump((int) $transfert->boutique_dest_id, ['produits', 'dashboard']);

            return response()->json([
                'message' => "Transfert {$transfert->numero_transfert} expédié et mis en transit.",
                'transfert' => $transfert->fresh(self::TRANSFERT_RELATIONS),
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Réceptionne un transfert en transit ('en_transit' -> 'recu' ou 'recu_avec_ecart').
     */
    public function recevoir(Request $request, $id)
    {
        $currentBoutiqueId = (int) $this->getBoutiqueId();
        $user = Auth::user();

        $request->validate([
            'vers_reserve' => 'nullable|boolean',
            'motif_ecart' => 'nullable|string|max:500',
            'lignes' => 'nullable|array',
            'lignes.*.detail_id' => 'required_with:lignes|integer|exists:transfert_details,id',
            'lignes.*.quantite_recue' => 'required_with:lignes|numeric|min:0',
            'lignes.*.motif_ecart' => 'nullable|string|max:255',
        ]);

        DB::beginTransaction();
        try {
            $transfert = Transfert::with(['details.produit', 'boutiqueSource', 'boutiqueDest'])
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($transfert->statut !== 'en_transit') {
                throw new \Exception("Seul un transfert en transit peut être réceptionné (statut actuel : {$transfert->statut}).");
            }

            $role = strtolower((string) $user->role);
            if ($transfert->boutique_dest_id != $currentBoutiqueId && !in_array($role, ['admin', 'admin1'], true)) {
                throw new \Exception("Seul l'établissement destinataire ({$transfert->boutiqueDest?->nom}) ou l'administrateur peut valider la réception.");
            }

            $destBoutique = $transfert->boutiqueDest;
            $defaultReserve = $destBoutique && in_array($destBoutique->type_etablissement, ['hybride', 'entrepot'], true);
            $versReserve = $request->has('vers_reserve') ? $request->boolean('vers_reserve') : $defaultReserve;

            $lignesInput = collect($request->input('lignes', []))->keyBy('detail_id');
            $hasEcart = false;
            $valeurRecueTotale = 0.0;
            $valeurEcartTotale = 0.0;

            foreach ($transfert->details as $detail) {
                $qteExpediee = round((float) $detail->quantite, 3);
                $lineIn = $lignesInput->get($detail->id);
                $qteRecue = $lineIn !== null ? round((float) $lineIn['quantite_recue'], 3) : $qteExpediee;

                if ($qteRecue > ($qteExpediee + 0.0005)) {
                    $nomProd = $detail->produit?->nom ?? ('Produit #' . $detail->produit_id);
                    throw new \Exception("La quantité reçue ({$qteRecue}) ne peut pas dépasser la quantité expédiée ({$qteExpediee}) pour {$nomProd}.");
                }
                $qteRecue = min($qteRecue, $qteExpediee);
                $ecart = max(0, round($qteExpediee - $qteRecue, 3));
                if ($ecart > 0.0005) {
                    $hasEcart = true;
                }

                $detail->quantite_recue = $qteRecue;
                $detail->quantite_ecart = $ecart;
                $detail->motif_ecart = $lineIn['motif_ecart'] ?? null;
                $detail->save();

                $pa = (float) ($detail->prix_achat ?: 0);
                $pv = (float) ($detail->prix_vente ?: 0);
                $valeurRecueTotale += ($qteRecue * $pa);
                $valeurEcartTotale += ($ecart * $pa);

                $this->creditDestinationStock(
                    (int) $detail->produit_id,
                    (int) $transfert->boutique_dest_id,
                    $qteRecue,
                    $pa,
                    $pv,
                    $versReserve,
                    "Réception transfert {$transfert->numero_transfert} depuis {$transfert->boutiqueSource?->nom}" . ($ecart > 0 ? " (écart: {$ecart})" : ''),
                    $user->id
                );
            }

            $transfert->statut = $hasEcart ? 'recu_avec_ecart' : 'recu';
            $transfert->date_reception = now();
            $transfert->recepteur_user_id = $user->id;
            if ($request->filled('motif_ecart')) {
                $transfert->motif_ecart = $request->motif_ecart;
            }
            $transfert->compta_imputee = true;
            $transfert->save();

            app(ComptaService::class)->enregistrerTransfertEntrant(
                $transfert,
                round($valeurRecueTotale, 2),
                round($valeurEcartTotale, 2)
            );

            DB::commit();
            BoutiqueCacheService::bump((int) $transfert->boutique_source_id, ['produits', 'dashboard']);
            BoutiqueCacheService::bump((int) $transfert->boutique_dest_id, ['produits', 'dashboard']);

            return response()->json([
                'message' => $hasEcart
                    ? "Transfert {$transfert->numero_transfert} réceptionné avec écart(s) enregistré(s)."
                    : "Transfert {$transfert->numero_transfert} intégralement réceptionné en stock.",
                'transfert' => $transfert->fresh(self::TRANSFERT_RELATIONS),
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Annule un transfert 'demande' ou 'en_transit' et restitue le stock source le cas échéant.
     */
    public function annuler(Request $request, $id)
    {
        $user = Auth::user();

        DB::beginTransaction();
        try {
            $transfert = Transfert::with(['details', 'boutiqueSource'])
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($transfert->statut, ['demande', 'en_transit'], true)) {
                throw new \Exception("Impossible d'annuler un transfert déjà finalisé (statut : {$transfert->statut}).");
            }

            if ($transfert->statut === 'en_transit') {
                foreach ($transfert->details as $detail) {
                    $qte = round((float) $detail->quantite, 3);
                    if ($qte <= 0) {
                        continue;
                    }

                    $stockSource = Stock::where('produit_id', $detail->produit_id)
                        ->where('boutique_id', $transfert->boutique_source_id)
                        ->lockForUpdate()
                        ->first();

                    if ($stockSource) {
                        $stockSource->quantite = round((float) $stockSource->quantite + $qte, 3);
                        $stockSource->save();
                    }

                    Inventaire::create([
                        'produit_id' => $detail->produit_id,
                        'boutique_id' => $transfert->boutique_source_id,
                        'user_id' => $user->id,
                        'quantite' => $qte,
                        'type' => 'annulation_transfert',
                        'prix_achat' => (float) ($detail->prix_achat ?? 0),
                        'prix_vente' => (float) ($detail->prix_vente ?? 0),
                        'description' => "Annulation transfert en transit {$transfert->numero_transfert} (retour source)",
                        'date' => now()->format('Y-m-d H:i:s'),
                    ]);
                }

                if ($transfert->compta_imputee) {
                    app(ComptaService::class)->enregistrerAnnulationTransfertSortant($transfert);
                }
            }

            $transfert->statut = 'annule';
            if ($request->filled('motif')) {
                $transfert->motif_ecart = $request->motif;
            }
            $transfert->save();

            DB::commit();
            BoutiqueCacheService::bump((int) $transfert->boutique_source_id, ['produits', 'dashboard']);
            BoutiqueCacheService::bump((int) $transfert->boutique_dest_id, ['produits', 'dashboard']);

            return response()->json([
                'message' => "Transfert {$transfert->numero_transfert} annulé avec succès.",
                'transfert' => $transfert->fresh(self::TRANSFERT_RELATIONS),
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Liste des établissements du groupe accessibles pour les transferts, achats ou enlèvements.
     */
    public function getAccessibleBoutiques(Request $request)
    {
        $currentBoutiqueId = (int) $this->getBoutiqueId();
        $user = Auth::user();

        $groupIds = $currentBoutiqueId ? $this->resolveGroupBoutiqueIds($currentBoutiqueId) : [];

        $query = Boutique::where('is_active', true);
        if (!empty($groupIds)) {
            $query->whereIn('id', $groupIds);
        } elseif (!in_array(strtolower((string) $user->role), ['admin', 'admin1', 'comptable'], true)) {
            $creatorId = Boutique::find($currentBoutiqueId)?->user_id;
            if ($creatorId) {
                $query->where('user_id', $creatorId);
            }
        }

        if (!$request->boolean('include_self') && $currentBoutiqueId) {
            $query->where('id', '!=', $currentBoutiqueId);
        }

        $boutiques = $query->select('id', 'nom', 'adresse', 'telephone', 'type_etablissement', 'parent_id')
            ->orderByRaw("CASE type_etablissement WHEN 'entrepot' THEN 0 WHEN 'hybride' THEN 1 ELSE 2 END")
            ->orderBy('nom')
            ->get();

        return response()->json($boutiques, 200);
    }

    /**
     * Valorisation intégrale du stock de l'établissement actif.
     */
    public function stockValuation()
    {
        $boutiqueId = $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $payload = BoutiqueCacheService::remember(
            $boutiqueId,
            'produits',
            'stock_valuation',
            30,
            function () use ($boutiqueId) {
                $hasReservee = \Illuminate\Support\Facades\Schema::hasColumn('stocks', 'quantite_reservee');
                $resCol = $hasReservee ? 'COALESCE(stocks.quantite_reservee, 0)' : '0';
                $dispoExpr = "CASE WHEN (COALESCE(stocks.quantite, 0) - {$resCol}) > 0 THEN (COALESCE(stocks.quantite, 0) - {$resCol}) ELSE 0 END";

                // 1. Agrégat global en SQL pur (O(N) côté DB, 1 ligne en PHP)
                $agg = DB::table('stocks')
                    ->join('produits', 'produits.id', '=', 'stocks.produit_id')
                    ->whereNull('produits.deleted_at')
                    ->where('stocks.boutique_id', $boutiqueId)
                    ->selectRaw("
                        COUNT(*) as total_articles_distincts,
                        COALESCE(SUM(stocks.quantite), 0) as total_quantite_physique,
                        COALESCE(SUM({$resCol}), 0) as total_quantite_reservee,
                        COALESCE(SUM(stocks.quantite * COALESCE(stocks.prix_achat, 0)), 0) as total_valeur_achat,
                        COALESCE(SUM(stocks.quantite * COALESCE(stocks.prix_vente, 0)), 0) as total_valeur_vente,
                        SUM(CASE WHEN ({$dispoExpr}) <= 0 THEN 1 ELSE 0 END) as articles_en_rupture,
                        SUM(CASE WHEN ({$dispoExpr}) > 0 AND ({$dispoExpr}) <= COALESCE(stocks.seuil_alerte, 5) THEN 1 ELSE 0 END) as articles_stock_faible
                    ")
                    ->first();

                $totalArticlesDistincts = (int) ($agg->total_articles_distincts ?? 0);
                $totalQuantitePhysique = round((float) ($agg->total_quantite_physique ?? 0), 3);
                $totalQuantiteReservee = round((float) ($agg->total_quantite_reservee ?? 0), 3);
                $totalValeurAchat = (float) ($agg->total_valeur_achat ?? 0);
                $totalValeurVente = (float) ($agg->total_valeur_vente ?? 0);
                $articlesEnRupture = (int) ($agg->articles_en_rupture ?? 0);
                $articlesStockFaible = (int) ($agg->articles_stock_faible ?? 0);

                // 2. Ventilation par catégorie en SQL GROUP BY
                $categoriesRows = DB::table('stocks')
                    ->join('produits', 'produits.id', '=', 'stocks.produit_id')
                    ->leftJoin('categories', 'categories.id', '=', 'produits.categorie_id')
                    ->whereNull('produits.deleted_at')
                    ->where('stocks.boutique_id', $boutiqueId)
                    ->selectRaw("
                        COALESCE(categories.nom, 'Non catégorisé') as nom,
                        COUNT(*) as articles_count,
                        COALESCE(SUM(stocks.quantite), 0) as quantite_totale,
                        COALESCE(SUM(stocks.quantite * COALESCE(stocks.prix_achat, 0)), 0) as valeur_achat,
                        COALESCE(SUM(stocks.quantite * COALESCE(stocks.prix_vente, 0)), 0) as valeur_vente
                    ")
                    ->groupBy('categories.id', 'categories.nom')
                    ->orderByDesc('valeur_vente')
                    ->get();

                $categories = $categoriesRows->map(fn ($r) => [
                    'nom' => $r->nom,
                    'articles_count' => (int) $r->articles_count,
                    'quantite_totale' => round((float) $r->quantite_totale, 3),
                    'valeur_achat' => round((float) $r->valeur_achat, 2),
                    'valeur_vente' => round((float) $r->valeur_vente, 2),
                ])->values()->all();

                // 3. Top 50 alertes rupture / stock faible
                $alertRows = DB::table('stocks')
                    ->join('produits', 'produits.id', '=', 'stocks.produit_id')
                    ->leftJoin('categories', 'categories.id', '=', 'produits.categorie_id')
                    ->whereNull('produits.deleted_at')
                    ->where('stocks.boutique_id', $boutiqueId)
                    ->whereRaw("({$dispoExpr}) <= COALESCE(stocks.seuil_alerte, 5)")
                    ->selectRaw("
                        stocks.produit_id as id,
                        produits.nom,
                        produits.reference,
                        COALESCE(categories.nom, 'Non catégorisé') as categorie,
                        stocks.quantite,
                        {$resCol} as quantite_reservee,
                        {$dispoExpr} as quantite_disponible,
                        COALESCE(stocks.seuil_alerte, 5) as seuil_alerte,
                        stocks.emplacement
                    ")
                    ->orderByRaw("({$dispoExpr}) ASC")
                    ->limit(50)
                    ->get();

                $alertesProduits = $alertRows->map(function ($a) {
                    $dispo = round((float) $a->quantite_disponible, 3);
                    return [
                        'id' => (int) $a->id,
                        'nom' => $a->nom ?? ('Produit #' . $a->id),
                        'reference' => $a->reference,
                        'categorie' => $a->categorie,
                        'quantite' => round((float) $a->quantite, 3),
                        'quantite_disponible' => $dispo,
                        'quantite_reservee' => round((float) $a->quantite_reservee, 3),
                        'seuil_alerte' => round((float) $a->seuil_alerte, 3),
                        'emplacement' => $a->emplacement,
                        'statut' => $dispo <= 0 ? 'rupture' : 'faible',
                    ];
                })->values()->all();

                $margeBruteTotale = $totalValeurVente - $totalValeurAchat;
                $tauxMargeMoyen = $totalValeurAchat > 0 ? round(($margeBruteTotale / $totalValeurAchat) * 100, 1) : 0;

                return [
                    'total_articles_distincts' => $totalArticlesDistincts,
                    'total_quantite_physique' => $totalQuantitePhysique,
                    'total_quantite_reservee' => $totalQuantiteReservee,
                    'total_quantite_disponible' => max(0, round($totalQuantitePhysique - $totalQuantiteReservee, 3)),
                    'total_valeur_achat' => round($totalValeurAchat, 2),
                    'total_valeur_vente' => round($totalValeurVente, 2),
                    'marge_brute_potentielle' => round($margeBruteTotale, 2),
                    'taux_marge_moyen' => $tauxMargeMoyen,
                    'articles_en_rupture' => $articlesEnRupture,
                    'articles_stock_faible' => $articlesStockFaible,
                    'alertes_produits' => $alertesProduits,
                    'categories' => $categories,
                ];
            }
        );

        return response()->json($payload, 200);
    }

    /**
     * Régularisation d'inventaire physique & gestion des écarts de stock.
     */
    public function stockAdjustment(Request $request)
    {
        /** @var \App\Models\User|null $authUser */
        $authUser = Auth::user();
        if (!$authUser || !$authUser->canManageReappro()) {
            return response()->json([
                'error' => "Accès refusé. L'ajustement manuel du stock est strictement réservé à l'administrateur.",
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $request->validate([
            'produit_id' => 'required|exists:produits,id',
            'quantite_physique' => 'required|numeric|min:0',
            'motif' => 'required|string|max:100',
            'note' => 'nullable|string|max:500',
            'seuil_alerte' => 'nullable|numeric|min:0',
            'seuil_rayon' => 'nullable|numeric|min:0',
            'emplacement' => 'nullable|string|max:120',
            'zone_stockage' => 'nullable|string|max:60',
        ]);

        $produitId = (int) $request->produit_id;
        $qtePhysique = round((float) $request->quantite_physique, 3);
        $motif = $request->motif;
        $user = Auth::user();

        DB::beginTransaction();
        try {
            $stock = Stock::where('produit_id', $produitId)
                ->where('boutique_id', $boutiqueId)
                ->lockForUpdate()
                ->first();

            $produit = Produit::findOrFail($produitId);

            if (!$stock) {
                $stock = Stock::create([
                    'produit_id' => $produitId,
                    'boutique_id' => $boutiqueId,
                    'quantite' => 0,
                    'seuil_alerte' => $request->filled('seuil_alerte') ? round((float) $request->seuil_alerte, 3) : 5,
                    'seuil_rayon' => $request->filled('seuil_rayon') ? round((float) $request->seuil_rayon, 3) : 0,
                    'emplacement' => $request->input('emplacement'),
                    'zone_stockage' => $request->input('zone_stockage'),
                    'prix_achat' => $produit->prix_master ?: 0,
                    'prix_vente' => $produit->prix_detail ?: 0,
                ]);
            } else {
                $metaDirty = false;
                if ($request->filled('seuil_alerte')) {
                    $stock->seuil_alerte = round((float) $request->seuil_alerte, 3);
                    $metaDirty = true;
                }
                if ($request->filled('seuil_rayon')) {
                    $stock->seuil_rayon = round((float) $request->seuil_rayon, 3);
                    $metaDirty = true;
                }
                if ($request->has('emplacement')) {
                    $stock->emplacement = $request->emplacement;
                    $metaDirty = true;
                }
                if ($request->has('zone_stockage')) {
                    $stock->zone_stockage = $request->zone_stockage;
                    $metaDirty = true;
                }
                if ($metaDirty) {
                    $stock->save();
                }
            }

            $qteTheorique = round((float) $stock->quantite, 3);
            $ecart = round($qtePhysique - $qteTheorique, 3);

            if (abs($ecart) < 0.0005) {
                DB::commit();
                BoutiqueCacheService::bump($boutiqueId, ['produits', 'dashboard']);
                return response()->json([
                    'message' => 'Paramètres de stock enregistrés (aucun écart de quantité).',
                    'nouveau_stock' => $qteTheorique,
                    'seuil_alerte' => (float) ($stock->seuil_alerte ?? 5),
                    'seuil_rayon' => (float) ($stock->seuil_rayon ?? 0),
                    'emplacement' => $stock->emplacement,
                    'zone_stockage' => $stock->zone_stockage,
                ], 200);
            }

            $stock->quantite = $qtePhysique;
            if ((float) $stock->quantite_reserve > $stock->quantite) {
                $stock->quantite_reserve = $stock->quantite;
            }
            $stock->save();

            $typeMouvement = $ecart > 0 ? 'ajustement_positif' : 'ajustement_negatif';
            $signe = $ecart > 0 ? "+$ecart" : "$ecart";

            Inventaire::create([
                'produit_id' => $produitId,
                'boutique_id' => $boutiqueId,
                'user_id' => $user->id,
                'quantite' => abs($ecart),
                'type' => $typeMouvement,
                'prix_achat' => $stock->prix_achat,
                'prix_vente' => $stock->prix_vente,
                'description' => "Inventaire Physique : $motif (Écart : $signe) " . ($request->note ? "— " . $request->note : ""),
                'date' => now()->format('Y-m-d'),
            ]);

            $montantAjustement = abs($ecart) * (float) ($stock->prix_achat ?? 0);
            if ($montantAjustement > 0) {
                $sens = $ecart < 0 ? 'perte' : 'surplus';
                app(ComptaService::class)->enregistrerAjustementStock(
                    $boutiqueId,
                    "Ajustement inventaire {$produit->nom} ({$motif})",
                    $montantAjustement,
                    $sens,
                    $user->id
                );
            }

            DB::commit();
            BoutiqueCacheService::bump($boutiqueId, ['produits', 'dashboard']);

            return response()->json([
                'message' => 'Stock régularisé avec succès !',
                'produit' => $produit->nom,
                'stock_theorique' => $qteTheorique,
                'stock_physique' => $qtePhysique,
                'ecart' => $ecart,
                'motif' => $motif,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Cockpit opérationnel Entrepôt & Magasin Hybride :
     * bons d'enlèvement à sortir, demandes de réapprovisionnement, transits et zone Réserve <-> Rayon.
     */
    public function warehouseCockpit(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Établissement non identifié'], 400);
        }

        $etab = Boutique::findOrFail($boutiqueId);

        $bonsEnAttente = BonEnlevement::with([
            'boutiqueEmettrice:id,nom',
            'client:id,nom,telephone',
            'details.produit:id,nom,reference,unite_base',
        ])
            ->where('entrepot_id', $boutiqueId)
            ->whereIn('statut', ['en_attente', 'partiel'])
            ->orderBy('date_emission')
            ->limit(25)
            ->get();

        $demandesReappro = Transfert::with(self::TRANSFERT_RELATIONS)
            ->where('boutique_source_id', $boutiqueId)
            ->where('statut', 'demande')
            ->orderByDesc('date_transfert')
            ->limit(25)
            ->get();

        $transfertsEnTransit = Transfert::with(self::TRANSFERT_RELATIONS)
            ->where('statut', 'en_transit')
            ->where(function ($q) use ($boutiqueId) {
                $q->where('boutique_source_id', $boutiqueId)
                  ->orWhere('boutique_dest_id', $boutiqueId);
            })
            ->orderByDesc('date_expedition')
            ->limit(25)
            ->get()
            ->map(function ($t) use ($boutiqueId) {
                $t->direction = $t->boutique_source_id == $boutiqueId ? 'sortant' : 'entrant';
                return $t;
            });

        $receptionsAttenteCount = CommandeAchat::where('statut', 'en_commande')
            ->where(function ($q) use ($boutiqueId) {
                $q->where('entrepot_destination_id', $boutiqueId)
                  ->orWhere(function ($q2) use ($boutiqueId) {
                      $q2->whereNull('entrepot_destination_id')->where('boutique_id', $boutiqueId);
                  });
            })
            ->count();

        $stocks = Stock::with('produit:id,nom,reference,unite_base')
            ->where('boutique_id', $boutiqueId)
            ->get();

        $alertesRayon = [];
        $produitsEnRupture = 0;
        $totalStockPhysique = 0.0;
        $totalQuantiteReservee = 0.0;
        $totalQuantiteZoneReserve = 0.0;

        foreach ($stocks as $s) {
            $physique = round((float) $s->quantite, 3);
            $reservee = round((float) ($s->quantite_reservee ?? 0), 3);
            $zoneReserve = round((float) ($s->quantite_reserve ?? 0), 3);
            $rayon = max(0, round($physique - $zoneReserve, 3));
            $seuilRayon = round((float) ($s->seuil_rayon ?? 0), 3);

            $totalStockPhysique = round($totalStockPhysique + $physique, 3);
            $totalQuantiteReservee = round($totalQuantiteReservee + $reservee, 3);
            $totalQuantiteZoneReserve = round($totalQuantiteZoneReserve + $zoneReserve, 3);

            if ($s->quantite_disponible <= 0) {
                $produitsEnRupture++;
            }

            $needRayonRestock = $zoneReserve > 0 && ($rayon <= $seuilRayon || $rayon <= 3);
            if ($zoneReserve > 0 || $seuilRayon > 0) {
                $alertesRayon[] = [
                    'produit_id' => $s->produit_id,
                    'nom' => $s->produit?->nom ?? ('Produit #' . $s->produit_id),
                    'reference' => $s->produit?->reference,
                    'unite_base' => $s->produit?->unite_base ?: 'u',
                    'quantite_totale' => $physique,
                    'quantite_rayon' => $rayon,
                    'quantite_reserve' => $zoneReserve,
                    'quantite_reservee' => $reservee,
                    'seuil_rayon' => $seuilRayon,
                    'emplacement' => $s->emplacement,
                    'zone_stockage' => $s->zone_stockage,
                    'besoin_reappro_rayon' => $needRayonRestock,
                ];
            }
        }

        usort($alertesRayon, fn ($a, $b) => ($b['besoin_reappro_rayon'] <=> $a['besoin_reappro_rayon']) ?: ($b['quantite_reserve'] <=> $a['quantite_reserve']));

        return response()->json([
            'etablissement' => [
                'id' => $etab->id,
                'nom' => $etab->nom,
                'type_etablissement' => $etab->type_etablissement ?? 'boutique',
                'adresse' => $etab->adresse,
            ],
            'kpis' => [
                'bons_a_preparer' => $bonsEnAttente->count(),
                'demandes_a_expedier' => $demandesReappro->count(),
                'transferts_en_transit_entrants' => $transfertsEnTransit->where('direction', 'entrant')->count(),
                'transferts_en_transit_sortants' => $transfertsEnTransit->where('direction', 'sortant')->count(),
                'receptions_fournisseurs_attente' => $receptionsAttenteCount,
                'alertes_rayon_bas' => collect($alertesRayon)->where('besoin_reappro_rayon', true)->count(),
                'produits_en_rupture' => $produitsEnRupture,
                'total_stock_physique' => $totalStockPhysique,
                'total_quantite_reservee' => $totalQuantiteReservee,
                'total_zone_reserve' => $totalQuantiteZoneReserve,
            ],
            'bons_en_attente' => $bonsEnAttente,
            'demandes_reappro' => $demandesReappro,
            'transferts_en_transit' => $transfertsEnTransit->values(),
            'zones_hybride' => array_slice($alertesRayon, 0, 80),
        ], 200);
    }

    /**
     * Déplace du stock en interne entre la Réserve (Gros/Arrière) et le Rayon (Comptoir) sur un magasin hybride.
     */
    public function deplacerStockHybride(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Établissement non identifié'], 400);
        }

        $request->validate([
            'produit_id' => 'required|integer|exists:produits,id',
            'quantite' => 'required|numeric|min:0.001',
            'sens' => 'required|in:reserve_vers_rayon,rayon_vers_reserve',
            'note' => 'nullable|string|max:255',
        ]);

        $produitId = (int) $request->produit_id;
        $qte = round((float) $request->quantite, 3);
        $sens = $request->sens;
        $user = Auth::user();

        DB::beginTransaction();
        try {
            $stock = Stock::where('produit_id', $produitId)
                ->where('boutique_id', $boutiqueId)
                ->lockForUpdate()
                ->firstOrFail();

            $physique = round((float) $stock->quantite, 3);
            $reserveActuelle = round((float) ($stock->quantite_reserve ?? 0), 3);
            $rayonActuel = max(0, round($physique - $reserveActuelle, 3));

            if ($sens === 'reserve_vers_rayon') {
                if (($reserveActuelle + 0.0005) < $qte) {
                    throw new \Exception("Stock en zone Réserve insuffisant (disponible en réserve : {$reserveActuelle}).");
                }
                $stock->quantite_reserve = max(0, round($reserveActuelle - $qte, 3));
                $desc = "Transfert interne Hybride : Réserve -> Rayon ({$qte})";
            } else {
                if (($rayonActuel + 0.0005) < $qte) {
                    throw new \Exception("Stock en Rayon insuffisant (disponible en rayon : {$rayonActuel}).");
                }
                $stock->quantite_reserve = min($physique, round($reserveActuelle + $qte, 3));
                $desc = "Transfert interne Hybride : Rayon -> Réserve ({$qte})";
            }

            if ($request->filled('note')) {
                $desc .= ' — ' . $request->note;
            }
            $stock->save();

            Inventaire::create([
                'produit_id' => $produitId,
                'boutique_id' => $boutiqueId,
                'user_id' => $user->id,
                'quantite' => $qte,
                'type' => 'transfert_interne_hybride',
                'prix_achat' => (float) ($stock->prix_achat ?? 0),
                'prix_vente' => (float) ($stock->prix_vente ?? 0),
                'description' => $desc,
                'date' => now()->format('Y-m-d H:i:s'),
            ]);

            DB::commit();
            BoutiqueCacheService::bump($boutiqueId, ['produits', 'dashboard']);

            return response()->json([
                'message' => 'Mouvement interne Réserve / Rayon enregistré avec succès.',
                'quantite_totale' => (float) $stock->quantite,
                'quantite_reserve' => (float) $stock->quantite_reserve,
                'quantite_rayon' => $stock->quantite_rayon,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Matrice de Stock Consolidé sur tous les établissements du groupe (Boutiques, Entrepôts, Hybrides).
     */
    public function groupStockMatrix(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Établissement non identifié'], 400);
        }

        $user = Auth::user();
        $canViewCost = in_array(strtolower((string) $user->role), ['admin', 'admin1', 'super_admin', 'comptable'], true);

        $groupIds = $this->resolveGroupBoutiqueIds($boutiqueId);
        $etablissements = Boutique::whereIn('id', $groupIds)
            ->where('is_active', true)
            ->select('id', 'nom', 'type_etablissement')
            ->orderByRaw("CASE type_etablissement WHEN 'entrepot' THEN 0 WHEN 'hybride' THEN 1 ELSE 2 END")
            ->orderBy('nom')
            ->get();

        $etabIds = $etablissements->pluck('id')->all();

        $stocksQuery = Stock::with(['produit.categorie:id,nom'])
            ->whereIn('boutique_id', $etabIds)
            ->whereHas('produit');

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $stocksQuery->whereHas('produit', function ($q) use ($s) {
                $q->where('nom', 'like', "%{$s}%")
                  ->orWhere('reference', 'like', "%{$s}%")
                  ->orWhere('code_barre', 'like', "%{$s}%");
            });
        }

        $allStocks = $stocksQuery->get();

        // Stock en transit par produit & boutique de destination
        $transitByProductDest = [];
        $transits = Transfert::with('details')
            ->where('statut', 'en_transit')
            ->whereIn('boutique_dest_id', $etabIds)
            ->get();
        foreach ($transits as $tr) {
            foreach ($tr->details as $d) {
                $pId = (int) $d->produit_id;
                $destId = (int) $tr->boutique_dest_id;
                $transitByProductDest[$pId][$destId] = round(($transitByProductDest[$pId][$destId] ?? 0) + (float) $d->quantite, 3);
            }
        }

        $onlyAlert = $request->boolean('only_alert', false);
        $byProduct = [];

        foreach ($allStocks as $st) {
            $p = $st->produit;
            if (!$p) {
                continue;
            }
            $pId = (int) $p->id;
            if (!isset($byProduct[$pId])) {
                $byProduct[$pId] = [
                    'produit_id' => $pId,
                    'nom' => $p->nom,
                    'reference' => $p->reference,
                    'categorie' => $p->categorie?->nom ?: 'Non classé',
                    'unite_base' => $p->unite_base ?: 'u',
                    'total_physique' => 0.0,
                    'total_disponible' => 0.0,
                    'total_reservee' => 0.0,
                    'total_en_transit' => 0.0,
                    'valeur_totale_achat' => $canViewCost ? 0.0 : null,
                    'has_alert' => false,
                    'depots' => [],
                ];
            }

            $qte = round((float) $st->quantite, 3);
            $reservee = round((float) ($st->quantite_reservee ?? 0), 3);
            $zoneReserve = round((float) ($st->quantite_reserve ?? 0), 3);
            $dispo = max(0, round($qte - $reservee, 3));
            $rayon = max(0, round($qte - $zoneReserve, 3));
            $transit = round((float) ($transitByProductDest[$pId][$st->boutique_id] ?? 0), 3);
            $seuil = round((float) ($st->seuil_alerte ?? 5), 3);

            $byProduct[$pId]['depots'][$st->boutique_id] = [
                'quantite' => $qte,
                'quantite_disponible' => $dispo,
                'quantite_reservee' => $reservee,
                'quantite_reserve' => $zoneReserve,
                'quantite_rayon' => $rayon,
                'en_transit' => $transit,
                'seuil_alerte' => $seuil,
                'emplacement' => $st->emplacement,
            ];

            $byProduct[$pId]['total_physique'] = round($byProduct[$pId]['total_physique'] + $qte, 3);
            $byProduct[$pId]['total_disponible'] = round($byProduct[$pId]['total_disponible'] + $dispo, 3);
            $byProduct[$pId]['total_reservee'] = round($byProduct[$pId]['total_reservee'] + $reservee, 3);
            $byProduct[$pId]['total_en_transit'] = round($byProduct[$pId]['total_en_transit'] + $transit, 3);
            if ($canViewCost) {
                $byProduct[$pId]['valeur_totale_achat'] = round($byProduct[$pId]['valeur_totale_achat'] + ($qte * (float) ($st->prix_achat ?? 0)), 2);
            }
            if ($dispo <= $seuil) {
                $byProduct[$pId]['has_alert'] = true;
            }
        }

        $rows = array_values($byProduct);
        if ($onlyAlert) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['has_alert']));
        }
        usort($rows, fn ($a, $b) => strcmp((string) $a['nom'], (string) $b['nom']));

        return response()->json([
            'etablissements' => $etablissements,
            'can_view_cost' => $canViewCost,
            'produits' => $rows,
        ], 200);
    }

    /**
     * Retourne la disponibilité d'un produit sur tous les établissements/entrepôts du groupe.
     */
    public function productMultiDepotStock(Request $request, $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $groupIds = $boutiqueId ? $this->resolveGroupBoutiqueIds($boutiqueId) : [];

        $etabs = Boutique::whereIn('id', $groupIds)
            ->where('is_active', true)
            ->select('id', 'nom', 'type_etablissement')
            ->orderByRaw("CASE type_etablissement WHEN 'entrepot' THEN 0 WHEN 'hybride' THEN 1 ELSE 2 END")
            ->orderBy('nom')
            ->get();

        $stocks = Stock::where('produit_id', (int) $id)
            ->whereIn('boutique_id', $groupIds)
            ->get()
            ->keyBy('boutique_id');

        $result = $etabs->map(function ($b) use ($stocks) {
            $st = $stocks->get($b->id);
            return [
                'boutique_id' => $b->id,
                'nom' => $b->nom,
                'type_etablissement' => $b->type_etablissement ?? 'boutique',
                'quantite' => $st ? (float) $st->quantite : 0.0,
                'quantite_reservee' => $st ? (float) ($st->quantite_reservee ?? 0) : 0.0,
                'quantite_disponible' => $st ? $st->quantite_disponible : 0.0,
                'quantite_reserve' => $st ? (float) ($st->quantite_reserve ?? 0) : 0.0,
                'quantite_rayon' => $st ? $st->quantite_rayon : 0.0,
                'emplacement' => $st?->emplacement,
                'prix_vente' => $st ? (float) ($st->prix_vente ?? 0) : 0.0,
            ];
        })->values();

        return response()->json($result, 200);
    }
}
