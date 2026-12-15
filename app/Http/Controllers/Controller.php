<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

abstract class Controller
{
    /**
     * Obtenir l'objet boutique actuelle (chargé via middleware ou résolu dynamiquement).
     */
    protected function getActiveBoutique()
    {
        $boutiqueId = $this->getBoutiqueId();
        $boutique = request()->attributes->get('active_boutique');
        
        if (!$boutique || ($boutiqueId && $boutique->id !== $boutiqueId)) {
            if ($boutiqueId) {
                $boutique = \App\Models\Boutique::with('nature')->find($boutiqueId);
                if ($boutique) {
                    request()->attributes->set('active_boutique', $boutique);
                }
            }
        }
        
        return $boutique;
    }

    /**
     * Obtenir l'ID de la boutique actuelle de manière sécurisée et dynamique.
     */
    protected function getBoutiqueId()
    {
        $user = Auth::user();
        if (!$user) return null;

        // Priorité absolue : paramètre explicite de requête (input / query) ou header X-Boutique-Id
        $requestedId = request()->header('X-Boutique-Id') 
            ?: request()->input('boutique_id') 
            ?: request()->query('boutique_id');

        if ($requestedId === 'null' || $requestedId === 'undefined' || $requestedId === '' || $requestedId === null) {
            $requestedId = null;
        } else {
            $requestedId = (int) $requestedId;
        }

        // En mode supervision support, le SuperAdmin cible librement la boutique/filiale inspectée.
        if (method_exists($user, 'tokenCan') && $user->tokenCan('supervision') && $requestedId) {
            return $requestedId;
        }

        // Seuls les administrateurs globaux et admin1 peuvent basculer librement d'une boutique à une autre
        if (in_array($user->role, ['admin', 'admin1'])) {
            if ($requestedId) {
                return $requestedId;
            }
            $boutique = request()->attributes->get('active_boutique');
            if ($boutique) {
                return $boutique->id;
            }
            if ($user->boutique_id) {
                return $user->boutique_id;
            }
            // Fallback automatique sur la première boutique existante pour le super admin
            return \App\Models\Boutique::first()?->id;
        }

        // Le comptable peut consulter/opérer sur tous les établissements du groupe auquel il est rattaché
        if (strtolower((string) $user->role) === 'comptable' && $requestedId) {
            $userBoutique = $user->boutique_id ? \App\Models\Boutique::find($user->boutique_id) : null;
            if ($userBoutique) {
                $groupIds = $userBoutique->getRootBoutique()->getGroupBoutiqueIds();
                if (in_array($requestedId, $groupIds, true)) {
                    return $requestedId;
                }
            }
        }

        // Pour les autres rôles (vendeur, gestionnaire, comptable sans ciblage valide), la boutique assignée est impérative
        return $user->boutique_id ?: (\App\Models\Boutique::first()?->id);
    }
}
