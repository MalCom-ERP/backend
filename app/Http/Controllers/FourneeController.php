<?php

namespace App\Http\Controllers;

use App\Models\Fournee;
use App\Models\FourneeLigne;
use App\Models\Inventaire;
use App\Models\Produit;
use App\Models\Stock;
use App\Services\BoutiqueCacheService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gestion dédiée des fournées (sorties de four) et déclarations de rassis/invendus pour les boulangeries.
 */
class FourneeController extends Controller
{
    private const CRENEAU_LABELS = [
        'matin' => 'Fournée Matin (06h)',
        'midi' => 'Fournée Midi (12h)',
        'soir' => 'Fournée Soir (17h)',
        'special' => 'Fournée Spéciale / Commande',
    ];

    /**
     * Liste les fournées filtrées et retourne les indicateurs synthétiques du jour.
     */
    public function index(Request $request)
    {
        $boutiqueId = $this->getBoutiqueId();
        $dateRef = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : now()->toDateString();

        $query = Fournee::with([
            'lignes.produit:id,nom,reference,unite_base,config',
            'user:id,name',
            'annulateur:id,name',
        ])->where('boutique_id', $boutiqueId);

        if ($request->filled('date')) {
            $query->whereDate('date_fournee', $dateRef);
        } elseif ($request->filled('date_debut') && $request->filled('date_fin')) {
            $query->whereBetween('date_fournee', [
                Carbon::parse($request->input('date_debut'))->toDateString(),
                Carbon::parse($request->input('date_fin'))->toDateString(),
            ]);
        } else {
            $period = $request->input('period', 'today');
            if ($period === 'today') {
                $query->whereDate('date_fournee', $dateRef);
            } elseif ($period === 'week') {
                $query->whereDate('date_fournee', '>=', now()->subDays(6)->toDateString());
            } elseif ($period === 'month') {
                $query->whereDate('date_fournee', '>=', now()->startOfMonth()->toDateString());
            }
        }

        if ($request->filled('creneau') && $request->input('creneau') !== 'all') {
            $query->where('creneau', $request->input('creneau'));
        }

        if ($request->filled('type_operation') && $request->input('type_operation') !== 'all') {
            $query->where('type_operation', $request->input('type_operation'));
        }

        if ($request->filled('statut') && $request->input('statut') !== 'all') {
            $query->where('statut', $request->input('statut'));
        }

        $fournees = $query
            ->orderByDesc('date_fournee')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $summary = $this->buildDailySummary((int) $boutiqueId, $dateRef);

        return response()->json([
            'fournees' => $fournees,
            'summary' => $summary,
        ], 200);
    }

