<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\DetailVente;
use App\Models\Facture;
use App\Models\FactureVente;
use App\Models\Inventaire;
use App\Models\Personnel;
use App\Models\Produit;
use App\Models\Stock;
use App\Models\SuiviLivraison;
use App\Models\SuiviLivraisonLigne;
use App\Models\User;
use App\Models\Vente;
use App\Services\AuditLogService;
use App\Services\BoutiqueCacheService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PersonnelController extends Controller
{
    public const FONCTIONS = [
        'vendeur',
        'livreur',
        'vendeur_livreur',
        'caissier',
        'magasinier',
        'autre',
    ];

    public const FONCTION_LABELS = [
        'vendeur' => 'Vendeur',
        'livreur' => 'Livreur',
        'vendeur_livreur' => 'Vendeur & Livreur',
        'caissier' => 'Caissier',
        'magasinier' => 'Magasinier',
        'autre' => 'Autre',
    ];

    /**
     * Liste du personnel de la boutique active.
     */
    public function index(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique active introuvable.'], 422);
        }

        $query = Personnel::with('user:id,name,email,role')
            ->where('boutique_id', $boutiqueId);

        if ($request->filled('fonction')) {
            $fonction = trim((string) $request->input('fonction'));
            if ($fonction === 'vendeur_all') {
                $query->whereIn('fonction', ['vendeur', 'vendeur_livreur', 'caissier']);
            } elseif ($fonction === 'livreur_all') {
                $query->whereIn('fonction', ['livreur', 'vendeur_livreur']);
            } else {
                $query->where('fonction', $fonction);
            }
        }

        if ($request->has('actif') && $request->input('actif') !== '' && $request->input('actif') !== null) {
            $actif = filter_var($request->input('actif'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($actif !== null) {
                $query->where('actif', $actif);
            }
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('nom', 'like', "%{$term}%")
                    ->orWhere('telephone', 'like', "%{$term}%")
                    ->orWhere('poste_libelle', 'like', "%{$term}%");
            });
        }

        $personnels = $query->orderByDesc('actif')->orderBy('nom')->get();

        return response()->json($personnels, 200);
    }

    /**
     * Enregistrer un nouveau membre du personnel.
     */
    public function store(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique active introuvable.'], 422);
        }

        $data = $request->validate([
            'nom' => 'required|string|max:160',
            'telephone' => 'nullable|string|max:40',
            'fonction' => ['required', Rule::in(self::FONCTIONS)],
            'poste_libelle' => 'nullable|string|max:100',
            'taux_commission' => 'nullable|numeric|min:0|max:100',
            'salaire_base' => 'nullable|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
            'actif' => 'nullable|boolean',
            'notes' => 'nullable|string|max:2000',
        ]);

        if (!empty($data['user_id'])) {
            $linkedUser = User::where('id', $data['user_id'])
                ->where(function ($q) use ($boutiqueId) {
                    $q->where('boutique_id', $boutiqueId)->orWhereNull('boutique_id');
                })
                ->first();
            if (!$linkedUser) {
                return response()->json(['message' => 'Le compte utilisateur sélectionné n’appartient pas à cette boutique.'], 422);
            }
        }

        $personnel = Personnel::create([
            'boutique_id' => $boutiqueId,
            'user_id' => $data['user_id'] ?? null,
            'nom' => trim($data['nom']),
            'telephone' => isset($data['telephone']) ? trim((string) $data['telephone']) : null,
            'fonction' => $data['fonction'],
            'poste_libelle' => isset($data['poste_libelle']) ? trim((string) $data['poste_libelle']) : null,
            'taux_commission' => round((float) ($data['taux_commission'] ?? 0), 2),
            'salaire_base' => round((float) ($data['salaire_base'] ?? 0), 2),
            'actif' => array_key_exists('actif', $data) ? (bool) $data['actif'] : true,
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json($personnel->load('user:id,name,email,role'), 201);
    }

    /**
     * Mettre à jour un membre du personnel.
     */
    public function update(Request $request, int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $personnel = Personnel::where('boutique_id', $boutiqueId)->findOrFail($id);

        $data = $request->validate([
            'nom' => 'required|string|max:160',
            'telephone' => 'nullable|string|max:40',
            'fonction' => ['required', Rule::in(self::FONCTIONS)],
            'poste_libelle' => 'nullable|string|max:100',
            'taux_commission' => 'nullable|numeric|min:0|max:100',
            'salaire_base' => 'nullable|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
            'actif' => 'nullable|boolean',
            'notes' => 'nullable|string|max:2000',
        ]);

        if (!empty($data['user_id'])) {
            $linkedUser = User::where('id', $data['user_id'])
                ->where(function ($q) use ($boutiqueId) {
                    $q->where('boutique_id', $boutiqueId)->orWhereNull('boutique_id');
                })
                ->first();
            if (!$linkedUser) {
                return response()->json(['message' => 'Le compte utilisateur sélectionné n’appartient pas à cette boutique.'], 422);
            }
        }

        $personnel->update([
            'user_id' => $data['user_id'] ?? null,
            'nom' => trim($data['nom']),
            'telephone' => isset($data['telephone']) ? trim((string) $data['telephone']) : null,
            'fonction' => $data['fonction'],
            'poste_libelle' => isset($data['poste_libelle']) ? trim((string) $data['poste_libelle']) : null,
            'taux_commission' => round((float) ($data['taux_commission'] ?? 0), 2),
            'salaire_base' => round((float) ($data['salaire_base'] ?? 0), 2),
            'actif' => array_key_exists('actif', $data) ? (bool) $data['actif'] : $personnel->actif,
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json($personnel->load('user:id,name,email,role'), 200);
    }

    /**
     * Activer / désactiver un membre du personnel.
     */
    public function toggleStatus(int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $personnel = Personnel::where('boutique_id', $boutiqueId)->findOrFail($id);
        $personnel->actif = !$personnel->actif;
        $personnel->save();

        return response()->json($personnel->load('user:id,name,email,role'), 200);
    }

    /**
     * Supprimer un membre du personnel (conserve les snapshots nom sur les feuilles de suivi).
     */
    public function destroy(int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $personnel = Personnel::where('boutique_id', $boutiqueId)->findOrFail($id);
        $personnel->delete();

        return response()->json(['message' => 'Membre du personnel supprimé.'], 200);
    }

    /**
     * Liste des feuilles « Tableau de suivi des articles et livraisons ».
     */
    public function suiviIndex(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $query = SuiviLivraison::with([
                'lignes.vendeur:id,nom,fonction',
                'lignes.livreur:id,nom,fonction',
                'user:id,name',
                'vente:id,statut,montant_total,date_vente,type_paiement',
            ])
            ->where('boutique_id', $boutiqueId);

        if ($request->filled('start_date') && preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $request->input('start_date'))) {
            $query->whereDate('date_suivi', '>=', substr((string) $request->input('start_date'), 0, 10));
        }

        if ($request->filled('end_date') && preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $request->input('end_date'))) {
            $query->whereDate('date_suivi', '<=', substr((string) $request->input('end_date'), 0, 10));
        }

        if ($request->filled('vendeur_id')) {
            $vendeurId = (int) $request->input('vendeur_id');
            $query->whereHas('lignes', fn ($q) => $q->where('vendeur_id', $vendeurId));
        }

        if ($request->filled('livreur_id')) {
            $livreurId = (int) $request->input('livreur_id');
            $query->whereHas('lignes', fn ($q) => $q->where('livreur_id', $livreurId));
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('reference', 'like', "%{$term}%")
                    ->orWhere('observations', 'like', "%{$term}%")
                    ->orWhereHas('lignes', function ($lq) use ($term) {
                        $lq->where('libelle', 'like', "%{$term}%")
                            ->orWhere('vendeur_nom', 'like', "%{$term}%")
                            ->orWhere('livreur_nom', 'like', "%{$term}%");
                    });
            });
        }

        $items = $query->orderByDesc('date_suivi')->orderByDesc('id')->get();

        return response()->json($items, 200);
    }

    /**
     * Afficher une feuille de suivi complète.
     */
    public function suiviShow(int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $suivi = SuiviLivraison::with([
                'lignes.vendeur:id,nom,fonction',
                'lignes.livreur:id,nom,fonction',
                'user:id,name',
                'vente:id,statut,montant_total,date_vente,type_paiement',
            ])
            ->where('boutique_id', $boutiqueId)
            ->findOrFail($id);

        return response()->json($suivi, 200);
    }

    /**
     * Enregistrer une nouvelle feuille de suivi (AUCUN IMPACT SUR LE STOCK).
     */
    public function suiviStore(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique active introuvable.'], 422);
        }

        $data = $this->validateSuiviPayload($request);

        $suivi = DB::transaction(function () use ($boutiqueId, $data) {
            $year = Carbon::parse($data['date_suivi'])->format('Y');
            $lastRef = SuiviLivraison::where('boutique_id', $boutiqueId)
                ->whereYear('date_suivi', (int) $year)
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('reference');

            $nextSeq = 1;
            if ($lastRef && preg_match('/(\d+)$/', $lastRef, $m)) {
                $nextSeq = ((int) $m[1]) + 1;
            }
            $reference = sprintf('SL-%s-%05d', $year, $nextSeq);

            $suivi = SuiviLivraison::create([
                'boutique_id' => $boutiqueId,
                'user_id' => Auth::id(),
                'reference' => $reference,
                'date_suivi' => $data['date_suivi'],
                'observations' => $data['observations'] ?? null,
                'statut' => 'valide',
            ]);

            $this->syncSuiviLignes($suivi, $boutiqueId, $data['lignes']);

            return $suivi->fresh(['lignes.vendeur:id,nom,fonction', 'lignes.livreur:id,nom,fonction', 'user:id,name']);
        });

        return response()->json($suivi, 201);
    }

    /**
     * Modifier une feuille de suivi existante (AUCUN IMPACT SUR LE STOCK).
     */
    public function suiviUpdate(Request $request, int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $suivi = SuiviLivraison::with('vente:id,statut')->where('boutique_id', $boutiqueId)->findOrFail($id);
        if ($suivi->vente_id && $suivi->vente && !in_array($suivi->vente->statut, ['annulee', 'Credit annule'], true)) {
            return response()->json([
                'message' => "Cette feuille a déjà été convertie en vente (#{$suivi->vente_id}). Utilisez Retour Client / Annulation depuis l’Historique des Ventes pour modifier les quantités ou annuler afin de garder le stock, la comptabilité et les performances synchronisés.",
            ], 422);
        }
        $data = $this->validateSuiviPayload($request);

        $updated = DB::transaction(function () use ($suivi, $boutiqueId, $data) {
            $suivi->date_suivi = $data['date_suivi'];
            $suivi->observations = $data['observations'] ?? null;
            $suivi->save();

            $suivi->lignes()->delete();
            $this->syncSuiviLignes($suivi, $boutiqueId, $data['lignes']);

            return $suivi->fresh([
                'lignes.vendeur:id,nom,fonction',
                'lignes.livreur:id,nom,fonction',
                'user:id,name',
                'vente:id,statut,montant_total,date_vente,type_paiement',
            ]);
        });

        return response()->json($updated, 200);
    }

    /**
     * Supprimer une feuille de suivi (AUCUN IMPACT SUR LE STOCK).
     */
    public function suiviDestroy(int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $suivi = SuiviLivraison::with('vente:id,statut')->where('boutique_id', $boutiqueId)->findOrFail($id);
        if ($suivi->vente_id && $suivi->vente && !in_array($suivi->vente->statut, ['annulee', 'Credit annule'], true)) {
            return response()->json([
                'message' => "Cette feuille est liée à la vente active #{$suivi->vente_id}. Annulez la vente depuis l’Historique des Ventes pour restaurer le stock et les écritures.",
            ], 422);
        }
        $suivi->delete();

        return response()->json(['message' => 'Feuille de suivi supprimée.'], 200);
    }

    /**
     * Convertit directement une feuille « Tableau de suivi des articles et livraisons »
     * en une vraie vente (déduit le stock, crée la facture, enregistre SYSCOHADA).
     */
    public function convertSuiviToSale(Request $request, int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique active introuvable.'], 422);
        }

        $data = $request->validate([
            'client_id' => 'nullable|integer',
            'client_nom' => 'nullable|string|max:160',
            'client_telephone' => 'nullable|string|max:40',
            'type_paiement' => 'nullable|in:contant,comptant,credit',
            'moyen_paiement' => 'nullable|string|max:40',
            'montant_avance' => 'nullable|numeric|min:0',
            'date_vente' => 'nullable|date',
            'date_echeance' => 'nullable|date',
        ]);

        DB::beginTransaction();
        try {
            $suivi = SuiviLivraison::with(['lignes', 'vente:id,statut'])
                ->where('boutique_id', $boutiqueId)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($suivi->vente_id && $suivi->vente && !in_array($suivi->vente->statut, ['annulee', 'Credit annule'], true)) {
                DB::rollBack();
                return response()->json([
                    'message' => "Cette feuille a déjà été convertie en vente (#{$suivi->vente_id}).",
                    'vente_id' => $suivi->vente_id,
                ], 422);
            }

            $activeLines = $suivi->lignes->filter(fn ($l) => (float) $l->quantite_nette > 0)->values();
            if ($activeLines->isEmpty()) {
                DB::rollBack();
                return response()->json(['message' => 'Aucune ligne avec une quantité nette positive à convertir en vente.'], 422);
            }

            // Pré-charger les produits en stock dans la boutique pour associer par produit_id ou nom exact
            $stocksByProdId = Stock::where('boutique_id', $boutiqueId)->get()->keyBy('produit_id');
            $prodIdByNom = [];
            if ($stocksByProdId->isNotEmpty()) {
                Produit::whereIn('id', $stocksByProdId->keys())
                    ->get(['id', 'nom'])
                    ->each(function ($prod) use (&$prodIdByNom) {
                        $k = mb_strtolower(trim((string) $prod->nom), 'UTF-8');
                        if ($k !== '' && !isset($prodIdByNom[$k])) {
                            $prodIdByNom[$k] = (int) $prod->id;
                        }
                    });
            }

            // Résoudre produit_id et agréger les quantités requises par produit
            $resolvedLines = [];
            $requiredByProd = [];
            $montantTotal = 0.0;

            foreach ($activeLines as $l) {
                $qteNette = round((float) $l->quantite_nette, 3);
                $pu = round((float) $l->prix_unitaire, 2);
                $montantLigne = round($qteNette * $pu, 2);

                $prodId = null;
                if ($l->produit_id && $stocksByProdId->has((int) $l->produit_id)) {
                    $prodId = (int) $l->produit_id;
                } else {
                    $norm = mb_strtolower(trim((string) $l->libelle), 'UTF-8');
                    if ($norm !== '' && isset($prodIdByNom[$norm])) {
                        $prodId = $prodIdByNom[$norm];
                    }
                }

                if ($prodId) {
                    $requiredByProd[$prodId] = round(($requiredByProd[$prodId] ?? 0.0) + $qteNette, 3);
                }

                $resolvedLines[] = [
                    'ligne' => $l,
                    'produit_id' => $prodId,
                    'qte_nette' => $qteNette,
                    'prix_unitaire' => $pu,
                    'montant' => $montantLigne,
                ];
                $montantTotal += $montantLigne;
            }

            // Verrouiller et vérifier les stocks avant toute écriture
            $lockedStocks = [];
            foreach ($requiredByProd as $prodId => $neededQty) {
                $stock = Stock::where('boutique_id', $boutiqueId)
                    ->where('produit_id', $prodId)
                    ->lockForUpdate()
                    ->first();
                $pNom = Produit::where('id', $prodId)->value('nom') ?? "Produit #{$prodId}";
                $dispo = $stock ? (float) $stock->quantite : 0.0;
                if (!$stock || ($dispo + 0.0005) < $neededQty) {
                    throw new \Exception("Stock insuffisant pour « {$pNom} » (requis : {$neededQty}, disponible : {$dispo}).");
                }
                $lockedStocks[$prodId] = $stock;
            }

            // Résoudre le client (boutique active, ou création rapide, ou ANONYME)
            $clientId = null;
            if (!empty($data['client_id'])) {
                $client = Client::where('id', (int) $data['client_id'])
                    ->where(function ($q) use ($boutiqueId) {
                        $q->where('boutique_id', $boutiqueId)
                            ->orWhereRaw("UPPER(TRIM(COALESCE(nom, ''))) = 'ANONYME'");
                    })
                    ->first();
                if ($client) {
                    $clientId = (int) $client->id;
                }
            }
            if (!$clientId && !empty($data['client_nom'])) {
                $cNom = strtoupper(trim((string) $data['client_nom']));
                $cTel = !empty($data['client_telephone']) ? trim((string) $data['client_telephone']) : null;
                $existingClient = Client::where('boutique_id', $boutiqueId)
                    ->whereRaw('UPPER(TRIM(nom)) = ?', [$cNom])
                    ->first();
                if (!$existingClient && $cTel) {
                    $existingClient = Client::where('boutique_id', $boutiqueId)
                        ->where('telephone', $cTel)
                        ->first();
                }
                $clientId = $existingClient
                    ? (int) $existingClient->id
                    : (int) Client::create([
                        'boutique_id' => $boutiqueId,
                        'nom' => $cNom,
                        'telephone' => $cTel,
                        'plafond_credit' => 0,
                        'points_fidelite' => 0,
                    ])->id;
            }
            if (!$clientId) {
                $clientId = Client::whereRaw("UPPER(TRIM(nom)) = 'ANONYME'")->value('id');
                if (!$clientId) {
                    $clientId = (int) Client::create([
                        'boutique_id' => $boutiqueId,
                        'nom' => 'ANONYME',
                        'plafond_credit' => 0,
                        'points_fidelite' => 0,
                    ])->id;
                }
            }

            $montantTotal = round($montantTotal, 0);
            $rawType = strtolower(trim((string) ($data['type_paiement'] ?? 'contant')));
            $isCredit = $rawType === 'credit';
            $typePaiement = $isCredit ? 'credit' : 'contant';
            $moyenPaiement = trim((string) ($data['moyen_paiement'] ?? 'especes')) ?: 'especes';
            if ($isCredit && strtolower($moyenPaiement) === 'especes' && (float) ($data['montant_avance'] ?? 0) <= 0) {
                $moyenPaiement = 'credit';
            }

            $montantAvance = $isCredit ? min($montantTotal, max(0.0, round((float) ($data['montant_avance'] ?? 0), 0))) : $montantTotal;
            $montantRestant = $isCredit ? max(0.0, round($montantTotal - $montantAvance, 0)) : 0.0;
            $statutVente = ($isCredit && $montantRestant > 0) ? 'credit' : 'payee';
            $dateVente = !empty($data['date_vente'])
                ? Carbon::parse($data['date_vente'])->format('Y-m-d')
                : ($suivi->date_suivi ? Carbon::parse($suivi->date_suivi)->format('Y-m-d') : now()->format('Y-m-d'));

            $detailsPaiement = [];
            if ($isCredit) {
                if ($montantAvance > 0) {
                    $payKey = strtolower($moyenPaiement) === 'credit' ? 'especes' : strtolower($moyenPaiement);
                    $detailsPaiement[$payKey] = $montantAvance;
                }
                if ($montantRestant > 0) {
                    $detailsPaiement['credit'] = $montantRestant;
                }
            } else {
                $detailsPaiement[strtolower($moyenPaiement)] = $montantTotal;
            }

            $firstVendeurId = $activeLines->pluck('vendeur_id')->filter()->first();
            $firstLivreurId = $activeLines->pluck('livreur_id')->filter()->first();
            $userId = Auth::id();

            $vente = Vente::create([
                'boutique_id' => $boutiqueId,
                'client_id' => $clientId,
                'user_id' => $userId,
                'personnel_id' => $firstVendeurId ? (int) $firstVendeurId : null,
                'livreur_id' => $firstLivreurId ? (int) $firstLivreurId : null,
                'source_type' => 'suivi_livraison',
                'suivi_livraison_id' => $suivi->id,
                'is_volee' => false,
                'date_vente' => $dateVente,
                'date_echeance' => $isCredit && !empty($data['date_echeance']) ? Carbon::parse($data['date_echeance'])->format('Y-m-d') : null,
                'type_paiement' => $typePaiement,
                'moyen_paiement' => $moyenPaiement,
                'details_paiement' => $detailsPaiement,
                'montant_total' => $montantTotal,
                'montant_avance' => $montantAvance,
                'montant_restant' => $montantRestant,
                'remise' => 0,
                'surplus' => 0,
                'total_qte_annulee' => 0,
                'statut' => $statutVente,
            ]);

            foreach ($resolvedLines as $row) {
                $l = $row['ligne'];
                $prodId = $row['produit_id'];
                $qteNette = $row['qte_nette'];
                $pu = $row['prix_unitaire'];
                $montantLigne = $row['montant'];

                if ($prodId && isset($lockedStocks[$prodId])) {
                    $stock = $lockedStocks[$prodId];
                    $stock->quantite = max(0, round((float) $stock->quantite - $qteNette, 3));
                    if ((float) ($stock->quantite_reserve ?? 0) > $stock->quantite) {
                        $stock->quantite_reserve = $stock->quantite;
                    }
                    $stock->save();

                    Inventaire::create([
                        'produit_id' => $prodId,
                        'boutique_id' => $boutiqueId,
                        'user_id' => $userId,
                        'vente_id' => $vente->id,
                        'quantite' => $qteNette,
                        'type' => 'retrait',
                        'prix_achat' => (float) ($stock->prix_achat ?? 0),
                        'prix_vente' => $pu,
                        'remise' => 0,
                        'surplus' => 0,
                        'description' => "Conversion Suivi {$suivi->reference} → Vente #{$vente->id}",
                        'date' => $dateVente,
                    ]);
                }

                DetailVente::create([
                    'vente_id' => $vente->id,
                    'produit_id' => $prodId,
                    'vendeur_id' => $l->vendeur_id ?: null,
                    'vendeur_nom' => $l->vendeur_nom ?: null,
                    'livreur_id' => $l->livreur_id ?: null,
                    'livreur_nom' => $l->livreur_nom ?: null,
                    'suivi_livraison_ligne_id' => $l->id,
                    'designation' => $l->libelle,
                    'prix_achat_unitaire' => 0,
                    'quantite' => $qteNette,
                    'quantite_restante' => $qteNette,
                    'quantite_annulee' => (float) ($l->annulation ?? 0),
                    'prix_base' => $pu,
                    'surplus_unitaire' => 0,
                    'surplus' => 0,
                    'prix_unitaire' => $pu,
                    'montant' => $montantLigne,
                    'remise' => 0,
                    'montant_total' => $montantLigne,
                    'montant_paye' => $montantLigne,
                    'unite_vente' => 'Unité',
                    'quantite_conditionnement' => 1,
                    'mode_tarif' => 'detail',
                ]);
            }

            $facture = Facture::create([
                'client_id' => $clientId,
                'boutique_id' => $boutiqueId,
                'montant_total' => $montantTotal,
                'date_facturation' => $dateVente,
                'statut' => ($statutVente === 'credit' ? 'en attente' : 'payée'),
                'description' => "Facture issue du Suivi {$suivi->reference}",
            ]);

            FactureVente::create([
                'facture_id' => $facture->id,
                'vente_id' => $vente->id,
            ]);

            app(\App\Services\ComptaService::class)->enregistrerVente($vente);

            $suivi->vente_id = $vente->id;
            $suivi->converted_at = now();
            $suivi->converted_by = $userId;
            $suivi->statut = 'converti';
            $suivi->save();

            DB::commit();
            BoutiqueCacheService::bump($boutiqueId, ['ventes', 'produits', 'dashboard', 'clients']);
            AuditLogService::record('ventes', 'convert', "Conversion de la feuille {$suivi->reference} en vente #{$vente->id} ({$montantTotal})", [
                'boutique_id' => $boutiqueId,
                'entity_type' => 'Vente',
                'entity_id' => $vente->id,
                'new_values' => ['suivi_livraison_id' => $suivi->id, 'montant_total' => $montantTotal],
            ]);

            return response()->json([
                'message' => "Feuille {$suivi->reference} convertie en vente #{$vente->id} avec déduction du stock.",
                'vente_id' => $vente->id,
                'facture_id' => $facture->id,
                'suivi' => $suivi->fresh([
                    'lignes.vendeur:id,nom,fonction',
                    'lignes.livreur:id,nom,fonction',
                    'user:id,name',
                    'vente:id,statut,montant_total,date_vente,type_paiement',
                ]),
                'vente' => $vente->fresh(['client', 'personnel', 'livreur', 'detailVentes.produit']),
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Synthèse des performances & estimation de paie par membre du personnel.
     */
    public function performances(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique active introuvable.'], 422);
        }

        $result = $this->computePerformancesData($boutiqueId, $request);

        return response()->json($result, 200);
    }

    /**
     * Détail chronologique des articles vendus / livrés par un membre du personnel sur la période.
     */
    public function detailsVentes(Request $request, int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $personnel = Personnel::where('boutique_id', $boutiqueId)->findOrFail($id);

        /** @var \App\Models\User|null $authUser */
        $authUser = Auth::user();
        $canSeeProfit = $authUser ? $authUser->isAdminRole() : false;

        [$startDate, $endDate] = $this->resolvePeriodBounds($request);
        $details = $this->fetchPersonnelArticleDetails($boutiqueId, $personnel, $startDate, $endDate, $canSeeProfit);
        $livraisonsDetails = $this->fetchPersonnelDeliveryDetails($boutiqueId, $personnel, $startDate, $endDate);

        return response()->json([
            'personnel' => $personnel,
            'period' => ['start_date' => $startDate, 'end_date' => $endDate],
            'can_see_profit' => $canSeeProfit,
            'details' => $details,
            'livraisons_details' => $livraisonsDetails,
        ], 200);
    }

    /**
     * Calcule les performances, le bénéfice net réel et l'estimation de rémunération (réutilisé par PdfController).
     */
    public function computePerformancesData(int $boutiqueId, Request $request): array
    {
        /** @var \App\Models\User|null $authUser */
        $authUser = Auth::user();
        $canSeeProfit = $authUser ? $authUser->isAdminRole() : false;

        [$startDate, $endDate] = $this->resolvePeriodBounds($request);
        $fonctionFilter = trim((string) $request->input('fonction', ''));
        $vendeurId = $request->filled('vendeur_id') ? (int) $request->input('vendeur_id') : null;

        $personnelsQuery = Personnel::with('user:id,name,email,role')
            ->where('boutique_id', $boutiqueId);

        if ($vendeurId) {
            $personnelsQuery->where('id', $vendeurId);
        } elseif ($fonctionFilter !== '') {
            if ($fonctionFilter === 'vendeur_all') {
                $personnelsQuery->whereIn('fonction', ['vendeur', 'vendeur_livreur', 'caissier']);
            } elseif ($fonctionFilter === 'livreur_all') {
                $personnelsQuery->whereIn('fonction', ['livreur', 'vendeur_livreur']);
            } else {
                $personnelsQuery->where('fonction', $fonctionFilter);
            }
        }

        $personnels = $personnelsQuery->orderByDesc('actif')->orderBy('nom')->get();

        // Pré-agrégation des lignes de suivi en une requête SQL (vendeurs)
        $suiviVendeurStats = SuiviLivraisonLigne::query()
            ->join('suivi_livraisons', 'suivi_livraisons.id', '=', 'suivi_livraison_lignes.suivi_livraison_id')
            ->where('suivi_livraisons.boutique_id', $boutiqueId)
            ->where('suivi_livraisons.statut', '!=', 'annule')
            ->whereNotNull('suivi_livraison_lignes.vendeur_id')
            ->when($startDate, fn ($q) => $q->whereDate('suivi_livraisons.date_suivi', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('suivi_livraisons.date_suivi', '<=', $endDate))
            ->groupBy('suivi_livraison_lignes.vendeur_id')
            ->selectRaw('
                suivi_livraison_lignes.vendeur_id,
                SUM(CASE WHEN suivi_livraison_lignes.quantite_nette > 0 THEN 1 ELSE 0 END) as nb_ventes,
                COALESCE(SUM(suivi_livraison_lignes.quantite_nette), 0) as articles_nets,
                COALESCE(SUM(suivi_livraison_lignes.annulation), 0) as annulations,
                COALESCE(SUM(suivi_livraison_lignes.montant), 0) as montant_total
            ')
            ->get()
            ->keyBy('vendeur_id');

        // Pré-agrégation des livraisons (livreurs) — inclut les annulations pour une traçabilité complète
        $suiviLivreurStats = SuiviLivraisonLigne::query()
            ->join('suivi_livraisons', 'suivi_livraisons.id', '=', 'suivi_livraison_lignes.suivi_livraison_id')
            ->where('suivi_livraisons.boutique_id', $boutiqueId)
            ->whereNotNull('suivi_livraison_lignes.livreur_id')
            ->when($startDate, fn ($q) => $q->whereDate('suivi_livraisons.date_suivi', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('suivi_livraisons.date_suivi', '<=', $endDate))
            ->groupBy('suivi_livraison_lignes.livreur_id')
            ->selectRaw('
                suivi_livraison_lignes.livreur_id,
                SUM(CASE WHEN suivi_livraisons.statut != \'annule\' AND suivi_livraison_lignes.quantite_nette > 0 THEN 1 ELSE 0 END) as nb_livraisons,
                COALESCE(SUM(CASE WHEN suivi_livraisons.statut != \'annule\' THEN suivi_livraison_lignes.quantite_nette ELSE 0 END), 0) as articles_livres,
                COALESCE(SUM(suivi_livraison_lignes.annulation), 0) as annulations_livraisons
            ')
            ->get()
            ->keyBy('livreur_id');

        // Pré-chargement des prix d'achat réels si administrateur
        $stocksPrixAchat = collect();
        $prixAchatByProduitId = [];
        $prixAchatByNom = [];
        $suiviCoutByVendeur = [];
        $prixHistoriques = [];

        if ($canSeeProfit) {
            $stocksPrixAchat = Stock::where('boutique_id', $boutiqueId)->pluck('prix_achat', 'produit_id');
            if ($stocksPrixAchat->isNotEmpty()) {
                Produit::whereIn('id', $stocksPrixAchat->keys())
                    ->get(['id', 'nom'])
                    ->each(function ($prod) use ($stocksPrixAchat, &$prixAchatByProduitId, &$prixAchatByNom) {
                        $pa = (float) ($stocksPrixAchat[$prod->id] ?? 0);
                        $prixAchatByProduitId[(int) $prod->id] = $pa;
                        $key = mb_strtolower(trim((string) $prod->nom), 'UTF-8');
                        if ($key !== '' && !isset($prixAchatByNom[$key])) {
                            $prixAchatByNom[$key] = $pa;
                        }
                    });
            }

            // Coût d'achat réel des lignes de suivi par vendeur
            $suiviCostLines = SuiviLivraisonLigne::query()
                ->join('suivi_livraisons', 'suivi_livraisons.id', '=', 'suivi_livraison_lignes.suivi_livraison_id')
                ->where('suivi_livraisons.boutique_id', $boutiqueId)
                ->where('suivi_livraisons.statut', '!=', 'annule')
                ->whereNotNull('suivi_livraison_lignes.vendeur_id')
                ->where('suivi_livraison_lignes.quantite_nette', '>', 0)
                ->when($startDate, fn ($q) => $q->whereDate('suivi_livraisons.date_suivi', '>=', $startDate))
                ->when($endDate, fn ($q) => $q->whereDate('suivi_livraisons.date_suivi', '<=', $endDate))
                ->get([
                    'suivi_livraison_lignes.vendeur_id',
                    'suivi_livraison_lignes.produit_id',
                    'suivi_livraison_lignes.libelle',
                    'suivi_livraison_lignes.quantite_nette',
                ]);

            foreach ($suiviCostLines as $scl) {
                $pa = $scl->produit_id
                    ? ($prixAchatByProduitId[(int) $scl->produit_id] ?? 0.0)
                    : ($prixAchatByNom[mb_strtolower(trim((string) $scl->libelle), 'UTF-8')] ?? 0.0);
                $cout = round((float) $scl->quantite_nette * $pa, 2);
                $vid = (int) $scl->vendeur_id;
                $suiviCoutByVendeur[$vid] = ($suiviCoutByVendeur[$vid] ?? 0.0) + $cout;
            }
        }

        // Pré-agrégation des ventes POS/Caisse normales sur la période (exclut les ventes converties depuis un suivi pour éviter le double comptage)
        $ventesPos = Vente::with($canSeeProfit
            ? ['detailVentes:id,vente_id,produit_id,quantite,quantite_annulee,quantite_conditionnement,prix_achat_unitaire']
            : ['detailVentes:id,vente_id,quantite,quantite_annulee'])
            ->where('boutique_id', $boutiqueId)
            ->whereIn('statut', ['validee', 'payee', 'credit', 'annulee', 'Credit annule'])
            ->where(function ($q) {
                $q->whereNull('source_type')->orWhere('source_type', '!=', 'suivi_livraison');
            })
            ->whereNull('suivi_livraison_id')
            ->when($startDate, fn ($q) => $q->whereDate('date_vente', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('date_vente', '<=', $endDate))
            ->get(['id', 'user_id', 'personnel_id', 'montant_total', 'total_qte_annulee', 'statut', 'date_vente']);

        if ($canSeeProfit && $ventesPos->isNotEmpty()) {
            foreach (array_chunk($ventesPos->pluck('id')->all(), 1000) as $chunk) {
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

        $posByPersonnelId = [];
        $posByUserId = [];
        foreach ($ventesPos as $v) {
            $isCancelled = in_array($v->statut, ['annulee', 'Credit annule'], true);
            $qteAnnul = round((float) $v->detailVentes->sum('quantite_annulee') + (float) ($v->total_qte_annulee ?? 0), 3);
            $qte = $isCancelled ? 0.0 : (float) $v->detailVentes->sum('quantite');
            $montant = $isCancelled ? 0.0 : (float) $v->montant_total;
            $coutVente = 0.0;

            if ($canSeeProfit && !$isCancelled) {
                foreach ($v->detailVentes as $d) {
                    $facteur = max(0.001, (float) ($d->quantite_conditionnement ?: 1));
                    $qteBase = round((float) $d->quantite * $facteur, 3);
                    $paBase = $d->produit_id === null
                        ? (float) ($d->prix_achat_unitaire ?? 0)
                        : ($prixHistoriques[$v->id . ':' . $d->produit_id]
                            ?? (float) ($stocksPrixAchat[$d->produit_id] ?? 0));
                    $coutVente += round($qteBase * $paBase, 2);
                }
            }

            if ($v->personnel_id) {
                $pid = (int) $v->personnel_id;
                $posByPersonnelId[$pid]['nb'] = ($posByPersonnelId[$pid]['nb'] ?? 0) + ($isCancelled ? 0 : 1);
                $posByPersonnelId[$pid]['articles'] = ($posByPersonnelId[$pid]['articles'] ?? 0.0) + $qte;
                $posByPersonnelId[$pid]['annulations'] = ($posByPersonnelId[$pid]['annulations'] ?? 0.0) + $qteAnnul;
                $posByPersonnelId[$pid]['montant'] = ($posByPersonnelId[$pid]['montant'] ?? 0.0) + $montant;
                $posByPersonnelId[$pid]['cout'] = ($posByPersonnelId[$pid]['cout'] ?? 0.0) + $coutVente;
            } elseif ($v->user_id) {
                $uid = (int) $v->user_id;
                $posByUserId[$uid]['nb'] = ($posByUserId[$uid]['nb'] ?? 0) + ($isCancelled ? 0 : 1);
                $posByUserId[$uid]['articles'] = ($posByUserId[$uid]['articles'] ?? 0.0) + $qte;
                $posByUserId[$uid]['annulations'] = ($posByUserId[$uid]['annulations'] ?? 0.0) + $qteAnnul;
                $posByUserId[$uid]['montant'] = ($posByUserId[$uid]['montant'] ?? 0.0) + $montant;
                $posByUserId[$uid]['cout'] = ($posByUserId[$uid]['cout'] ?? 0.0) + $coutVente;
            }
        }

        $rows = [];
        $synthese = [
            'can_see_profit' => $canSeeProfit,
            'total_personnels' => $personnels->count(),
            'total_ventes_suivi' => 0,
            'total_ventes_pos' => 0,
            'total_ventes' => 0,
            'total_articles' => 0.0,
            'total_annulations' => 0.0,
            'total_livraisons' => 0,
            'total_montant_suivi' => 0.0,
            'total_montant_pos' => 0.0,
            'total_montant' => 0.0,
            'total_cout_achat_suivi' => $canSeeProfit ? 0.0 : null,
            'total_cout_achat_pos' => $canSeeProfit ? 0.0 : null,
            'total_cout_achat' => $canSeeProfit ? 0.0 : null,
            'total_benefice_net_suivi' => $canSeeProfit ? 0.0 : null,
            'total_benefice_net_pos' => $canSeeProfit ? 0.0 : null,
            'total_benefice_net' => $canSeeProfit ? 0.0 : null,
            'taux_marge' => $canSeeProfit ? 0.0 : null,
            'total_commissions' => 0.0,
            'total_salaires_base' => 0.0,
            'total_a_payer' => 0.0,
        ];

        foreach ($personnels as $p) {
            $sv = $suiviVendeurStats->get($p->id);
            $sl = $suiviLivreurStats->get($p->id);

            $nbVentesSuivi = (int) ($sv->nb_ventes ?? 0);
            $articlesSuivi = round((float) ($sv->articles_nets ?? 0), 3);
            $annulsSuivi = round((float) ($sv->annulations ?? 0), 3);
            $montantSuivi = round((float) ($sv->montant_total ?? 0), 2);

            $nbLivraisons = (int) ($sl->nb_livraisons ?? 0);
            $articlesLivres = round((float) ($sl->articles_livres ?? 0), 3);

            $pStats = $posByPersonnelId[$p->id] ?? ['nb' => 0, 'articles' => 0.0, 'annulations' => 0.0, 'montant' => 0.0, 'cout' => 0.0];
            $uStats = $p->user_id ? ($posByUserId[(int) $p->user_id] ?? ['nb' => 0, 'articles' => 0.0, 'annulations' => 0.0, 'montant' => 0.0, 'cout' => 0.0]) : ['nb' => 0, 'articles' => 0.0, 'annulations' => 0.0, 'montant' => 0.0, 'cout' => 0.0];

            $nbVentesPos = (int) ($pStats['nb'] + $uStats['nb']);
            $articlesPos = round((float) ($pStats['articles'] + $uStats['articles']), 3);
            $annulsPos = round((float) (($pStats['annulations'] ?? 0.0) + ($uStats['annulations'] ?? 0.0)), 3);
            $annulsTotal = round($annulsSuivi + $annulsPos, 3);
            $montantPos = round((float) ($pStats['montant'] + $uStats['montant']), 0);

            $totalVentes = $nbVentesSuivi + $nbVentesPos;
            $totalArticles = round($articlesSuivi + $articlesPos, 3);
            $totalMontant = round($montantSuivi + $montantPos, 0);

            $coutSuivi = $canSeeProfit ? round((float) ($suiviCoutByVendeur[$p->id] ?? 0.0), 0) : null;
            $coutPos = $canSeeProfit ? round((float) ($pStats['cout'] + $uStats['cout']), 0) : null;
            $coutTotal = $canSeeProfit ? round($coutSuivi + $coutPos, 0) : null;
            $beneficeSuivi = $canSeeProfit ? round($montantSuivi - $coutSuivi, 0) : null;
            $beneficePos = $canSeeProfit ? round($montantPos - $coutPos, 0) : null;
            $beneficeNet = $canSeeProfit ? round($totalMontant - $coutTotal, 0) : null;
            $tauxMarge = $canSeeProfit ? ($totalMontant > 0 ? round(($beneficeNet / $totalMontant) * 100, 1) : 0.0) : null;

            $tauxCommission = (float) $p->taux_commission;
            $salaireBase = round((float) $p->salaire_base, 0);
            $commissionEstimee = round($totalMontant * $tauxCommission / 100, 0);
            $totalAPayer = round($salaireBase + $commissionEstimee, 0);

            $rows[] = [
                'id' => $p->id,
                'nom' => $p->nom,
                'telephone' => $p->telephone,
                'fonction' => $p->fonction,
                'fonction_label' => self::FONCTION_LABELS[$p->fonction] ?? ucfirst($p->fonction),
                'poste_libelle' => $p->poste_libelle,
                'actif' => (bool) $p->actif,
                'user_id' => $p->user_id,
                'user_name' => $p->user?->name,
                'nb_ventes_suivi' => $nbVentesSuivi,
                'articles_vendus_suivi' => $articlesSuivi,
                'articles_annules_suivi' => $annulsSuivi,
                'montant_suivi' => round($montantSuivi, 0),
                'nb_livraisons' => $nbLivraisons,
                'articles_livres' => $articlesLivres,
                'nb_ventes_pos' => $nbVentesPos,
                'articles_vendus_pos' => $articlesPos,
                'articles_annules_pos' => $annulsPos,
                'articles_annules_total' => $annulsTotal,
                'montant_pos' => $montantPos,
                'total_ventes' => $totalVentes,
                'total_articles' => $totalArticles,
                'total_montant' => $totalMontant,
                'cout_achat_suivi' => $coutSuivi,
                'benefice_net_suivi' => $beneficeSuivi,
                'cout_achat_pos' => $coutPos,
                'benefice_net_pos' => $beneficePos,
                'cout_achat_total' => $coutTotal,
                'benefice_net' => $beneficeNet,
                'taux_marge' => $tauxMarge,
                'taux_commission' => $tauxCommission,
                'commission_estimee' => $commissionEstimee,
                'salaire_base' => $salaireBase,
                'total_a_payer' => $totalAPayer,
            ];

            $synthese['total_ventes_suivi'] += $nbVentesSuivi;
            $synthese['total_ventes_pos'] += $nbVentesPos;
            $synthese['total_ventes'] += $totalVentes;
            $synthese['total_articles'] = round($synthese['total_articles'] + $totalArticles, 3);
            $synthese['total_annulations'] = round($synthese['total_annulations'] + $annulsTotal, 3);
            $synthese['total_livraisons'] += $nbLivraisons;
            $synthese['total_montant_suivi'] = round($synthese['total_montant_suivi'] + $montantSuivi, 0);
            $synthese['total_montant_pos'] = round($synthese['total_montant_pos'] + $montantPos, 0);
            $synthese['total_montant'] = round($synthese['total_montant'] + $totalMontant, 0);
            if ($canSeeProfit) {
                $synthese['total_cout_achat_suivi'] = round($synthese['total_cout_achat_suivi'] + $coutSuivi, 0);
                $synthese['total_cout_achat_pos'] = round($synthese['total_cout_achat_pos'] + $coutPos, 0);
                $synthese['total_cout_achat'] = round($synthese['total_cout_achat'] + $coutTotal, 0);
                $synthese['total_benefice_net_suivi'] = round($synthese['total_benefice_net_suivi'] + $beneficeSuivi, 0);
                $synthese['total_benefice_net_pos'] = round($synthese['total_benefice_net_pos'] + $beneficePos, 0);
                $synthese['total_benefice_net'] = round($synthese['total_benefice_net'] + $beneficeNet, 0);
            }
            $synthese['total_commissions'] = round($synthese['total_commissions'] + $commissionEstimee, 0);
            $synthese['total_salaires_base'] = round($synthese['total_salaires_base'] + $salaireBase, 0);
            $synthese['total_a_payer'] = round($synthese['total_a_payer'] + $totalAPayer, 0);
        }

        if ($canSeeProfit) {
            $synthese['taux_marge'] = $synthese['total_montant'] > 0
                ? round(($synthese['total_benefice_net'] / $synthese['total_montant']) * 100, 1)
                : 0.0;
        }

        usort($rows, fn ($a, $b) => $b['total_montant'] <=> $a['total_montant'] ?: $b['total_articles'] <=> $a['total_articles']);

        $details = [];
        $livraisonsDetails = [];
        $selectedPersonnel = null;
        if ($vendeurId && $personnels->count() === 1) {
            $selectedPersonnel = $personnels->first();
            $details = $this->fetchPersonnelArticleDetails($boutiqueId, $selectedPersonnel, $startDate, $endDate, $canSeeProfit);
            $livraisonsDetails = $this->fetchPersonnelDeliveryDetails($boutiqueId, $selectedPersonnel, $startDate, $endDate);
        }

        return [
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'synthese' => $synthese,
            'rows' => $rows,
            'selected_personnel' => $selectedPersonnel,
            'details' => $details,
            'livraisons_details' => $livraisonsDetails,
        ];
    }

    /**
     * Liste détaillée des articles vendus (Suivi + Caisse) pour un vendeur donné.
     */
    private function fetchPersonnelArticleDetails(int $boutiqueId, Personnel $personnel, ?string $startDate, ?string $endDate, bool $canSeeProfit = false): array
    {
        $details = [];

        $stocksPrixAchat = collect();
        $prixAchatByProduitId = [];
        $prixAchatByNom = [];
        $prixHistoriques = [];

        if ($canSeeProfit) {
            $stocksPrixAchat = Stock::where('boutique_id', $boutiqueId)->pluck('prix_achat', 'produit_id');
            if ($stocksPrixAchat->isNotEmpty()) {
                Produit::whereIn('id', $stocksPrixAchat->keys())
                    ->get(['id', 'nom'])
                    ->each(function ($prod) use ($stocksPrixAchat, &$prixAchatByProduitId, &$prixAchatByNom) {
                        $pa = (float) ($stocksPrixAchat[$prod->id] ?? 0);
                        $prixAchatByProduitId[(int) $prod->id] = $pa;
                        $key = mb_strtolower(trim((string) $prod->nom), 'UTF-8');
                        if ($key !== '' && !isset($prixAchatByNom[$key])) {
                            $prixAchatByNom[$key] = $pa;
                        }
                    });
            }
        }

        $suiviLignes = SuiviLivraisonLigne::query()
            ->with('suivi:id,reference,date_suivi,observations')
            ->where('boutique_id', $boutiqueId)
            ->where('vendeur_id', $personnel->id)
            ->whereHas('suivi', function ($q) use ($boutiqueId, $startDate, $endDate) {
                $q->where('boutique_id', $boutiqueId)
                    ->where('statut', '!=', 'annule')
                    ->when($startDate, fn ($sq) => $sq->whereDate('date_suivi', '>=', $startDate))
                    ->when($endDate, fn ($sq) => $sq->whereDate('date_suivi', '<=', $endDate));
            })
            ->get();

        foreach ($suiviLignes as $l) {
            $montant = (float) $l->montant;
            $cout = null;
            $benefice = null;
            if ($canSeeProfit) {
                $pa = $l->produit_id
                    ? ($prixAchatByProduitId[(int) $l->produit_id] ?? 0.0)
                    : ($prixAchatByNom[mb_strtolower(trim((string) $l->libelle), 'UTF-8')] ?? 0.0);
                $cout = round((float) $l->quantite_nette * $pa, 0);
                $benefice = round($montant - $cout, 0);
            }
            $details[] = [
                'date' => $l->suivi?->date_suivi ? Carbon::parse($l->suivi->date_suivi)->format('Y-m-d') : '',
                'source' => 'Suivi',
                'reference' => $l->suivi?->reference ?? '-',
                'libelle' => $l->libelle,
                'quantite' => (float) $l->quantite,
                'annulation' => (float) $l->annulation,
                'quantite_nette' => (float) $l->quantite_nette,
                'prix_unitaire' => (float) $l->prix_unitaire,
                'montant' => $montant,
                'cout_achat' => $cout,
                'benefice_net' => $benefice,
                'livreur_nom' => $l->livreur_nom ?: '—',
                'client_nom' => '—',
            ];
        }

        $ventesPos = Vente::with(['detailVentes.produit:id,nom', 'client:id,nom'])
            ->where('boutique_id', $boutiqueId)
            ->whereIn('statut', ['validee', 'payee', 'credit', 'annulee', 'Credit annule'])
            ->where(function ($q) {
                $q->whereNull('source_type')->orWhere('source_type', '!=', 'suivi_livraison');
            })
            ->whereNull('suivi_livraison_id')
            ->where(function ($q) use ($personnel) {
                $q->where('personnel_id', $personnel->id);
                if ($personnel->user_id) {
                    $q->orWhere(function ($q2) use ($personnel) {
                        $q2->whereNull('personnel_id')->where('user_id', $personnel->user_id);
                    });
                }
            })
            ->when($startDate, fn ($q) => $q->whereDate('date_vente', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('date_vente', '<=', $endDate))
            ->orderByDesc('date_vente')
            ->get();

        if ($canSeeProfit && $ventesPos->isNotEmpty()) {
            foreach (array_chunk($ventesPos->pluck('id')->all(), 1000) as $chunk) {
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

        foreach ($ventesPos as $v) {
            $dateStr = $v->date_vente ? Carbon::parse($v->date_vente)->format('Y-m-d') : '';
            $clientNom = $v->client?->nom ?: ($v->client_nom ?: 'Client de passage');
            $isCancelledSale = in_array($v->statut, ['annulee', 'Credit annule'], true);
            foreach ($v->detailVentes as $d) {
                $qteActive = $isCancelledSale ? 0.0 : (float) $d->quantite;
                $qteAnnul = (float) ($d->quantite_annulee ?? 0);
                if ($isCancelledSale && $qteAnnul <= 0) {
                    $qteAnnul = (float) $d->quantite;
                }
                $qteBrute = round($qteActive + $qteAnnul, 3);
                $pu = (float) ($d->prix_unitaire ?? $d->prix_vendu ?? 0);
                $remLine = $isCancelledSale ? 0.0 : (float) ($d->remise ?? 0);
                $montant = $isCancelledSale ? 0.0 : round((float) ($d->montant_total ?? max(0, round($qteActive * $pu - $remLine, 2))), 0);
                $cout = null;
                $benefice = null;
                if ($canSeeProfit) {
                    $facteur = max(0.001, (float) ($d->quantite_conditionnement ?: 1));
                    $qteBase = round($qteActive * $facteur, 3);
                    $paBase = $d->produit_id === null
                        ? (float) ($d->prix_achat_unitaire ?? 0)
                        : ($prixHistoriques[$v->id . ':' . $d->produit_id]
                            ?? (float) ($stocksPrixAchat[$d->produit_id] ?? 0));
                    $cout = $isCancelledSale ? 0.0 : round($qteBase * $paBase, 0);
                    $benefice = $isCancelledSale ? 0.0 : round($montant - $cout, 0);
                }
                $details[] = [
                    'date' => $dateStr,
                    'source' => 'Caisse',
                    'reference' => 'VTE-' . str_pad((string) $v->id, 5, '0', STR_PAD_LEFT),
                    'libelle' => $d->designation ?: ($d->produit?->nom ?? 'Article'),
                    'quantite' => $qteBrute,
                    'annulation' => $qteAnnul,
                    'quantite_nette' => $qteActive,
                    'prix_unitaire' => $pu,
                    'montant' => $montant,
                    'cout_achat' => $cout,
                    'benefice_net' => $benefice,
                    'livreur_nom' => $d->livreur_nom ?: '—',
                    'client_nom' => $clientNom,
                ];
            }
        }

        // Regroupe les articles identiques vendus à la même date (même source & prix unitaire)
        $grouped = [];
        foreach ($details as $row) {
            $normalizedLabel = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) ($row['libelle'] ?? ''))), 'UTF-8');
            $priceKey = number_format((float) ($row['prix_unitaire'] ?? 0), 2, '.', '');
            $key = ($row['date'] ?? '') . '|' . ($row['source'] ?? '') . '|' . $normalizedLabel . '|' . $priceKey;

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'date' => $row['date'],
                    'source' => $row['source'],
                    'reference' => $row['reference'],
                    'libelle' => $row['libelle'],
                    'quantite' => round((float) $row['quantite'], 3),
                    'annulation' => round((float) $row['annulation'], 3),
                    'quantite_nette' => round((float) $row['quantite_nette'], 3),
                    'prix_unitaire' => (float) $row['prix_unitaire'],
                    'montant' => round((float) $row['montant'], 2),
                    'cout_achat' => $row['cout_achat'] !== null ? round((float) $row['cout_achat'], 2) : null,
                    'benefice_net' => $row['benefice_net'] !== null ? round((float) $row['benefice_net'], 2) : null,
                    'livreur_nom' => $row['livreur_nom'],
                    'client_nom' => $row['client_nom'],
                    '_refs' => ($row['reference'] && !in_array($row['reference'], ['-', '—'], true)) ? [$row['reference']] : [],
                    '_livreurs' => ($row['livreur_nom'] && !in_array($row['livreur_nom'], ['-', '—'], true)) ? [$row['livreur_nom']] : [],
                    '_clients' => ($row['client_nom'] && !in_array($row['client_nom'], ['-', '—'], true)) ? [$row['client_nom']] : [],
                ];
            } else {
                $grouped[$key]['quantite'] = round($grouped[$key]['quantite'] + (float) $row['quantite'], 3);
                $grouped[$key]['annulation'] = round($grouped[$key]['annulation'] + (float) $row['annulation'], 3);
                $grouped[$key]['quantite_nette'] = round($grouped[$key]['quantite_nette'] + (float) $row['quantite_nette'], 3);
                $grouped[$key]['montant'] = round($grouped[$key]['montant'] + (float) $row['montant'], 2);

                if ($row['cout_achat'] !== null && $grouped[$key]['cout_achat'] !== null) {
                    $grouped[$key]['cout_achat'] = round($grouped[$key]['cout_achat'] + (float) $row['cout_achat'], 2);
                }
                if ($row['benefice_net'] !== null && $grouped[$key]['benefice_net'] !== null) {
                    $grouped[$key]['benefice_net'] = round($grouped[$key]['benefice_net'] + (float) $row['benefice_net'], 2);
                }

                if ($row['reference'] && !in_array($row['reference'], ['-', '—'], true) && !in_array($row['reference'], $grouped[$key]['_refs'], true)) {
                    $grouped[$key]['_refs'][] = $row['reference'];
                }
                if ($row['livreur_nom'] && !in_array($row['livreur_nom'], ['-', '—'], true) && !in_array($row['livreur_nom'], $grouped[$key]['_livreurs'], true)) {
                    $grouped[$key]['_livreurs'][] = $row['livreur_nom'];
                }
                if ($row['client_nom'] && !in_array($row['client_nom'], ['-', '—'], true) && !in_array($row['client_nom'], $grouped[$key]['_clients'], true)) {
                    $grouped[$key]['_clients'][] = $row['client_nom'];
                }
            }
        }

        $consolidated = array_values(array_map(function ($g) {
            $g['reference'] = !empty($g['_refs']) ? implode(', ', $g['_refs']) : '—';
            $g['livreur_nom'] = !empty($g['_livreurs']) ? implode(', ', $g['_livreurs']) : '—';
            $g['client_nom'] = !empty($g['_clients']) ? implode(', ', $g['_clients']) : '—';
            unset($g['_refs'], $g['_livreurs'], $g['_clients']);
            return $g;
        }, $grouped));

        usort($consolidated, fn ($a, $b) => strcmp($b['date'], $a['date']) ?: ($b['montant'] <=> $a['montant']) ?: strcasecmp($a['libelle'], $b['libelle']));

        return $consolidated;
    }

    /**
     * Liste détaillée et consolidée des marchandises confiées pour livraison à un livreur donné.
     */
    private function fetchPersonnelDeliveryDetails(int $boutiqueId, Personnel $personnel, ?string $startDate, ?string $endDate): array
    {
        $details = [];

        $suiviLignes = SuiviLivraisonLigne::query()
            ->with('suivi:id,reference,date_suivi,statut')
            ->where('boutique_id', $boutiqueId)
            ->where('livreur_id', $personnel->id)
            ->whereHas('suivi', function ($q) use ($boutiqueId, $startDate, $endDate) {
                $q->where('boutique_id', $boutiqueId)
                    ->when($startDate, fn ($sq) => $sq->whereDate('date_suivi', '>=', $startDate))
                    ->when($endDate, fn ($sq) => $sq->whereDate('date_suivi', '<=', $endDate));
            })
            ->get();

        foreach ($suiviLignes as $l) {
            $isAnnule = ($l->suivi?->statut === 'annule');
            $qte = (float) $l->quantite;
            $annul = $isAnnule ? $qte : (float) $l->annulation;
            $qteNette = $isAnnule ? 0.0 : (float) $l->quantite_nette;
            $pu = (float) $l->prix_unitaire;
            $montant = $isAnnule ? 0.0 : round((float) $l->montant, 0);

            $details[] = [
                'date' => $l->suivi?->date_suivi ? Carbon::parse($l->suivi->date_suivi)->format('Y-m-d') : '',
                'source' => 'Suivi',
                'reference' => $l->suivi?->reference ?? '—',
                'libelle' => $l->libelle,
                'quantite' => $qte,
                'annulation' => $annul,
                'quantite_nette' => $qteNette,
                'prix_unitaire' => $pu,
                'montant' => $montant,
                'vendeur_nom' => $l->vendeur_nom ?: '—',
                'livreur_nom' => $l->livreur_nom ?: $personnel->nom,
                'client_nom' => '—',
            ];
        }

        // Lignes de ventes POS normales assignées à ce livreur (exclut les ventes converties de suivi déjà comptées ci-dessus)
        $posLines = DetailVente::query()
            ->with(['vente.client:id,nom', 'produit:id,nom', 'vendeur:id,nom'])
            ->whereHas('vente', function ($vq) use ($boutiqueId, $startDate, $endDate, $personnel) {
                $vq->where('boutique_id', $boutiqueId)
                    ->whereIn('statut', ['validee', 'payee', 'credit', 'annulee', 'Credit annule'])
                    ->where(function ($q) {
                        $q->whereNull('source_type')->orWhere('source_type', '!=', 'suivi_livraison');
                    })
                    ->whereNull('suivi_livraison_id')
                    ->when($startDate, fn ($q) => $q->whereDate('date_vente', '>=', $startDate))
                    ->when($endDate, fn ($q) => $q->whereDate('date_vente', '<=', $endDate))
                    ->where(function ($q) use ($personnel) {
                        $q->where('livreur_id', $personnel->id)
                            ->orWhereHas('detailVentes', fn ($dq) => $dq->where('livreur_id', $personnel->id));
                    });
            })
            ->where(function ($dq) use ($personnel) {
                $dq->where('livreur_id', $personnel->id)
                    ->orWhere(function ($sub) use ($personnel) {
                        $sub->whereNull('livreur_id')
                            ->whereHas('vente', fn ($vq) => $vq->where('livreur_id', $personnel->id));
                    });
            })
            ->get();

        foreach ($posLines as $d) {
            $v = $d->vente;
            if (!$v) {
                continue;
            }
            $isCancelled = in_array($v->statut, ['annulee', 'Credit annule'], true);
            $qteActive = $isCancelled ? 0.0 : (float) $d->quantite;
            $qteAnnul = (float) ($d->quantite_annulee ?? 0);
            if ($isCancelled && $qteAnnul <= 0) {
                $qteAnnul = (float) $d->quantite;
            }
            $pu = (float) ($d->prix_unitaire ?? 0);
            $remLine = $isCancelled ? 0.0 : (float) ($d->remise ?? 0);
            $montant = $isCancelled ? 0.0 : round((float) ($d->montant_total ?? max(0, round($qteActive * $pu - $remLine, 2))), 0);

            $details[] = [
                'date' => $v->date_vente ? Carbon::parse($v->date_vente)->format('Y-m-d') : '',
                'source' => 'Caisse',
                'reference' => 'VTE-' . str_pad((string) $v->id, 5, '0', STR_PAD_LEFT),
                'libelle' => $d->designation ?: ($d->produit?->nom ?? 'Article'),
                'quantite' => round($qteActive + $qteAnnul, 3),
                'annulation' => $qteAnnul,
                'quantite_nette' => $qteActive,
                'prix_unitaire' => $pu,
                'montant' => $montant,
                'vendeur_nom' => $d->vendeur_nom ?: ($d->vendeur?->nom ?? '—'),
                'livreur_nom' => $d->livreur_nom ?: $personnel->nom,
                'client_nom' => $v->client?->nom ?: ($v->client_nom ?: 'Client de passage'),
            ];
        }

        // Regrouper les marchandises identiques à la même date (même source & prix unitaire)
        $grouped = [];
        foreach ($details as $row) {
            $normalizedLabel = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) ($row['libelle'] ?? ''))), 'UTF-8');
            $priceKey = number_format((float) ($row['prix_unitaire'] ?? 0), 2, '.', '');
            $key = ($row['date'] ?? '') . '|' . ($row['source'] ?? '') . '|' . $normalizedLabel . '|' . $priceKey;

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'date' => $row['date'],
                    'source' => $row['source'],
                    'reference' => $row['reference'],
                    'libelle' => $row['libelle'],
                    'quantite' => round((float) $row['quantite'], 3),
                    'annulation' => round((float) $row['annulation'], 3),
                    'quantite_nette' => round((float) $row['quantite_nette'], 3),
                    'prix_unitaire' => (float) $row['prix_unitaire'],
                    'montant' => round((float) $row['montant'], 0),
                    'vendeur_nom' => $row['vendeur_nom'],
                    'livreur_nom' => $row['livreur_nom'],
                    'client_nom' => $row['client_nom'],
                    '_refs' => ($row['reference'] && !in_array($row['reference'], ['-', '—'], true)) ? [$row['reference']] : [],
                    '_vendeurs' => ($row['vendeur_nom'] && !in_array($row['vendeur_nom'], ['-', '—'], true)) ? [$row['vendeur_nom']] : [],
                    '_clients' => ($row['client_nom'] && !in_array($row['client_nom'], ['-', '—'], true)) ? [$row['client_nom']] : [],
                ];
            } else {
                $grouped[$key]['quantite'] = round($grouped[$key]['quantite'] + (float) $row['quantite'], 3);
                $grouped[$key]['annulation'] = round($grouped[$key]['annulation'] + (float) $row['annulation'], 3);
                $grouped[$key]['quantite_nette'] = round($grouped[$key]['quantite_nette'] + (float) $row['quantite_nette'], 3);
                $grouped[$key]['montant'] = round($grouped[$key]['montant'] + (float) $row['montant'], 0);

                if ($row['reference'] && !in_array($row['reference'], ['-', '—'], true) && !in_array($row['reference'], $grouped[$key]['_refs'], true)) {
                    $grouped[$key]['_refs'][] = $row['reference'];
                }
                if ($row['vendeur_nom'] && !in_array($row['vendeur_nom'], ['-', '—'], true) && !in_array($row['vendeur_nom'], $grouped[$key]['_vendeurs'], true)) {
                    $grouped[$key]['_vendeurs'][] = $row['vendeur_nom'];
                }
                if ($row['client_nom'] && !in_array($row['client_nom'], ['-', '—'], true) && !in_array($row['client_nom'], $grouped[$key]['_clients'], true)) {
                    $grouped[$key]['_clients'][] = $row['client_nom'];
                }
            }
        }

        $consolidated = array_values(array_map(function ($g) {
            $g['reference'] = !empty($g['_refs']) ? implode(', ', $g['_refs']) : '—';
            $g['vendeur_nom'] = !empty($g['_vendeurs']) ? implode(', ', $g['_vendeurs']) : '—';
            $g['client_nom'] = !empty($g['_clients']) ? implode(', ', $g['_clients']) : '—';
            unset($g['_refs'], $g['_vendeurs'], $g['_clients']);
            return $g;
        }, $grouped));

        usort($consolidated, fn ($a, $b) => strcmp($b['date'], $a['date']) ?: ($b['montant'] <=> $a['montant']) ?: strcasecmp($a['libelle'], $b['libelle']));

        return $consolidated;
    }

    private function resolvePeriodBounds(Request $request): array
    {
        if ($request->boolean('all')) {
            return [null, null];
        }

        $startRaw = trim((string) $request->input('start_date', ''));
        $endRaw = trim((string) $request->input('end_date', ''));

        $startDate = ($startRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $startRaw)) ? substr($startRaw, 0, 10) : null;
        $endDate = ($endRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $endRaw)) ? substr($endRaw, 0, 10) : null;

        if ($startDate === null && $endDate === null) {
            $startDate = now()->startOfMonth()->format('Y-m-d');
            $endDate = now()->format('Y-m-d');
        }

        return [$startDate, $endDate];
    }

    private function validateSuiviPayload(Request $request): array
    {
        return $request->validate([
            'date_suivi' => 'required|date',
            'observations' => 'nullable|string|max:3000',
            'lignes' => 'required|array|min:1',
            'lignes.*.produit_id' => 'nullable|integer',
            'lignes.*.libelle' => 'required|string|max:255',
            'lignes.*.quantite' => 'required|numeric|min:0',
            'lignes.*.annulation' => 'nullable|numeric|min:0',
            'lignes.*.prix_unitaire' => 'required|numeric|min:0',
            'lignes.*.vendeur_id' => 'nullable|integer',
            'lignes.*.vendeur_nom' => 'nullable|string|max:160',
            'lignes.*.livreur_id' => 'nullable|integer',
            'lignes.*.livreur_nom' => 'nullable|string|max:160',
        ]);
    }

    /**
     * Insère les lignes de suivi et recalcule les totaux de l'en-tête.
     * IMPORTANT : Ne modifie JAMAIS les tables stocks, inventaires ou produits.
     */
    private function syncSuiviLignes(SuiviLivraison $suivi, int $boutiqueId, array $lignes): void
    {
        $personnelIds = collect($lignes)
            ->flatMap(fn ($l) => [$l['vendeur_id'] ?? null, $l['livreur_id'] ?? null])
            ->filter()
            ->unique()
            ->values()
            ->all();

        $personnelsMap = empty($personnelIds)
            ? collect()
            : Personnel::where('boutique_id', $boutiqueId)
                ->whereIn('id', $personnelIds)
                ->pluck('nom', 'id');

        $totalMontant = 0.0;
        $totalQteNette = 0.0;
        $totalAnnul = 0.0;
        $ordre = 1;

        foreach ($lignes as $l) {
            $qte = round(max(0, (float) ($l['quantite'] ?? 0)), 3);
            $annul = round(max(0, (float) ($l['annulation'] ?? 0)), 3);
            $qteNette = round(max(0, $qte - $annul), 3);
            $pu = round(max(0, (float) ($l['prix_unitaire'] ?? 0)), 2);
            $montant = round($qteNette * $pu, 2);

            $vendeurId = !empty($l['vendeur_id']) && $personnelsMap->has((int) $l['vendeur_id']) ? (int) $l['vendeur_id'] : null;
            $livreurId = !empty($l['livreur_id']) && $personnelsMap->has((int) $l['livreur_id']) ? (int) $l['livreur_id'] : null;

            $vendeurNom = $vendeurId ? $personnelsMap->get($vendeurId) : (isset($l['vendeur_nom']) ? trim((string) $l['vendeur_nom']) : null);
            $livreurNom = $livreurId ? $personnelsMap->get($livreurId) : (isset($l['livreur_nom']) ? trim((string) $l['livreur_nom']) : null);

            SuiviLivraisonLigne::create([
                'suivi_livraison_id' => $suivi->id,
                'boutique_id' => $boutiqueId,
                'ordre' => $ordre++,
                'produit_id' => !empty($l['produit_id']) ? (int) $l['produit_id'] : null,
                'libelle' => trim((string) $l['libelle']),
                'quantite' => $qte,
                'annulation' => $annul,
                'quantite_nette' => $qteNette,
                'prix_unitaire' => $pu,
                'montant' => $montant,
                'vendeur_id' => $vendeurId,
                'vendeur_nom' => $vendeurNom ?: null,
                'livreur_id' => $livreurId,
                'livreur_nom' => $livreurNom ?: null,
            ]);

            $totalMontant += $montant;
            $totalQteNette += $qteNette;
            $totalAnnul += $annul;
        }

        $suivi->total_montant = round($totalMontant, 2);
        $suivi->total_quantite_nette = round($totalQteNette, 3);
        $suivi->total_annulations = round($totalAnnul, 3);
        $suivi->save();
    }
}
