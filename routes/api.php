<?php

use App\Http\Controllers\Admin\SuperAdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\FactureController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\VenteController;
use App\Http\Controllers\ProduitController;
use App\Http\Controllers\CategorieController;
use App\Http\Controllers\BoutiqueController;
use App\Http\Controllers\AnneeController;
use App\Http\Controllers\UserStatusController;
use App\Http\Controllers\LicenceController;
use App\Http\Controllers\{CreditController,ExpenseController,TransfertController};
use App\Http\Controllers\GlobalSearchController;

// Auth Routes
Route::post('/login', [AuthController::class, 'login'])->name('login');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
Route::post('/supervision/exchange', [AuthController::class, 'exchangeSupervisionTicket']);

// Licences & Abonnements Routes
Route::post('/licences/activer', [LicenceController::class, 'activer']);
Route::get('/licences/statut/{boutique_id?}', [LicenceController::class, 'statut']);

// Médias publics (images produits, logos boutiques) accessibles sans header Authorization
Route::get('/media/{folder}/{filename}', [ProduitController::class, 'serveMedia'])->where('filename', '.*');

// Vérification et téléchargement des mises à jour Desktop depuis le dossier serveur
Route::get('/app-updates/check', [App\Http\Controllers\AppUpdateController::class, 'check']);
Route::get('/app-updates/latest', [App\Http\Controllers\AppUpdateController::class, 'latest']);
Route::get('/app-updates/latest-download/{edition}/{platform}', [App\Http\Controllers\AppUpdateController::class, 'downloadLatest'])
    ->where('edition', '[A-Za-z0-9_-]+')
    ->where('platform', '[A-Za-z0-9_-]+');
Route::get('/app-updates/download/{filename}', [App\Http\Controllers\AppUpdateController::class, 'download'])
    ->where('filename', '[A-Za-z0-9._-]+');

// User and Boutique Status Check Routes (must be authenticated)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user/check-status', [UserStatusController::class, 'checkUserStatus']);
    Route::get('/boutique/check-status', [UserStatusController::class, 'checkBoutiqueStatus']);
    Route::post('/supervision/exit', [AuthController::class, 'exitSupervision']);
});