    /**
     * Enregistre une fournée multi-produits (ou déclaration de rassis) et synchronise le stock atomiquement.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'type_operation' => 'required|in:production,invendu_rassis',
            'creneau' => 'required|in:matin,midi,soir,special',
            'date_fournee' => 'nullable|date',
            'heure_fournee' => 'nullable|string|max:10',
            'boulanger_nom' => 'nullable|string|max:120',
            'sacs_farine' => 'nullable|numeric|min:0',
            'cout_matieres' => 'nullable|numeric|min:0',
            'note' => 'nullable|string|max:1000',
            'lignes' => 'required|array|min:1',
            'lignes.*.produit_id' => 'required|integer|exists:produits,id',
            'lignes.*.quantite' => 'required|numeric|gt:0',
            'lignes.*.note' => 'nullable|string|max:255',
        ]);

        $user = Auth::user();
        $boutiqueId = (int) $this->getBoutiqueId();
        $dateFournee = !empty($validated['date_fournee'])
            ? Carbon::parse($validated['date_fournee'])->toDateString()
            : now()->toDateString();
        $heureFournee = !empty($validated['heure_fournee'])
            ? $validated['heure_fournee']
            : now()->format('H:i');

        $typeOp = $validated['type_operation'];
        $creneau = $validated['creneau'];
        $creneauLabel = self::CRENEAU_LABELS[$creneau] ?? $creneau;

        // Fusionner d'éventuelles lignes en double sur un même produit pour garantir l'atomicité du lockForUpdate
        $mergedLines = [];
        foreach ($validated['lignes'] as $rawLine) {
            $pId = (int) $rawLine['produit_id'];
            $qty = round((float) $rawLine['quantite'], 2);
            if ($qty <= 0) {
                continue;
            }
            if (!isset($mergedLines[$pId])) {
                $mergedLines[$pId] = [
                    'produit_id' => $pId,
                    'quantite' => 0.0,
                    'note' => $rawLine['note'] ?? null,
                ];
            }
            $mergedLines[$pId]['quantite'] = round($mergedLines[$pId]['quantite'] + $qty, 2);
            if (!empty($rawLine['note']) && empty($mergedLines[$pId]['note'])) {
                $mergedLines[$pId]['note'] = $rawLine['note'];
            }
        }

        if (empty($mergedLines)) {
            return response()->json([
                'message' => 'Veuillez renseigner au moins une ligne avec une quantité positive.',
            ], 422);
        }

        try {
            $fournee = DB::transaction(function () use (
                $validated,
                $user,
                $boutiqueId,
                $dateFournee,
                $heureFournee,
                $typeOp,
                $creneau,
                $creneauLabel,
                $mergedLines
            ) {
                $prefix = $typeOp === 'production' ? 'FRN' : 'RAS';
                $reference = sprintf('%s-%s-%s', $prefix, now()->format('ymd'), strtoupper(Str::random(4)));

                $fournee = Fournee::create([
                    'boutique_id' => $boutiqueId,
                    'user_id' => $user?->id,
                    'reference' => $reference,
                    'date_fournee' => $dateFournee,
                    'heure_fournee' => $heureFournee,
                    'creneau' => $creneau,
                    'type_operation' => $typeOp,
                    'boulanger_nom' => !empty($validated['boulanger_nom']) ? trim($validated['boulanger_nom']) : $user?->name,
                    'sacs_farine' => $typeOp === 'production' ? (float) ($validated['sacs_farine'] ?? 0) : 0,
                    'cout_matieres' => $typeOp === 'production' ? (float) ($validated['cout_matieres'] ?? 0) : 0,
                    'total_pieces' => 0,
                    'valeur_estimee' => 0,
                    'statut' => 'validee',
                    'note' => $validated['note'] ?? null,
                ]);

                $totalPieces = 0.0;
                $valeurEstimee = 0.0;

                foreach ($mergedLines as $lineData) {
                    $produitId = $lineData['produit_id'];
                    $qty = $lineData['quantite'];

                    $stock = Stock::where('produit_id', $produitId)
                        ->where('boutique_id', $boutiqueId)
                        ->lockForUpdate()
                        ->first();

                    $produit = Produit::find($produitId);
                    $produitNom = $produit?->nom ?? "Article #$produitId";

                    if (!$stock) {
                        throw new \RuntimeException("Produit introuvable dans cette boutique : {$produitNom}.");
                    }

                    $stockAvant = (float) $stock->quantite;
                    if ($typeOp === 'invendu_rassis' && $stockAvant < $qty) {
                        throw new \RuntimeException(
                            "Stock vitrine insuffisant pour déclarer {$qty} rassis sur {$produitNom} (disponible : {$stockAvant})."
                        );
                    }

                    $stockApres = $typeOp === 'production'
                        ? round($stockAvant + $qty, 2)
                        : round($stockAvant - $qty, 2);

                    $stock->quantite = $stockApres;
                    $stock->save();

                    $prixVente = (float) ($stock->prix_vente ?: $produit?->prix_detail ?: 0);
                    $coutUnitaire = (float) ($stock->prix_achat ?: 0);

                    FourneeLigne::create([
                        'fournee_id' => $fournee->id,
                        'produit_id' => $produitId,
                        'quantite' => $qty,
                        'stock_avant' => $stockAvant,
                        'stock_apres' => $stockApres,
                        'cout_unitaire' => $coutUnitaire,
                        'prix_vente_unitaire' => $prixVente,
                        'note' => $lineData['note'],
                    ]);

                    Inventaire::create([
                        'produit_id' => $produitId,
                        'boutique_id' => $boutiqueId,
                        'user_id' => $user?->id,
                        'quantite' => round($qty, 3),
                        'type' => $typeOp === 'production' ? 'ajout' : 'retrait',
                        'prix_achat' => $coutUnitaire,
                        'prix_vente' => $prixVente,
                        'description' => $typeOp === 'production'
                            ? "Fournée {$reference} ({$creneauLabel}) : +{$qty} {$produitNom}"
                            : "Rassis / Invendus {$reference} ({$creneauLabel}) : -{$qty} {$produitNom}",
                        'date' => Carbon::parse("{$dateFournee} {$heureFournee}:00"),
                    ]);

                    $totalPieces += $qty;
                    $valeurEstimee += $qty * $prixVente;
                }

                $fournee->total_pieces = round($totalPieces, 2);
                $fournee->valeur_estimee = round($valeurEstimee, 2);
                $fournee->save();

                return $fournee;
            });
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        app(\App\Services\ComptaService::class)->enregistrerFournee($fournee);
        BoutiqueCacheService::bump($boutiqueId, ['produits', 'dashboard']);

        $fournee->load([
            'lignes.produit:id,nom,reference,unite_base,config',
            'user:id,name',
        ]);

        return response()->json([
            'message' => $typeOp === 'production'
                ? 'Fournée enregistrée et stock vitrine mis à jour.'
                : 'Déclaration de rassis enregistrée et stock ajusté.',
            'fournee' => $fournee,
        ], 201);
    }

    /**
     * Affiche le détail d'une fournée appartenant à la boutique active.
     */
    public function show(int $id)
    {
        $boutiqueId = $this->getBoutiqueId();
        $fournee = Fournee::with([
            'lignes.produit:id,nom,reference,unite_base,config',
            'user:id,name',
            'annulateur:id,name',
        ])
            ->where('boutique_id', $boutiqueId)
            ->find($id);

        if (!$fournee) {
            return response()->json(['message' => 'Fournée introuvable dans cette boutique.'], 404);
        }

        return response()->json($fournee, 200);
    }

