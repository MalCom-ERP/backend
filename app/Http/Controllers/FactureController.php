<?php

namespace App\Http\Controllers;

use App\Models\Boutique;
use App\Models\Facture;
use App\Support\DocumentTheme;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class FactureController extends Controller
{
    /**
     * Retourne la configuration de facturation et le catalogue des 6 modèles documentaires
     * pour la boutique actuellement connectée.
     */
    public function getConfiguration(Request $request)
    {
        $boutiqueId = $request->input('boutique_id') ?: $this->getBoutiqueId();
        $boutique = $boutiqueId
            ? Boutique::with('nature')->find($boutiqueId)
            : $this->getActiveBoutique()?->load('nature');

        if (!$boutique) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $boutique->logo = $boutique->getEffectiveLogo();
        $docTheme = DocumentTheme::fromBoutique($boutique);

        return response()->json([
            'boutique' => $boutique,
            'doc_theme' => $docTheme,
            'models' => DocumentTheme::catalog(),
            'group_count' => count($boutique->getRootBoutique()->getGroupBoutiqueIds()),
        ], 200);
    }

    /**
     * Met à jour le modèle de facture et la charte documentaire globale de la boutique active
     * (appliquée à tous les documents PDF générés par l'application).
     */
    public function updateConfiguration(Request $request)
    {
        $user = Auth::user();
        $role = strtolower(trim((string) ($user?->role ?? '')));
        if (!in_array($role, ['admin', 'admin1', 'super_admin', 'comptable', 'gestionnaire'], true)) {
            return response()->json([
                'message' => "Accès refusé. La personnalisation des modèles de facturation est réservée à l'administrateur, au comptable ou au gestionnaire."
            ], 403);
        }

        $boutiqueId = $request->input('boutique_id') ?: $this->getBoutiqueId();
        $boutique = $boutiqueId
            ? Boutique::with('nature')->find($boutiqueId)
            : $this->getActiveBoutique()?->load('nature');

        if (!$boutique) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'modele_facture' => 'required|string|in:default,carnet_uemoa,corporate_bandeau,minimal_swiss,industriel_grille,prestige_or,dima_distribution',
            'format_facture' => 'nullable|string|in:A4,A5,80mm',
            'devise' => 'nullable|string|max:16',
            'couleur_principale' => 'nullable|string|max:20',
            'couleur_secondaire' => 'nullable|string|max:20',
            'description_facture' => 'nullable|string|max:500',
            'footer_facture' => 'nullable|string|max:1000',
            'footer_bordereau' => 'nullable|string|max:1000',
            'footer_recu' => 'nullable|string|max:1000',
            'adresse' => 'nullable|string|max:255',
            'telephone' => 'nullable|string|max:80',
            'email' => 'nullable|email|max:255',
            'numero_nif' => 'nullable|string|max:80',
            'numero_rccm' => 'nullable|string|max:120',
            'compte_bancaire' => 'nullable|string|max:180',
            'facture_config' => 'nullable|array',
            'apply_to_group' => 'nullable|boolean',
        ]);

        $existingConfig = is_array($boutique->facture_config) ? $boutique->facture_config : [];
        $incomingConfig = is_array($validated['facture_config'] ?? null) ? $validated['facture_config'] : [];
        $mergedConfig = array_merge($existingConfig, $incomingConfig);

        // Conserve les couleurs personnalisées par modèle pour tous les modèles (1 à 6)
        $existingPalettes = is_array($existingConfig['palette_par_modele'] ?? null) ? $existingConfig['palette_par_modele'] : [];
        $incomingPalettes = is_array($incomingConfig['palette_par_modele'] ?? null) ? $incomingConfig['palette_par_modele'] : [];
        $mergedPalettes = array_merge($existingPalettes, $incomingPalettes);
        $targetModele = $validated['modele_facture'];
        if ($request->filled('couleur_principale') || $request->filled('couleur_secondaire')) {
            $currentPalette = is_array($mergedPalettes[$targetModele] ?? null) ? $mergedPalettes[$targetModele] : [];
            if ($request->filled('couleur_principale')) {
                $currentPalette['primary'] = trim((string) $validated['couleur_principale']);
            }
            if ($request->filled('couleur_secondaire')) {
                $currentPalette['secondary'] = trim((string) $validated['couleur_secondaire']);
            }
            $mergedPalettes[$targetModele] = $currentPalette;
            $mergedConfig['utiliser_couleurs_modele'] = false;
        }
        $mergedConfig['palette_par_modele'] = $mergedPalettes;

        $updateData = [
            'modele_facture' => $targetModele,
            'facture_config' => $mergedConfig,
        ];

        foreach ([
            'format_facture', 'devise', 'couleur_principale', 'couleur_secondaire',
            'description_facture', 'footer_facture', 'footer_bordereau', 'footer_recu',
            'adresse', 'telephone', 'email', 'numero_nif', 'numero_rccm', 'compte_bancaire',
        ] as $field) {
            if ($request->has($field)) {
                $updateData[$field] = $validated[$field];
            }
        }

        // Conserver conditions_vente et footer_facture distincts si les deux sont renseignés ;
        // ne synchroniser que si l'un des deux est réellement vide.
        $condNote = trim((string) ($mergedConfig['conditions_vente'] ?? ''));
        $footNote = trim((string) ($updateData['footer_facture'] ?? $boutique->footer_facture ?? ''));
        if ($request->has('footer_facture')) {
            $footNote = trim((string) ($validated['footer_facture'] ?? ''));
            $updateData['footer_facture'] = $footNote;
            $mergedConfig['footer_facture'] = $footNote;
        }
        if ($condNote !== '' && $footNote === '') {
            $updateData['footer_facture'] = $condNote;
            $mergedConfig['footer_facture'] = $condNote;
        } elseif ($footNote !== '' && $condNote === '') {
            $mergedConfig['conditions_vente'] = $footNote;
        }
        $updateData['facture_config'] = $mergedConfig;

        $boutique->update($updateData);

        $applyToGroup = $request->boolean('apply_to_group', false);
        if ($applyToGroup && in_array($role, ['admin', 'admin1', 'super_admin'], true)) {
            $groupIds = $boutique->getRootBoutique()->getGroupBoutiqueIds();
            $otherIds = array_values(array_filter($groupIds, fn ($id) => (int) $id !== (int) $boutique->id));
            if (!empty($otherIds)) {
                $sharedFields = array_intersect_key($updateData, array_flip([
                    'modele_facture', 'format_facture', 'devise',
                    'couleur_principale', 'couleur_secondaire',
                    'footer_facture', 'footer_bordereau', 'footer_recu',
                    'numero_nif', 'numero_rccm', 'compte_bancaire',
                ]));
                $sharedConfigKeys = [
                    'utiliser_couleurs_modele', 'palette_par_modele', 'afficher_montant_lettres',
                    'afficher_lignes_vides', 'nb_lignes_carnet',
                    'libelle_signature_client', 'libelle_signature_boutique',
                    'conditions_vente', 'footer_facture', 'ville_pays',
                    'taille_police_entete', 'entete_en_gras',
                    'taille_police_client', 'client_en_gras',
                    'taille_police_tableau', 'taille_police_generale', 'designation_en_gras', 'tableau_en_gras',
                    'taille_police_totaux', 'totaux_en_gras',
                    'taille_police_signatures', 'signatures_en_gras',
                ];
                $sharedConfig = array_intersect_key($mergedConfig, array_flip($sharedConfigKeys));
                foreach (Boutique::whereIn('id', $otherIds)->get() as $other) {
                    $otherCfg = is_array($other->facture_config) ? $other->facture_config : [];
                    $otherPalettes = is_array($otherCfg['palette_par_modele'] ?? null) ? $otherCfg['palette_par_modele'] : [];
                    $mergedOther = array_merge($otherCfg, $sharedConfig);
                    $mergedOther['palette_par_modele'] = array_merge($otherPalettes, $mergedPalettes);
                    $other->update(array_merge($sharedFields, [
                        'facture_config' => $mergedOther,
                    ]));
                }
            }
        }

        $boutique = $boutique->fresh(['nature']);
        $boutique->logo = $boutique->getEffectiveLogo();
        $docTheme = DocumentTheme::fromBoutique($boutique);

        return response()->json([
            'message' => $applyToGroup
                ? 'Modèle et charte documentaire appliqués à tout le groupe !'
                : 'Modèle de facturation et charte enregistrés avec succès !',
            'boutique' => $boutique,
            'doc_theme' => $docTheme,
        ], 200);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, $annee = null)
    {
        $boutique_id = $this->getBoutiqueId();

        $query = DB::table('factures as f')
            ->leftJoin('clients as c', 'c.id', '=', 'f.client_id')
            ->leftJoin('facture_ventes as fv', 'fv.facture_id', '=', 'f.id')
            ->leftJoin('detail_ventes as dv', 'dv.vente_id', '=', 'fv.vente_id')
            ->where('f.boutique_id', $boutique_id)
            ->groupBy('f.id', 'c.nom', 'c.telephone', 'f.montant_total', 'f.statut', 'f.date_facturation', 'f.created_at')
            ->select(
                'f.id as idFacture',
                DB::raw("COALESCE(c.nom, 'CLIENT DE PASSAGE') as nomClient"),
                'c.telephone as telClient',
                'f.montant_total as montant',
                'f.statut',
                'f.date_facturation as dateVente',
                'f.created_at',
                DB::raw('COALESCE(SUM(dv.quantite), 0) as quantite'),
                DB::raw('MIN(fv.vente_id) as idVente')
            );

        $selectedYear = $annee ?: $request->annee;
        if ($selectedYear) {
            $query->whereYear('f.date_facturation', $selectedYear);
        }

        $factures = $query->orderBy('f.date_facturation', 'desc')->get();

        return response()->json($factures, 200);
    }

    public function detailFacture($IDfacture)
    {
        $facture = Facture::with(['client', 'factureVentes.vente.detailVentes.produit', 'factureVentes.vente.boutique', 'boutique'])
            ->where('id', $IDfacture)
            ->first();

        $produitAchat = [];
        $totalAvance = 0;
        $totalRestant = 0;
        $totalConsigne = 0;
        $boutique = null;
        $firstVente = null;

        if ($facture) {
            foreach ($facture->factureVentes as $fv) {
                if ($fv->vente) {
                    $totalAvance += ($fv->vente->montant_avance ?? 0);
                    $totalRestant += ($fv->vente->montant_restant ?? 0);
                    foreach ($fv->vente->detailVentes as $dv) {
                        $line = $this->formatDetailLigne($dv);
                        $totalConsigne += $line['montant_consigne'];
                        $produitAchat[] = $line;
                    }
                }
            }
            $firstVente = $facture->factureVentes->isNotEmpty() ? $facture->factureVentes->first()->vente : null;
            $boutique = $facture->boutique ?: ($firstVente?->boutique);
            $nomClient = $facture->client?->nom ?? 'Client';
            $numeroClient = $facture->client?->telephone ?? '';
            $adresseClient = $facture->client?->adresse ?? 'N/A';
            $dateFacture = $facture->date_facturation;
            $montantTotal = $facture->montant_total;
            $statut = $facture->statut;
        } else {
            // Fallback: $IDfacture might be a direct Vente ID
            $vente = \App\Models\Vente::with(['client', 'detailVentes.produit', 'boutique', 'user'])->findOrFail($IDfacture);
            $firstVente = $vente;
            $boutique = $vente->boutique;
            $totalAvance = $vente->montant_avance ?? 0;
            $totalRestant = $vente->montant_restant ?? 0;
            $nomClient = $vente->client?->nom ?? 'Client';
            $numeroClient = $vente->client?->telephone ?? '';
            $adresseClient = $vente->client?->adresse ?? 'N/A';
            $dateFacture = $vente->date_vente;
            $montantTotal = $vente->montant_total;
            $statut = $vente->statut;

            foreach ($vente->detailVentes as $dv) {
                $line = $this->formatDetailLigne($dv);
                $totalConsigne += $line['montant_consigne'];
                $produitAchat[] = $line;
            }
        }

        if (!$boutique) {
            $boutique = $this->getActiveBoutique() ?: \App\Models\Boutique::first();
        }

        $clientObj = $facture ? $facture->client : ($firstVente?->client ?? null);
        $party = DocumentTheme::resolvePartyVisibility($clientObj);
        $nomClient = $party['nom'];
        $numeroClient = $party['telephone'];
        $adresseClient = $party['visible'] ? ($party['adresse'] !== '' ? $party['adresse'] : 'N/A') : '';

        $nomBoutique = $boutique->nom ?? 'Ma Boutique';
        $adresseBoutique = $boutique->adresse ?? '-----';
        $telephoneBoutique = $boutique->telephone ?? '-----';
        $descriptionFacture = $boutique->description_facture ?? $boutique->description ?? 'Commerce Général & Vente au détail';
        $couleurPrincipale = $boutique->couleur_principale ?? '#4f46e5';
        $couleurSecondaire = $boutique->couleur_secondaire ?? '#10b981';
        $logo = $boutique ? ($boutique->getEffectiveLogo() ?? '') : '';

        $moyenPaiement = $firstVente ? ($firstVente->moyen_paiement ?: $firstVente->type_paiement) : ($statut ?? 'especes');
        $montantRecu = $firstVente ? ($firstVente->montant_recu ?? 0) : 0;
        $monnaieRendue = $firstVente ? ($firstVente->monnaie_rendue ?? 0) : 0;
        $nomCaissier = ($firstVente && $firstVente->user) ? $firstVente->user->name : 'Caissier';

        $docTheme = DocumentTheme::fromBoutique($boutique);
        $footerFacture = $docTheme['conditions_vente'] ?: ($boutique->footer_facture ?? 'Merci de votre visite !');

        $response = [
            'idVente' => $firstVente?->id,
            'idFacture' => $facture?->id,
            'afficherInfosClient' => $party['visible'],
            'nomClient' => $nomClient,
            'numeroClient' => $numeroClient,
            'adresseClient' => $adresseClient,
            'dateFacture' => $dateFacture,
            'montant_total' => $montantTotal,
            'montant_consigne_total' => round($totalConsigne, 2),
            'montant_remis' => $firstVente ? ($firstVente->remise ?: ($firstVente->detailVentes->first()->remise ?? 0)) : 0,
            'surplus' => (float)($firstVente?->surplus ?? 0),
            'montant_avance' => $totalAvance,
            'montant_restant' => $totalRestant,
            'moyen_paiement' => $moyenPaiement,
            'montant_recu' => $montantRecu,
            'monnaie_rendue' => $monnaieRendue,
            'nomCaissier' => $nomCaissier,
            'footerFacture' => $footerFacture,
            'descriptionFacture' => $descriptionFacture,
            'couleurPrincipale' => $docTheme['primary'],
            'couleurSecondaire' => $docTheme['secondary'],
            'logo' => $logo,
            'nomBoutique' => $nomBoutique,
            'statut' => $statut,
            'adresseBoutique' => $adresseBoutique,
            'telephoneBoutique' => $telephoneBoutique,
            'telephoneSecondaireBoutique' => $docTheme['telephone_secondaire'],
            'complementAdresseBoutique' => $docTheme['complement_adresse'],
            'villePaysBoutique' => $docTheme['ville_pays'],
            'emailBoutique' => $docTheme['email'],
            'nifBoutique' => $boutique->nif ?? '',
            'rccmBoutique' => $boutique->rccm ?? '',
            'compteBancaire' => $boutique->compte_bancaire ?? '',
            'modeleFacture' => $docTheme['modele'],
            'formatFacture' => $docTheme['format'],
            'devise' => $docTheme['devise'],
            'sigleBoutique' => $docTheme['sigle'],
            'sloganBoutique' => $docTheme['slogan'],
            'factureConfig' => $docTheme,
            'montantEnLettres' => DocumentTheme::montantEnLettres((float) $montantTotal, $docTheme['devise']),
            'produitAchat' => $produitAchat
        ];

        return response()->json([$response]);
    }

    /**
     * Formate une ligne de détail de vente avec les métadonnées Module 5 (lot, péremption, IMEI/série, garantie, consigne).
     */
    private function formatDetailLigne($dv): array
    {
        $produit = $dv->produit;
        $rawImeis = $dv->numeros_serie ?? [];
        if (is_string($rawImeis)) {
            $decoded = json_decode($rawImeis, true);
            $rawImeis = is_array($decoded) ? $decoded : [];
        }

        $rawPeremption = $dv->date_peremption ?? $produit?->date_peremption;
        $datePeremption = $rawPeremption
            ? \Carbon\Carbon::parse($rawPeremption)->format('Y-m-d')
            : null;

        return [
            'nomProduit' => $dv->designation ?: ($produit ? $produit->nom : 'Article'),
            'reference' => $dv->reference_libre ?: ($produit ? ($produit->reference ?: '#' . str_pad((string) $produit->id, 4, '0', STR_PAD_LEFT)) : '#' . str_pad((string) $dv->id, 4, '0', STR_PAD_LEFT)),
            'reference_libre' => $dv->reference_libre ?? null,
            'quantite' => $dv->quantite,
            'prixUnitaire' => $dv->prix_unitaire,
            'prixBase' => $dv->prix_base ?? $dv->prix_unitaire,
            'surplus' => (float) ($dv->surplus ?? 0),
            'remise' => (float) ($dv->remise ?? 0),
            'montant' => $dv->montant,
            'unite_vente' => $dv->unite_vente ?? null,
            'numero_lot' => $dv->numero_lot ?? $produit?->numero_lot ?? null,
            'date_peremption' => $datePeremption,
            'numeros_serie' => array_values(array_filter(is_array($rawImeis) ? $rawImeis : [])),
            'garantie_mois' => (int) ($dv->garantie_mois ?: ($produit?->duree_garantie_mois ?? 0)),
            'quantite_consigne' => (int) ($dv->quantite_consigne ?? 0),
            'montant_consigne' => (float) ($dv->montant_consigne ?? 0),
            'statut_consigne' => $dv->statut_consigne ?? null,
            'type_emballage' => $produit?->type_emballage ?? null,
        ];
    }

    /**
     * Retourne les priorités de vente / caisse POS de la boutique active.
     */
    public function getPosPreferences()
    {
        $boutique = $this->getActiveBoutique();
        if (!$boutique) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $cfg = is_array($boutique->facture_config) ? $boutique->facture_config : [];
        return response()->json([
            'pos_default_payment_mode' => $cfg['pos_default_payment_mode'] ?? 'especes',
            'pos_default_sale_type' => $cfg['pos_default_sale_type'] ?? 'contant',
            'pos_allow_change_sale_type' => array_key_exists('pos_allow_change_sale_type', $cfg) ? (bool) $cfg['pos_allow_change_sale_type'] : true,
            'pos_allow_change_payment_mode' => array_key_exists('pos_allow_change_payment_mode', $cfg) ? (bool) $cfg['pos_allow_change_payment_mode'] : true,
            'pos_allow_credit_sale' => array_key_exists('pos_allow_credit_sale', $cfg) ? (bool) $cfg['pos_allow_credit_sale'] : true,
            'pos_entry_mode' => in_array(($cfg['pos_entry_mode'] ?? 'classic'), ['classic', 'excel'], true) ? ($cfg['pos_entry_mode'] ?? 'classic') : 'classic',
            'pos_keyboard_priority' => array_key_exists('pos_keyboard_priority', $cfg) ? (bool) $cfg['pos_keyboard_priority'] : true,
            'pos_auto_print_after_sale' => array_key_exists('pos_auto_print_after_sale', $cfg) ? (bool) $cfg['pos_auto_print_after_sale'] : true,
        ], 200);
    }

    /**
     * Met à jour les priorités de vente / caisse POS de la boutique active (sans écraser la config facture).
     */
    public function updatePosPreferences(Request $request)
    {
        $role = strtolower(trim((string) (Auth::user()?->role ?? '')));
        if (!in_array($role, ['admin', 'admin1', 'super_admin', 'gestionnaire'], true)) {
            return response()->json([
                'message' => "Accès refusé. La configuration des priorités de vente est réservée à l'administrateur ou au gestionnaire."
            ], 403);
        }

        $boutique = $this->getActiveBoutique();
        if (!$boutique) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'pos_default_payment_mode' => 'required|string|in:especes,wave,orange_money,moov_money,carte,mixte',
            'pos_default_sale_type' => 'required|string|in:contant,credit',
            'pos_allow_change_sale_type' => 'required|boolean',
            'pos_allow_change_payment_mode' => 'required|boolean',
            'pos_allow_credit_sale' => 'required|boolean',
            'pos_entry_mode' => 'sometimes|string|in:classic,excel',
            'pos_keyboard_priority' => 'sometimes|boolean',
            'pos_auto_print_after_sale' => 'sometimes|boolean',
        ]);

        // Si le crédit est désactivé, le type par défaut revient automatiquement à comptant
        if (!$validated['pos_allow_credit_sale'] && $validated['pos_default_sale_type'] === 'credit') {
            $validated['pos_default_sale_type'] = 'contant';
        }

        $cfg = is_array($boutique->facture_config) ? $boutique->facture_config : [];
        foreach ($validated as $k => $v) {
            $cfg[$k] = $v;
        }
        $boutique->facture_config = $cfg;
        $boutique->save();

        return response()->json([
            'message' => 'Priorités de vente enregistrées avec succès !',
            'pos_default_payment_mode' => $cfg['pos_default_payment_mode'] ?? 'especes',
            'pos_default_sale_type' => $cfg['pos_default_sale_type'] ?? 'contant',
            'pos_allow_change_sale_type' => (bool) ($cfg['pos_allow_change_sale_type'] ?? true),
            'pos_allow_change_payment_mode' => (bool) ($cfg['pos_allow_change_payment_mode'] ?? true),
            'pos_allow_credit_sale' => (bool) ($cfg['pos_allow_credit_sale'] ?? true),
            'pos_entry_mode' => in_array(($cfg['pos_entry_mode'] ?? 'classic'), ['classic', 'excel'], true) ? ($cfg['pos_entry_mode'] ?? 'classic') : 'classic',
            'pos_keyboard_priority' => array_key_exists('pos_keyboard_priority', $cfg) ? (bool) $cfg['pos_keyboard_priority'] : true,
            'pos_auto_print_after_sale' => array_key_exists('pos_auto_print_after_sale', $cfg) ? (bool) $cfg['pos_auto_print_after_sale'] : true,
        ], 200);
    }

    /**
     * Retourne la configuration de thème / apparence UI enregistrée pour la boutique active.
     */
    public function getUiTheme()
    {
        $boutique = $this->getActiveBoutique();
        if (!$boutique) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $cfg = is_array($boutique->facture_config) ? $boutique->facture_config : [];
        return response()->json([
            'ui_theme' => isset($cfg['ui_theme']) && is_array($cfg['ui_theme']) ? $cfg['ui_theme'] : null,
        ], 200);
    }

    /**
     * Enregistre la configuration de thème / apparence UI dans facture_config['ui_theme'] sans écraser les autres clés.
     */
    public function updateUiTheme(Request $request)
    {
        $role = strtolower(trim((string) (Auth::user()?->role ?? '')));
        if (!in_array($role, ['admin', 'admin1', 'super_admin', 'gestionnaire'], true)) {
            return response()->json([
                'message' => "Accès refusé. La personnalisation du thème de la boutique est réservée à l'administrateur ou au gestionnaire."
            ], 403);
        }

        $boutique = $this->getActiveBoutique();
        if (!$boutique) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $validated = $request->validate([
            'preset' => 'sometimes|string|in:default,emerald-retail,ocean-corporate,amber-commerce,graphite-minimal,midnight-executive',
            'colorMode' => 'sometimes|string|in:auto,light,dark',
            'accentSource' => 'sometimes|string|in:boutique,theme,custom',
            'accentColor' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'fontSize' => 'sometimes|numeric|min:12|max:18',
            'appFont' => 'sometimes|string|in:default,inter,poppins,jakarta,roboto,outfit,mono',
            'menuFont' => 'sometimes|string|in:inherit,default,inter,poppins,jakarta,roboto,outfit,mono',
            'menuFontSize' => 'sometimes|numeric|min:11|max:16',
            'menuFontWeight' => 'sometimes|integer|in:400,500,600,700',
            'menuLayout' => 'sometimes|string|in:sidebar-left,sidebar-compact,top-bar,sidebar-right',
            'menuDensity' => 'sometimes|string|in:compact,normal,spacious',
            'iconPack' => 'sometimes|string|in:bootstrap,bootstrap-filled,fontawesome,material,duotone-pill',
            'linkIconPackToTheme' => 'sometimes|boolean',
        ]);

        $cfg = is_array($boutique->facture_config) ? $boutique->facture_config : [];
        $currentTheme = isset($cfg['ui_theme']) && is_array($cfg['ui_theme']) ? $cfg['ui_theme'] : [];
        $cfg['ui_theme'] = array_merge($currentTheme, $validated);
        $boutique->facture_config = $cfg;
        $boutique->save();

        return response()->json([
            'message' => 'Thème de l\'application enregistré pour la boutique !',
            'ui_theme' => $cfg['ui_theme'],
        ], 200);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Facture $facture)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Facture $facture)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Facture $facture)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Facture $facture)
    {
        //
    }
}