// Protected Routes (Authentication + Active status checks)
Route::middleware(['auth:sanctum', 'check.user.active', 'check.boutique.active'])->group(function () {
    Route::get('/global-search', [GlobalSearchController::class, 'search']);
    Route::get('/user', [AuthController::class, 'index']);
// ... reste des routes ...
        Route::get('/user/{id}', [AuthController::class, 'showUser']);
        Route::post('/register', [AuthController::class, 'register']);
        Route::put('/user/{id}', [AuthController::class, 'updateUser']);
        Route::post('/user/{user}/toggle-status', [AuthController::class, 'toggleUserStatus']);
        Route::delete('/user/{id}', [AuthController::class, 'deleteUser']);

        // Categories Routes
        Route::get('categories/{id}', [CategorieController::class, 'edit']);
        Route::put('categories/{id}', [CategorieController::class, 'update']);
        Route::apiResource('categories', CategorieController::class);

        // Products Routes
        Route::post('produits/import-csv', [ProduitController::class, 'importCSV'])->middleware('role:admin');
        Route::get('produits/trashed', [ProduitController::class, 'trashed']);
        Route::post('produits/{id}/restore', [ProduitController::class, 'restore'])->middleware('role:admin');
        Route::get('produits/editProd/{produit}', [ProduitController::class, 'editProd']);
        Route::get('produits/search', [ProduitController::class, 'search']);
        Route::get('produits/stock-inter-filiales/recherche', [ProduitController::class, 'searchStockInterFiliales']);
        Route::get('produits/{id}/disponibilites-filiales', [ProduitController::class, 'disponibilitesFiliales']);
        Route::post('produits/{produit}', [ProduitController::class, 'update'])->middleware('role:admin');
        Route::get('produits', [ProduitController::class, 'index']);
        Route::post('produits', [ProduitController::class, 'store']);
        Route::get('produits/{produit}', [ProduitController::class, 'show']);
        Route::match(['put', 'patch'], 'produits/{produit}', [ProduitController::class, 'update'])->middleware('role:admin');
        Route::delete('produits/{produit}', [ProduitController::class, 'destroy'])->middleware('role:admin');

        // Profile Routes
        Route::get('profil/{id}', [AuthController::class, 'getProfil']);
        Route::put('profil/{id}', [AuthController::class, 'updateProfil']);

        // Reapprovisionnement
        Route::post('reappro', [ProduitController::class, 'reapproCreate'])->middleware('role:admin');
        Route::get('reappro', [ProduitController::class, 'reapproIndex'])->middleware('role:admin');
        Route::get('rupture', [ProduitController::class, 'rupture']);
        Route::get('stock', [ProduitController::class, 'stock']);

        // Inventaires
        Route::get('inventaires', [ProduitController::class, 'inventaire']);
        Route::post('inventaires', [ProduitController::class, 'inventaireDate']);
        Route::get('inventaires/{dateDebut}/{dateFin}', [ProduitController::class, 'inventaireDate']);

        // Sales (Ventes)
        Route::post('ventes/sync-offline', [VenteController::class, 'syncOffline']);
        Route::get('ventes-volee', [VenteController::class, 'indexVolee']);
        Route::post('ventes-volee', [VenteController::class, 'storeVolee']);
        Route::post('ventes-volee/{id}/convert', [VenteController::class, 'convertProformaToSale'])->whereNumber('id');
        Route::apiResource('ventes', VenteController::class);
        Route::post('retourvente', [VenteController::class, 'modifierVente']);
        Route::get('annulevente/{id}', [VenteController::class, 'annuleVente']);

        // Dashboard / Stats
        Route::get('ventesparjour/{year}/{month}/{day}', [VenteController::class, 'nBventeDateJour']);
        Route::get('ventesparmois/{year}/{month}', [VenteController::class, 'nBventeDateMois']);
        Route::get('ventesparannee/{year}', [VenteController::class, 'nBventeDateAnnee']);
        Route::get('recentvente', [VenteController::class, 'recentVente']);
        Route::get('topvente', [VenteController::class, 'topVente']);
        Route::get('topvente/{limit}', [VenteController::class, 'topVenteByLimit']);
        Route::get('historique/vendeurs', [VenteController::class, 'historiqueVendeurs']);
        Route::get('historique', [VenteController::class, 'historiqueVente']);
        Route::get('historique/{id}', [VenteController::class, 'historiqueVenteSelected']);

        // Personnel & Tableau de suivi des articles et livraisons (sans impact stock)
        Route::get('personnels/performances', [App\Http\Controllers\PersonnelController::class, 'performances']);
        Route::get('personnels', [App\Http\Controllers\PersonnelController::class, 'index']);
        Route::post('personnels', [App\Http\Controllers\PersonnelController::class, 'store']);
        Route::put('personnels/{id}', [App\Http\Controllers\PersonnelController::class, 'update'])->whereNumber('id');
        Route::patch('personnels/{id}/toggle-status', [App\Http\Controllers\PersonnelController::class, 'toggleStatus'])->whereNumber('id');
        Route::get('personnels/{id}/details-ventes', [App\Http\Controllers\PersonnelController::class, 'detailsVentes'])->whereNumber('id');
        Route::delete('personnels/{id}', [App\Http\Controllers\PersonnelController::class, 'destroy'])->whereNumber('id')->middleware('role:admin,gestionnaire');

        Route::get('suivi-livraisons', [App\Http\Controllers\PersonnelController::class, 'suiviIndex']);
        Route::post('suivi-livraisons', [App\Http\Controllers\PersonnelController::class, 'suiviStore']);
        Route::get('suivi-livraisons/{id}', [App\Http\Controllers\PersonnelController::class, 'suiviShow'])->whereNumber('id');
        Route::put('suivi-livraisons/{id}', [App\Http\Controllers\PersonnelController::class, 'suiviUpdate'])->whereNumber('id');
        Route::delete('suivi-livraisons/{id}', [App\Http\Controllers\PersonnelController::class, 'suiviDestroy'])->whereNumber('id');
        // Years (Annees)
        Route::get('anneeVente', [AnneeController::class, 'index']);
        Route::post('anneeVente', [AnneeController::class, 'store']);
        Route::patch('anneeVente/{id}/activate', [AnneeController::class, 'activate']);
        Route::patch('anneeVente/{id}/toggle-status', [AnneeController::class, 'toggleStatus']);
        Route::delete('anneeVente/{id}', [AnneeController::class, 'destroy']);

        // Factures
        // Factures & Modèles Documentaires (doit précéder facturations/{annee?})
        Route::get('facturations/configuration', [FactureController::class, 'getConfiguration']);
        Route::put('facturations/configuration', [FactureController::class, 'updateConfiguration']);
        Route::get('pos-preferences', [FactureController::class, 'getPosPreferences']);
        Route::put('pos-preferences', [FactureController::class, 'updatePosPreferences']);
        Route::get('ui-theme', [FactureController::class, 'getUiTheme']);
        Route::put('ui-theme', [FactureController::class, 'updateUiTheme']);
        Route::get('audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index']);
        Route::get('hardware/devices', [\App\Http\Controllers\HardwareController::class, 'devices']);
        Route::get('facturations/{annee?}', [FactureController::class, 'index']);
        Route::get('facture/{id}', [FactureController::class, 'detailFacture']);

        // Clients & CRM (Axe 3)
        Route::get('clients/aging-balance', [ClientController::class, 'agingReport']);
        Route::get('clients/fidele', [ClientController::class, 'clientFidele']);
        Route::get('clientsfidele', [ClientController::class, 'clientFidele']);
        Route::get('clients', [ClientController::class, 'index']);
        Route::post('clients', [ClientController::class, 'store']);
        Route::get('clients/{id}', [ClientController::class, 'show'])->whereNumber('id');
        Route::put('clients/{id}', [ClientController::class, 'update'])->whereNumber('id');
        Route::patch('clients/{id}/document-visibility', [ClientController::class, 'toggleDocumentVisibility'])->whereNumber('id');
        Route::delete('clients/{id}', [ClientController::class, 'destroy'])->whereNumber('id');
        Route::get('clients/{annee}', [ClientController::class, 'clientAnnee']);

        // Boutiques
        Route::get('summary', [ProduitController::class, 'summary']);
        Route::get('boutiques-reports', [BoutiqueController::class, 'allStats']);
        Route::get('boutiques/{id}/stats', [BoutiqueController::class, 'stats']);

        // CA & Stats
        Route::get('chiffre', [VenteController::class, 'chiffre']);
        Route::get('chiffre/{annee}', [VenteController::class, 'getVenteByAnnee']);
        Route::get('chiffre/{annee}/{mois}', [VenteController::class, 'getVenteByMois']);

        // Credit & Payments
        Route::get('credits', [CreditController::class, 'index']);
        Route::get('credits/debtors', [CreditController::class, 'debtors']);
        Route::post('credits/payments', [CreditController::class, 'addPayment']);
        Route::get('credits/payments/all', [CreditController::class, 'allPayments']);
        Route::get('credits/statement/{id}', [CreditController::class, 'saleStatement']);
        Route::get('credits/statement/{id}/history', [CreditController::class, 'history']);
        Route::get('proformas', [VenteController::class, 'getProformas']);
        Route::put('proformas/{id}', [VenteController::class, 'updateProforma'])->whereNumber('id');
        Route::post('proformas/{id}/convert', [VenteController::class, 'convertProformaToSale']);

        // Transferts Inter-Boutiques & Entrepôts (Axe 2)
        Route::get('transferts/boutiques', [TransfertController::class, 'getAccessibleBoutiques']);
        Route::get('transferts', [TransfertController::class, 'index']);
        Route::get('transferts/{id}', [TransfertController::class, 'show']);
        Route::post('transferts', [TransfertController::class, 'store']);
        Route::post('transferts/{id}/expedier', [TransfertController::class, 'expedier']);
        Route::post('transferts/{id}/recevoir', [TransfertController::class, 'recevoir']);
        Route::post('transferts/{id}/annuler', [TransfertController::class, 'annuler']);

        // Entrepôts, Magasins Hybrides & Matrice Stock Consolidé
        Route::get('entrepots/cockpit', [TransfertController::class, 'warehouseCockpit']);
        Route::get('entrepots/stock-groupe', [TransfertController::class, 'groupStockMatrix']);
        Route::post('entrepots/hybride/reserve-vers-rayon', [TransfertController::class, 'deplacerStockHybride']);
        Route::get('entrepots/produit/{id}/stocks', [TransfertController::class, 'productMultiDepotStock']);

        // Lots FEFO, Picking List & Inventaire Physique à l'aveugle
        Route::get('entrepots/lots', [\App\Http\Controllers\WarehouseAdvancedController::class, 'lotsIndex']);
        Route::post('entrepots/lots', [\App\Http\Controllers\WarehouseAdvancedController::class, 'lotStore']);
        Route::post('entrepots/lots/sortir-fefo', [\App\Http\Controllers\WarehouseAdvancedController::class, 'sortirFefo']);
        Route::get('entrepots/bons/{id}/picking-list', [\App\Http\Controllers\WarehouseAdvancedController::class, 'pickingList']);
        Route::get('entrepots/inventaires-physiques', [\App\Http\Controllers\WarehouseAdvancedController::class, 'inventairesIndex']);
        Route::post('entrepots/inventaires-physiques', [\App\Http\Controllers\WarehouseAdvancedController::class, 'inventaireStore']);
        Route::post('entrepots/inventaires-physiques/{id}/compter', [\App\Http\Controllers\WarehouseAdvancedController::class, 'inventaireCompter']);
        Route::post('entrepots/inventaires-physiques/{id}/valider', [\App\Http\Controllers\WarehouseAdvancedController::class, 'inventaireValider'])->middleware('role:admin');

        // Bons d'Enlèvement & Sorties d'Entrepôt
        Route::get('bons-enlevement', [App\Http\Controllers\BonEnlevementController::class, 'index']);
        Route::post('bons-enlevement', [App\Http\Controllers\BonEnlevementController::class, 'store']);
        Route::get('bons-enlevement/{id}', [App\Http\Controllers\BonEnlevementController::class, 'show']);
        Route::post('bons-enlevement/{id}/valider', [App\Http\Controllers\BonEnlevementController::class, 'validerEnlevement']);
        Route::post('bons-enlevement/{id}/annuler', [App\Http\Controllers\BonEnlevementController::class, 'annuler']);

        // Fournisseurs, Commandes / Réceptions d'Achats & Dettes (Compte 401 SYSCOHADA)
        Route::get('fournisseurs', [App\Http\Controllers\FournisseurController::class, 'index']);
        Route::post('fournisseurs', [App\Http\Controllers\FournisseurController::class, 'store']);
        Route::get('fournisseurs/achats', [App\Http\Controllers\FournisseurController::class, 'achatsIndex'])->middleware('role:admin,comptable');
        Route::post('fournisseurs/achats', [App\Http\Controllers\FournisseurController::class, 'achatStore'])->middleware('role:admin');
        Route::get('fournisseurs/achats/{id}', [App\Http\Controllers\FournisseurController::class, 'achatShow'])->whereNumber('id')->middleware('role:admin,comptable');
        Route::put('fournisseurs/achats/{id}', [App\Http\Controllers\FournisseurController::class, 'reajusterAchat'])->whereNumber('id')->middleware('role:admin');
        Route::post('fournisseurs/achats/{id}/receptionner', [App\Http\Controllers\FournisseurController::class, 'receptionner'])->whereNumber('id')->middleware('role:admin');
        Route::post('fournisseurs/achats/{id}/paiements', [App\Http\Controllers\FournisseurController::class, 'enregistrerPaiement'])->whereNumber('id')->middleware('role:admin,comptable');
        Route::put('fournisseurs/achats/{id}/paiements/{paiementId}', [App\Http\Controllers\FournisseurController::class, 'modifierPaiement'])->whereNumber(['id', 'paiementId'])->middleware('role:admin,comptable');
        Route::delete('fournisseurs/achats/{id}/paiements/{paiementId}', [App\Http\Controllers\FournisseurController::class, 'supprimerPaiement'])->whereNumber(['id', 'paiementId'])->middleware('role:admin,comptable');
        Route::get('fournisseurs/{id}/historique', [App\Http\Controllers\FournisseurController::class, 'historique'])->whereNumber('id')->middleware('role:admin,comptable');
        Route::post('fournisseurs/{id}/payer-dettes', [App\Http\Controllers\FournisseurController::class, 'payerDettesFournisseur'])->whereNumber('id')->middleware('role:admin,comptable');
        Route::put('fournisseurs/{id}', [App\Http\Controllers\FournisseurController::class, 'update'])->whereNumber('id');
        Route::delete('fournisseurs/{id}', [App\Http\Controllers\FournisseurController::class, 'destroy'])->whereNumber('id');

        // Valorisation du Stock & Régularisation des Écarts (Axe 2)
        Route::get('stocks/valuation', [TransfertController::class, 'stockValuation']);
        Route::post('stocks/adjustment', [TransfertController::class, 'stockAdjustment'])->middleware('role:admin');

        // Fournées & Gestion des Rassis (Boulangerie)
        Route::get('fournees', [\App\Http\Controllers\FourneeController::class, 'index']);
        Route::post('fournees', [\App\Http\Controllers\FourneeController::class, 'store']);
        Route::get('fournees/{id}', [\App\Http\Controllers\FourneeController::class, 'show'])->whereNumber('id');
        Route::post('fournees/{id}/annuler', [\App\Http\Controllers\FourneeController::class, 'annuler'])->whereNumber('id')->middleware('role:admin');

        // Expenses Routes (Admin, Comptable & Gestionnaire)
        Route::middleware('role:admin,comptable,gestionnaire')->group(function () {
            Route::get('/expenses/dashboard', [ExpenseController::class, 'dashboard']);
            Route::apiResource('expenses', ExpenseController::class);
        });

        // PDF Generation Routes
        Route::post('/pdf/generate', [App\Http\Controllers\PdfController::class, 'generatePdf']);
        Route::post('/pdf/sample', [App\Http\Controllers\PdfController::class, 'samplePdf']);
        Route::get('/pdf/preview/{type}/{id}', [App\Http\Controllers\PdfController::class, 'previewPdf']);

        // Daily Reports & Caisse Routes (Axe 4)
        Route::get('/caisse/session-status', [App\Http\Controllers\DailyReportController::class, 'sessionStatus']);
        Route::post('/caisse/cloturer', [App\Http\Controllers\DailyReportController::class, 'cloturerCaisse']);
        Route::get('/caisse/ticket-z/{id}', [App\Http\Controllers\DailyReportController::class, 'ticketZ']);

        Route::prefix('rapports')->group(function () {
            Route::get('/', [App\Http\Controllers\DailyReportController::class, 'index']);
            Route::get('/hebdomadaire/apercu', [App\Http\Controllers\DailyReportController::class, 'weeklySummary']);
            Route::get('/hebdomadaire/download', [App\Http\Controllers\DailyReportController::class, 'downloadWeekly']);
            Route::get('/session-status', [App\Http\Controllers\DailyReportController::class, 'sessionStatus']);
            Route::post('/cloturer', [App\Http\Controllers\DailyReportController::class, 'cloturerCaisse']);
            Route::post('/generer', [App\Http\Controllers\DailyReportController::class, 'generate']);
            Route::get('/{id}', [App\Http\Controllers\DailyReportController::class, 'show']);
            Route::get('/{id}/download', [App\Http\Controllers\DailyReportController::class, 'download']);
            Route::get('/{id}/ticket-z', [App\Http\Controllers\DailyReportController::class, 'ticketZ']);
            Route::post('/{id}/envoyer', [App\Http\Controllers\DailyReportController::class, 'sendEmail']);
            Route::post('/{id}/whatsapp', [App\Http\Controllers\DailyReportController::class, 'sendWhatsApp']);
        });

        Route::post('/boutiques/store-with-manager', [BoutiqueController::class, 'storeWithManager'])->middleware('role:admin');
        Route::apiResource('boutiques', BoutiqueController::class);
        
        // Natures Routes
        Route::apiResource('natures', \App\Http\Controllers\NatureController::class);

        // Comptabilité SYSCOHADA Routes (Strictement réservées à Admin & Comptable)
        Route::prefix('comptabilite')->middleware('role:admin,comptable')->group(function () {
            Route::get('/comptes', [\App\Http\Controllers\ComptabiliteController::class, 'comptes']);
            Route::post('/comptes', [\App\Http\Controllers\ComptabiliteController::class, 'storeCompte'])->middleware('role:admin,comptable');
            Route::get('/journaux', [\App\Http\Controllers\ComptabiliteController::class, 'journaux']);
            Route::get('/ecritures', [\App\Http\Controllers\ComptabiliteController::class, 'ecritures']);
            Route::post('/ecritures', [\App\Http\Controllers\ComptabiliteController::class, 'storeEcriture'])->middleware('role:admin,comptable');
            Route::get('/balance', [\App\Http\Controllers\ComptabiliteController::class, 'balance']);
            Route::get('/grand-livre', [\App\Http\Controllers\ComptabiliteController::class, 'grandLivre']);
            Route::get('/compte-resultat', [\App\Http\Controllers\ComptabiliteController::class, 'compteResultat']);
            Route::get('/bilan', [\App\Http\Controllers\ComptabiliteController::class, 'bilan']);

            // Phase 3 Comptabilité Pro (Consolidation, Clôture, Trésorerie, Tiers, TVA, Immos, Paie, FEC)
            Route::get('/sig', [\App\Http\Controllers\ComptaProController::class, 'sig']);
            Route::get('/analytique-groupe', [\App\Http\Controllers\ComptaProController::class, 'analytiqueGroupe']);
            Route::post('/ecritures/{id}/extourner', [\App\Http\Controllers\ComptaProController::class, 'extourner']);
            Route::post('/ecritures/{id}/piece-jointe', [\App\Http\Controllers\ComptaProController::class, 'uploadPieceJointe']);
            Route::get('/exercices', [\App\Http\Controllers\ComptaProController::class, 'exercicesIndex']);
            Route::post('/exercices', [\App\Http\Controllers\ComptaProController::class, 'exerciceStore']);
            Route::post('/exercices/{id}/verrouiller', [\App\Http\Controllers\ComptaProController::class, 'verrouillerExercice']);
            Route::post('/exercices/{id}/cloturer', [\App\Http\Controllers\ComptaProController::class, 'cloturerExercice']);
            Route::post('/tresorerie/virement-interne', [\App\Http\Controllers\ComptaProController::class, 'virementInterne']);
            Route::get('/tresorerie/rapprochement', [\App\Http\Controllers\ComptaProController::class, 'rapprochementIndex']);
            Route::post('/tresorerie/rapprocher', [\App\Http\Controllers\ComptaProController::class, 'rapprochementStore']);
            Route::get('/tiers/lettrage', [\App\Http\Controllers\ComptaProController::class, 'lettrageIndex']);
            Route::post('/tiers/lettrer', [\App\Http\Controllers\ComptaProController::class, 'lettrer']);
            Route::post('/tiers/delettrer', [\App\Http\Controllers\ComptaProController::class, 'delettrer']);
            Route::get('/tiers/balance-agee', [\App\Http\Controllers\ComptaProController::class, 'balanceAgeeTiers']);
            Route::get('/tva/parametres', [\App\Http\Controllers\ComptaProController::class, 'getTvaParams']);
            Route::put('/tva/parametres', [\App\Http\Controllers\ComptaProController::class, 'updateTvaParams']);
            Route::get('/tva/declaration', [\App\Http\Controllers\ComptaProController::class, 'declarationTva']);
            Route::post('/tva/centraliser', [\App\Http\Controllers\ComptaProController::class, 'centraliserTva']);
            Route::get('/immobilisations', [\App\Http\Controllers\ComptaProController::class, 'immobilisationsIndex']);
            Route::post('/immobilisations', [\App\Http\Controllers\ComptaProController::class, 'immobilisationStore']);
            Route::post('/immobilisations/doter-exercice', [\App\Http\Controllers\ComptaProController::class, 'immobilisationsDoterExercice']);
            Route::post('/immobilisations/{id}/dotation', [\App\Http\Controllers\ComptaProController::class, 'immobilisationDotation']);
            Route::get('/salaires', [\App\Http\Controllers\ComptaProController::class, 'salairesIndex']);
            Route::post('/salaires', [\App\Http\Controllers\ComptaProController::class, 'salaireStore']);
            Route::post('/salaires/{id}/payer', [\App\Http\Controllers\ComptaProController::class, 'payerSalaire']);
            Route::get('/exports/fec', [\App\Http\Controllers\ComptaProController::class, 'exportFec']);
            Route::get('/exports/etats-csv', [\App\Http\Controllers\ComptaProController::class, 'exportEtatCsv']);
            Route::get('/audit-logs', [\App\Http\Controllers\ComptaProController::class, 'auditLogs']);
        });

        // Sauvegarde de la Base de Données (Axe 5)
        Route::prefix('backup')->group(function () {
            Route::get('/stats', [\App\Http\Controllers\BackupController::class, 'stats']);
            Route::get('/download', [\App\Http\Controllers\BackupController::class, 'downloadSql']);
        });

        // Nature Superette & Supermarché (extension non destructive)
        Route::prefix('superette')->group(function () {
            Route::get('/dashboard', [\App\Http\Controllers\SuperetteController::class, 'dashboard']);
            Route::get('/settings', [\App\Http\Controllers\SuperetteController::class, 'settingsShow']);
            Route::put('/settings', [\App\Http\Controllers\SuperetteController::class, 'settingsUpdate'])->middleware('role:admin');
            Route::get('/catalogue', [\App\Http\Controllers\SuperetteController::class, 'catalogue']);
            Route::get('/barcodes/resolve/{code}', [\App\Http\Controllers\SuperetteController::class, 'resolveBarcode']);
            Route::get('/barcodes/offline-index', [\App\Http\Controllers\SuperetteController::class, 'offlineBarcodesIndex']);
            Route::get('/rayons', [\App\Http\Controllers\SuperetteController::class, 'rayonsIndex']);
            Route::post('/rayons', [\App\Http\Controllers\SuperetteController::class, 'rayonStore'])->middleware('role:admin,gestionnaire');
            Route::post('/rayons/seed-defaults', [\App\Http\Controllers\SuperetteController::class, 'rayonsSeedDefaults'])->middleware('role:admin,gestionnaire');
            Route::put('/rayons/{id}', [\App\Http\Controllers\SuperetteController::class, 'rayonUpdate'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::delete('/rayons/{id}', [\App\Http\Controllers\SuperetteController::class, 'rayonDestroy'])->whereNumber('id')->middleware('role:admin');
            Route::get('/marques', [\App\Http\Controllers\SuperetteController::class, 'marquesIndex']);
            Route::post('/marques', [\App\Http\Controllers\SuperetteController::class, 'marqueStore'])->middleware('role:admin,gestionnaire');
            Route::put('/marques/{id}', [\App\Http\Controllers\SuperetteController::class, 'marqueUpdate'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::delete('/marques/{id}', [\App\Http\Controllers\SuperetteController::class, 'marqueDestroy'])->whereNumber('id')->middleware('role:admin');

            // Lot 2 : Catalogue scan, multi-codes-barres, conditionnements, audit & étiquettes PDF
            Route::get('/produits/{id}', [\App\Http\Controllers\SuperetteCatalogueController::class, 'productShow'])->whereNumber('id');
            Route::post('/produits/quick-scan', [\App\Http\Controllers\SuperetteCatalogueController::class, 'quickScanStore'])->middleware('role:admin,gestionnaire');
            Route::post('/produits/{id}', [\App\Http\Controllers\SuperetteCatalogueController::class, 'quickUpdate'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::put('/produits/{id}', [\App\Http\Controllers\SuperetteCatalogueController::class, 'quickUpdate'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::get('/barcodes', [\App\Http\Controllers\SuperetteCatalogueController::class, 'barcodesIndex']);
            Route::post('/barcodes/generate-internal', [\App\Http\Controllers\SuperetteCatalogueController::class, 'generateInternalBarcode'])->middleware('role:admin,gestionnaire');
            Route::post('/produits/{id}/barcodes', [\App\Http\Controllers\SuperetteCatalogueController::class, 'barcodeStore'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::put('/barcodes/{id}', [\App\Http\Controllers\SuperetteCatalogueController::class, 'barcodeUpdate'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::delete('/barcodes/{id}', [\App\Http\Controllers\SuperetteCatalogueController::class, 'barcodeDestroy'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::get('/audit-logs', [\App\Http\Controllers\SuperetteCatalogueController::class, 'auditLogsIndex']);
            Route::post('/labels/pdf', [\App\Http\Controllers\SuperetteCatalogueController::class, 'labelsPdf']);

            // Lot 3 : Promotions & offres commerciales
            Route::get('/promotions', [\App\Http\Controllers\SuperettePromotionController::class, 'index']);
            Route::get('/promotions/active', [\App\Http\Controllers\SuperettePromotionController::class, 'activeForPos']);
            Route::get('/promotions/usages', [\App\Http\Controllers\SuperettePromotionController::class, 'usages']);
            Route::post('/promotions/evaluate', [\App\Http\Controllers\SuperettePromotionController::class, 'evaluate']);
            Route::post('/promotions', [\App\Http\Controllers\SuperettePromotionController::class, 'store'])->middleware('role:admin,gestionnaire');
            Route::put('/promotions/{id}', [\App\Http\Controllers\SuperettePromotionController::class, 'update'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::post('/promotions/{id}/toggle', [\App\Http\Controllers\SuperettePromotionController::class, 'toggle'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::delete('/promotions/{id}', [\App\Http\Controllers\SuperettePromotionController::class, 'destroy'])->whereNumber('id')->middleware('role:admin');

            // Lot 4 : Réceptions scan, inventaire aveugle scan, lots FEFO, pertes & rapports analytiques
            Route::get('/receptions/pending', [\App\Http\Controllers\SuperetteOperationsController::class, 'receptionsPending']);
            Route::post('/receptions/{id}/scan-validate', [\App\Http\Controllers\SuperetteOperationsController::class, 'receptionValidateScan'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::get('/inventaires', [\App\Http\Controllers\SuperetteOperationsController::class, 'inventairesIndex']);
            Route::post('/inventaires', [\App\Http\Controllers\SuperetteOperationsController::class, 'inventaireStore'])->middleware('role:admin,gestionnaire');
            Route::post('/inventaires/{id}/scan-save', [\App\Http\Controllers\SuperetteOperationsController::class, 'inventaireScanSave'])->whereNumber('id')->middleware('role:admin,gestionnaire');
            Route::post('/inventaires/{id}/valider', [\App\Http\Controllers\SuperetteOperationsController::class, 'inventaireValidate'])->whereNumber('id')->middleware('role:admin');
            Route::get('/lots-peremption', [\App\Http\Controllers\SuperetteOperationsController::class, 'lotsExpiryDashboard']);
            Route::post('/lots', [\App\Http\Controllers\SuperetteOperationsController::class, 'lotStore'])->middleware('role:admin,gestionnaire');
            Route::post('/stocks/mouvement-interne', [\App\Http\Controllers\SuperetteOperationsController::class, 'internalStockMove'])->middleware('role:admin,gestionnaire');
            Route::get('/pertes', [\App\Http\Controllers\SuperetteOperationsController::class, 'pertesIndex']);
            Route::post('/pertes', [\App\Http\Controllers\SuperetteOperationsController::class, 'perteStore'])->middleware('role:admin,gestionnaire');
            Route::get('/reports/analytics', [\App\Http\Controllers\SuperetteOperationsController::class, 'analyticsReport']);
        });

    });