    /**
     * Annule une fournée validée (réservé administrateur) et rétablit atomiquement le stock.
     */
    public function annuler(int $id)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$user || !$user->isAdminRole()) {
            return response()->json([
                'error' => "Accès refusé. L'annulation d'une fournée est réservée à l'administrateur.",
            ], 403);
        }

        $boutiqueId = (int) $this->getBoutiqueId();

        try {
            $fournee = DB::transaction(function () use ($id, $boutiqueId, $user) {
                $fournee = Fournee::with('lignes.produit')
                    ->where('boutique_id', $boutiqueId)
                    ->lockForUpdate()
                    ->find($id);

                if (!$fournee) {
                    throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Fournée introuvable.');
                }

                if ($fournee->statut === 'annulee') {
                    throw new \RuntimeException('Cette fournée est déjà annulée.');
                }

                foreach ($fournee->lignes as $ligne) {
                    $stock = Stock::where('produit_id', $ligne->produit_id)
                        ->where('boutique_id', $boutiqueId)
                        ->lockForUpdate()
                        ->first();

                    if (!$stock) {
                        throw new \RuntimeException("Stock introuvable pour annuler la ligne produit #{$ligne->produit_id}.");
                    }

                    $produitNom = $ligne->produit?->nom ?? "Article #{$ligne->produit_id}";
                    $qty = (float) $ligne->quantite;

                    if ($fournee->type_operation === 'production') {
                        if ((float) $stock->quantite < $qty) {
                            throw new \RuntimeException(
                                "Impossible d'annuler cette fournée : une partie de {$produitNom} a déjà été vendue."
                            );
                        }
                        $stock->quantite = round((float) $stock->quantite - $qty, 2);
                        $invType = 'retrait';
                    } else {
                        $stock->quantite = round((float) $stock->quantite + $qty, 2);
                        $invType = 'ajout';
                    }

                    $stock->save();

                    Inventaire::create([
                        'produit_id' => $ligne->produit_id,
                        'boutique_id' => $boutiqueId,
                        'user_id' => $user->id,
                        'quantite' => round($qty, 3),
                        'type' => $invType,
                        'prix_achat' => (float) ($stock->prix_achat ?: 0),
                        'prix_vente' => (float) ($stock->prix_vente ?: 0),
                        'description' => "Annulation fournée {$fournee->reference} ({$produitNom})",
                        'date' => now(),
                    ]);
                }

                $fournee->statut = 'annulee';
                $fournee->annulee_par = $user->id;
                $fournee->annulee_at = now();
                $fournee->save();

                return $fournee;
            });
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        app(\App\Services\ComptaService::class)->enregistrerAnnulationFournee($fournee);
        BoutiqueCacheService::bump($boutiqueId, ['produits', 'dashboard']);

        $fournee->load([
            'lignes.produit:id,nom,reference,unite_base,config',
            'user:id,name',
            'annulateur:id,name',
        ]);

        return response()->json([
            'message' => 'Fournée annulée et stock rétabli.',
            'fournee' => $fournee,
        ], 200);
    }

    /**
     * Calcule les indicateurs de production et de pertes pour une date donnée.
     */
    private function buildDailySummary(int $boutiqueId, string $dateRef): array
    {
        $rows = Fournee::where('boutique_id', $boutiqueId)
            ->whereDate('date_fournee', $dateRef)
            ->where('statut', 'validee')
            ->get();

        $nbFourneesJour = 0;
        $totalProduit = 0.0;
        $totalRassis = 0.0;
        $valeurProd = 0.0;
        $valeurRassis = 0.0;
        $sacsFarine = 0.0;
        $coutMatieres = 0.0;
        $parCreneau = [
            'matin' => 0.0,
            'midi' => 0.0,
            'soir' => 0.0,
            'special' => 0.0,
        ];

        foreach ($rows as $row) {
            if ($row->type_operation === 'production') {
                $nbFourneesJour++;
                $totalProduit += (float) $row->total_pieces;
                $valeurProd += (float) $row->valeur_estimee;
                $sacsFarine += (float) $row->sacs_farine;
                $coutMatieres += (float) $row->cout_matieres;

                if (array_key_exists($row->creneau, $parCreneau)) {
                    $parCreneau[$row->creneau] += (float) $row->total_pieces;
                }
            } else {
                $totalRassis += (float) $row->total_pieces;
                $valeurRassis += (float) $row->valeur_estimee;
            }
        }

        $tauxPerte = $totalProduit > 0 ? round(($totalRassis / $totalProduit) * 100, 1) : 0.0;

        return [
            'date_reference' => $dateRef,
            'nb_fournees_jour' => $nbFourneesJour,
            'total_produit_jour' => round($totalProduit, 2),
            'total_rassis_jour' => round($totalRassis, 2),
            'taux_perte_jour' => $tauxPerte,
            'valeur_production_jour' => round($valeurProd, 2),
            'valeur_rassis_jour' => round($valeurRassis, 2),
            'sacs_farine_jour' => round($sacsFarine, 2),
            'cout_matieres_jour' => round($coutMatieres, 2),
            'par_creneau' => $parCreneau,
        ];
    }
}
