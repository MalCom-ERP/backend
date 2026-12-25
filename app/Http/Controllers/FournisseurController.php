<?php

namespace App\Http\Controllers;

use App\Models\Annee;
use App\Models\Boutique;
use App\Models\CommandeAchat;
use App\Models\CommandeAchatDetail;
use App\Models\Fournisseur;
use App\Models\Inventaire;
use App\Models\PaiementFournisseur;
use App\Models\Produit;
use App\Models\Stock;
use App\Services\BoutiqueCacheService;
use App\Services\ComptaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FournisseurController extends Controller
{
    private const ACHAT_RELATIONS = [
        'fournisseur:id,boutique_id,nom,entreprise,telephone,email,adresse,pays_ville,type_fournisseur,nif,rccm,delai_paiement_jours,notes,is_active,deleted_at',
        'boutique:id,nom,type_etablissement',
        'entrepotDestination:id,nom,type_etablissement',
        'user:id,name',
        'details.produit:id,nom,reference,image,unite_base,unite_conditionnement,quantite_conditionnement,prix_conditionnement,categorie_id',
        'paiements.user:id,name',
    ];

    /**
     * Retourne les IDs des boutiques accessibles dans le même groupe (boutique principale + filiales/entrepôts)
     */
    private function getGroupBoutiqueIds(?int $boutiqueId): array
    {
        if (!$boutiqueId) {
            return [];
        }
        $boutique = Boutique::find($boutiqueId);
        return $boutique ? $boutique->getGroupBoutiqueIds() : [$boutiqueId];
    }

    /**
     * Applique un filtre exercice (année) ou plage de dates sur une requête Eloquent.
     * Retourne le libellé de filtre actif ('tous', 'periode', ou 'YYYY').
     */
    private function applyPeriodFilter($query, Request $request, string $column = 'date_commande'): string
    {
        $dateDebut = $request->input('date_debut');
        $dateFin = $request->input('date_fin');

        if (!empty($dateDebut) || !empty($dateFin)) {
            if (!empty($dateDebut)) {
                $query->whereDate($column, '>=', $dateDebut);
            }
            if (!empty($dateFin)) {
                $query->whereDate($column, '<=', $dateFin);
            }
            return 'periode';
        }

        $annee = trim((string) $request->input('annee', ''));
        if ($annee !== '' && strtolower($annee) !== 'tous' && strtolower($annee) !== 'all') {
            $yr = (int) $annee;
            if ($yr >= 2000 && $yr <= 2100) {
                $query->whereYear($column, $yr);
                return (string) $yr;
            }
        }

        return 'tous';
    }

    /**
     * Liste des fournisseurs avec agrégats d'achats (filtrables par exercice/dates)
     * et dettes globales Compte 401 (toujours visibles toutes années confondues).
     */
    public function index(Request $request)
    {
        $boutiqueId = $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $groupIds = $this->getGroupBoutiqueIds($boutiqueId);
        $fournisseurs = Fournisseur::where(function ($q) use ($groupIds) {
                $q->whereIn('boutique_id', $groupIds)
                    ->orWhereNull('boutique_id');
            })
            ->orderByDesc('is_active')
            ->orderBy('nom')
            ->get();

        // Calcul des statistiques par fournisseur sur la boutique active (ou tout le groupe si demandé)
        $scopeGroup = $request->boolean('scope_group', false);
        $anneeActive = Annee::resolveActiveYear((int) $boutiqueId);
        $availableYears = Annee::listAvailableYears((int) $boutiqueId, $scopeGroup);

        $achatsAllQuery = CommandeAchat::where('statut', '!=', 'annule');
        if ($scopeGroup) {
            $achatsAllQuery->whereIn('boutique_id', $groupIds);
        } else {
            $achatsAllQuery->where('boutique_id', $boutiqueId);
        }
        $achatsAll = $achatsAllQuery->get();

        // Dettes 401 globales ouvertes (toutes années confondues, non masquées lors d'un changement d'exercice)
        $openGlobal401 = $achatsAll->filter(fn ($a) => $a->statut === 'recu' && (float) $a->montant_restant > 0.005);
        $openGlobalByFournisseur = $openGlobal401->groupBy('fournisseur_id');
        $allByFournisseur = $achatsAll->groupBy('fournisseur_id');

        $achatsQuery = CommandeAchat::where('statut', '!=', 'annule');
        if ($scopeGroup) {
            $achatsQuery->whereIn('boutique_id', $groupIds);
        } else {
            $achatsQuery->where('boutique_id', $boutiqueId);
        }
        $anneeFiltre = $this->applyPeriodFilter($achatsQuery, $request, 'date_commande');
        $achats = $achatsQuery->get();

        // Agrégats articles par fournisseur (évite N+1 requêtes)
        $achatIdsRecus = $achats->where('statut', 'recu')->pluck('id')->all();
        $articleStatsByFournisseur = [];
        if (!empty($achatIdsRecus)) {
            $rows = DB::table('commande_achat_details as d')
                ->join('commandes_achats as ca', 'ca.id', '=', 'd.commande_achat_id')
                ->whereIn('d.commande_achat_id', $achatIdsRecus)
                ->whereNotNull('ca.fournisseur_id')
                ->select(
                    'ca.fournisseur_id',
                    DB::raw('COUNT(DISTINCT d.produit_id) as articles_distincts_count'),
                    DB::raw('SUM(CASE WHEN d.quantite_recue > 0 THEN d.quantite_recue ELSE d.quantite_commandee END) as quantite_totale_achetee')
                )
                ->groupBy('ca.fournisseur_id')
                ->get();
            foreach ($rows as $r) {
                $articleStatsByFournisseur[(int) $r->fournisseur_id] = [
                    'articles_distincts_count' => (int) $r->articles_distincts_count,
                    'quantite_totale_achetee' => round((float) $r->quantite_totale_achetee, 3),
                ];
            }
        }

        // Dernière date de paiement par fournisseur (toutes années pour fidélité de suivi)
        $allAchatIds = $achatsAll->pluck('id')->all();
        $dernierPaiementByFournisseur = [];
        if (!empty($allAchatIds)) {
            $payRows = DB::table('paiements_fournisseurs')
                ->whereIn('commande_achat_id', $allAchatIds)
                ->whereNotNull('fournisseur_id')
                ->select('fournisseur_id', DB::raw('MAX(date_paiement) as dernier_paiement_date'))
                ->groupBy('fournisseur_id')
                ->get();
            foreach ($payRows as $pr) {
                $dernierPaiementByFournisseur[(int) $pr->fournisseur_id] = $pr->dernier_paiement_date;
            }
        }

        $parFournisseur = $achats->groupBy('fournisseur_id');
        $today = Carbon::today();
        $achatsRecusGlobal = $achats->where('statut', 'recu');
        $grandTotalAchats = (float) $achatsRecusGlobal->sum('montant_total');
        $grandTotalPaye = (float) $achatsRecusGlobal->sum('montant_paye');
        $grandTotalFrais = (float) $achatsRecusGlobal->sum(fn ($a) => (float) $a->frais_transport + (float) $a->frais_douane + (float) $a->frais_manutention);
        $grandTotalRemises = (float) $achatsRecusGlobal->sum('remise');

        $enriched = $fournisseurs->map(function ($f) use ($parFournisseur, $openGlobalByFournisseur, $allByFournisseur, $today, $grandTotalAchats, $articleStatsByFournisseur, $dernierPaiementByFournisseur) {
            $list = $parFournisseur->get($f->id, collect());
            $recus = $list->where('statut', 'recu');
            $enCommande = $list->where('statut', 'en_commande');
            $openList = $openGlobalByFournisseur->get($f->id, collect());
            $allList = $allByFournisseur->get($f->id, collect());

            $sousTotalMarchandises = (float) $recus->sum('sous_total_ht');
            $totalFraisApproche = (float) $recus->sum(fn ($a) => (float) $a->frais_transport + (float) $a->frais_douane + (float) $a->frais_manutention);
            $totalRemises = (float) $recus->sum('remise');
            $totalAchats = (float) $recus->sum('montant_total');
            $totalPaye = (float) $recus->sum('montant_paye');
            $dettePeriode = (float) $recus->sum('montant_restant');
            $detteGlobale401 = (float) $openList->sum('montant_restant');

            // Les factures échues sont évaluées sur l'ensemble des dettes 401 ouvertes (toutes années)
            $echuesList = $openList->filter(function ($a) use ($today) {
                return $a->date_echeance && Carbon::parse($a->date_echeance)->lt($today);
            });
            $dettesEchuesMontant = (float) $echuesList->sum('montant_restant');

            $receptionsCount = $recus->count();
            $panierMoyen = $receptionsCount > 0 ? round($totalAchats / $receptionsCount, 2) : 0;
            $tauxReglement = $totalAchats > 0 ? round(($totalPaye / $totalAchats) * 100, 1) : 100;
            $partAchatsPct = $grandTotalAchats > 0 ? round(($totalAchats / $grandTotalAchats) * 100, 1) : 0;

            $artInfo = $articleStatsByFournisseur[(int) $f->id] ?? ['articles_distincts_count' => 0, 'quantite_totale_achetee' => 0];
            $dernierAchat = $recus->max('date_commande') ?: $allList->where('statut', 'recu')->max('date_commande') ?: $allList->max('date_commande');
            $dernierAchatDate = $dernierAchat ? Carbon::parse($dernierAchat)->format('Y-m-d') : null;
            $dernierPaiementDate = $dernierPaiementByFournisseur[(int) $f->id] ?? null;

            $arr = $f->toArray();
            $arr['sous_total_marchandises'] = round($sousTotalMarchandises, 2);
            $arr['total_frais_approche'] = round($totalFraisApproche, 2);
            $arr['total_remises'] = round($totalRemises, 2);
            $arr['total_achats'] = round($totalAchats, 2);
            $arr['total_paye'] = round($totalPaye, 2);
            $arr['dette_periode'] = round($dettePeriode, 2);
            $arr['dette_globale_401'] = round($detteGlobale401, 2);
            $arr['dette_actuelle'] = round($detteGlobale401, 2);
            $arr['factures_impayees_globales'] = $openList->count();
            $arr['dettes_echues_montant'] = round($dettesEchuesMontant, 2);
            $arr['commandes_count'] = $list->count();
            $arr['receptions_count'] = $receptionsCount;
            $arr['en_commande_count'] = $enCommande->count();
            $arr['en_commande_count_globales'] = $allList->where('statut', 'en_commande')->count();
            $arr['factures_echues_count'] = $echuesList->count();
            $arr['panier_moyen'] = $panierMoyen;
            $arr['taux_reglement_pct'] = $tauxReglement;
            $arr['part_achats_pct'] = $partAchatsPct;
            $arr['articles_distincts_count'] = $artInfo['articles_distincts_count'];
            $arr['quantite_totale_achetee'] = $artInfo['quantite_totale_achetee'];
            $arr['dernier_achat_date'] = $dernierAchatDate;
            $arr['dernier_paiement_date'] = $dernierPaiementDate;
            return $arr;
        });

        $echuesGlobal = $openGlobal401->filter(function ($a) use ($today) {
            return $a->date_echeance && Carbon::parse($a->date_echeance)->lt($today);
        });
        $detteGlobale401Total = round((float) $openGlobal401->sum('montant_restant'), 2);

        $stats = [
            'total_fournisseurs' => $fournisseurs->where('is_active', true)->count(),
            'fournisseurs_actifs_achats' => $enriched->where('receptions_count', '>', 0)->count(),
            'total_achats_periode' => round($grandTotalAchats, 2),
            'total_achats' => round($grandTotalAchats, 2),
            'total_marchandises_ht' => round((float) $achatsRecusGlobal->sum('sous_total_ht'), 2),
            'total_frais_approche' => round($grandTotalFrais, 2),
            'total_remises' => round($grandTotalRemises, 2),
            'total_paye' => round($grandTotalPaye, 2),
            'dette_periode' => round((float) $achatsRecusGlobal->sum('montant_restant'), 2),
            'dette_globale_401' => $detteGlobale401Total,
            'total_dettes_401' => $detteGlobale401Total,
            'factures_impayees_globales' => $openGlobal401->count(),
            'dettes_echues_montant' => round((float) $echuesGlobal->sum('montant_restant'), 2),
            'commandes_en_attente' => $achats->where('statut', 'en_commande')->count(),
            'commandes_en_attente_globales' => $achatsAll->where('statut', 'en_commande')->count(),
            'factures_echues_count' => $echuesGlobal->count(),
            'taux_reglement_global' => $grandTotalAchats > 0 ? round(($grandTotalPaye / $grandTotalAchats) * 100, 1) : 100,
        ];

        return response()->json([
            'fournisseurs' => $enriched->values(),
            'stats' => $stats,
            'available_years' => $availableYears,
            'annee_active' => $anneeActive,
            'annee_filtre' => $anneeFiltre,
        ], 200);
    }

    /**
     * Création d'un fournisseur
     */
    public function store(Request $request)
    {
        $boutiqueId = $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'entreprise' => 'nullable|string|max:255',
            'telephone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'adresse' => 'nullable|string|max:255',
            'pays_ville' => 'nullable|string|max:120',
            'type_fournisseur' => 'nullable|string|max:40',
            'nif' => 'nullable|string|max:80',
            'rccm' => 'nullable|string|max:80',
            'delai_paiement_jours' => 'nullable|integer|min:0|max:365',
            'notes' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $fournisseur = Fournisseur::create([
            'boutique_id' => $boutiqueId,
            'nom' => $validated['nom'],
            'entreprise' => $validated['entreprise'] ?? null,
            'telephone' => $validated['telephone'] ?? null,
            'email' => $validated['email'] ?? null,
            'adresse' => $validated['adresse'] ?? null,
            'pays_ville' => $validated['pays_ville'] ?? 'Bamako, Mali',
            'type_fournisseur' => $validated['type_fournisseur'] ?? 'grossiste_local',
            'nif' => $validated['nif'] ?? null,
            'rccm' => $validated['rccm'] ?? null,
            'delai_paiement_jours' => $validated['delai_paiement_jours'] ?? 30,
            'notes' => $validated['notes'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'message' => 'Fournisseur créé avec succès',
            'fournisseur' => $fournisseur,
        ], 201);
    }

    /**
     * Mise à jour d'un fournisseur
     */
    public function update(Request $request, $id)
    {
        $boutiqueId = $this->getBoutiqueId();
        $groupIds = $this->getGroupBoutiqueIds($boutiqueId);

        $fournisseur = Fournisseur::where(function ($q) use ($groupIds) {
            $q->whereIn('boutique_id', $groupIds)
                ->orWhereNull('boutique_id');
        })->findOrFail($id);

        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'entreprise' => 'nullable|string|max:255',
            'telephone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'adresse' => 'nullable|string|max:255',
            'pays_ville' => 'nullable|string|max:120',
            'type_fournisseur' => 'nullable|string|max:40',
            'nif' => 'nullable|string|max:80',
            'rccm' => 'nullable|string|max:80',
            'delai_paiement_jours' => 'nullable|integer|min:0|max:365',
            'notes' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $fournisseur->update($validated);

        return response()->json([
            'message' => 'Fournisseur mis à jour avec succès',
            'fournisseur' => $fournisseur->fresh(),
        ], 200);
    }

    /**
     * Suppression logique d'un fournisseur
     */
    public function destroy(Request $request, $id)
    {
        $boutiqueId = $this->getBoutiqueId();
        $groupIds = $this->getGroupBoutiqueIds($boutiqueId);

        $fournisseur = Fournisseur::where(function ($q) use ($groupIds) {
            $q->whereIn('boutique_id', $groupIds)
                ->orWhereNull('boutique_id');
        })->findOrFail($id);
        $fournisseur->delete();

        return response()->json(['message' => 'Fournisseur supprimé avec succès'], 200);
    }

    /**
     * Historique 360° complet d'un fournisseur (KPIs, commandes & réceptions, règlements 401, produits fournis)
     */
    public function historique(Request $request, $id)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$this->canViewOrPayAchats($user)) {
            return response()->json([
                'error' => "Accès refusé. L'historique fournisseur n'est pas accessible à votre rôle."
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $groupIds = $this->getGroupBoutiqueIds($boutiqueId);
        $fournisseur = Fournisseur::withTrashed()
            ->where(function ($q) use ($groupIds) {
                $q->whereIn('boutique_id', $groupIds)
                    ->orWhereNull('boutique_id');
            })
            ->findOrFail($id);

        $scopeGroup = $request->boolean('scope_group', false);
        $anneeActive = Annee::resolveActiveYear((int) $boutiqueId);
        $availableYears = Annee::listAvailableYears((int) $boutiqueId, $scopeGroup);

        $achatsAllQuery = CommandeAchat::select(['id', 'date_commande', 'date_echeance', 'statut', 'montant_restant'])
            ->where('fournisseur_id', $fournisseur->id);
        if ($scopeGroup) {
            $achatsAllQuery->whereIn('boutique_id', $groupIds);
        } else {
            $achatsAllQuery->where('boutique_id', $boutiqueId);
        }
        $achatsAll = $achatsAllQuery->orderByDesc('date_commande')->orderByDesc('id')->get();

        // Ajouter les années propres aux commandes de ce fournisseur si non encore présentes
        foreach ($achatsAll as $ac) {
            if ($ac->date_commande) {
                $yr = (int) Carbon::parse($ac->date_commande)->year;
                if ($yr >= 2000 && $yr <= 2100 && !in_array($yr, $availableYears, true)) {
                    $availableYears[] = $yr;
                }
            }
        }
        $availableYears = array_values(array_unique($availableYears));
        rsort($availableYears);

        // Dettes 401 globales ouvertes (toutes années confondues, ordonnées FIFO pour règlement intégral)
        $openDebtIds = $achatsAll
            ->filter(fn ($a) => $a->statut === 'recu' && (float) $a->montant_restant > 0.005)
            ->pluck('id')
            ->all();

        $dettesOuvertes = !empty($openDebtIds)
            ? CommandeAchat::with(self::ACHAT_RELATIONS)
                ->whereIn('id', $openDebtIds)
                ->get()
                ->sortBy(function ($a) {
                    $echeance = $a->date_echeance ? Carbon::parse($a->date_echeance)->format('Y-m-d') : ($a->date_commande ? Carbon::parse($a->date_commande)->format('Y-m-d') : '9999-12-31');
                    $cmd = $a->date_commande ? Carbon::parse($a->date_commande)->format('Y-m-d') : '9999-12-31';
                    return $echeance . '|' . $cmd . '|' . str_pad((string) $a->id, 10, '0', STR_PAD_LEFT);
                })
                ->values()
            : collect();

        // Achats filtrés par exercice / plage de dates
        $achatsQuery = CommandeAchat::with(self::ACHAT_RELATIONS)
            ->where('fournisseur_id', $fournisseur->id);
        if ($scopeGroup) {
            $achatsQuery->whereIn('boutique_id', $groupIds);
        } else {
            $achatsQuery->where('boutique_id', $boutiqueId);
        }
        $anneeFiltre = $this->applyPeriodFilter($achatsQuery, $request, 'date_commande');
        $achats = $achatsQuery->orderByDesc('date_commande')->orderByDesc('id')->get();

        // Paiements rattachés au fournisseur (filtrés par date_paiement si filtre période actif)
        $allAchatIds = $achatsAll->pluck('id')->all();
        if (!empty($allAchatIds)) {
            $payQuery = PaiementFournisseur::with([
                'commandeAchat:id,reference,date_commande,numero_facture_fournisseur,montant_total,montant_paye,montant_restant,statut',
                'user:id,name',
            ])->whereIn('commande_achat_id', $allAchatIds);
            $this->applyPeriodFilter($payQuery, $request, 'date_paiement');
            $paiements = $payQuery->orderByDesc('date_paiement')->orderByDesc('id')->get();
        } else {
            $paiements = collect();
        }

        $actifs = $achats->where('statut', '!=', 'annule');
        $recus = $achats->where('statut', 'recu');
        $today = Carbon::today();

        $totalAchats = (float) $recus->sum('montant_total');
        $totalPaye = (float) $recus->sum('montant_paye');
        $dettePeriode = (float) $recus->sum('montant_restant');
        $detteGlobale401 = (float) $dettesOuvertes->sum('montant_restant');
        $echues = $dettesOuvertes->filter(fn ($a) => $a->date_echeance && Carbon::parse($a->date_echeance)->lt($today));

        // Top produits fournis & derniers prix / coûts débarqués
        $produitsMap = [];
        foreach ($recus->sortBy('date_commande') as $achat) {
            $dateCmd = $achat->date_commande ? Carbon::parse($achat->date_commande)->format('Y-m-d') : null;
            foreach ($achat->details as $det) {
                $pid = (int) $det->produit_id;
                $prod = $det->produit;
                $qte = (float) ($det->quantite_recue > 0 ? $det->quantite_recue : $det->quantite_commandee);
                if (!isset($produitsMap[$pid])) {
                    $produitsMap[$pid] = [
                        'produit_id' => $pid,
                        'nom' => $prod?->nom ?? ('Article #' . $pid),
                        'reference' => $prod?->reference,
                        'image' => $prod?->image,
                        'unite_base' => $prod?->unite_base ?? 'Unité',
                        'quantite_totale' => 0.0,
                        'montant_total_ht' => 0.0,
                        'dernier_prix_achat' => 0.0,
                        'dernier_cout_revient' => 0.0,
                        'derniere_date' => null,
                        'commandes_ids' => [],
                    ];
                }
                $produitsMap[$pid]['quantite_totale'] = round($produitsMap[$pid]['quantite_totale'] + $qte, 3);
                $produitsMap[$pid]['montant_total_ht'] = round($produitsMap[$pid]['montant_total_ht'] + (float) $det->montant_ligne, 2);
                $produitsMap[$pid]['dernier_prix_achat'] = (float) $det->prix_achat_unitaire;
                $produitsMap[$pid]['dernier_cout_revient'] = (float) ($det->cout_revient_unitaire > 0 ? $det->cout_revient_unitaire : $det->prix_achat_unitaire);
                $produitsMap[$pid]['derniere_date'] = $dateCmd;
                $produitsMap[$pid]['commandes_ids'][$achat->id] = true;
            }
        }

        $topProduits = collect($produitsMap)->map(function ($item) {
            $item['nb_commandes'] = count($item['commandes_ids']);
            unset($item['commandes_ids']);
            return $item;
        })->sortByDesc('montant_total_ht')->values();

        $receptionsCount = $recus->count();
        $kpis = [
            'commandes_count' => $actifs->count(),
            'receptions_count' => $receptionsCount,
            'en_commande_count' => $actifs->where('statut', 'en_commande')->count(),
            'sous_total_marchandises' => round((float) $recus->sum('sous_total_ht'), 2),
            'total_frais_approche' => round((float) $recus->sum(fn ($a) => (float) $a->frais_transport + (float) $a->frais_douane + (float) $a->frais_manutention), 2),
            'total_remises' => round((float) $recus->sum('remise'), 2),
            'total_achats' => round($totalAchats, 2),
            'total_paye' => round($totalPaye, 2),
            'dette_periode' => round($dettePeriode, 2),
            'dette_globale_401' => round($detteGlobale401, 2),
            'dette_actuelle' => round($detteGlobale401, 2),
            'factures_impayees_globales' => $dettesOuvertes->count(),
            'dettes_echues_montant' => round((float) $echues->sum('montant_restant'), 2),
            'factures_echues_count' => $echues->count(),
            'panier_moyen' => $receptionsCount > 0 ? round($totalAchats / $receptionsCount, 2) : 0,
            'taux_reglement_pct' => $totalAchats > 0 ? round(($totalPaye / $totalAchats) * 100, 1) : 100,
            'articles_distincts_count' => $topProduits->count(),
            'quantite_totale_achetee' => round((float) $topProduits->sum('quantite_totale'), 3),
            'nb_paiements' => $paiements->count(),
            'dernier_achat_date' => $recus->max('date_commande') ? Carbon::parse($recus->max('date_commande'))->format('Y-m-d') : null,
            'dernier_paiement_date' => $paiements->first()?->date_paiement ? Carbon::parse($paiements->first()->date_paiement)->format('Y-m-d') : null,
        ];

        return response()->json([
            'fournisseur' => $fournisseur,
            'kpis' => $kpis,
            'achats' => $achats->values(),
            'paiements' => $paiements->values(),
            'top_produits' => $topProduits,
            'dettes_ouvertes' => $dettesOuvertes,
            'available_years' => $availableYears,
            'annee_active' => $anneeActive,
            'annee_filtre' => $anneeFiltre,
        ], 200);
    }

    private function canViewOrPayAchats(?\App\Models\User $user): bool
    {
        return $user !== null
            && ($user->isAdminRole() || strtolower(trim((string) $user->role)) === 'comptable');
    }

    /**
     * Liste des bons de commande & réceptions d'achats de la boutique active
     */
    public function achatsIndex(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$this->canViewOrPayAchats($user)) {
            return response()->json([
                'error' => "Accès refusé. Les achats et réceptions fournisseurs ne sont pas accessibles à votre rôle."
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $anneeActive = Annee::resolveActiveYear((int) $boutiqueId);
        $availableYears = Annee::listAvailableYears((int) $boutiqueId);

        $query = CommandeAchat::with(self::ACHAT_RELATIONS)
            ->where('boutique_id', $boutiqueId);

        if ($request->filled('fournisseur_id')) {
            $query->where('fournisseur_id', (int) $request->input('fournisseur_id'));
        }

        if ($request->filled('statut') && $request->input('statut') !== 'tous') {
            $query->where('statut', $request->input('statut'));
        }

        $paiementStatut = $request->input('paiement_statut');
        $todayStr = Carbon::today()->format('Y-m-d');
        if ($paiementStatut === 'dette') {
            $query->where('montant_restant', '>', 0)->where('statut', 'recu');
        } elseif ($paiementStatut === 'solde') {
            $query->where('montant_restant', '<=', 0)->where('statut', '!=', 'annule');
        } elseif ($paiementStatut === 'en_retard') {
            $query->where('montant_restant', '>', 0)
                ->where('statut', 'recu')
                ->whereNotNull('date_echeance')
                ->where('date_echeance', '<', $todayStr);
        }

        // Ne jamais masquer les dettes 401 antérieures lorsque l'on filtre par paiement_statut=dette|en_retard
        $strictPeriod = $request->boolean('strict_period', false);
        if (!in_array($paiementStatut, ['dette', 'en_retard'], true) || $strictPeriod) {
            $anneeFiltre = $this->applyPeriodFilter($query, $request, 'date_commande');
        } else {
            $anneeFiltre = trim((string) $request->input('annee', 'tous')) ?: 'tous';
        }

        $achats = $query->orderByDesc('date_commande')->orderByDesc('id')->get();

        // Toutes les dettes 401 ouvertes (toutes années confondues) en ordre FIFO
        $dettesOuvertes = CommandeAchat::with(self::ACHAT_RELATIONS)
            ->where('boutique_id', $boutiqueId)
            ->where('statut', 'recu')
            ->where('montant_restant', '>', 0)
            ->get()
            ->sortBy(function ($a) {
                $echeance = $a->date_echeance ? Carbon::parse($a->date_echeance)->format('Y-m-d') : ($a->date_commande ? Carbon::parse($a->date_commande)->format('Y-m-d') : '9999-12-31');
                $cmd = $a->date_commande ? Carbon::parse($a->date_commande)->format('Y-m-d') : '9999-12-31';
                return $echeance . '|' . $cmd . '|' . str_pad((string) $a->id, 10, '0', STR_PAD_LEFT);
            })
            ->values();

        // Stats globales & période de la boutique active
        $allBoutiqueAchats = CommandeAchat::select(['id', 'statut', 'montant_restant', 'date_echeance'])
            ->where('boutique_id', $boutiqueId)
            ->where('statut', '!=', 'annule')
            ->get();
        $open401 = $allBoutiqueAchats->filter(fn ($a) => $a->statut === 'recu' && (float) $a->montant_restant > 0.005);
        $today = Carbon::today();
        $achatsRecusPeriode = $achats->where('statut', 'recu');
        $detteGlobale401 = round((float) $open401->sum('montant_restant'), 2);

        $stats = [
            'total_achats' => round((float) $achatsRecusPeriode->sum('montant_total'), 2),
            'total_achats_periode' => round((float) $achatsRecusPeriode->sum('montant_total'), 2),
            'total_frais_approche' => round((float) $achatsRecusPeriode->sum(function ($a) {
                return (float) $a->frais_transport + (float) $a->frais_douane + (float) $a->frais_manutention;
            }), 2),
            'dette_globale_401' => $detteGlobale401,
            'total_dettes_401' => $detteGlobale401,
            'factures_impayees_globales' => $open401->count(),
            'commandes_en_attente' => $allBoutiqueAchats->where('statut', 'en_commande')->count(),
            'dettes_en_retard' => round((float) $open401->filter(function ($a) use ($today) {
                return $a->date_echeance && Carbon::parse($a->date_echeance)->lt($today);
            })->sum('montant_restant'), 2),
        ];

        return response()->json([
            'achats' => $achats,
            'dettes_ouvertes' => $dettesOuvertes,
            'stats' => $stats,
            'available_years' => $availableYears,
            'annee_active' => $anneeActive,
            'annee_filtre' => $anneeFiltre,
        ], 200);
    }

    /**
     * Détail d'un achat / bon de commande fournisseur
     */
    public function achatShow(Request $request, $id)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$this->canViewOrPayAchats($user)) {
            return response()->json([
                'error' => "Accès refusé. Les achats et réceptions fournisseurs ne sont pas accessibles à votre rôle."
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();
        $achat = CommandeAchat::with(self::ACHAT_RELATIONS)
            ->where('boutique_id', $boutiqueId)
            ->findOrFail($id);

        return response()->json(['achat' => $achat], 200);
    }

    /**
     * Création d'un Bon de Commande (en_commande) ou Réception d'Achat directe (recu)
     */
    public function achatStore(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$user || !$user->canManageReappro()) {
            return response()->json([
                'error' => "Accès refusé. Les achats et réceptions de stock sont strictement réservés à l'administrateur."
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'fournisseur_id' => 'nullable|exists:fournisseurs,id',
            'entrepot_destination_id' => 'nullable|integer|exists:boutiques,id',
            'vers_reserve' => 'nullable|boolean',
            'ventilation' => 'nullable|array',
            'ventilation.*.boutique_id' => 'required_with:ventilation|integer|exists:boutiques,id',
            'ventilation.*.pourcentage' => 'required_with:ventilation|numeric|min:0|max:100',
            'statut' => 'nullable|in:en_commande,recu',
            'type_paiement' => 'nullable|in:comptant,credit,mixte',
            'moyen_paiement' => 'nullable|string|max:40',
            'frais_transport' => 'nullable|numeric|min:0',
            'frais_douane' => 'nullable|numeric|min:0',
            'frais_manutention' => 'nullable|numeric|min:0',
            'remise' => 'nullable|numeric|min:0',
            'montant_paye' => 'nullable|numeric|min:0',
            'date_commande' => 'nullable|date',
            'date_echeance' => 'nullable|date',
            'numero_facture_fournisseur' => 'nullable|string|max:100',
            'note' => 'nullable|string',
            'lignes' => 'required|array|min:1',
            'lignes.*.produit_id' => 'required|exists:produits,id',
            'lignes.*.quantite' => 'nullable|numeric|min:0',
            'lignes.*.nombre_colis' => 'nullable|numeric|min:0',
            'lignes.*.quantite_conditionnement' => 'nullable|numeric|min:0.001',
            'lignes.*.unite_achat' => 'nullable|string|max:60',
            'lignes.*.prix_achat_unitaire' => 'required|numeric|min:0',
        ]);

        // Sécuriser que les dépôts cibles appartiennent au groupe de l'établissement actif
        $activeBoutique = Boutique::find($boutiqueId);
        $allowedDepotIds = $activeBoutique ? $activeBoutique->getRootBoutique()->getGroupBoutiqueIds() : [(int) $boutiqueId];

        $entrepotDestId = !empty($validated['entrepot_destination_id'])
            ? (int) $validated['entrepot_destination_id']
            : (int) $boutiqueId;
        if (!in_array($entrepotDestId, $allowedDepotIds, true)) {
            return response()->json(['message' => "L'établissement de destination sélectionné n'appartient pas à votre groupe."], 422);
        }

        $ventilationClean = [];
        if (!empty($validated['ventilation'])) {
            $sumPct = 0;
            foreach ($validated['ventilation'] as $v) {
                $vId = (int) $v['boutique_id'];
                $pct = round((float) $v['pourcentage'], 2);
                if ($pct <= 0) {
                    continue;
                }
                if (!in_array($vId, $allowedDepotIds, true)) {
                    return response()->json(['message' => "Un des établissements de ventilation n'appartient pas à votre groupe."], 422);
                }
                $ventilationClean[] = ['boutique_id' => $vId, 'pourcentage' => $pct];
                $sumPct += $pct;
            }
            if (!empty($ventilationClean) && abs($sumPct - 100) > 0.5) {
                return response()->json(['message' => "La somme des pourcentages de ventilation doit être égale à 100% (actuellement {$sumPct}%)."], 422);
            }
        }
        $versReserve = (bool) ($validated['vers_reserve'] ?? false);

        $statut = $validated['statut'] ?? 'recu';
        $typePaiement = $validated['type_paiement'] ?? 'comptant';
        $moyenPaiement = $validated['moyen_paiement'] ?? ($typePaiement === 'credit' ? 'credit' : 'especes');
        $fraisTransport = round((float) ($validated['frais_transport'] ?? 0), 2);
        $fraisDouane = round((float) ($validated['frais_douane'] ?? 0), 2);
        $fraisManutention = round((float) ($validated['frais_manutention'] ?? 0), 2);
        $remise = round((float) ($validated['remise'] ?? 0), 2);
        $dateCommande = $validated['date_commande'] ?? now()->format('Y-m-d');

        // Normaliser et valider chaque ligne
        $preparedLines = [];
        $sousTotalHt = 0;
        $totalQuantite = 0;

        foreach ($validated['lignes'] as $ligne) {
            $produit = Produit::findOrFail($ligne['produit_id']);
            $qCond = round((float) ($ligne['quantite_conditionnement'] ?? $produit->quantite_conditionnement ?? 1), 3);
            if ($qCond <= 0) {
                $qCond = 1;
            }
            $nbColis = isset($ligne['nombre_colis']) ? round((float) $ligne['nombre_colis'], 3) : null;
            $qteUnites = round((float) ($ligne['quantite'] ?? 0), 3);
            if ($qteUnites <= 0 && $nbColis && $nbColis > 0) {
                $qteUnites = round($nbColis * $qCond, 3);
            }
            if ($qteUnites <= 0) {
                continue;
            }

            $prixAchatUnitaire = round((float) $ligne['prix_achat_unitaire'], 2);
            $montantLigne = round($qteUnites * $prixAchatUnitaire, 2);
            $sousTotalHt += $montantLigne;
            $totalQuantite += $qteUnites;

            $preparedLines[] = [
                'produit_id' => $produit->id,
                'unite_achat' => $ligne['unite_achat'] ?? ($nbColis ? ($produit->unite_conditionnement ?: 'Colis') : ($produit->unite_base ?: 'Unité')),
                'quantite_conditionnement' => $qCond,
                'nombre_colis' => $nbColis,
                'quantite_commandee' => $qteUnites,
                'quantite_recue' => $statut === 'recu' ? $qteUnites : 0,
                'prix_achat_unitaire' => $prixAchatUnitaire,
                'montant_ligne' => $montantLigne,
            ];
        }

        if (count($preparedLines) === 0) {
            return response()->json(['message' => 'Veuillez saisir au moins une quantité valide (> 0).'], 422);
        }

        $totalFrais = round($fraisTransport + $fraisDouane + $fraisManutention, 2);
        $montantTotal = max(0, round($sousTotalHt + $totalFrais - $remise, 2));

        // Répartition proportionnelle des frais d'approche pour le coût de revient débarqué
        foreach ($preparedLines as $idx => $pl) {
            $qte = $pl['quantite_commandee'];
            if ($totalFrais > 0 && $qte > 0) {
                if ($sousTotalHt > 0) {
                    $partFrais = $totalFrais * ($pl['montant_ligne'] / $sousTotalHt);
                } else {
                    $partFrais = $totalQuantite > 0 ? $totalFrais * ($qte / $totalQuantite) : 0;
                }
                $fraisUnitaire = round($partFrais / $qte, 2);
            } else {
                $fraisUnitaire = 0;
            }
            $preparedLines[$idx]['frais_approche_unitaire'] = $fraisUnitaire;
            $preparedLines[$idx]['cout_revient_unitaire'] = round($pl['prix_achat_unitaire'] + $fraisUnitaire, 2);
        }

        if ($typePaiement === 'comptant') {
            $montantPaye = $montantTotal;
            $montantRestant = 0;
        } elseif ($typePaiement === 'credit') {
            $montantPaye = 0;
            $montantRestant = $montantTotal;
        } else {
            $montantPaye = min($montantTotal, max(0, round((float) ($validated['montant_paye'] ?? 0), 2)));
            $montantRestant = max(0, round($montantTotal - $montantPaye, 2));
        }

        $dateEcheance = $validated['date_echeance'] ?? null;
        if ($montantRestant > 0 && empty($dateEcheance)) {
            $fournisseur = !empty($validated['fournisseur_id']) ? Fournisseur::find($validated['fournisseur_id']) : null;
            $delai = $fournisseur ? (int) $fournisseur->delai_paiement_jours : 30;
            $dateEcheance = Carbon::parse($dateCommande)->addDays(max(0, $delai))->format('Y-m-d');
        }

        $achat = DB::transaction(function () use (
            $boutiqueId,
            $entrepotDestId,
            $versReserve,
            $ventilationClean,
            $user,
            $validated,
            $statut,
            $typePaiement,
            $moyenPaiement,
            $sousTotalHt,
            $fraisTransport,
            $fraisDouane,
            $fraisManutention,
            $remise,
            $montantTotal,
            $montantPaye,
            $montantRestant,
            $dateCommande,
            $dateEcheance,
            $preparedLines
        ) {
            do {
                $reference = 'ACH-' . date('Ymd') . '-' . Str::upper(Str::random(4));
            } while (CommandeAchat::where('reference', $reference)->exists());

            $achat = CommandeAchat::create([
                'reference' => $reference,
                'boutique_id' => $boutiqueId,
                'entrepot_destination_id' => $entrepotDestId,
                'vers_reserve' => $versReserve,
                'fournisseur_id' => $validated['fournisseur_id'] ?? null,
                'user_id' => $user?->id,
                'statut' => $statut,
                'type_paiement' => $typePaiement,
                'moyen_paiement' => $moyenPaiement,
                'sous_total_ht' => round($sousTotalHt, 2),
                'frais_transport' => $fraisTransport,
                'frais_douane' => $fraisDouane,
                'frais_manutention' => $fraisManutention,
                'remise' => $remise,
                'montant_total' => $montantTotal,
                'montant_paye' => $montantPaye,
                'montant_restant' => $montantRestant,
                'date_commande' => $dateCommande,
                'date_echeance' => $dateEcheance,
                'date_reception' => $statut === 'recu' ? now() : null,
                'numero_facture_fournisseur' => $validated['numero_facture_fournisseur'] ?? null,
                'note' => $validated['note'] ?? null,
                'ventilation_json' => !empty($ventilationClean) ? $ventilationClean : null,
            ]);

            foreach ($preparedLines as $lineData) {
                $lineData['commande_achat_id'] = $achat->id;
                CommandeAchatDetail::create($lineData);
            }

            if ($statut === 'recu') {
                if ($montantPaye > 0) {
                    PaiementFournisseur::create([
                        'commande_achat_id' => $achat->id,
                        'fournisseur_id' => $achat->fournisseur_id,
                        'boutique_id' => $boutiqueId,
                        'user_id' => $user?->id,
                        'montant' => $montantPaye,
                        'moyen_paiement' => $moyenPaiement === 'credit' ? 'especes' : $moyenPaiement,
                        'reference_paiement' => $achat->numero_facture_fournisseur,
                        'date_paiement' => $dateCommande,
                        'note' => $montantRestant > 0 ? 'Acompte initial à la réception' : 'Règlement comptant à la réception',
                    ]);
                }

                self::appliquerReceptionStockEtCompta($achat, $user?->id);
            }

            return $achat;
        });

        return response()->json([
            'message' => $statut === 'recu'
                ? 'Réception enregistrée, stock et comptabilité (401/601/611) mis à jour.'
                : 'Bon de commande fournisseur créé et mis en attente de réception.',
            'achat' => $achat->load(self::ACHAT_RELATIONS),
        ], 201);
    }

    /**
     * Valider la réception en stock d'un bon de commande 'en_commande'
     */
    public function receptionner(Request $request, $id)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$user || !$user->canManageReappro()) {
            return response()->json([
                'error' => "Accès refusé. Les achats et réceptions de stock sont strictement réservés à l'administrateur."
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();

        $achat = CommandeAchat::with(['details.produit', 'fournisseur', 'paiements'])
            ->where('boutique_id', $boutiqueId)
            ->findOrFail($id);

        if ($achat->statut === 'recu') {
            return response()->json(['message' => 'Ce bon de commande a déjà été réceptionné en stock.'], 400);
        }
        if ($achat->statut === 'annule') {
            return response()->json(['message' => 'Impossible de réceptionner une commande annulée.'], 400);
        }

        DB::transaction(function () use ($achat, $user) {
            foreach ($achat->details as $detail) {
                $detail->update(['quantite_recue' => $detail->quantite_commandee]);
            }

            $achat->update([
                'statut' => 'recu',
                'date_reception' => now(),
            ]);

            if ((float) $achat->montant_paye > 0 && $achat->paiements()->count() === 0) {
                PaiementFournisseur::create([
                    'commande_achat_id' => $achat->id,
                    'fournisseur_id' => $achat->fournisseur_id,
                    'boutique_id' => $achat->boutique_id,
                    'user_id' => $user?->id,
                    'montant' => $achat->montant_paye,
                    'moyen_paiement' => $achat->moyen_paiement === 'credit' ? 'especes' : $achat->moyen_paiement,
                    'reference_paiement' => $achat->numero_facture_fournisseur,
                    'date_paiement' => now()->format('Y-m-d'),
                    'note' => (float) $achat->montant_restant > 0
                        ? 'Acompte enregistré à la réception'
                        : 'Règlement comptant à la réception',
                ]);
            }

            self::appliquerReceptionStockEtCompta($achat->fresh(['details.produit', 'fournisseur']), $user?->id);
        });

        return response()->json([
            'message' => 'Marchandises réceptionnées en stock et comptabilisées avec succès.',
            'achat' => $achat->fresh(self::ACHAT_RELATIONS),
        ], 200);
    }

    /**
     * Enregistrer un règlement sur une dette fournisseur (Compte 401 SYSCOHADA)
     */
    public function enregistrerPaiement(Request $request, $id)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$this->canViewOrPayAchats($user)) {
            return response()->json([
                'error' => "Accès refusé. Le règlement des achats fournisseurs n'est pas accessible à votre rôle."
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();

        $achat = CommandeAchat::with(['fournisseur'])
            ->where('boutique_id', $boutiqueId)
            ->findOrFail($id);

        if ($achat->statut === 'annule') {
            return response()->json(['message' => 'Impossible de régler une commande annulée.'], 400);
        }

        if ((float) $achat->montant_restant <= 0) {
            return response()->json(['message' => 'Cette facture fournisseur est déjà entièrement soldée.'], 400);
        }

        $validated = $request->validate([
            'montant' => 'required|numeric|min:1',
            'moyen_paiement' => 'required|string|max:40',
            'reference_paiement' => 'nullable|string|max:120',
            'date_paiement' => 'nullable|date',
            'note' => 'nullable|string|max:255',
        ]);

        $montant = min(round((float) $validated['montant'], 2), round((float) $achat->montant_restant, 2));
        $datePaiement = $validated['date_paiement'] ?? now()->format('Y-m-d');

        try {
            app(ComptaService::class)->assertDateNonVerrouillee((int) $achat->boutique_id, $datePaiement);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $paiement = DB::transaction(function () use ($achat, $user, $validated, $montant, $datePaiement) {
            $paiement = PaiementFournisseur::create([
                'commande_achat_id' => $achat->id,
                'fournisseur_id' => $achat->fournisseur_id,
                'boutique_id' => $achat->boutique_id,
                'user_id' => $user?->id,
                'montant' => $montant,
                'moyen_paiement' => $validated['moyen_paiement'],
                'reference_paiement' => $validated['reference_paiement'] ?? null,
                'date_paiement' => $datePaiement,
                'note' => $validated['note'] ?? null,
            ]);

            $nouveauPaye = round((float) $achat->montant_paye + $montant, 2);
            $nouveauRestant = max(0, round((float) $achat->montant_total - $nouveauPaye, 2));

            $achat->update([
                'montant_paye' => $nouveauPaye,
                'montant_restant' => $nouveauRestant,
            ]);

            // Écriture SYSCOHADA : Débit 401 / Crédit 571 (ou 521 si virement/chèque)
            app(ComptaService::class)->enregistrerPaiementFournisseur($paiement, $achat);

            return $paiement;
        });

        return response()->json([
            'message' => 'Règlement fournisseur enregistré et imputé au compte 401 avec succès.',
            'paiement' => $paiement->load('user:id,name'),
            'achat' => $achat->fresh(self::ACHAT_RELATIONS),
        ], 201);
    }

    /**
     * Règlement global ou intégral (100%) de toutes les dettes 401 ouvertes d'un fournisseur (ventilation FIFO).
     * Vérifie uniquement le verrouillage comptable sur la date du NOUVEAU règlement, jamais sur la date d'origine.
     */
    public function payerDettesFournisseur(Request $request, $id)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$this->canViewOrPayAchats($user)) {
            return response()->json([
                'error' => "Accès refusé. Le règlement des dettes fournisseurs n'est pas accessible à votre rôle."
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'payer_integralite' => 'nullable|boolean',
            'montant' => 'nullable|numeric|min:1',
            'moyen_paiement' => 'required|string|max:40',
            'reference_paiement' => 'nullable|string|max:120',
            'date_paiement' => 'nullable|date',
            'note' => 'nullable|string|max:255',
            'scope_group' => 'nullable|boolean',
        ]);

        $payerIntegralite = $request->boolean('payer_integralite', false);
        if (!$payerIntegralite && empty($validated['montant'])) {
            return response()->json([
                'message' => "Veuillez saisir un montant à régler ou cocher « Tout solder (100%) »."
            ], 422);
        }

        $datePaiement = !empty($validated['date_paiement'])
            ? Carbon::parse($validated['date_paiement'])->format('Y-m-d')
            : now()->format('Y-m-d');
        $scopeGroup = $request->boolean('scope_group', false);

        $groupIds = $this->getGroupBoutiqueIds($boutiqueId);
        $fournisseur = Fournisseur::withTrashed()
            ->where(function ($q) use ($groupIds) {
                $q->whereIn('boutique_id', $groupIds)
                    ->orWhereNull('boutique_id');
            })
            ->findOrFail($id);

        $comptaService = app(ComptaService::class);
        try {
            $comptaService->assertDateNonVerrouillee((int) $boutiqueId, $datePaiement);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $result = DB::transaction(function () use ($fournisseur, $boutiqueId, $groupIds, $scopeGroup, $user, $validated, $payerIntegralite, $datePaiement, $comptaService) {
            $query = CommandeAchat::with('fournisseur')
                ->where('fournisseur_id', $fournisseur->id)
                ->where('statut', 'recu')
                ->where('montant_restant', '>', 0);

            if ($scopeGroup) {
                $query->whereIn('boutique_id', $groupIds);
            } else {
                $query->where('boutique_id', $boutiqueId);
            }

            $achatsOuverts = $query->lockForUpdate()->get()
                ->sortBy(function ($a) {
                    $echeance = $a->date_echeance ? Carbon::parse($a->date_echeance)->format('Y-m-d') : ($a->date_commande ? Carbon::parse($a->date_commande)->format('Y-m-d') : '9999-12-31');
                    $cmd = $a->date_commande ? Carbon::parse($a->date_commande)->format('Y-m-d') : '9999-12-31';
                    return $echeance . '|' . $cmd . '|' . str_pad((string) $a->id, 10, '0', STR_PAD_LEFT);
                })
                ->values();

            if ($achatsOuverts->isEmpty()) {
                throw ValidationException::withMessages([
                    'dettes' => ["Ce fournisseur n'a aucune dette 401 réceptionnée en attente de règlement."],
                ]);
            }

            // Vérifier la date de règlement uniquement sur les établissements concernés
            $touchedBoutiques = $achatsOuverts->pluck('boutique_id')->unique()->values()->all();
            foreach ($touchedBoutiques as $tid) {
                try {
                    $comptaService->assertDateNonVerrouillee((int) $tid, $datePaiement);
                } catch (\Exception $e) {
                    throw ValidationException::withMessages(['date_paiement' => [$e->getMessage()]]);
                }
            }

            $totalDu = round((float) $achatsOuverts->sum('montant_restant'), 2);
            $montantCible = $payerIntegralite
                ? $totalDu
                : min(round((float) $validated['montant'], 2), $totalDu);

            if ($montantCible <= 0) {
                throw ValidationException::withMessages([
                    'montant' => ['Le montant à régler doit être supérieur à zéro.'],
                ]);
            }

            $restantAVentiler = $montantCible;
            $paiementsCrees = [];
            $repartitions = [];
            $facturesSoldeesCount = 0;
            $facturesPartiellesCount = 0;

            $noteBase = trim((string) ($validated['note'] ?? ''));
            $defaultLabel = $payerIntegralite
                ? 'Solde intégral global 401 (FIFO)'
                : 'Règlement global groupé 401 (FIFO)';

            foreach ($achatsOuverts as $achat) {
                if ($restantAVentiler <= 0.005) {
                    break;
                }

                $duFacture = round((float) $achat->montant_restant, 2);
                if ($duFacture <= 0.005) {
                    continue;
                }

                $aPayer = min($restantAVentiler, $duFacture);
                $aPayer = round($aPayer, 2);
                $nouveauPaye = round((float) $achat->montant_paye + $aPayer, 2);
                $nouveauRestant = max(0, round((float) $achat->montant_total - $nouveauPaye, 2));
                if ($nouveauRestant <= 0.01) {
                    $nouveauRestant = 0;
                    $nouveauPaye = round((float) $achat->montant_total, 2);
                    $facturesSoldeesCount++;
                } else {
                    $facturesPartiellesCount++;
                }

                $paiement = PaiementFournisseur::create([
                    'commande_achat_id' => $achat->id,
                    'fournisseur_id' => $fournisseur->id,
                    'boutique_id' => $achat->boutique_id,
                    'user_id' => $user?->id,
                    'montant' => $aPayer,
                    'moyen_paiement' => $validated['moyen_paiement'],
                    'reference_paiement' => $validated['reference_paiement'] ?? null,
                    'date_paiement' => $datePaiement,
                    'note' => $noteBase !== '' ? "{$defaultLabel} — {$noteBase}" : $defaultLabel,
                ]);

                $achat->update([
                    'montant_paye' => $nouveauPaye,
                    'montant_restant' => $nouveauRestant,
                ]);

                // Écriture SYSCOHADA équilibrée : Débit 401 / Crédit 571 ou 521
                $comptaService->enregistrerPaiementFournisseur($paiement, $achat);

                $paiementsCrees[] = $paiement->load('user:id,name');
                $repartitions[] = [
                    'commande_achat_id' => $achat->id,
                    'reference' => $achat->reference,
                    'date_commande' => $achat->date_commande ? Carbon::parse($achat->date_commande)->format('Y-m-d') : null,
                    'montant_regle' => $aPayer,
                    'nouveau_restant' => $nouveauRestant,
                    'soldee' => $nouveauRestant <= 0.01,
                ];

                $restantAVentiler = round($restantAVentiler - $aPayer, 2);
            }

            foreach ($touchedBoutiques as $tid) {
                BoutiqueCacheService::bump((int) $tid, ['dashboard', 'fournisseurs']);
            }

            $soldeRestantGlobal = max(0, round($totalDu - ($montantCible - $restantAVentiler), 2));

            return [
                'fournisseur_id' => $fournisseur->id,
                'fournisseur_nom' => $fournisseur->entreprise ?: $fournisseur->nom,
                'montant_total_regle' => round($montantCible - $restantAVentiler, 2),
                'factures_soldees_count' => $facturesSoldeesCount,
                'factures_partielles_count' => $facturesPartiellesCount,
                'solde_restant_global' => $soldeRestantGlobal,
                'paiements' => $paiementsCrees,
                'repartitions' => $repartitions,
            ];
        });

        $msg = $result['solde_restant_global'] <= 0.01
            ? "Toutes les dettes 401 de {$result['fournisseur_nom']} sont intégralement soldées ({$result['factures_soldees_count']} facture(s))."
            : "Règlement global FIFO enregistré : " . number_format($result['montant_total_regle'], 0, ',', ' ') . " F répartis ({$result['factures_soldees_count']} soldée(s), {$result['factures_partielles_count']} partielle(s)).";

        return response()->json(array_merge(['message' => $msg], $result), 200);
    }

    /**
     * Réajuster un bon de commande ou une réception déjà validée (y compris après paiements).
     * Réconcilie atomiquement les stocks (quantités, réserve, CUMP, inventaire), les règlements
     * et la comptabilité SYSCOHADA (601 / 611 / 401 / trésorerie).
     */
    public function reajusterAchat(Request $request, $id)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$user || !$user->canManageReappro()) {
            return response()->json([
                'error' => "Accès refusé. Le réajustement d'achats et réceptions est strictement réservé à l'administrateur."
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $achat = CommandeAchat::with(['details', 'paiements', 'fournisseur'])
            ->where('boutique_id', $boutiqueId)
            ->findOrFail($id);

        if ($achat->statut === 'annule') {
            return response()->json(['message' => 'Impossible de réajuster une commande annulée.'], 422);
        }

        $validated = $request->validate([
            'fournisseur_id' => 'nullable|exists:fournisseurs,id',
            'entrepot_destination_id' => 'nullable|integer|exists:boutiques,id',
            'vers_reserve' => 'nullable|boolean',
            'ventilation' => 'nullable|array',
            'ventilation.*.boutique_id' => 'required_with:ventilation|integer|exists:boutiques,id',
            'ventilation.*.pourcentage' => 'required_with:ventilation|numeric|min:0|max:100',
            'statut' => 'nullable|in:en_commande,recu',
            'type_paiement' => 'nullable|in:comptant,credit,mixte',
            'moyen_paiement' => 'nullable|string|max:40',
            'frais_transport' => 'nullable|numeric|min:0',
            'frais_douane' => 'nullable|numeric|min:0',
            'frais_manutention' => 'nullable|numeric|min:0',
            'remise' => 'nullable|numeric|min:0',
            'montant_paye' => 'nullable|numeric|min:0',
            'date_commande' => 'required|date',
            'date_reception' => 'nullable|date',
            'date_echeance' => 'nullable|date',
            'numero_facture_fournisseur' => 'nullable|string|max:100',
            'note' => 'nullable|string',
            'motif_ajustement' => 'nullable|string|max:500',
            'lignes' => 'required|array|min:1',
            'lignes.*.produit_id' => 'required|exists:produits,id',
            'lignes.*.quantite' => 'nullable|numeric|min:0',
            'lignes.*.nombre_colis' => 'nullable|numeric|min:0',
            'lignes.*.quantite_conditionnement' => 'nullable|numeric|min:0.001',
            'lignes.*.unite_achat' => 'nullable|string|max:60',
            'lignes.*.prix_achat_unitaire' => 'required|numeric|min:0',
        ]);

        // Un achat déjà réceptionné ne peut pas revenir en "en_commande"
        $ancienStatut = $achat->statut;
        $targetStatut = $ancienStatut === 'recu'
            ? 'recu'
            : (($validated['statut'] ?? $ancienStatut) === 'recu' ? 'recu' : 'en_commande');

        $activeBoutique = Boutique::find($boutiqueId);
        $allowedDepotIds = $activeBoutique ? $activeBoutique->getRootBoutique()->getGroupBoutiqueIds() : [(int) $boutiqueId];

        $entrepotDestId = !empty($validated['entrepot_destination_id'])
            ? (int) $validated['entrepot_destination_id']
            : (int) ($achat->entrepot_destination_id ?: $boutiqueId);
        if (!in_array($entrepotDestId, $allowedDepotIds, true)) {
            return response()->json(['message' => "L'établissement de destination sélectionné n'appartient pas à votre groupe."], 422);
        }

        $ventilationClean = [];
        if (!empty($validated['ventilation'])) {
            $sumPct = 0;
            foreach ($validated['ventilation'] as $v) {
                $vId = (int) $v['boutique_id'];
                $pct = round((float) $v['pourcentage'], 2);
                if ($pct <= 0) {
                    continue;
                }
                if (!in_array($vId, $allowedDepotIds, true)) {
                    return response()->json(['message' => "Un des établissements de ventilation n'appartient pas à votre groupe."], 422);
                }
                $ventilationClean[] = ['boutique_id' => $vId, 'pourcentage' => $pct];
                $sumPct += $pct;
            }
            if (!empty($ventilationClean) && abs($sumPct - 100) > 0.5) {
                return response()->json(['message' => "La somme des pourcentages de ventilation doit être égale à 100% (actuellement {$sumPct}%)."], 422);
            }
        }
        $versReserve = (bool) ($validated['vers_reserve'] ?? $achat->vers_reserve);

        $fraisTransport = round((float) ($validated['frais_transport'] ?? 0), 2);
        $fraisDouane = round((float) ($validated['frais_douane'] ?? 0), 2);
        $fraisManutention = round((float) ($validated['frais_manutention'] ?? 0), 2);
        $remise = round((float) ($validated['remise'] ?? 0), 2);
        $dateCommande = Carbon::parse($validated['date_commande'])->format('Y-m-d');
        $dateReception = $targetStatut === 'recu'
            ? (!empty($validated['date_reception'])
                ? Carbon::parse($validated['date_reception'])
                : ($achat->date_reception ?: now()))
            : null;
        $motif = trim((string) ($validated['motif_ajustement'] ?? ''));

        // Préparation et calcul des lignes
        $preparedLines = [];
        $sousTotalHt = 0;
        $totalQuantite = 0;
        foreach ($validated['lignes'] as $ligne) {
            $produit = Produit::findOrFail($ligne['produit_id']);
            $qCond = round((float) ($ligne['quantite_conditionnement'] ?? $produit->quantite_conditionnement ?? 1), 3);
            if ($qCond <= 0) {
                $qCond = 1;
            }
            $nbColis = isset($ligne['nombre_colis']) ? round((float) $ligne['nombre_colis'], 3) : null;
            $qteUnites = round((float) ($ligne['quantite'] ?? 0), 3);
            if ($qteUnites <= 0 && $nbColis && $nbColis > 0) {
                $qteUnites = round($nbColis * $qCond, 3);
            }
            if ($qteUnites <= 0) {
                continue;
            }

            $prixAchatUnitaire = round((float) $ligne['prix_achat_unitaire'], 2);
            $montantLigne = round($qteUnites * $prixAchatUnitaire, 2);
            $sousTotalHt += $montantLigne;
            $totalQuantite += $qteUnites;

            $preparedLines[] = [
                'produit_id' => $produit->id,
                'unite_achat' => $ligne['unite_achat'] ?? ($nbColis ? ($produit->unite_conditionnement ?: 'Colis') : ($produit->unite_base ?: 'Unité')),
                'quantite_conditionnement' => $qCond,
                'nombre_colis' => $nbColis,
                'quantite_commandee' => $qteUnites,
                'quantite_recue' => $targetStatut === 'recu' ? $qteUnites : 0,
                'prix_achat_unitaire' => $prixAchatUnitaire,
                'montant_ligne' => $montantLigne,
            ];
        }

        if (count($preparedLines) === 0) {
            return response()->json(['message' => 'Veuillez saisir au moins une quantité valide (> 0).'], 422);
        }

        $totalFrais = round($fraisTransport + $fraisDouane + $fraisManutention, 2);
        $nouveauTotal = max(0, round($sousTotalHt + $totalFrais - $remise, 2));

        foreach ($preparedLines as $idx => $pl) {
            $qte = $pl['quantite_commandee'];
            if ($totalFrais > 0 && $qte > 0) {
                $partFrais = $sousTotalHt > 0
                    ? $totalFrais * ($pl['montant_ligne'] / $sousTotalHt)
                    : ($totalQuantite > 0 ? $totalFrais * ($qte / $totalQuantite) : 0);
                $fraisUnitaire = round($partFrais / $qte, 2);
            } else {
                $fraisUnitaire = 0;
            }
            $preparedLines[$idx]['frais_approche_unitaire'] = $fraisUnitaire;
            $preparedLines[$idx]['cout_revient_unitaire'] = round($pl['prix_achat_unitaire'] + $fraisUnitaire, 2);
        }

        $dateEcheance = $validated['date_echeance'] ?? null;

        $achatMisAJour = DB::transaction(function () use (
            $achat,
            $user,
            $validated,
            $boutiqueId,
            $entrepotDestId,
            $versReserve,
            $ventilationClean,
            $ancienStatut,
            $targetStatut,
            $fraisTransport,
            $fraisDouane,
            $fraisManutention,
            $remise,
            $sousTotalHt,
            $nouveauTotal,
            $dateCommande,
            $dateReception,
            $dateEcheance,
            $preparedLines,
            $motif
        ) {
            $achat = CommandeAchat::with(['details', 'paiements', 'fournisseur'])
                ->lockForUpdate()
                ->findOrFail($achat->id);

            $ancienTotal = round((float) $achat->montant_total, 2);
            $ancienPaye = round((float) $achat->montant_paye, 2);

            // Vérification période verrouillée si stock/compta impacté
            $comptaService = app(ComptaService::class);
            if ($ancienStatut === 'recu' || $targetStatut === 'recu') {
                $oldDateCheck = $achat->date_reception
                    ? Carbon::parse($achat->date_reception)->format('Y-m-d')
                    : Carbon::parse($achat->date_commande)->format('Y-m-d');
                $newDateCheck = $dateReception ? $dateReception->format('Y-m-d') : $dateCommande;
                try {
                    $comptaService->assertDateNonVerrouillee($boutiqueId, $oldDateCheck);
                    $comptaService->assertDateNonVerrouillee($boutiqueId, $newDateCheck);
                } catch (\Exception $e) {
                    throw ValidationException::withMessages(['compta' => [$e->getMessage()]]);
                }
            }

            $touchedDepots = [$boutiqueId];

            // 1. Réconciliation atomique du stock (quantités, réserve, CUMP, inventaire)
            if ($ancienStatut === 'recu' || $targetStatut === 'recu') {
                $oldDist = $ancienStatut === 'recu'
                    ? self::buildStockDistribution(
                        $achat->details->map(fn ($d) => [
                            'produit_id' => (int) $d->produit_id,
                            'quantite' => (float) ($d->quantite_recue > 0 ? $d->quantite_recue : $d->quantite_commandee),
                            'cout_revient_unitaire' => (float) ($d->cout_revient_unitaire > 0 ? $d->cout_revient_unitaire : $d->prix_achat_unitaire),
                        ])->all(),
                        is_array($achat->ventilation_json) && count($achat->ventilation_json) > 0
                            ? $achat->ventilation_json
                            : [['boutique_id' => (int) ($achat->entrepot_destination_id ?: $boutiqueId), 'pourcentage' => 100]],
                        (bool) $achat->vers_reserve
                    )
                    : [];

                $newDist = $targetStatut === 'recu'
                    ? self::buildStockDistribution(
                        array_map(fn ($pl) => [
                            'produit_id' => (int) $pl['produit_id'],
                            'quantite' => (float) $pl['quantite_recue'],
                            'cout_revient_unitaire' => (float) $pl['cout_revient_unitaire'],
                        ], $preparedLines),
                        !empty($ventilationClean)
                            ? $ventilationClean
                            : [['boutique_id' => $entrepotDestId, 'pourcentage' => 100]],
                        $versReserve
                    )
                    : [];

                $depotKeys = array_unique(array_merge(array_keys($oldDist), array_keys($newDist)));
                $dateStr = now()->format('Y-m-d');
                $motifSuffix = $motif !== '' ? " ({$motif})" : '';

                foreach ($depotKeys as $depotId) {
                    $depotId = (int) $depotId;
                    $touchedDepots[] = $depotId;
                    $prodKeys = array_unique(array_merge(
                        array_keys($oldDist[$depotId] ?? []),
                        array_keys($newDist[$depotId] ?? [])
                    ));

                    foreach ($prodKeys as $produitId) {
                        $produitId = (int) $produitId;
                        $oldEntry = $oldDist[$depotId][$produitId] ?? ['qte' => 0.0, 'reserve' => 0.0, 'cost_total' => 0.0];
                        $newEntry = $newDist[$depotId][$produitId] ?? ['qte' => 0.0, 'reserve' => 0.0, 'cost_total' => 0.0];

                        $deltaQte = round($newEntry['qte'] - $oldEntry['qte'], 3);
                        $deltaReserve = round($newEntry['reserve'] - $oldEntry['reserve'], 3);
                        $newUnitCost = $newEntry['qte'] > 0 ? round($newEntry['cost_total'] / $newEntry['qte'], 2) : 0.0;

                        $stock = Stock::where('produit_id', $produitId)
                            ->where('boutique_id', $depotId)
                            ->lockForUpdate()
                            ->first();

                        $currentQte = $stock ? max(0, (float) $stock->quantite) : 0.0;
                        $currentCump = $stock ? max(0, (float) $stock->prix_achat) : 0.0;

                        if ($deltaQte < -0.0005 && ($currentQte + $deltaQte) < -0.0005) {
                            $prodNom = Produit::where('id', $produitId)->value('nom') ?? ("Produit #{$produitId}");
                            throw ValidationException::withMessages([
                                'lignes' => [
                                    "Impossible de réduire la quantité de « {$prodNom} » de " . abs($deltaQte)
                                    . " : le stock disponible actuel ({$currentQte}) est insuffisant (une partie a déjà été vendue ou transférée)."
                                ],
                            ]);
                        }

                        $nouveauStockQte = round(max(0, $currentQte + $deltaQte), 3);
                        $valeurHorsAncienAchat = max(0, ($currentQte * $currentCump) - $oldEntry['cost_total']);
                        $nouvelleValeur = $valeurHorsAncienAchat + $newEntry['cost_total'];
                        $nouveauCump = $nouveauStockQte > 0
                            ? round($nouvelleValeur / $nouveauStockQte, 2)
                            : ($newUnitCost > 0 ? $newUnitCost : $currentCump);

                        $fallbackPrixVente = (float) ($stock?->prix_vente ?? Stock::where('produit_id', $produitId)->value('prix_vente') ?? 0);

                        if ($stock) {
                            $nouvelleReserve = min(
                                $nouveauStockQte,
                                max(0, round((float) $stock->quantite_reserve + $deltaReserve, 3))
                            );
                            $stock->quantite = $nouveauStockQte;
                            $stock->quantite_reserve = $nouvelleReserve;
                            $stock->prix_achat = $nouveauCump;
                            $stock->date_reapprovisionnement = $dateStr;
                            $stock->description = "Réajustement achat {$achat->reference}{$motifSuffix}";
                            $stock->save();
                        } elseif ($nouveauStockQte > 0) {
                            $stock = Stock::create([
                                'produit_id' => $produitId,
                                'boutique_id' => $depotId,
                                'quantite' => $nouveauStockQte,
                                'quantite_reserve' => min($nouveauStockQte, max(0, $newEntry['reserve'])),
                                'date_reapprovisionnement' => $dateStr,
                                'prix_achat' => $nouveauCump,
                                'prix_vente' => $fallbackPrixVente,
                                'description' => "Entrée via réajustement achat {$achat->reference}{$motifSuffix}",
                            ]);
                        }

                        if (abs($deltaQte) >= 0.001) {
                            Inventaire::create([
                                'produit_id' => $produitId,
                                'boutique_id' => $depotId,
                                'user_id' => $user->id,
                                'quantite' => abs($deltaQte),
                                'type' => $deltaQte > 0 ? 'ajout' : 'retrait',
                                'prix_achat' => $newUnitCost > 0 ? $newUnitCost : $currentCump,
                                'prix_vente' => (float) ($stock?->prix_vente ?? $fallbackPrixVente),
                                'remise' => 0,
                                'description' => "Réajustement achat {$achat->reference} (" . ($deltaQte > 0 ? '+' : '-') . abs($deltaQte) . "){$motifSuffix}",
                                'date' => $dateStr,
                            ]);
                        }
                    }
                }
            }

            // 2. Remplacer les lignes d'achat
            $achat->details()->delete();
            foreach ($preparedLines as $lineData) {
                $lineData['commande_achat_id'] = $achat->id;
                CommandeAchatDetail::create($lineData);
            }

            // 3. Réconcilier les règlements (PaiementFournisseur)
            $deletedPaiementIds = [];
            $moyenPaiementReq = $validated['moyen_paiement'] ?? $achat->moyen_paiement;
            $typePaiementReq = $validated['type_paiement'] ?? $achat->type_paiement;
            $montantPaye = 0.0;
            $montantRestant = $nouveauTotal;
            $typePaiementFinal = $typePaiementReq;

            if ($targetStatut === 'en_commande') {
                if ($typePaiementReq === 'comptant') {
                    $montantPaye = $nouveauTotal;
                    $montantRestant = 0;
                } elseif ($typePaiementReq === 'credit') {
                    $montantPaye = 0;
                    $montantRestant = $nouveauTotal;
                } else {
                    $montantPaye = min($nouveauTotal, max(0, round((float) ($validated['montant_paye'] ?? $achat->montant_paye), 2)));
                    $montantRestant = max(0, round($nouveauTotal - $montantPaye, 2));
                }
                $typePaiementFinal = $typePaiementReq;
            } else {
                $paiements = $achat->paiements()->orderBy('date_paiement')->orderBy('id')->get();
                $datePayInit = $dateReception ? $dateReception->format('Y-m-d') : $dateCommande;

                if ($ancienStatut === 'en_commande') {
                    if ($typePaiementReq === 'comptant' && $nouveauTotal > 0) {
                        $montantInitial = $nouveauTotal;
                    } elseif ($typePaiementReq === 'mixte') {
                        $montantInitial = min($nouveauTotal, max(0, round((float) ($validated['montant_paye'] ?? 0), 2)));
                    } else {
                        $montantInitial = 0.0;
                    }
                    if ($paiements->isEmpty() && $montantInitial > 0) {
                        PaiementFournisseur::create([
                            'commande_achat_id' => $achat->id,
                            'fournisseur_id' => $validated['fournisseur_id'] ?? $achat->fournisseur_id,
                            'boutique_id' => $boutiqueId,
                            'user_id' => $user->id,
                            'montant' => $montantInitial,
                            'moyen_paiement' => $moyenPaiementReq === 'credit' ? 'especes' : $moyenPaiementReq,
                            'reference_paiement' => $validated['numero_facture_fournisseur'] ?? $achat->numero_facture_fournisseur,
                            'date_paiement' => $datePayInit,
                            'note' => $montantInitial < $nouveauTotal ? 'Acompte initial à la réception' : 'Règlement comptant à la réception',
                        ]);
                    }
                } elseif (
                    $achat->type_paiement === 'comptant'
                    && $typePaiementReq === 'comptant'
                    && $paiements->count() <= 1
                ) {
                    // Achat comptant simple : ajuster automatiquement l'unique paiement au nouveau total
                    $single = $paiements->first();
                    if ($single) {
                        if ($nouveauTotal > 0) {
                            $single->update([
                                'fournisseur_id' => $validated['fournisseur_id'] ?? $achat->fournisseur_id,
                                'montant' => $nouveauTotal,
                                'moyen_paiement' => $moyenPaiementReq === 'credit' ? 'especes' : $moyenPaiementReq,
                            ]);
                        } else {
                            $deletedPaiementIds[] = $single->id;
                            $single->delete();
                        }
                    } elseif ($nouveauTotal > 0) {
                        PaiementFournisseur::create([
                            'commande_achat_id' => $achat->id,
                            'fournisseur_id' => $validated['fournisseur_id'] ?? $achat->fournisseur_id,
                            'boutique_id' => $boutiqueId,
                            'user_id' => $user->id,
                            'montant' => $nouveauTotal,
                            'moyen_paiement' => $moyenPaiementReq === 'credit' ? 'especes' : $moyenPaiementReq,
                            'reference_paiement' => $validated['numero_facture_fournisseur'] ?? $achat->numero_facture_fournisseur,
                            'date_paiement' => $datePayInit,
                            'note' => 'Règlement comptant réajusté',
                        ]);
                    }
                } else {
                    // Achat crédit / mixte / multi-paiements : préserver les paiements et écrêter l'excédent si total < payé
                    $sumPaiements = round((float) $paiements->sum('montant'), 2);
                    if ($sumPaiements > $nouveauTotal + 0.01) {
                        $excess = round($sumPaiements - $nouveauTotal, 2);
                        foreach ($paiements->sortByDesc('id') as $p) {
                            if ($excess <= 0.005) {
                                break;
                            }
                            $pAmt = round((float) $p->montant, 2);
                            if ($pAmt <= $excess + 0.005) {
                                $excess = round($excess - $pAmt, 2);
                                $deletedPaiementIds[] = $p->id;
                                $p->delete();
                            } else {
                                $p->update(['montant' => round($pAmt - $excess, 2)]);
                                $excess = 0;
                            }
                        }
                    } elseif ($paiements->isEmpty() && $typePaiementReq === 'mixte' && (float) ($validated['montant_paye'] ?? 0) > 0) {
                        PaiementFournisseur::create([
                            'commande_achat_id' => $achat->id,
                            'fournisseur_id' => $validated['fournisseur_id'] ?? $achat->fournisseur_id,
                            'boutique_id' => $boutiqueId,
                            'user_id' => $user->id,
                            'montant' => min($nouveauTotal, round((float) $validated['montant_paye'], 2)),
                            'moyen_paiement' => $moyenPaiementReq === 'credit' ? 'especes' : $moyenPaiementReq,
                            'reference_paiement' => $validated['numero_facture_fournisseur'] ?? $achat->numero_facture_fournisseur,
                            'date_paiement' => $datePayInit,
                            'note' => 'Acompte ajouté lors du réajustement',
                        ]);
                    } elseif ($paiements->isEmpty() && $typePaiementReq === 'comptant' && $nouveauTotal > 0) {
                        PaiementFournisseur::create([
                            'commande_achat_id' => $achat->id,
                            'fournisseur_id' => $validated['fournisseur_id'] ?? $achat->fournisseur_id,
                            'boutique_id' => $boutiqueId,
                            'user_id' => $user->id,
                            'montant' => $nouveauTotal,
                            'moyen_paiement' => $moyenPaiementReq === 'credit' ? 'especes' : $moyenPaiementReq,
                            'reference_paiement' => $validated['numero_facture_fournisseur'] ?? $achat->numero_facture_fournisseur,
                            'date_paiement' => $datePayInit,
                            'note' => 'Passage au comptant lors du réajustement',
                        ]);
                    }
                }

                // Mettre à jour fournisseur_id sur les paiements restants si le fournisseur a changé
                $newFournId = $validated['fournisseur_id'] ?? null;
                $achat->paiements()->update(['fournisseur_id' => $newFournId]);

                $montantPaye = round((float) $achat->paiements()->sum('montant'), 2);
                $montantRestant = max(0, round($nouveauTotal - $montantPaye, 2));
                $countPaiementsRestants = $achat->paiements()->count();

                if ($montantRestant <= 0.01) {
                    $typePaiementFinal = ($countPaiementsRestants <= 1 && $typePaiementReq === 'comptant')
                        ? 'comptant'
                        : ($montantPaye > 0 ? 'mixte' : 'comptant');
                } else {
                    $typePaiementFinal = $montantPaye > 0 ? 'mixte' : 'credit';
                }
            }

            // 4. Journaliser le réajustement
            $ajustementsLog = is_array($achat->ajustements_log) ? $achat->ajustements_log : [];
            $ajustementsLog[] = [
                'date' => now()->toIso8601String(),
                'user_id' => $user->id,
                'user_name' => $user->name,
                'type' => $ancienStatut === 'recu'
                    ? 'reajustement_reception'
                    : ($targetStatut === 'recu' ? 'reception_avec_ajustement' : 'modification_commande'),
                'motif' => $motif !== '' ? $motif : 'Réajustement commande / réception',
                'ancien_total' => $ancienTotal,
                'nouveau_total' => $nouveauTotal,
                'ancien_paye' => $ancienPaye,
                'nouveau_paye' => $montantPaye,
            ];

            $achat->update([
                'fournisseur_id' => $validated['fournisseur_id'] ?? null,
                'entrepot_destination_id' => $entrepotDestId,
                'vers_reserve' => $versReserve,
                'numero_facture_fournisseur' => $validated['numero_facture_fournisseur'] ?? null,
                'statut' => $targetStatut,
                'type_paiement' => $typePaiementFinal,
                'moyen_paiement' => $typePaiementFinal === 'credit' ? 'credit' : ($moyenPaiementReq === 'credit' ? 'especes' : $moyenPaiementReq),
                'sous_total_ht' => round($sousTotalHt, 2),
                'frais_transport' => $fraisTransport,
                'frais_douane' => $fraisDouane,
                'frais_manutention' => $fraisManutention,
                'remise' => $remise,
                'montant_total' => $nouveauTotal,
                'montant_paye' => $montantPaye,
                'montant_restant' => $montantRestant,
                'date_commande' => $dateCommande,
                'date_reception' => $dateReception,
                'date_echeance' => $dateEcheance,
                'note' => $validated['note'] ?? null,
                'ventilation_json' => !empty($ventilationClean) ? $ventilationClean : null,
                'ajustements_log' => $ajustementsLog,
                'ajuste_at' => now(),
            ]);

            // 5. Resynchroniser la comptabilité SYSCOHADA (601 / 611 / 401 / trésorerie)
            $comptaService->synchroniserComptaAchat(
                $achat->fresh(['fournisseur', 'details', 'paiements']),
                $deletedPaiementIds
            );

            foreach (array_unique($touchedDepots) as $tid) {
                BoutiqueCacheService::bump((int) $tid, ['produits', 'dashboard']);
            }

            return $achat->fresh(self::ACHAT_RELATIONS);
        });

        return response()->json([
            'message' => 'Achat réajusté avec succès : stocks, paiements et écritures SYSCOHADA synchronisés.',
            'achat' => $achatMisAJour,
        ], 200);
    }

    /**
     * Modifier un règlement fournisseur existant et resynchroniser le compte 401 / trésorerie.
     */
    public function modifierPaiement(Request $request, $id, $paiementId)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$this->canViewOrPayAchats($user)) {
            return response()->json([
                'error' => "Accès refusé. Le réajustement des règlements fournisseurs n'est pas accessible à votre rôle."
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();
        $achat = CommandeAchat::with(['paiements', 'fournisseur'])
            ->where('boutique_id', $boutiqueId)
            ->findOrFail($id);

        if ($achat->statut === 'annule') {
            return response()->json(['message' => 'Impossible de modifier un règlement sur une commande annulée.'], 422);
        }

        $validated = $request->validate([
            'montant' => 'required|numeric|min:1',
            'moyen_paiement' => 'required|string|max:40',
            'reference_paiement' => 'nullable|string|max:120',
            'date_paiement' => 'nullable|date',
            'note' => 'nullable|string|max:255',
            'motif' => 'nullable|string|max:255',
        ]);

        $comptaService = app(ComptaService::class);
        $updatedAchat = DB::transaction(function () use ($achat, $paiementId, $user, $validated, $comptaService) {
            $achat = CommandeAchat::with(['paiements', 'fournisseur'])->lockForUpdate()->findOrFail($achat->id);
            $paiement = $achat->paiements()->findOrFail($paiementId);

            $oldDate = $paiement->date_paiement ? Carbon::parse($paiement->date_paiement)->format('Y-m-d') : date('Y-m-d');
            $newDate = !empty($validated['date_paiement'])
                ? Carbon::parse($validated['date_paiement'])->format('Y-m-d')
                : $oldDate;

            try {
                $comptaService->assertDateNonVerrouillee((int) $achat->boutique_id, $oldDate);
                $comptaService->assertDateNonVerrouillee((int) $achat->boutique_id, $newDate);
            } catch (\Exception $e) {
                throw ValidationException::withMessages(['compta' => [$e->getMessage()]]);
            }

            $autresPayes = round((float) $achat->paiements()->where('id', '!=', $paiement->id)->sum('montant'), 2);
            $maxAutorise = max(0, round((float) $achat->montant_total - $autresPayes, 2));
            $nouveauMontant = round((float) $validated['montant'], 2);

            if ($nouveauMontant > $maxAutorise + 0.05) {
                throw ValidationException::withMessages([
                    'montant' => [
                        'Le montant dépasse le plafond autorisé (' . number_format($maxAutorise, 0, ',', ' ') . ' FCFA).'
                    ],
                ]);
            }

            $ancienMontant = round((float) $paiement->montant, 2);
            $ancienPayeTotal = round((float) $achat->montant_paye, 2);

            $paiement->update([
                'montant' => $nouveauMontant,
                'moyen_paiement' => $validated['moyen_paiement'],
                'reference_paiement' => $validated['reference_paiement'] ?? null,
                'date_paiement' => $newDate,
                'note' => $validated['note'] ?? null,
            ]);

            $nouveauPayeTotal = round($autresPayes + $nouveauMontant, 2);
            $nouveauRestant = max(0, round((float) $achat->montant_total - $nouveauPayeTotal, 2));
            $nbPaiements = $achat->paiements()->count();

            if ($nouveauRestant <= 0.01) {
                $typePaiement = ($achat->type_paiement === 'comptant' && $nbPaiements === 1) ? 'comptant' : 'mixte';
            } else {
                $typePaiement = $nouveauPayeTotal > 0 ? 'mixte' : 'credit';
            }

            $motif = trim((string) ($validated['motif'] ?? ''));
            $ajustementsLog = is_array($achat->ajustements_log) ? $achat->ajustements_log : [];
            $ajustementsLog[] = [
                'date' => now()->toIso8601String(),
                'user_id' => $user->id,
                'user_name' => $user->name,
                'type' => 'reajustement_paiement',
                'motif' => $motif !== '' ? $motif : "Modification règlement ({$ancienMontant} → {$nouveauMontant} F)",
                'ancien_total' => round((float) $achat->montant_total, 2),
                'nouveau_total' => round((float) $achat->montant_total, 2),
                'ancien_paye' => $ancienPayeTotal,
                'nouveau_paye' => $nouveauPayeTotal,
            ];

            $achat->update([
                'montant_paye' => $nouveauPayeTotal,
                'montant_restant' => $nouveauRestant,
                'type_paiement' => $typePaiement,
                'ajustements_log' => $ajustementsLog,
                'ajuste_at' => now(),
            ]);

            $comptaService->synchroniserComptaAchat($achat->fresh(['fournisseur', 'details', 'paiements']));
            BoutiqueCacheService::bump((int) $achat->boutique_id, ['dashboard']);

            return $achat->fresh(self::ACHAT_RELATIONS);
        });

        return response()->json([
            'message' => 'Règlement modifié et compte 401 resynchronisé avec succès.',
            'achat' => $updatedAchat,
        ], 200);
    }

    /**
     * Annuler / supprimer un règlement fournisseur et réouvrir la dette 401 correspondante.
     */
    public function supprimerPaiement(Request $request, $id, $paiementId)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$this->canViewOrPayAchats($user)) {
            return response()->json([
                'error' => "Accès refusé. La suppression d'un règlement fournisseur n'est pas accessible à votre rôle."
            ], 403);
        }

        $boutiqueId = $this->getBoutiqueId();
        $achat = CommandeAchat::with(['paiements', 'fournisseur'])
            ->where('boutique_id', $boutiqueId)
            ->findOrFail($id);

        if ($achat->statut === 'annule') {
            return response()->json(['message' => 'Commande déjà annulée.'], 422);
        }

        $comptaService = app(ComptaService::class);
        $updatedAchat = DB::transaction(function () use ($achat, $paiementId, $user, $request, $comptaService) {
            $achat = CommandeAchat::with(['paiements', 'fournisseur'])->lockForUpdate()->findOrFail($achat->id);
            $paiement = $achat->paiements()->findOrFail($paiementId);

            $payDate = $paiement->date_paiement ? Carbon::parse($paiement->date_paiement)->format('Y-m-d') : date('Y-m-d');
            try {
                $comptaService->assertDateNonVerrouillee((int) $achat->boutique_id, $payDate);
            } catch (\Exception $e) {
                throw ValidationException::withMessages(['compta' => [$e->getMessage()]]);
            }

            $deletedId = (int) $paiement->id;
            $montantSupprime = round((float) $paiement->montant, 2);
            $ancienPayeTotal = round((float) $achat->montant_paye, 2);
            $paiement->delete();

            $nouveauPayeTotal = round((float) $achat->paiements()->sum('montant'), 2);
            $nouveauRestant = max(0, round((float) $achat->montant_total - $nouveauPayeTotal, 2));
            $typePaiement = $nouveauPayeTotal <= 0.01 ? 'credit' : 'mixte';

            $motif = trim((string) $request->input('motif', ''));
            $ajustementsLog = is_array($achat->ajustements_log) ? $achat->ajustements_log : [];
            $ajustementsLog[] = [
                'date' => now()->toIso8601String(),
                'user_id' => $user->id,
                'user_name' => $user->name,
                'type' => 'annulation_paiement',
                'motif' => $motif !== '' ? $motif : "Suppression d'un règlement de " . number_format($montantSupprime, 0, ',', ' ') . " F",
                'ancien_total' => round((float) $achat->montant_total, 2),
                'nouveau_total' => round((float) $achat->montant_total, 2),
                'ancien_paye' => $ancienPayeTotal,
                'nouveau_paye' => $nouveauPayeTotal,
            ];

            $achat->update([
                'montant_paye' => $nouveauPayeTotal,
                'montant_restant' => $nouveauRestant,
                'type_paiement' => $typePaiement,
                'ajustements_log' => $ajustementsLog,
                'ajuste_at' => now(),
            ]);

            $comptaService->synchroniserComptaAchat(
                $achat->fresh(['fournisseur', 'details', 'paiements']),
                [$deletedId]
            );
            BoutiqueCacheService::bump((int) $achat->boutique_id, ['dashboard']);

            return $achat->fresh(self::ACHAT_RELATIONS);
        });

        return response()->json([
            'message' => 'Règlement supprimé : la dette 401 et la comptabilité ont été mises à jour.',
            'achat' => $updatedAchat,
        ], 200);
    }

    /**
     * Construit la matrice de distribution de stock par dépôt et produit pour un achat donné.
     *
     * @param  array<int, array{produit_id:int, quantite:float, cout_revient_unitaire:float}>  $lines
     * @param  array<int, array{boutique_id:int, pourcentage:float}>  $ventilation
     * @return array<int, array<int, array{qte:float, reserve:float, cost_total:float}>>
     */
    private static function buildStockDistribution(array $lines, array $ventilation, bool $versReserve): array
    {
        $dist = [];
        $nbCibles = count($ventilation);
        if ($nbCibles === 0) {
            return $dist;
        }

        $hybrideCache = [];
        foreach ($lines as $line) {
            $produitId = (int) $line['produit_id'];
            $qteTotale = round((float) $line['quantite'], 3);
            $coutUnit = max(0, (float) $line['cout_revient_unitaire']);
            if ($qteTotale <= 0) {
                continue;
            }

            $restant = $qteTotale;
            foreach ($ventilation as $idx => $cible) {
                $targetId = (int) ($cible['boutique_id'] ?? 0);
                if ($targetId <= 0) {
                    continue;
                }
                $pct = (float) ($cible['pourcentage'] ?? 0);
                if ($idx === $nbCibles - 1) {
                    $qteDest = round($restant, 3);
                } else {
                    $qteDest = round($qteTotale * ($pct / 100), 3);
                    $restant = round($restant - $qteDest, 3);
                }
                if ($qteDest <= 0) {
                    continue;
                }

                if (!array_key_exists($targetId, $hybrideCache)) {
                    $type = Boutique::where('id', $targetId)->value('type_etablissement');
                    $hybrideCache[$targetId] = ($type === 'hybride');
                }
                $toReserve = $versReserve && $hybrideCache[$targetId];

                if (!isset($dist[$targetId][$produitId])) {
                    $dist[$targetId][$produitId] = ['qte' => 0.0, 'reserve' => 0.0, 'cost_total' => 0.0];
                }
                $dist[$targetId][$produitId]['qte'] = round($dist[$targetId][$produitId]['qte'] + $qteDest, 3);
                if ($toReserve) {
                    $dist[$targetId][$produitId]['reserve'] = round($dist[$targetId][$produitId]['reserve'] + $qteDest, 3);
                }
                $dist[$targetId][$produitId]['cost_total'] = round($dist[$targetId][$produitId]['cost_total'] + ($qteDest * $coutUnit), 2);
            }
        }

        return $dist;
    }

    /**
     * Applique l'entrée en stock (avec coût de revient unitaire débarqué) et génère l'écriture SYSCOHADA
     */
    public static function appliquerReceptionStockEtCompta(CommandeAchat $achat, ?int $userId = null): void
    {
        $achat->loadMissing(['details.produit', 'fournisseur']);
        $boutiqueId = (int) $achat->boutique_id;
        $dateStr = now()->format('Y-m-d');
        $ventilation = is_array($achat->ventilation_json) && count($achat->ventilation_json) > 0
            ? $achat->ventilation_json
            : [['boutique_id' => (int) ($achat->entrepot_destination_id ?: $boutiqueId), 'pourcentage' => 100]];
        $touchedDepots = [$boutiqueId];

        foreach ($achat->details as $detail) {
            $qteTotale = round((float) ($detail->quantite_recue > 0 ? $detail->quantite_recue : $detail->quantite_commandee), 3);
            if ($qteTotale <= 0) {
                continue;
            }

            $coutRevient = (float) $detail->cout_revient_unitaire > 0
                ? (float) $detail->cout_revient_unitaire
                : (float) $detail->prix_achat_unitaire;

            $fallbackPrixVente = (float) (Stock::where('produit_id', $detail->produit_id)->value('prix_vente') ?? 0);

            $restantADistribuer = $qteTotale;
            $nbCibles = count($ventilation);

            foreach ($ventilation as $idx => $cible) {
                $targetId = (int) ($cible['boutique_id'] ?? $boutiqueId);
                $pct = (float) ($cible['pourcentage'] ?? 0);
                if ($idx === $nbCibles - 1) {
                    $qteDest = round($restantADistribuer, 3);
                } else {
                    $qteDest = round($qteTotale * ($pct / 100), 3);
                    $restantADistribuer = round($restantADistribuer - $qteDest, 3);
                }
                if ($qteDest <= 0) {
                    continue;
                }

                $touchedDepots[] = $targetId;
                $targetBoutique = Boutique::find($targetId);
                $toReserveZone = (bool) $achat->vers_reserve && $targetBoutique && $targetBoutique->type_etablissement === 'hybride';

                $stock = Stock::where('produit_id', $detail->produit_id)
                    ->where('boutique_id', $targetId)
                    ->lockForUpdate()
                    ->first();

                if ($stock) {
                    $ancienStock = max(0, (float) $stock->quantite);
                    $ancienPa = max(0, (float) $stock->prix_achat);
                    $nouveauQte = round($ancienStock + $qteDest, 3);
                    $nouveauPa = ($coutRevient > 0)
                        ? (($ancienStock > 0 && $ancienPa > 0)
                            ? round((($ancienStock * $ancienPa) + ($qteDest * $coutRevient)) / max(0.001, $nouveauQte), 2)
                            : $coutRevient)
                        : $ancienPa;

                    $stock->quantite = $nouveauQte;
                    if ($toReserveZone) {
                        $stock->quantite_reserve = round((float) $stock->quantite_reserve + $qteDest, 3);
                    }
                    $stock->date_reapprovisionnement = $dateStr;
                    $stock->prix_achat = $nouveauPa;
                    $stock->description = "Réception achat {$achat->reference}" . ($toReserveZone ? ' [Réserve]' : '');
                    $stock->save();
                } else {
                    $stock = Stock::create([
                        'produit_id' => $detail->produit_id,
                        'boutique_id' => $targetId,
                        'quantite' => $qteDest,
                        'quantite_reserve' => $toReserveZone ? $qteDest : 0,
                        'date_reapprovisionnement' => $dateStr,
                        'prix_achat' => $coutRevient,
                        'prix_vente' => $fallbackPrixVente,
                        'description' => "Entrée initiale via achat {$achat->reference}",
                    ]);
                }

                Inventaire::create([
                    'produit_id' => $detail->produit_id,
                    'boutique_id' => $targetId,
                    'user_id' => $userId ?: $achat->user_id,
                    'quantite' => $qteDest,
                    'type' => 'ajout',
                    'prix_achat' => $coutRevient,
                    'prix_vente' => (float) ($stock->prix_vente ?: $fallbackPrixVente),
                    'remise' => 0,
                    'description' => "Réception fournisseur {$achat->reference}" . ($toReserveZone ? ' [Réserve]' : '') . " (CUMP/Coût: " . number_format($coutRevient, 0, ',', ' ') . " F)",
                    'date' => $dateStr,
                ]);
            }
        }

        app(ComptaService::class)->enregistrerAchatFournisseur($achat);
        foreach (array_unique($touchedDepots) as $tid) {
            BoutiqueCacheService::bump((int) $tid, ['produits', 'dashboard']);
        }
    }
}
