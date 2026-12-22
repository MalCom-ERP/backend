<?php

namespace App\Http\Controllers;

use App\Models\Annee;
use App\Models\Boutique;
use App\Models\ExerciceComptable;
use App\Services\BoutiqueCacheService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class AnneeController extends Controller
{
    public function index()
    {
        $boutique_id = $this->getBoutiqueId();
        $annees = Annee::syncAndList($boutique_id ? (int) $boutique_id : null);

        return response()->json($annees, 200);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'annee' => 'required|integer|min:2000|max:2100',
            'is_active' => 'nullable|boolean',
        ]);

        $targetYear = (int) $validated['annee'];
        $boutique_id = $this->getBoutiqueId();
        $bId = $boutique_id ? (int) $boutique_id : null;
        $isActive = $request->has('is_active') ? (bool) $request->boolean('is_active') : true;

        if ($isActive) {
            $annee = Annee::activateForGroup($bId, $targetYear);
            return response()->json($annee, 201);
        }

        $boutique = $bId ? Boutique::find($bId) : null;
        $groupBoutiqueIds = $boutique ? $boutique->getRootBoutique()->getGroupBoutiqueIds() : ($bId ? [$bId] : []);
        $annee = null;

        if (!empty($groupBoutiqueIds)) {
            foreach ($groupBoutiqueIds as $gid) {
                $created = Annee::firstOrCreate(
                    ['annee' => $targetYear, 'boutique_id' => $gid],
                    ['is_active' => false]
                );
                if (Schema::hasTable('exercices_comptables')) {
                    ExerciceComptable::firstOrCreate(
                        ['boutique_id' => $gid, 'code' => (string) $targetYear],
                        [
                            'libelle' => "Exercice Comptable {$targetYear}",
                            'date_debut' => "{$targetYear}-01-01",
                            'date_fin' => "{$targetYear}-12-31",
                            'statut' => 'ouvert',
                        ]
                    );
                }
                BoutiqueCacheService::bump((int) $gid, ['dashboard', 'produits', 'ventes', 'factures', 'fournisseurs']);
                if ((int) $gid === $bId) {
                    $annee = $created;
                }
            }
        } else {
            $annee = Annee::firstOrCreate(
                ['annee' => $targetYear, 'boutique_id' => $bId],
                ['is_active' => false]
            );
            BoutiqueCacheService::bump(0, ['dashboard', 'produits', 'ventes', 'factures', 'fournisseurs']);
        }

        return response()->json($annee ?: Annee::where('annee', $targetYear)->first(), 201);
    }

    /**
     * Définit exclusivement cette année comme exercice actif sur l'ensemble du groupe.
     */
    public function activate($id)
    {
        $boutiqueId = $this->getBoutiqueId();
        $bId = $boutiqueId ? (int) $boutiqueId : null;
        $boutique = $bId ? Boutique::find($bId) : null;
        $groupBoutiqueIds = $boutique ? $boutique->getRootBoutique()->getGroupBoutiqueIds() : ($bId ? [$bId] : []);

        $annee = Annee::where(function ($q) use ($groupBoutiqueIds, $bId) {
            if (!empty($groupBoutiqueIds)) {
                $q->whereIn('boutique_id', $groupBoutiqueIds)->orWhereNull('boutique_id');
            } else {
                $q->where('boutique_id', $bId)->orWhereNull('boutique_id');
            }
        })->findOrFail($id);

        $activated = Annee::activateForGroup($bId, (int) $annee->annee);

        return response()->json([
            'message' => "L'exercice {$annee->annee} est désormais actif sur tout le système.",
            'annee' => $activated,
            'active_year' => (int) $annee->annee,
        ], 200);
    }

    public function toggleStatus($id)
    {
        $boutiqueId = $this->getBoutiqueId();
        $bId = $boutiqueId ? (int) $boutiqueId : null;
        $annee = Annee::findOrFail($id);

        if (!$annee->is_active) {
            $targetBoutiqueId = $bId ?: ($annee->boutique_id ? (int) $annee->boutique_id : null);
            $activated = Annee::activateForGroup($targetBoutiqueId, (int) $annee->annee);
            return response()->json($activated, 200);
        }

        $annee->is_active = false;
        $annee->save();

        if ($annee->boutique_id) {
            $boutique = Boutique::find($annee->boutique_id);
            if ($boutique) {
                $groupBoutiqueIds = $boutique->getRootBoutique()->getGroupBoutiqueIds();
                Annee::where('annee', $annee->annee)
                    ->whereIn('boutique_id', $groupBoutiqueIds)
                    ->update(['is_active' => false]);
                foreach ($groupBoutiqueIds as $gid) {
                    BoutiqueCacheService::bump((int) $gid, ['dashboard', 'produits', 'ventes', 'factures', 'fournisseurs']);
                }
            }
        } else {
            BoutiqueCacheService::bump(0, ['dashboard', 'produits', 'ventes', 'factures', 'fournisseurs']);
        }

        return response()->json($annee->fresh(), 200);
    }

    public function destroy($id)
    {
        $annee = Annee::findOrFail($id);
        $wasActive = (bool) $annee->is_active;
        $deletedBoutiqueId = $annee->boutique_id ? (int) $annee->boutique_id : null;

        if ($deletedBoutiqueId) {
            $boutique = Boutique::find($deletedBoutiqueId);
            if ($boutique) {
                $groupBoutiqueIds = $boutique->getRootBoutique()->getGroupBoutiqueIds();
                Annee::where('annee', $annee->annee)
                    ->whereIn('boutique_id', $groupBoutiqueIds)
                    ->delete();

                if ($wasActive) {
                    $fallback = Annee::whereIn('boutique_id', $groupBoutiqueIds)->orderByDesc('annee')->value('annee');
                    if ($fallback) {
                        Annee::activateForGroup($deletedBoutiqueId, (int) $fallback);
                    }
                }
                foreach ($groupBoutiqueIds as $gid) {
                    BoutiqueCacheService::bump((int) $gid, ['dashboard', 'produits', 'ventes', 'factures', 'fournisseurs']);
                }

                return response()->json(['message' => 'Année supprimée pour l\'ensemble des établissements du groupe'], 200);
            }
        }

        $annee->delete();
        BoutiqueCacheService::bump(0, ['dashboard', 'produits', 'ventes', 'factures', 'fournisseurs']);
        return response()->json(['message' => 'Année supprimée'], 200);
    }
}
