<?php

namespace App\Http\Controllers;

use App\Models\Vente;
use App\Models\Boutique;
use App\Models\Inventaire;
use App\Support\DocumentTheme;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Barryvdh\DomPDF\Facade\Pdf;

class PdfController extends Controller
{
    /**
     * Restreint les états comptables PDF exclusivement à l'administrateur et au comptable.
     */
    private function assertPdfAccess(string $type): void
    {
        if (in_array($type, ['journal', 'grand_livre', 'balance', 'compte_resultat', 'bilan'], true)) {
            $role = strtolower(trim((string) (Auth::user()?->role ?? '')));
            if (!in_array($role, ['admin', 'admin1', 'super_admin', 'comptable'], true)) {
                abort(403, "Accès refusé : les états comptables sont strictement réservés à l'administrateur et au comptable.");
            }
        }
    }

    /**
     * Generate PDF based on document type
     */
    public function generatePdf(Request $request)
    {
        $request->validate([
            'type' => 'required|in:facture,bordereau,bon_enlevement,bon_commande_achat,proforma,recu_credit,releve_client,inventaire,rapport_journalier,rapport_hebdomadaire,historique_ventes,ticket_z,suivi_livraison,bilan_personnel,journal,grand_livre,balance,compte_resultat,bilan',
            'id' => 'nullable|integer',
            'boutique_id' => 'nullable|integer',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'week' => 'nullable|string|max:12',
            'date' => 'nullable|date',
            'status' => 'nullable|string|max:30',
            'annee' => 'nullable|integer',
            'search' => 'nullable|string|max:120',
            'vendeur_id' => 'nullable|string|max:40',
            'livreur_id' => 'nullable|integer',
            'moyen_paiement' => 'nullable|string|max:40',
            'fonction' => 'nullable|string|max:40',
            'blank' => 'nullable|boolean',
            'all' => 'nullable|boolean',
            'produit_id' => 'nullable|integer',
            'journal_id' => 'nullable|integer',
            'compte_id' => 'nullable|integer',
            'modele' => 'nullable|string|max:40',
        ]);

        $type = $request->input('type');
        $this->assertPdfAccess((string) $type);
        $id = $request->input('id', 0);

        try {
            // Load data based on type
            $data = $this->loadData($type, $id);
            $this->prepareBoutiqueForPdf($data, $request->input('modele'));
            
            // Select template
            $template = match($type) {
                'facture' => 'pdf.facture',
                'bordereau' => 'pdf.bordereau',
                'bon_enlevement' => 'pdf.bon_enlevement',
                'bon_commande_achat' => 'pdf.bon_commande_achat',
                'proforma' => 'pdf.proforma',
                'recu_credit' => 'pdf.recu_credit',
                'releve_client' => 'pdf.releve_client',
                'inventaire' => 'pdf.inventaire',
                'rapport_journalier' => 'pdf.rapport_journalier',
                'rapport_hebdomadaire' => 'pdf.rapport_hebdomadaire',
                'historique_ventes' => 'pdf.historique_ventes',
                'ticket_z' => 'pdf.ticket_z',
                'suivi_livraison' => 'pdf.suivi_livraison',
                'bilan_personnel' => 'pdf.bilan_personnel',
                'journal' => 'pdf.compta.journal',
                'grand_livre' => 'pdf.compta.grand_livre',
                'balance' => 'pdf.compta.balance',
                'compte_resultat' => 'pdf.compta.compte_resultat',
                'bilan' => 'pdf.compta.bilan',
            };

            // Configure PDF options
            $orientation = match($type) {
                'inventaire', 'suivi_livraison', 'bilan_personnel', 'journal', 'grand_livre', 'balance', 'bilan' => 'landscape',
                default => 'portrait'
            };
            $paper = $this->resolvePaperSize($type, $data['boutique'] ?? null);
            $data['paperSize'] = is_string($paper) ? strtoupper($paper) : 'A4';
            
            @ini_set('memory_limit', '512M');
            @set_time_limit(120);
            // Generate PDF
            $pdf = PDF::loadView($template, $data)
                ->setPaper($paper, $orientation)
                ->setOptions([
                    'isHtml5ParserEnabled' => true,
                    'isRemoteEnabled' => true,
                    'isPhpEnabled' => true,
                    'defaultFont' => 'sans-serif'
                ]);

            $filename = ($id && $id > 0) ? "{$type}-{$id}.pdf" : "{$type}-" . now()->format('Y-m-d') . ".pdf";
            
            return $pdf->download($filename);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Erreur lors de la génération du PDF',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Preview PDF in browser
     */
    public function previewPdf(Request $request, $type, $id = 0)
    {
        $this->assertPdfAccess((string) $type);
        try {
            $data = $this->loadData($type, $id);
            $this->prepareBoutiqueForPdf($data, $request->input('modele'));
            
            $template = match($type) {
                'facture' => 'pdf.facture',
                'bordereau' => 'pdf.bordereau',
                'bon_enlevement' => 'pdf.bon_enlevement',
                'bon_commande_achat' => 'pdf.bon_commande_achat',
                'proforma' => 'pdf.proforma',
                'recu_credit' => 'pdf.recu_credit',
                'releve_client' => 'pdf.releve_client',
                'inventaire' => 'pdf.inventaire',
                'rapport_journalier' => 'pdf.rapport_journalier',
                'rapport_hebdomadaire' => 'pdf.rapport_hebdomadaire',
                'historique_ventes' => 'pdf.historique_ventes',
                'ticket_z' => 'pdf.ticket_z',
                'suivi_livraison' => 'pdf.suivi_livraison',
                'bilan_personnel' => 'pdf.bilan_personnel',
                'journal' => 'pdf.compta.journal',
                'grand_livre' => 'pdf.compta.grand_livre',
                'balance' => 'pdf.compta.balance',
                'compte_resultat' => 'pdf.compta.compte_resultat',
                'bilan' => 'pdf.compta.bilan',
            };

            $orientation = match($type) {
                'inventaire', 'suivi_livraison', 'bilan_personnel', 'journal', 'grand_livre', 'balance', 'bilan' => 'landscape',
                default => 'portrait'
            };
            $paper = $this->resolvePaperSize($type, $data['boutique'] ?? null);
            $data['paperSize'] = is_string($paper) ? strtoupper($paper) : 'A4';
            
            @ini_set('memory_limit', '512M');
            @set_time_limit(120);
            $pdf = PDF::loadView($template, $data)
                ->setPaper($paper, $orientation)
                ->setOptions([
                    'isHtml5ParserEnabled' => true,
                    'isRemoteEnabled' => true,
                    'isPhpEnabled' => true,
                    'defaultFont' => 'sans-serif',
                ]);

            return $pdf->stream();
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Erreur lors de la prévisualisation',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Load data based on document type
     */
    /**
     * Génère un PDF d'aperçu dynamique pour tester un modèle (utilise la dernière donnée réelle
     * de la boutique ou un jeu d'exemple propre en mémoire si aucune donnée n'existe encore).
     */
    public function samplePdf(Request $request)
    {
        $request->validate([
            'type' => 'nullable|in:facture,proforma,bordereau,recu_credit,bon_enlevement,bon_commande_achat,rapport_journalier,historique_ventes,suivi_livraison,bilan_personnel,balance',
            'modele' => 'nullable|string|max:40',
            'boutique_id' => 'nullable|integer',
            'config_override' => 'nullable|array',
            'format_facture' => 'nullable|in:A4,A5,80mm',
        ]);

        $type = $request->input('type', 'facture');
        $overrideModele = $request->input('modele');
        $configOverride = is_array($request->input('config_override')) ? $request->input('config_override') : [];
        $boutiqueId = $request->input('boutique_id') ?: request()->header('X-Boutique-Id') ?: $this->getBoutiqueId();
        $boutique = ($boutiqueId ? Boutique::with('nature')->find($boutiqueId) : null)
            ?: $this->getActiveBoutique()
            ?: Boutique::with('nature')->first();

        if (!$boutique) {
            return response()->json(['error' => 'Boutique non identifiée'], 400);
        }

        if ($request->filled('format_facture')) {
            $boutique = clone $boutique;
            $boutique->format_facture = $request->input('format_facture');
        }

        $data = $this->buildSampleData($type, $boutique);
        $this->prepareBoutiqueForPdf($data, $overrideModele, $configOverride);

        $template = match ($type) {
            'proforma' => 'pdf.proforma',
            'bordereau' => 'pdf.bordereau',
            'recu_credit' => 'pdf.recu_credit',
            'bon_enlevement' => 'pdf.bon_enlevement',
            'bon_commande_achat' => 'pdf.bon_commande_achat',
            'rapport_journalier' => 'pdf.rapport_journalier',
            'historique_ventes' => 'pdf.historique_ventes',
            'suivi_livraison' => 'pdf.suivi_livraison',
            'bilan_personnel' => 'pdf.bilan_personnel',
            'balance' => 'pdf.compta.balance',
            default => 'pdf.facture',
        };

        $orientation = in_array($type, ['balance', 'suivi_livraison', 'bilan_personnel'], true) ? 'landscape' : 'portrait';
        $paper = $this->resolvePaperSize($type, $data['boutique'] ?? $boutique);
        $data['paperSize'] = is_string($paper) ? strtoupper($paper) : 'A4';

        @ini_set('memory_limit', '512M');
        @set_time_limit(120);
        $pdf = PDF::loadView($template, $data)
            ->setPaper($paper, $orientation)
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => true,
                'isPhpEnabled' => true,
                'defaultFont' => 'sans-serif',
            ]);

        $modelSlug = $data['docTheme']['modele'] ?? 'default';
        return $pdf->stream("apercu-{$type}-{$modelSlug}.pdf");
    }

    /**
     * Détermine la taille papier (A5 si configuré pour les pièces commerciales unitaires).
     */
    private function resolvePaperSize(string $type, ?Boutique $boutique): array|string
    {
        if ($type === 'ticket_z') {
            return [0, 0, 226.77, 720];
        }
        $singleDocs = ['facture', 'proforma', 'bordereau', 'recu_credit', 'bon_enlevement'];
        if (in_array($type, $singleDocs, true) && strtoupper((string) ($boutique?->format_facture ?? 'A4')) === 'A5') {
            return 'a5';
        }
        return 'a4';
    }

    /**
     * Construit des données d'exemple basées sur la boutique connectée pour l'aperçu PDF.
     */
    private function buildSampleData(string $type, Boutique $boutique): array
    {
        $sampleClient = (object) [
            'nom' => 'M. IBRAHIM TRAORÉ',
            'telephone' => '+223 76 00 00 00',
            'adresse' => 'Quartier du Fleuve, Bamako',
            'nif' => '081234567B',
        ];
        $sampleUser = (object) ['name' => Auth::user()?->name ?? 'Service Facturation'];

        $makeVente = function () use ($boutique, $sampleClient, $sampleUser) {
            $items = collect([
                (object) [
                    'produit' => (object) ['id' => 101, 'reference' => 'ART-01', 'nom' => 'Article Exemple Premium', 'categorie' => (object) ['nom' => 'Catalogue'], 'unite_base' => 'Unité', 'unite_conditionnement' => null, 'quantite_conditionnement' => 1],
                    'quantite' => 2,
                    'unite_vente' => 'Unité',
                    'quantite_conditionnement' => 1,
                    'prix_unitaire' => 75000,
                    'montant_total' => 150000,
                    'montant_consigne' => 0,
                    'quantite_consigne' => 0,
                    'numero_lot' => null,
                    'date_peremption' => null,
                    'numeros_serie' => [],
                    'garantie_mois' => 6,
                ],
                (object) [
                    'produit' => (object) ['id' => 102, 'reference' => 'ART-02', 'nom' => 'Accessoire Standard', 'categorie' => (object) ['nom' => 'Accessoires'], 'unite_base' => 'Unité', 'unite_conditionnement' => null, 'quantite_conditionnement' => 1],
                    'quantite' => 3,
                    'unite_vente' => 'Unité',
                    'quantite_conditionnement' => 1,
                    'prix_unitaire' => 15000,
                    'montant_total' => 45000,
                    'montant_consigne' => 0,
                    'quantite_consigne' => 0,
                    'numero_lot' => null,
                    'date_peremption' => null,
                    'numeros_serie' => [],
                    'garantie_mois' => 0,
                ],
            ]);
            return (object) [
                'id' => 3695,
                'date_vente' => now(),
                'client' => $sampleClient,
                'user' => $sampleUser,
                'detailVentes' => $items,
                'paiementsCredit' => collect(),
                'montant_total' => 195000,
                'montant_consigne_total' => 0,
                'remise' => 0,
                'montant_avance' => 100000,
                'montant_restant' => 95000,
                'type_paiement' => 'comptant',
                'moyen_paiement' => 'especes',
                'details_paiement' => null,
                'reference_paiement' => null,
            ];
        };

        if (in_array($type, ['facture', 'proforma', 'bordereau', 'recu_credit'], true)) {
            $realVente = Vente::with(['detailVentes.produit', 'client', 'user', 'paiementsCredit.user', 'factureVentes'])
                ->where('boutique_id', $boutique->id)
                ->orderByDesc('id')
                ->first();
            $vente = $realVente ?: $makeVente();
            if ($type === 'recu_credit') {
                if (!$realVente) {
                    $vente->type_paiement = 'credit';
                }
                return ['vente' => $vente, 'boutique' => $boutique, 'paiements' => $vente->paiementsCredit ?? collect(), 'date' => now()];
            }
            return [
                'vente' => $vente,
                'boutique' => $boutique,
                'strategy' => \App\Services\NatureStrategyFactory::make($boutique),
                'type' => $type,
                'date' => now(),
            ];
        }

        if ($type === 'bon_enlevement') {
            $bon = (object) [
                'id' => 1,
                'reference' => 'BE-' . date('Ymd') . '-001',
                'statut' => 'en_attente',
                'vente_id' => 3695,
                'date_emission' => now(),
                'created_at' => now(),
                'date_enlevement' => null,
                'boutiqueEmettrice' => $boutique,
                'entrepot' => $boutique,
                'client' => $sampleClient,
                'user' => $sampleUser,
                'validePar' => null,
                'recepteur_nom' => $sampleClient->nom,
                'recepteur_telephone' => $sampleClient->telephone,
                'chauffeur_immatriculation' => null,
                'note' => null,
                'motif_ou_note' => null,
                'details' => collect([
                    (object) [
                        'produit_id' => 101,
                        'emplacement' => 'Zone A — Allée 1',
                        'produit' => (object) [
                            'id' => 101,
                            'nom' => 'Article Exemple Premium',
                            'reference' => 'ART-01',
                            'quantite_conditionnement' => 1,
                            'unite_conditionnement' => null,
                            'unite_base' => 'Unité',
                        ],
                        'quantite_commandee' => 5,
                        'quantite_livree' => 0,
                    ],
                ]),
            ];
            return ['bon' => $bon, 'boutique' => $boutique, 'type' => $type, 'date' => now()];
        }

        if ($type === 'bon_commande_achat') {
            $achat = (object) [
                'id' => 1,
                'reference' => 'ACH-' . date('Ymd') . '-EX01',
                'statut' => 'recu',
                'date_commande' => now(),
                'date_reception' => now(),
                'date_echeance' => now()->addDays(30),
                'numero_facture_fournisseur' => 'BL-2026-009',
                'fournisseur' => (object) ['entreprise' => 'Fournisseur Exemple SARL', 'nom' => 'Contact Achats', 'pays_ville' => 'Bamako, Mali', 'telephone' => '+223 70 00 00 00', 'nif' => null, 'rccm' => null],
                'boutique' => $boutique,
                'user' => $sampleUser,
                'sous_total_ht' => 450000,
                'frais_transport' => 25000,
                'frais_douane' => 0,
                'frais_manutention' => 5000,
                'remise' => 0,
                'montant_total' => 480000,
                'montant_paye' => 300000,
                'montant_restant' => 180000,
                'moyen_paiement' => 'virement',
                'type_paiement' => 'mixte',
                'note' => null,
                'paiements' => collect(),
                'details' => collect([
                    (object) [
                        'produit_id' => 101,
                        'produit' => (object) ['nom' => 'Marchandise Exemple', 'reference' => 'REF-01', 'unite_base' => 'Unité'],
                        'unite_achat' => 'Carton',
                        'quantite_conditionnement' => 10,
                        'nombre_colis' => 3,
                        'quantite_commandee' => 30,
                        'quantite_recue' => 30,
                        'prix_achat_unitaire' => 15000,
                        'frais_approche_unitaire' => 1000,
                        'cout_revient_unitaire' => 16000,
                        'montant_ligne' => 450000,
                    ],
                ]),
            ];
            return ['achat' => $achat, 'boutique' => $boutique, 'type' => $type, 'date' => now()];
        }

        if ($type === 'balance') {
            $comptaService = app(\App\Services\ComptaService::class);
            return [
                'boutique' => $boutique,
                'balance' => $comptaService->getBalanceGenerale($boutique->id, null, null, false),
                'filters' => ['start_date' => null, 'end_date' => null],
                'date' => now(),
            ];
        }

        if ($type === 'suivi_livraison') {
            return ['boutique' => $boutique, 'suivi' => null, 'isBlank' => true, 'date' => now()];
        }

        if ($type === 'bilan_personnel') {
            $persCtrl = app(PersonnelController::class);
            $perf = $persCtrl->computePerformancesData((int) $boutique->id, request());
            return array_merge($perf, ['boutique' => $boutique, 'date' => now()]);
        }

        if ($type === 'historique_ventes') {
            $venteCtrl = app(VenteController::class);
            $ventes = $venteCtrl->fetchFilteredHistorique((int) $boutique->id, request(), true);
            $summary = $venteCtrl->summarizeHistorique($ventes, true);
            return ['boutique' => $boutique, 'ventes' => $ventes, 'summary' => $summary, 'isAdmin' => true, 'filters' => [], 'date' => now()];
        }

        // rapport_journalier
        $dailyCtrl = app(DailyReportController::class);
        $data = $dailyCtrl->loadReportData($boutique->id, now()->format('Y-m-d'));
        $data['boutique'] = $boutique;
        return $data;
    }

    /**
     * Prépare le logo de la boutique au format Base64 Data URI et injecte le thème documentaire actif.
     */
    private function prepareBoutiqueForPdf(array &$data, ?string $overrideModele = null, array $configOverride = []): void
    {
        if (isset($data['boutique']) && $data['boutique'] instanceof Boutique) {
            $boutique = clone $data['boutique'];
            $boutique->logo = $boutique->getLogoForPdf();
            $data['boutique'] = $boutique;
            $data['docTheme'] = DocumentTheme::fromBoutique($boutique, $overrideModele, $configOverride);
        } else {
            $data['docTheme'] = DocumentTheme::fromBoutique(null, $overrideModele, $configOverride);
        }
    }

    private function loadData($type, $id)
    {
        $user = Auth::user();
        $boutiqueId = request()->input('boutique_id') 
            ?: request()->header('X-Boutique-Id') 
            ?: $this->getBoutiqueId();

        $activeBoutique = ($boutiqueId ? Boutique::with('nature')->find($boutiqueId) : null) 
            ?: $this->getActiveBoutique() 
            ?: Boutique::with('nature')->first();

        $boutiqueId = $activeBoutique?->id;

        switch ($type) {
            case 'facture':
                // Check if the ID belongs to a Facture model grouping multiple sales
                $facture = \App\Models\Facture::with(['factureVentes.vente.detailVentes.produit', 'client', 'boutique'])
                    ->find($id);

                if ($facture && $facture->factureVentes->isNotEmpty()) {
                    $vente = $facture->factureVentes->first()->vente;
                    $vente->montant_total = $facture->montant_total;
                    $allDetails = collect();
                    foreach($facture->factureVentes as $fv) {
                        if($fv->vente) {
                            $allDetails = $allDetails->concat($fv->vente->detailVentes);
                        }
                    }
                    $vente->setRelation('detailVentes', $allDetails);
                    $boutique = $facture->boutique ?: $vente->boutique ?: $activeBoutique;
                } else {
                    $vente = Vente::with(['detailVentes.produit', 'client', 'user', 'boutique'])
                        ->findOrFail($id);
                    $boutique = $vente->boutique ?: $activeBoutique;
                }
                
                $strategy = \App\Services\NatureStrategyFactory::make($boutique);
                return [
                    'vente' => $vente,
                    'boutique' => $boutique,
                    'strategy' => $strategy,
                    'type' => $type,
                    'date' => now()
                ];

            case 'bordereau':
                $vente = Vente::with(['detailVentes.produit', 'client', 'user', 'boutique', 'factureVentes'])
                    ->find($id);
                if (!$vente) {
                    $facture = \App\Models\Facture::with([
                        'factureVentes.vente.detailVentes.produit',
                        'factureVentes.vente.factureVentes',
                        'factureVentes.vente.client',
                        'factureVentes.vente.user',
                        'factureVentes.vente.boutique',
                        'client',
                        'boutique',
                    ])->findOrFail($id);
                    $vente = $facture->factureVentes->first()?->vente;
                    if (!$vente) {
                        abort(404, 'Aucune vente associée à cette facture.');
                    }
                    $boutique = $facture->boutique ?: $vente->boutique ?: $activeBoutique;
                } else {
                    $boutique = $vente->boutique ?: $activeBoutique;
                }
                $strategy = \App\Services\NatureStrategyFactory::make($boutique);
                return [
                    'vente' => $vente,
                    'boutique' => $boutique,
                    'strategy' => $strategy,
                    'type' => $type,
                    'date' => now()
                ];

            case 'bon_enlevement':
                $bon = \App\Models\BonEnlevement::with([
                    'vente',
                    'boutiqueEmettrice',
                    'entrepot',
                    'client',
                    'user',
                    'validePar',
                    'details.produit',
                ])->findOrFail($id);
                $boutique = $bon->boutiqueEmettrice ?: $activeBoutique;
                return [
                    'bon' => $bon,
                    'boutique' => $boutique,
                    'type' => $type,
                    'date' => now(),
                ];

            case 'bon_commande_achat':
                $achat = \App\Models\CommandeAchat::with([
                    'fournisseur',
                    'boutique',
                    'user',
                    'details.produit',
                    'paiements',
                ])->findOrFail($id);
                $boutique = $achat->boutique ?: $activeBoutique;
                return [
                    'achat' => $achat,
                    'boutique' => $boutique,
                    'type' => $type,
                    'date' => now(),
                ];

            case 'proforma':
                $vente = Vente::with(['detailVentes.produit', 'client', 'user', 'boutique'])
                    ->findOrFail($id);
                $boutique = $vente->boutique ?: $activeBoutique;
                $strategy = \App\Services\NatureStrategyFactory::make($boutique);
                return [
                    'vente' => $vente,
                    'boutique' => $boutique,
                    'strategy' => $strategy,
                    'type' => $type,
                    'date' => now()
                ];

            case 'releve_client':
                $client = \App\Models\Client::where(function ($q) use ($boutiqueId) {
                    $q->where('boutique_id', $boutiqueId)
                      ->orWhere(function ($legacy) use ($boutiqueId) {
                          $legacy->whereNull('boutique_id')
                                 ->whereHas('ventes', fn ($vq) => $vq->where('boutique_id', $boutiqueId));
                      });
                })->findOrFail($id);

                $startDate = trim((string) request()->input('start_date', ''));
                $endDate = trim((string) request()->input('end_date', ''));

                $ventesQ = Vente::with(['detailVentes.produit', 'user'])
                    ->where('client_id', $client->id)
                    ->where('boutique_id', $boutiqueId)
                    ->where('statut', '!=', 'annulee')
                    ->orderBy('date_vente', 'desc')
                    ->orderBy('id', 'desc');
                if ($startDate !== '') $ventesQ->whereDate('date_vente', '>=', $startDate);
                if ($endDate !== '') $ventesQ->whereDate('date_vente', '<=', $endDate);
                $ventes = $ventesQ->get();

                $paiementsQ = \App\Models\PaiementCredit::with(['user', 'vente'])
                    ->whereHas('vente', function ($q) use ($client, $boutiqueId) {
                        $q->where('client_id', $client->id)->where('boutique_id', $boutiqueId);
                    })
                    ->orderBy('date_paiement', 'desc');
                if ($startDate !== '') $paiementsQ->whereDate('date_paiement', '>=', $startDate);
                if ($endDate !== '') $paiementsQ->whereDate('date_paiement', '<=', $endDate);
                $paiements = $paiementsQ->get();

                $actives = $ventes->where('statut', '!=', 'proforma');
                return [
                    'client' => $client,
                    'boutique' => $activeBoutique,
                    'ventes' => $ventes,
                    'paiements' => $paiements,
                    'totalAchats' => (float) $actives->sum('montant_total'),
                    'totalReglements' => (float) $paiements->sum('montant'),
                    'totalDette' => (float) $actives->where('type_paiement', 'credit')->sum('montant_restant'),
                    'filters' => [
                        'start_date' => $startDate !== '' ? $startDate : null,
                        'end_date' => $endDate !== '' ? $endDate : null,
                    ],
                    'type' => $type,
                    'date' => now(),
                ];

            case 'recu_credit':
                $vente = Vente::with(['detailVentes.produit', 'client', 'user', 'boutique', 'paiementsCredit.user'])
                    ->findOrFail($id);
                $boutique = $vente->boutique ?: $activeBoutique;
                return [
                    'vente' => $vente,
                    'boutique' => $boutique,
                    'paiements' => $vente->paiementsCredit,
                    'date' => now()
                ];

            case 'inventaire':
                $boutique = $activeBoutique;

                // Get filters from request (passed from generatePdf)
                $startDate = request('start_date');
                $endDate = request('end_date');
                $produitId = request('produit_id');

                $inventaires = \App\Models\Inventaire::with(['produit.stock', 'user'])
                    ->where('boutique_id', $boutique->id)
                    ->when($startDate, fn($q) => $q->whereDate('created_at', '>=', $startDate))
                    ->when($endDate, fn($q) => $q->whereDate('created_at', '<=', $endDate))
                    ->when($produitId, fn($q) => $q->where('produit_id', $produitId))
                    ->orderBy('created_at', 'desc')
                    ->get();

                $stats = [
                    'totalEntrees' => $inventaires->where('type', 'ajout')->sum('quantite'),
                    'totalSorties' => $inventaires->where('type', 'retrait')->sum('quantite'),
                    'valeurAchatEntrante' => 0,
                    'valeurVenteSortante' => 0,
                ];

                foreach ($inventaires as $inv) {
                    if ($inv->type === 'retrait') {
                        $stats['valeurVenteSortante'] += ($inv->quantite * ($inv->produit->stock->prix_vente ?? 0));
                    } else {
                        $stats['valeurAchatEntrante'] += ($inv->quantite * ($inv->produit->stock->prix_achat ?? 0));
                    }
                }

                $stats['netMouvement'] = $stats['totalEntrees'] - $stats['totalSorties'];

                return [
                    'boutique' => $boutique,
                    'inventaires' => $inventaires,
                    'stats' => $stats,
                    'filters' => [
                        'start_date' => $startDate ? \Carbon\Carbon::parse($startDate)->format('d/m/Y') : null,
                        'end_date' => $endDate ? \Carbon\Carbon::parse($endDate)->format('d/m/Y') : null,
                    ],
                    'date' => now()
                ];

            case 'rapport_journalier':
                $controller = app(DailyReportController::class);
                if ($id && $id > 0) {
                    $report = \App\Models\DailyReport::with('boutique')->find($id);
                    if ($report) {
                        $date = $report->date->format('Y-m-d');
                        $data = $controller->loadReportData($report->boutique_id, $date);
                        $data['report'] = $report;
                        $data['fond_de_caisse'] = $report->fond_de_caisse;
                        $data['total_especes_theorique'] = $report->total_especes_theorique;
                        $data['total_especes_physique'] = $report->total_especes_physique;
                        $data['ecart_caisse'] = $report->ecart_caisse;
                        $data['billetage'] = $report->billetage ?: [];
                        $data['boutique'] = $report->boutique ?: $activeBoutique;
                        return $data;
                    }
                }
                
                $date = request('date') ? \Carbon\Carbon::parse(request('date'))->format('Y-m-d') : now()->format('Y-m-d');
                $data = $controller->loadReportData($activeBoutique->id, $date);
                $data['boutique'] = $activeBoutique;
                return $data;

            case 'rapport_hebdomadaire':
                $controller = app(DailyReportController::class);
                [$startDate, $endDate] = $controller->resolveWeekBounds(request());
                $data = $controller->loadWeeklyReportData($activeBoutique->id, $startDate, $endDate);
                $data['boutique'] = $activeBoutique;
                return $data;

            case 'suivi_livraison':
                $isBlank = request()->boolean('blank', false) || !($id && $id > 0);
                $suivi = null;
                if (!$isBlank) {
                    $suivi = \App\Models\SuiviLivraison::with(['lignes.vendeur:id,nom,fonction', 'lignes.livreur:id,nom,fonction', 'user:id,name'])
                        ->where('boutique_id', $boutiqueId)
                        ->findOrFail($id);
                }
                return [
                    'boutique' => $activeBoutique,
                    'suivi' => $suivi,
                    'isBlank' => $isBlank,
                    'date' => now(),
                ];

            case 'bilan_personnel':
                $persCtrl = app(PersonnelController::class);
                $perf = $persCtrl->computePerformancesData((int) $activeBoutique->id, request());
                return array_merge($perf, [
                    'boutique' => $activeBoutique,
                    'date' => now(),
                ]);

            case 'historique_ventes':
            case 'ticket_z':
                $boutique = $activeBoutique;
                $venteCtrl = app(VenteController::class);
                $req = request();
                /** @var \App\Models\User|null $authUser */
                $authUser = $user;
                $canSeeProfit = $authUser ? $authUser->isAdminRole() : false;
                $ventes = $venteCtrl->fetchFilteredHistorique((int) $boutique->id, $req, $canSeeProfit);
                $summary = $venteCtrl->summarizeHistorique($ventes, $canSeeProfit);
                $vendeurLabel = null;
                $vf = trim((string) $req->input('vendeur_id', ''));
                if ($vf !== '') {
                    if (str_starts_with($vf, 'personnel:')) {
                        $vendeurLabel = \App\Models\Personnel::where('boutique_id', $boutique->id)->where('id', (int) substr($vf, 10))->value('nom');
                    } elseif (str_starts_with($vf, 'user:')) {
                        $vendeurLabel = \App\Models\User::where('id', (int) substr($vf, 5))->value('name');
                    } elseif (ctype_digit($vf)) {
                        $vendeurLabel = \App\Models\User::where('id', (int) $vf)->value('name');
                    }
                }

                return [
                    'boutique' => $boutique,
                    'ventes' => $ventes,
                    'summary' => $summary,
                    'isAdmin' => $canSeeProfit,
                    'filters' => [
                        'start_date' => $req->input('start_date') ?: null,
                        'end_date' => $req->input('end_date') ?: null,
                        'status' => $req->input('status') ?: null,
                        'annee' => $req->input('annee') ?: null,
                        'search' => $req->input('search') ?: null,
                        'vendeur_label' => $vendeurLabel,
                        'moyen_paiement' => $req->input('moyen_paiement') ?: null,
                    ],
                    'date' => now(),
                ];

            case 'journal':
            case 'grand_livre':
            case 'balance':
            case 'compte_resultat':
            case 'bilan':
                $isGroupeScope = request('scope', 'boutique') === 'groupe';
                $scopeTarget = $isGroupeScope
                    ? $activeBoutique->getRootBoutique()->getGroupBoutiqueIds()
                    : $activeBoutique->id;
                $eliminerInterco = $isGroupeScope && request()->boolean('eliminer_interco', true);
                $boutique = $activeBoutique;
                if ($isGroupeScope) {
                    $boutique = clone $activeBoutique;
                    $boutique->nom = 'Consolidé Groupe — ' . $activeBoutique->nom;
                }

                $startDate = request('start_date') ?? request('date_debut');
                $endDate = request('end_date') ?? request('date_fin');
                $comptaService = app(\App\Services\ComptaService::class);

                if ($type === 'journal') {
                    $journalId = request('journal_id');
                    $search = request('search');
                    $ecritures = $comptaService->getJournalEcritures($scopeTarget, $journalId, $startDate, $endDate, $search);

                    $totalDebit = 0;
                    $totalCredit = 0;
                    foreach ($ecritures as $e) {
                        foreach ($e->lignes as $l) {
                            $totalDebit += (float) $l->debit;
                            $totalCredit += (float) $l->credit;
                        }
                    }

                    $journalModel = $journalId ? \App\Models\JournalComptable::find($journalId) : null;

                    return [
                        'boutique' => $boutique,
                        'ecritures' => $ecritures,
                        'totalDebit' => $totalDebit,
                        'totalCredit' => $totalCredit,
                        'journal' => $journalModel,
                        'filters' => [
                            'start_date' => $startDate ? \Carbon\Carbon::parse($startDate)->format('d/m/Y') : null,
                            'end_date' => $endDate ? \Carbon\Carbon::parse($endDate)->format('d/m/Y') : null,
                            'journal_libelle' => $journalModel ? $journalModel->libelle : 'Tous les journaux',
                        ],
                        'date' => now()
                    ];
                }

                if ($type === 'grand_livre') {
                    $compteId = request('compte_id') ? (int) request('compte_id') : null;
                    $grandLivre = $comptaService->getGrandLivre($scopeTarget, $startDate, $endDate, $compteId, $eliminerInterco);
                    $compteModel = $compteId ? \App\Models\CompteComptable::find($compteId) : null;

                    return [
                        'boutique' => $boutique,
                        'grandLivre' => $grandLivre,
                        'compte' => $compteModel,
                        'filters' => [
                            'start_date' => $startDate ? \Carbon\Carbon::parse($startDate)->format('d/m/Y') : null,
                            'end_date' => $endDate ? \Carbon\Carbon::parse($endDate)->format('d/m/Y') : null,
                            'compte_libelle' => $compteModel ? ($compteModel->numero . ' - ' . $compteModel->libelle) : 'Tous les comptes',
                        ],
                        'date' => now()
                    ];
                }

                if ($type === 'balance') {
                    $balance = $comptaService->getBalanceGenerale($scopeTarget, $startDate, $endDate, $eliminerInterco);

                    return [
                        'boutique' => $boutique,
                        'balance' => $balance,
                        'filters' => [
                            'start_date' => $startDate ? \Carbon\Carbon::parse($startDate)->format('d/m/Y') : null,
                            'end_date' => $endDate ? \Carbon\Carbon::parse($endDate)->format('d/m/Y') : null,
                        ],
                        'date' => now()
                    ];
                }

                if ($type === 'compte_resultat') {
                    $resultat = $comptaService->getCompteResultat($scopeTarget, $startDate, $endDate, $eliminerInterco);

                    return [
                        'boutique' => $boutique,
                        'resultat' => $resultat,
                        'filters' => [
                            'start_date' => $startDate ? \Carbon\Carbon::parse($startDate)->format('d/m/Y') : null,
                            'end_date' => $endDate ? \Carbon\Carbon::parse($endDate)->format('d/m/Y') : null,
                        ],
                        'date' => now()
                    ];
                }

                $bilan = $comptaService->getBilan($scopeTarget, $startDate, $endDate, $eliminerInterco);

                return [
                    'boutique' => $boutique,
                    'bilan' => $bilan,
                    'filters' => [
                        'start_date' => $startDate ? \Carbon\Carbon::parse($startDate)->format('d/m/Y') : null,
                        'end_date' => $endDate ? \Carbon\Carbon::parse($endDate)->format('d/m/Y') : null,
                    ],
                    'date' => now()
                ];

            default:
                throw new \Exception('Type de document invalide');
        }
    }
}
