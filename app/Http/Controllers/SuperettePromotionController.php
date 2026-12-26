<?php

namespace App\Http\Controllers;

use App\Models\Boutique;
use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Services\SuperettePromotionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SuperettePromotionController extends Controller
{
    public function __construct(private SuperettePromotionService $promoService) {}

    public function index()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $promos = Promotion::with(['produits:id,nom,reference', 'categories:id,nom'])
            ->withCount('usages')
            ->withSum('usages', 'montant_remise')
            ->where('boutique_id', $boutiqueId)
            ->orderBy('priorite')
            ->orderByDesc('id')
            ->get();

        return response()->json($promos, 200);
    }

    public function activeForPos()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $boutique = Boutique::find($boutiqueId);
        $settings = $boutique ? $boutique->getSuperetteSettings() : [];
        $promos = $this->promoService->getActivePromotions($boutiqueId);

        return response()->json([
            'boutique_id' => $boutiqueId,
            'enable_promotions' => (bool) ($settings['enable_promotions'] ?? true),
            'allow_promotion_cumul' => (bool) ($settings['allow_promotion_cumul'] ?? false),
            'promotions' => $promos,
            'updated_at' => now()->toIso8601String(),
        ], 200);
    }

    public function store(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $this->validatePayload($request);
        $promo = Promotion::create([
            'boutique_id' => $boutiqueId,
            'nom' => $validated['nom'],
            'code' => $validated['code'] ?? null,
            'type' => $validated['type'],
            'valeur' => $validated['valeur'],
            'quantite_min' => $validated['quantite_min'] ?? 1,
            'quantite_offerte' => $validated['quantite_offerte'] ?? null,
            'date_debut' => $validated['date_debut'] ?? null,
            'date_fin' => $validated['date_fin'] ?? null,
            'priorite' => $validated['priorite'] ?? 10,
            'cumulable' => (bool) ($validated['cumulable'] ?? false),
            'vip_uniquement' => (bool) ($validated['vip_uniquement'] ?? false),
            'limite_utilisations' => $validated['limite_utilisations'] ?? null,
            'utilisations_actuelles' => 0,
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'created_by' => Auth::id(),
        ]);

        if (isset($validated['produit_ids'])) {
            $promo->produits()->sync($validated['produit_ids']);
        }
        if (isset($validated['categorie_ids'])) {
            $promo->categories()->sync($validated['categorie_ids']);
        }

        return response()->json([
            'message' => "Promotion « {$promo->nom} » créée.",
            'promotion' => $promo->load(['produits:id,nom,reference', 'categories:id,nom']),
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $promo = Promotion::where('boutique_id', $boutiqueId)->find($id);
        if (!$promo) {
            return response()->json(['message' => 'Promotion introuvable.'], 404);
        }

        $validated = $this->validatePayload($request, true);
        $fields = array_intersect_key($validated, array_flip([
            'nom', 'code', 'type', 'valeur', 'quantite_min', 'quantite_offerte',
            'date_debut', 'date_fin', 'priorite', 'cumulable', 'vip_uniquement',
            'limite_utilisations', 'is_active',
        ]));

        $promo->update($fields);

        if (array_key_exists('produit_ids', $validated)) {
            $promo->produits()->sync($validated['produit_ids'] ?? []);
        }
        if (array_key_exists('categorie_ids', $validated)) {
            $promo->categories()->sync($validated['categorie_ids'] ?? []);
        }

        return response()->json([
            'message' => 'Promotion mise à jour.',
            'promotion' => $promo->fresh(['produits:id,nom,reference', 'categories:id,nom']),
        ], 200);
    }

    public function toggle(int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $promo = Promotion::where('boutique_id', $boutiqueId)->find($id);
        if (!$promo) {
            return response()->json(['message' => 'Promotion introuvable.'], 404);
        }

        $promo->is_active = !$promo->is_active;
        $promo->save();

        return response()->json([
            'message' => $promo->is_active ? 'Promotion activée.' : 'Promotion suspendue.',
            'is_active' => $promo->is_active,
        ], 200);
    }

    public function destroy(int $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $promo = Promotion::where('boutique_id', $boutiqueId)->find($id);
        if (!$promo) {
            return response()->json(['message' => 'Promotion introuvable.'], 404);
        }

        $promo->produits()->detach();
        $promo->categories()->detach();
        $promo->delete();

        return response()->json(['message' => 'Promotion supprimée.'], 200);
    }

    public function evaluate(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'lines' => 'required|array',
            'lines.*.produit_id' => 'nullable|integer',
            'lines.*.categorie_id' => 'nullable|integer',
            'lines.*.quantite' => 'required|numeric|min:0',
            'lines.*.prix_unitaire' => 'required|numeric|min:0',
            'client_id' => 'nullable|integer',
        ]);

        $result = $this->promoService->evaluateCart(
            $boutiqueId,
            $validated['lines'],
            $validated['client_id'] ?? null
        );

        return response()->json($result, 200);
    }

    public function usages(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $perPage = min(100, max(10, (int) $request->input('per_page', 25)));
        $query = PromotionUsage::with([
            'promotion:id,nom,type',
            'vente:id,date_vente,montant_total',
            'client:id,nom',
            'user:id,name',
        ])->where('boutique_id', $boutiqueId);

        if ($request->filled('promotion_id')) {
            $query->where('promotion_id', (int) $request->input('promotion_id'));
        }

        return response()->json($query->orderByDesc('id')->paginate($perPage), 200);
    }

    private function validatePayload(Request $request, bool $isUpdate = false): array
    {
        $req = $isUpdate ? 'sometimes' : 'required';

        return $request->validate([
            'nom' => "{$req}|string|max:160",
            'code' => 'nullable|string|max:50',
            'type' => "{$req}|in:pourcentage,montant_fixe,prix_promo,prix_lot,quantite_offerte",
            'valeur' => "{$req}|numeric|min:0",
            'quantite_min' => 'nullable|numeric|min:1',
            'quantite_offerte' => 'nullable|numeric|min:0',
            'date_debut' => 'nullable|date',
            'date_fin' => 'nullable|date',
            'priorite' => 'nullable|integer|min:1|max:999',
            'cumulable' => 'nullable|boolean',
            'vip_uniquement' => 'nullable|boolean',
            'limite_utilisations' => 'nullable|integer|min:1',
            'is_active' => 'nullable|boolean',
            'produit_ids' => 'nullable|array',
            'produit_ids.*' => 'integer|exists:produits,id',
            'categorie_ids' => 'nullable|array',
            'categorie_ids.*' => 'integer|exists:categories,id',
        ]);
    }
}
