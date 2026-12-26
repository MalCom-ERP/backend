<?php

namespace App\Http\Controllers;

use App\Models\Boutique;
use App\Models\CommandeAchat;
use App\Models\DailyReport;
use App\Models\DetailVente;
use App\Models\Inventaire;
use App\Models\Marque;
use App\Models\Produit;
use App\Models\ProduitBarcode;
use App\Models\Rayon;
use App\Models\Stock;
use App\Models\StockLot;
use App\Models\Vente;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class SuperetteController extends Controller
{
    private const DEFAULT_RAYONS = [
        ['code' => 'R01', 'nom' => 'Boissons', 'icone' => 'bi-cup-straw', 'couleur' => '#0284C7', 'ordre' => 1],
        ['code' => 'R02', 'nom' => 'Produits laitiers', 'icone' => 'bi-droplet-half', 'couleur' => '#2563EB', 'ordre' => 2],
        ['code' => 'R03', 'nom' => 'Épicerie', 'icone' => 'bi-basket2', 'couleur' => '#16A36A', 'ordre' => 3],
        ['code' => 'R04', 'nom' => 'Conserves', 'icone' => 'bi-box2', 'couleur' => '#087A4B', 'ordre' => 4],
        ['code' => 'R05', 'nom' => 'Hygiène', 'icone' => 'bi-heart-pulse', 'couleur' => '#0D9488', 'ordre' => 5],
        ['code' => 'R06', 'nom' => 'Entretien', 'icone' => 'bi-stars', 'couleur' => '#4F46E5', 'ordre' => 6],
        ['code' => 'R07', 'nom' => 'Boulangerie', 'icone' => 'bi-shop-window', 'couleur' => '#D97706', 'ordre' => 7],
        ['code' => 'R08', 'nom' => 'Surgelés', 'icone' => 'bi-snow', 'couleur' => '#0EA5E9', 'ordre' => 8],
        ['code' => 'R09', 'nom' => 'Fruits & Légumes', 'icone' => 'bi-flower1', 'couleur' => '#15803D', 'ordre' => 9],
        ['code' => 'R10', 'nom' => 'Produits ménagers', 'icone' => 'bi-house-check', 'couleur' => '#64748B', 'ordre' => 10],
    ];

    private function resolveBoutiqueAndFlags(): array
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $user = Auth::user();
        $isAdmin = $user && method_exists($user, 'isAdminRole') ? $user->isAdminRole() : false;
        $canViewCa = $user ? $user->hasPermission('can_view_ca') : false;
        $canViewMargins = $user ? $user->hasPermission('can_view_margins') : false;
        $canReappro = $user && method_exists($user, 'canManageReappro') ? $user->canManageReappro() : $isAdmin;
        $canEditProducts = $user && method_exists($user, 'canEditProducts') ? $user->canEditProducts() : $isAdmin;

        return [
            'boutique_id' => $boutiqueId,
            'user' => $user,
            'is_admin' => $isAdmin,
            'can_view_ca' => $canViewCa,
            'can_view_margins' => $canViewMargins,
            'can_reappro' => $canReappro,
            'can_edit_products' => $canEditProducts,
        ];
    }

    /**
     * Cockpit principal Superette (100 % données réelles, filtré par permissions, compatible MySQL & SQLite).
     */
    public function dashboard(Request $request)
    {
        $ctx = $this->resolveBoutiqueAndFlags();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $boutique = Boutique::find($boutiqueId);
        $settings = $boutique ? $boutique->getSuperetteSettings() : [];
        $today = Carbon::today();
        $todayStr = $today->format('Y-m-d');
        $start30 = $today->copy()->subDays(29)->startOfDay();
        $start7 = $today->copy()->subDays(6)->startOfDay();
        $start6Months = $today->copy()->subMonths(5)->startOfMonth();
        $monthStart = $today->copy()->startOfMonth();

        // 1. Ventes du jour (non annulées, hors proforma)
        $ventesJour = Vente::with(['detailVentes:id,vente_id,produit_id,quantite,prix_unitaire,prix_achat_unitaire,montant_total', 'client:id,nom', 'user:id,name'])
            ->where('boutique_id', $boutiqueId)
            ->whereDate('date_vente', $todayStr)
            ->whereNotIn('statut', ['annulee', 'annule', 'proforma'])
            ->orderByDesc('date_vente')
            ->orderByDesc('id')
            ->get();

        $nbTicketsJour = $ventesJour->count();
        $caJour = round((float) $ventesJour->sum('montant_total'), 2);
        $articlesVendusJour = 0.0;
        $coutJour = 0.0;
        $margeJour = 0.0;

        $hourlyMap = [];
        for ($h = 8; $h <= 22; $h++) {
            $hourlyMap[$h] = ['heure' => sprintf('%02dh', $h), 'tickets' => 0, 'articles' => 0.0, 'ca' => 0.0];
        }

        foreach ($ventesJour as $v) {
            $hour = $v->date_vente ? (int) Carbon::parse($v->date_vente)->hour : 12;
            $bucket = max(8, min(22, $hour));
            $hourlyMap[$bucket]['tickets'] += 1;
            $hourlyMap[$bucket]['ca'] = round($hourlyMap[$bucket]['ca'] + (float) $v->montant_total, 2);

            foreach ($v->detailVentes as $d) {
                $qte = (float) $d->quantite;
                $articlesVendusJour += $qte;
                $hourlyMap[$bucket]['articles'] = round($hourlyMap[$bucket]['articles'] + $qte, 3);
                $pa = (float) ($d->prix_achat_unitaire ?? 0);
                $coutJour += ($pa * $qte);
                $margeJour += ((float) $d->montant_total - ($pa * $qte));
            }
        }
        $articlesVendusJour = round($articlesVendusJour, 3);
        $panierMoyen = $nbTicketsJour > 0 ? round($caJour / $nbTicketsJour, 2) : 0.0;
        $margeCommerciale = round($margeJour, 2);
        $tauxMarge = $caJour > 0 ? round(($margeCommerciale / $caJour) * 100, 1) : 0.0;

        // 2. Stocks, ruptures, seuils & valorisation
        $stocks = Stock::with(['produit' => function ($q) {
            $q->select('id', 'nom', 'reference', 'code_barre', 'categorie_id', 'unite_base', 'date_peremption', 'alerte_peremption_jours');
        }, 'produit.categorie:id,nom'])
            ->where('boutique_id', $boutiqueId)
            ->whereHas('produit')
            ->get();

        $defaultSeuil = (float) ($settings['default_stock_alert_threshold'] ?? 5);
        $produitsRupture = 0;
        $produitsAReappro = 0;
        $valeurStockVente = 0.0;
        $valeurStockAchat = 0.0;
        $alertesRupture = [];
        $stockByProduct = [];

        foreach ($stocks as $st) {
            $qte = (float) ($st->quantite ?? 0);
            $dispo = (float) $st->quantite_disponible;
            $seuil = (float) ($st->seuil_alerte > 0 ? $st->seuil_alerte : $defaultSeuil);
            $pv = (float) ($st->prix_vente ?? 0);
            $pa = (float) ($st->prix_achat ?? 0);

            $valeurStockVente += max(0, $qte) * $pv;
            $valeurStockAchat += max(0, $qte) * $pa;
            $stockByProduct[$st->produit_id] = [
                'produit_id' => $st->produit_id,
                'nom' => $st->produit?->nom ?? ('Produit #' . $st->produit_id),
                'reference' => $st->produit?->reference,
                'categorie' => $st->produit?->categorie?->nom ?? 'Non catégorisé',
                'quantite' => $qte,
                'quantite_disponible' => $dispo,
                'seuil' => $seuil,
                'prix_vente' => $pv,
                'unite_base' => $st->produit?->unite_base ?: 'unité',
            ];

            if ($dispo <= 0) {
                $produitsRupture++;
                $produitsAReappro++;
                $alertesRupture[] = array_merge($stockByProduct[$st->produit_id], ['statut' => 'rupture']);
            } elseif ($dispo <= $seuil) {
                $produitsAReappro++;
                $alertesRupture[] = array_merge($stockByProduct[$st->produit_id], ['statut' => 'faible']);
            }
        }
        usort($alertesRupture, fn ($a, $b) => ($a['statut'] === 'rupture' ? 0 : 1) <=> ($b['statut'] === 'rupture' ? 0 : 1) ?: $a['quantite_disponible'] <=> $b['quantite_disponible']);
        $alertesRupture = array_slice($alertesRupture, 0, 10);

        // 3. Lots & Péremptions (StockLot prioritaire + fallback produits.date_peremption)
        $produitsPerimes = 0;
        $produitsBientotPerimes = 0;
        $alertesPeremption = [];
        $expLimit = $today->copy()->addDays(30);

        if (Schema::hasTable('stock_lots')) {
            $lots = StockLot::with('produit:id,nom,reference,unite_base')
                ->where('boutique_id', $boutiqueId)
                ->where('quantite_restante', '>', 0)
                ->whereNotNull('date_expiration')
                ->orderBy('date_expiration')
                ->limit(100)
                ->get();

            foreach ($lots as $lot) {
                $exp = Carbon::parse($lot->date_expiration)->startOfDay();
                $days = (int) $today->diffInDays($exp, false);
                if ($days < 0) {
                    $produitsPerimes++;
                    $alertesPeremption[] = [
                        'produit_id' => $lot->produit_id,
                        'nom' => $lot->produit?->nom ?? ('Produit #' . $lot->produit_id),
                        'numero_lot' => $lot->numero_lot,
                        'date_expiration' => $exp->format('Y-m-d'),
                        'jours_restants' => $days,
                        'quantite' => (float) $lot->quantite_restante,
                        'statut' => 'perime',
                    ];
                } elseif ($exp->lte($expLimit)) {
                    $produitsBientotPerimes++;
                    $alertesPeremption[] = [
                        'produit_id' => $lot->produit_id,
                        'nom' => $lot->produit?->nom ?? ('Produit #' . $lot->produit_id),
                        'numero_lot' => $lot->numero_lot,
                        'date_expiration' => $exp->format('Y-m-d'),
                        'jours_restants' => $days,
                        'quantite' => (float) $lot->quantite_restante,
                        'statut' => $days <= 7 ? 'critique' : 'bientot',
                    ];
                }
            }
        }

        // Fallback sur produits.date_peremption si aucun lot n'est enregistré
        if (empty($alertesPeremption)) {
            foreach ($stocks as $st) {
                $expRaw = $st->produit?->date_peremption;
                if (!$expRaw || (float) $st->quantite <= 0) {
                    continue;
                }
                $exp = Carbon::parse($expRaw)->startOfDay();
                $days = (int) $today->diffInDays($exp, false);
                if ($days < 0) {
                    $produitsPerimes++;
                    $alertesPeremption[] = [
                        'produit_id' => $st->produit_id,
                        'nom' => $st->produit->nom,
                        'numero_lot' => $st->numero_lot ?: ($st->produit->numero_lot ?: '—'),
                        'date_expiration' => $exp->format('Y-m-d'),
                        'jours_restants' => $days,
                        'quantite' => (float) $st->quantite,
                        'statut' => 'perime',
                    ];
                } elseif ($exp->lte($expLimit)) {
                    $produitsBientotPerimes++;
                    $alertesPeremption[] = [
                        'produit_id' => $st->produit_id,
                        'nom' => $st->produit->nom,
                        'numero_lot' => $st->numero_lot ?: ($st->produit->numero_lot ?: '—'),
                        'date_expiration' => $exp->format('Y-m-d'),
                        'jours_restants' => $days,
                        'quantite' => (float) $st->quantite,
                        'statut' => $days <= 7 ? 'critique' : 'bientot',
                    ];
                }
            }
            usort($alertesPeremption, fn ($a, $b) => $a['jours_restants'] <=> $b['jours_restants']);
        }
        $alertesPeremption = array_slice($alertesPeremption, 0, 10);

        // 4. Ventes des 30 derniers jours (catégories, top/flop, paiements, marges 7j)
        $ventes30 = Vente::with(['detailVentes.produit.categorie:id,nom'])
            ->where('boutique_id', $boutiqueId)
            ->where('date_vente', '>=', $start30)
            ->whereNotIn('statut', ['annulee', 'annule', 'proforma'])
            ->get();

        $catTotals = [];
        $prodSales = [];
        $paymentTotals = [];
        $marginByDay = [];
        for ($i = 6; $i >= 0; $i--) {
            $dKey = $today->copy()->subDays($i)->format('Y-m-d');
            $marginByDay[$dKey] = ['date' => $today->copy()->subDays($i)->format('d/m'), 'ca' => 0.0, 'marge' => 0.0];
        }

        foreach ($ventes30 as $v) {
            $mode = strtolower(trim((string) ($v->moyen_paiement ?: ($v->type_paiement ?: 'especes'))));
            $modeLabel = match (true) {
                $v->type_paiement === 'credit' => 'Crédit',
                $mode === 'mixte' => 'Mixte',
                str_contains($mode, 'wave') => 'Wave',
                str_contains($mode, 'orange') => 'Orange Money',
                str_contains($mode, 'moov') => 'Moov Money',
                str_contains($mode, 'carte') || str_contains($mode, 'virement') => 'Carte / Virement',
                default => 'Espèces',
            };
            $paymentTotals[$modeLabel] = ($paymentTotals[$modeLabel] ?? 0.0) + (float) $v->montant_total;

            $dKey = $v->date_vente ? Carbon::parse($v->date_vente)->format('Y-m-d') : null;
            if ($dKey && isset($marginByDay[$dKey])) {
                $marginByDay[$dKey]['ca'] = round($marginByDay[$dKey]['ca'] + (float) $v->montant_total, 2);
            }

            foreach ($v->detailVentes as $d) {
                $qte = (float) $d->quantite;
                $mnt = (float) $d->montant_total;
                $pa = (float) ($d->prix_achat_unitaire ?? 0);
                if ($dKey && isset($marginByDay[$dKey])) {
                    $marginByDay[$dKey]['marge'] = round($marginByDay[$dKey]['marge'] + ($mnt - ($pa * $qte)), 2);
                }

                $catName = $d->produit?->categorie?->nom ?: 'Divers';
                if (!isset($catTotals[$catName])) {
                    $catTotals[$catName] = ['categorie' => $catName, 'ca' => 0.0, 'quantite' => 0.0];
                }
                $catTotals[$catName]['ca'] = round($catTotals[$catName]['ca'] + $mnt, 2);
                $catTotals[$catName]['quantite'] = round($catTotals[$catName]['quantite'] + $qte, 3);

                if ($d->produit_id) {
                    $pid = (int) $d->produit_id;
                    if (!isset($prodSales[$pid])) {
                        $prodSales[$pid] = [
                            'produit_id' => $pid,
                            'nom' => $d->designation ?: ($d->produit?->nom ?? ('Produit #' . $pid)),
                            'reference' => $d->produit?->reference,
                            'quantite' => 0.0,
                            'ca' => 0.0,
                        ];
                    }
                    $prodSales[$pid]['quantite'] = round($prodSales[$pid]['quantite'] + $qte, 3);
                    $prodSales[$pid]['ca'] = round($prodSales[$pid]['ca'] + $mnt, 2);
                }
            }
        }

        $caParCategorie = array_values($catTotals);
        usort($caParCategorie, fn ($a, $b) => $b['ca'] <=> $a['ca']);
        $caParCategorie = array_slice($caParCategorie, 0, 8);

        $topProduits = array_values($prodSales);
        usort($topProduits, fn ($a, $b) => $b['quantite'] <=> $a['quantite']);
        $top10Produits = array_slice($topProduits, 0, 10);

        $flopProduits = [];
        foreach ($stockByProduct as $pid => $info) {
            if ($info['quantite'] <= 0) {
                continue;
            }
            $sold = $prodSales[$pid]['quantite'] ?? 0.0;
            $flopProduits[] = [
                'produit_id' => $pid,
                'nom' => $info['nom'],
                'reference' => $info['reference'],
                'categorie' => $info['categorie'],
                'stock' => $info['quantite'],
                'quantite_vendue' => $sold,
                'prix_vente' => $info['prix_vente'],
            ];
        }
        usort($flopProduits, fn ($a, $b) => $a['quantite_vendue'] <=> $b['quantite_vendue'] ?: $b['stock'] <=> $a['stock']);
        $flopProduits = array_slice($flopProduits, 0, 8);

        // 5. Ventes vs Achats (6 mois) + Dettes 401 + Achats du mois
        $achatsMois = 0.0;
        $dettes401 = 0.0;
        $monthSeries = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = $today->copy()->subMonths($i);
            $key = $m->format('Y-m');
            $monthSeries[$key] = ['mois' => ucfirst($m->locale('fr')->translatedFormat('M y')), 'ventes' => 0.0, 'achats' => 0.0];
        }

        $ventes6m = Vente::select(['date_vente', 'montant_total'])
            ->where('boutique_id', $boutiqueId)
            ->where('date_vente', '>=', $start6Months)
            ->whereNotIn('statut', ['annulee', 'annule', 'proforma'])
            ->get();
        foreach ($ventes6m as $v) {
            $k = $v->date_vente ? Carbon::parse($v->date_vente)->format('Y-m') : null;
            if ($k && isset($monthSeries[$k])) {
                $monthSeries[$k]['ventes'] = round($monthSeries[$k]['ventes'] + (float) $v->montant_total, 2);
            }
        }

        $dernieresReceptions = [];
        if (Schema::hasTable('commandes_achats')) {
            $achats6m = CommandeAchat::select(['id', 'date_commande', 'montant_total', 'montant_restant', 'statut', 'reference', 'fournisseur_id'])
                ->with('fournisseur:id,nom,entreprise')
                ->where('boutique_id', $boutiqueId)
                ->where('statut', 'recu')
                ->where('date_commande', '>=', $start6Months->format('Y-m-d'))
                ->orderByDesc('date_commande')
                ->orderByDesc('id')
                ->get();

            foreach ($achats6m as $ac) {
                $dc = $ac->date_commande ? Carbon::parse($ac->date_commande) : null;
                if ($dc) {
                    $k = $dc->format('Y-m');
                    if (isset($monthSeries[$k])) {
                        $monthSeries[$k]['achats'] = round($monthSeries[$k]['achats'] + (float) $ac->montant_total, 2);
                    }
                    if ($dc->gte($monthStart)) {
                        $achatsMois += (float) $ac->montant_total;
                    }
                }
            }

            $dettes401 = (float) CommandeAchat::where('boutique_id', $boutiqueId)
                ->where('statut', 'recu')
                ->where('montant_restant', '>', 0)
                ->sum('montant_restant');

            $dernieresReceptions = $achats6m->take(5)->map(fn ($ac) => [
                'id' => $ac->id,
                'reference' => $ac->reference,
                'fournisseur' => $ac->fournisseur?->entreprise ?: ($ac->fournisseur?->nom ?? 'Fournisseur'),
                'date_commande' => $ac->date_commande ? Carbon::parse($ac->date_commande)->format('Y-m-d') : null,
                'montant_total' => $ctx['can_view_ca'] ? round((float) $ac->montant_total, 2) : null,
                'montant_restant' => $ctx['can_view_ca'] ? round((float) $ac->montant_restant, 2) : null,
            ])->values()->all();
        }

        // 6. État caisse du jour
        $rapportJour = Schema::hasTable('daily_reports')
            ? DailyReport::where('boutique_id', $boutiqueId)->whereDate('date', $todayStr)->orderByDesc('id')->first()
            : null;
        $isCloturee = $rapportJour && in_array(strtolower((string) ($rapportJour->statut_cloture ?? '')), ['cloturee', 'cloture', 'fermee', 'closed'], true);
        $etatCaisse = [
            'statut' => $isCloturee ? 'cloturee' : 'ouverte',
            'label' => $isCloturee ? 'Clôturée' : 'Ouverte',
            'nb_tickets_jour' => $nbTicketsJour,
            'caisses_actives' => count($settings['caisses'] ?? ['Caisse 1']),
            'ecart_caisse' => ($ctx['can_view_ca'] && $rapportJour) ? (float) ($rapportJour->ecart_caisse ?? 0) : null,
        ];

        // 7. Activité récente
        $dernieresVentes = Vente::with(['client:id,nom', 'user:id,name'])
            ->where('boutique_id', $boutiqueId)
            ->whereNotIn('statut', ['annulee', 'annule', 'proforma'])
            ->orderByDesc('date_vente')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn ($v) => [
                'id' => $v->id,
                'client' => $v->client?->nom ?: 'Client comptoir',
                'vendeur' => $v->user?->name ?: 'Caisse',
                'date_vente' => $v->date_vente,
                'type_paiement' => $v->type_paiement,
                'moyen_paiement' => $v->moyen_paiement ?: $v->type_paiement,
                'montant_total' => $ctx['can_view_ca'] ? round((float) $v->montant_total, 2) : null,
            ])->values()->all();

        $derniersMouvements = Inventaire::with(['produit:id,nom,reference', 'user:id,name'])
            ->where('boutique_id', $boutiqueId)
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'produit' => $m->produit?->nom ?? ('Produit #' . $m->produit_id),
                'type' => $m->type,
                'quantite' => (float) $m->quantite,
                'description' => $m->description,
                'user' => $m->user?->name ?: 'Système',
                'date' => $m->date ?: $m->created_at,
            ])->values()->all();

        // Filtrage strict selon permissions financières
        $hourlySeries = array_values($hourlyMap);
        $catSeries = $caParCategorie;
        $moyensSeries = [];
        foreach ($paymentTotals as $label => $total) {
            $moyensSeries[] = ['label' => $label, 'montant' => round($total, 2)];
        }
        usort($moyensSeries, fn ($a, $b) => $b['montant'] <=> $a['montant']);

        if (!$ctx['can_view_ca']) {
            $hourlySeries = array_map(fn ($h) => ['heure' => $h['heure'], 'tickets' => $h['tickets'], 'articles' => $h['articles'], 'ca' => null], $hourlySeries);
            $catSeries = array_map(fn ($c) => ['categorie' => $c['categorie'], 'quantite' => $c['quantite'], 'ca' => null], $catSeries);
            $top10Produits = array_map(fn ($p) => ['produit_id' => $p['produit_id'], 'nom' => $p['nom'], 'reference' => $p['reference'], 'quantite' => $p['quantite'], 'ca' => null], $top10Produits);
            $moyensSeries = [];
        }

        return response()->json([
            'date' => $todayStr,
            'permissions' => [
                'can_view_ca' => $ctx['can_view_ca'],
                'can_view_margins' => $ctx['can_view_margins'],
                'can_reappro' => $ctx['can_reappro'],
                'can_edit_products' => $ctx['can_edit_products'],
                'is_admin' => $ctx['is_admin'],
            ],
            'kpis' => [
                'ca_jour' => $ctx['can_view_ca'] ? $caJour : null,
                'nb_tickets_jour' => $nbTicketsJour,
                'articles_vendus_jour' => $articlesVendusJour,
                'panier_moyen' => $ctx['can_view_ca'] ? $panierMoyen : null,
                'marge_commerciale' => $ctx['can_view_margins'] ? $margeCommerciale : null,
                'taux_marge' => $ctx['can_view_margins'] ? $tauxMarge : null,
                'produits_rupture' => $produitsRupture,
                'produits_bientot_perimes' => $produitsBientotPerimes,
                'produits_perimes' => $produitsPerimes,
                'produits_a_reappro' => $produitsAReappro,
                'valeur_stock_vente' => $ctx['can_view_ca'] ? round($valeurStockVente, 2) : null,
                'valeur_stock_achat' => $ctx['can_view_margins'] ? round($valeurStockAchat, 2) : null,
                'achats_mois' => $ctx['can_view_ca'] ? round($achatsMois, 2) : null,
                'dettes_fournisseurs_401' => $ctx['can_view_ca'] ? round($dettes401, 2) : null,
                'etat_caisse' => $etatCaisse,
            ],
            'charts' => [
                'ventes_par_heure' => $hourlySeries,
                'ca_par_categorie' => $catSeries,
                'top_10_produits' => $top10Produits,
                'flop_produits' => $flopProduits,
                'ventes_vs_achats' => $ctx['can_view_ca'] ? array_values($monthSeries) : [],
                'evolution_marges' => $ctx['can_view_margins'] ? array_values($marginByDay) : [],
                'moyens_paiement' => $moyensSeries,
            ],
            'recent_activity' => [
                'dernieres_ventes' => $dernieresVentes,
                'dernieres_receptions' => $dernieresReceptions,
                'derniers_mouvements' => $derniersMouvements,
                'alertes_peremption' => $alertesPeremption,
                'alertes_rupture' => $alertesRupture,
            ],
        ], 200);
    }

    /**
     * Lecture des paramètres propres à la boutique Superette.
     */
    public function settingsShow()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $boutique = Boutique::findOrFail($boutiqueId);

        return response()->json([
            'boutique_id' => $boutique->id,
            'settings' => $boutique->getSuperetteSettings(),
        ], 200);
    }

    /**
     * Mise à jour des paramètres Superette (Administrateur uniquement).
     */
    public function settingsUpdate(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $boutique = Boutique::findOrFail($boutiqueId);

        $validated = $request->validate([
            'enable_rayons' => 'sometimes|boolean',
            'enable_lots_fefo' => 'sometimes|boolean',
            'enable_expiry_alerts' => 'sometimes|boolean',
            'expiry_alert_days' => 'sometimes|array|min:1|max:6',
            'expiry_alert_days.*' => 'integer|min:1|max:365',
            'enable_multi_packaging' => 'sometimes|boolean',
            'expired_sale_policy' => 'sometimes|in:block,warn_admin,allow',
            'scanner_suffix' => 'sometimes|in:Enter,Tab',
            'scanner_min_length' => 'sometimes|integer|min:1|max:20',
            'scanner_max_interval_ms' => 'sometimes|integer|min:20|max:250',
            'scanner_debounce_ms' => 'sometimes|integer|min:0|max:2000',
            'scanner_sound_enabled' => 'sometimes|boolean',
            'default_stock_alert_threshold' => 'sometimes|numeric|min:0|max:10000',
            'label_default_format' => 'sometimes|in:petite_rayon,standard,produit,promo',
            'enable_promotions' => 'sometimes|boolean',
            'allow_promotion_cumul' => 'sometimes|boolean',
            'pos_shortcuts_enabled' => 'sometimes|boolean',
            'pos_shortcuts' => 'sometimes|array',
            'reception_require_lot_for_perishables' => 'sometimes|boolean',
            'caisses' => 'sometimes|array|min:1|max:30',
            'caisses.*' => 'string|max:60',
        ]);

        $current = is_array($boutique->superette_config) ? $boutique->superette_config : [];
        if (isset($validated['expiry_alert_days'])) {
            $days = array_values(array_unique(array_map('intval', $validated['expiry_alert_days'])));
            sort($days);
            $validated['expiry_alert_days'] = $days;
        }
        if (isset($validated['caisses'])) {
            $validated['caisses'] = array_values(array_filter(array_map('trim', $validated['caisses']), fn ($v) => $v !== ''));
            if (empty($validated['caisses'])) {
                $validated['caisses'] = ['Caisse 1'];
            }
        }

        $boutique->superette_config = array_merge($current, $validated);
        $boutique->save();

        return response()->json([
            'message' => 'Paramètres Superette enregistrés avec succès.',
            'settings' => $boutique->fresh()->getSuperetteSettings(),
        ], 200);
    }

    /**
     * Catalogue paginé haute performance pour superettes (milliers de références).
     */
    public function catalogue(Request $request)
    {
        $ctx = $this->resolveBoutiqueAndFlags();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $perPage = min(100, max(5, (int) $request->input('per_page', 25)));
        $search = trim((string) $request->input('q', ''));
        $stockStatus = (string) $request->input('stock_status', 'all');
        $expiryStatus = (string) $request->input('expiry_status', 'all');
        $todayStr = Carbon::today()->format('Y-m-d');
        $soonStr = Carbon::today()->addDays(30)->format('Y-m-d');

        $query = Produit::with([
            'categorie:id,nom',
            'marque:id,nom',
            'barcodes' => fn ($q) => $q->where('boutique_id', $boutiqueId)->orderByDesc('is_primary')->orderBy('id'),
            'stock' => fn ($q) => $q->where('boutique_id', $boutiqueId)->with('rayon:id,nom,code,couleur'),
        ])->whereHas('stock', function ($q) use ($boutiqueId, $request, $stockStatus) {
            $q->where('boutique_id', $boutiqueId);
            if ($request->filled('rayon_id')) {
                $q->where('rayon_id', (int) $request->input('rayon_id'));
            }
            if ($stockStatus === 'rupture') {
                $q->where('quantite', '<=', 0);
            } elseif ($stockStatus === 'faible') {
                $q->where('quantite', '>', 0)->whereColumn('quantite', '<=', 'seuil_alerte');
            } elseif ($stockStatus === 'ok') {
                $q->whereColumn('quantite', '>', 'seuil_alerte');
            }
        });

        if ($search !== '') {
            $query->where(function ($q) use ($search, $boutiqueId) {
                $q->where('nom', 'like', "%{$search}%")
                  ->orWhere('reference', 'like', "%{$search}%")
                  ->orWhere('code_barre', 'like', "%{$search}%")
                  ->orWhereHas('barcodes', function ($bq) use ($search, $boutiqueId) {
                      $bq->where('boutique_id', $boutiqueId)->where('code', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('categorie_id')) {
            $query->where('categorie_id', (int) $request->input('categorie_id'));
        }
        if ($request->filled('marque_id')) {
            $query->where('marque_id', (int) $request->input('marque_id'));
        }
        if ($expiryStatus === 'perime') {
            $query->whereNotNull('date_peremption')->whereDate('date_peremption', '<', $todayStr);
        } elseif ($expiryStatus === 'bientot') {
            $query->whereNotNull('date_peremption')->whereDate('date_peremption', '>=', $todayStr)->whereDate('date_peremption', '<=', $soonStr);
        }

        $paginated = $query->orderByDesc('id')->paginate($perPage);

        if (!$ctx['can_view_margins']) {
            $paginated->getCollection()->transform(function ($prod) {
                $prod->makeHidden(['prix_achat']);
                if ($prod->stock) {
                    $prod->stock->makeHidden(['prix_achat']);
                }
                if ($prod->barcodes) {
                    $prod->barcodes->each(fn ($bc) => $bc->makeHidden(['prix_achat_override']));
                }
                return $prod;
            });
        }

        return response()->json($paginated, 200);
    }

    /**
     * Résolution rapide O(1) d'un code-barres (produit_barcodes -> produits.code_barre -> produits.reference).
     */
    public function resolveBarcode(string $code)
    {
        $ctx = $this->resolveBoutiqueAndFlags();
        $boutiqueId = $ctx['boutique_id'];
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $clean = trim($code);
        if ($clean === '') {
            return response()->json(['found' => false, 'message' => 'Code vide.'], 400);
        }

        $barcode = ProduitBarcode::where('boutique_id', $boutiqueId)
            ->where('code', $clean)
            ->where('is_active', true)
            ->first();

        $produit = null;
        $matchType = 'barcode';

        if ($barcode) {
            $produit = Produit::with(['categorie:id,nom', 'marque:id,nom'])->find($barcode->produit_id);
        } else {
            $produit = Produit::with(['categorie:id,nom', 'marque:id,nom'])
                ->whereHas('stock', fn ($q) => $q->where('boutique_id', $boutiqueId))
                ->where('code_barre', $clean)
                ->first();
            $matchType = 'produit_code_barre';

            if (!$produit) {
                $produit = Produit::with(['categorie:id,nom', 'marque:id,nom'])
                    ->whereHas('stock', fn ($q) => $q->where('boutique_id', $boutiqueId))
                    ->where('reference', $clean)
                    ->first();
                $matchType = 'reference';
            }
        }

        if (!$produit) {
            return response()->json([
                'found' => false,
                'code' => $clean,
                'message' => 'Aucun produit associé à ce code-barres dans cette boutique.',
            ], 404);
        }

        $stock = Stock::with('rayon:id,nom,code,couleur')
            ->where('boutique_id', $boutiqueId)
            ->where('produit_id', $produit->id)
            ->first();

        $facteur = $barcode ? (float) ($barcode->facteur_conversion ?: 1) : 1.0;
        $basePrixVente = (float) ($stock?->prix_vente ?? $produit->prix_detail ?? 0);
        $prixUnitaire = ($barcode && $barcode->prix_vente_override !== null && $barcode->prix_vente_override > 0)
            ? (float) $barcode->prix_vente_override
            : round($basePrixVente * $facteur, 2);

        $lotsFefo = [];
        $expiredWarning = false;
        if (Schema::hasTable('stock_lots')) {
            $lots = StockLot::where('boutique_id', $boutiqueId)
                ->where('produit_id', $produit->id)
                ->where('quantite_restante', '>', 0)
                ->orderByRaw('CASE WHEN date_expiration IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('date_expiration')
                ->limit(5)
                ->get(['id', 'numero_lot', 'date_expiration', 'type_date', 'quantite_restante', 'emplacement']);

            $lotsFefo = $lots->toArray();
            $firstExp = $lots->first()?->date_expiration;
            if ($firstExp && Carbon::parse($firstExp)->lt(Carbon::today())) {
                $expiredWarning = true;
            }
        } elseif ($produit->date_peremption && Carbon::parse($produit->date_peremption)->lt(Carbon::today())) {
            $expiredWarning = true;
        }

        if (!$ctx['can_view_margins']) {
            $produit->makeHidden(['prix_achat']);
            $stock?->makeHidden(['prix_achat']);
            $barcode?->makeHidden(['prix_achat_override']);
        }

        return response()->json([
            'found' => true,
            'code' => $clean,
            'match_type' => $matchType,
            'produit' => $produit,
            'stock' => $stock,
            'barcode' => $barcode,
            'conditionnement' => [
                'libelle' => $barcode?->libelle_conditionnement ?: ($produit->unite_base ?: 'Unité'),
                'facteur_conversion' => $facteur,
                'prix_unitaire' => $prixUnitaire,
            ],
            'lots_fefo' => $lotsFefo,
            'expired_warning' => $expiredWarning,
        ], 200);
    }

    /**
     * Index compact des codes-barres pour synchronisation locale IndexedDB / SQLite hors-ligne.
     */
    public function offlineBarcodesIndex()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $stocks = Stock::with([
            'rayon:id,nom',
            'produit' => fn ($q) => $q->select('id', 'nom', 'reference', 'code_barre', 'unite_base', 'date_peremption', 'categorie_id', 'image'),
            'produit.barcodes' => fn ($q) => $q->where('boutique_id', $boutiqueId)->where('is_active', true),
        ])->where('boutique_id', $boutiqueId)
            ->whereHas('produit')
            ->get();

        $index = [];
        $seen = [];

        foreach ($stocks as $st) {
            $p = $st->produit;
            $basePrice = (float) ($st->prix_vente ?? 0);
            $dispo = (float) $st->quantite_disponible;

            foreach ($p->barcodes as $bc) {
                $key = strtolower(trim($bc->code));
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $facteur = (float) ($bc->facteur_conversion ?: 1);
                $index[] = [
                    'code' => $bc->code,
                    'format' => $bc->format,
                    'produit_id' => $p->id,
                    'nom' => $p->nom,
                    'reference' => $p->reference,
                    'image' => $p->image,
                    'categorie_id' => $p->categorie_id,
                    'libelle_conditionnement' => $bc->libelle_conditionnement ?: ($p->unite_base ?: 'Unité'),
                    'facteur_conversion' => $facteur,
                    'prix_vente' => ($bc->prix_vente_override !== null && $bc->prix_vente_override > 0)
                        ? (float) $bc->prix_vente_override
                        : round($basePrice * $facteur, 2),
                    'stock_dispo' => $dispo,
                    'rayon_nom' => $st->rayon?->nom,
                    'date_peremption' => $p->date_peremption?->format('Y-m-d'),
                ];
            }

            foreach ([$p->code_barre, $p->reference] as $fallbackCode) {
                $trimmed = trim((string) $fallbackCode);
                $key = strtolower($trimmed);
                if ($trimmed === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $index[] = [
                    'code' => $trimmed,
                    'format' => 'INTERNE',
                    'produit_id' => $p->id,
                    'nom' => $p->nom,
                    'reference' => $p->reference,
                    'image' => $p->image,
                    'categorie_id' => $p->categorie_id,
                    'libelle_conditionnement' => $p->unite_base ?: 'Unité',
                    'facteur_conversion' => 1,
                    'prix_vente' => $basePrice,
                    'stock_dispo' => $dispo,
                    'rayon_nom' => $st->rayon?->nom,
                    'date_peremption' => $p->date_peremption?->format('Y-m-d'),
                ];
            }
        }

        return response()->json([
            'boutique_id' => $boutiqueId,
            'count' => count($index),
            'updated_at' => now()->toIso8601String(),
            'items' => $index,
        ], 200);
    }

    // ─── Rayons ──────────────────────────────────────────────────
    public function rayonsIndex()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $rayons = Rayon::where('boutique_id', $boutiqueId)
            ->withCount('stocks as produits_count')
            ->withSum('stocks as quantite_totale', 'quantite')
            ->orderBy('ordre')
            ->orderBy('nom')
            ->get();

        return response()->json($rayons, 200);
    }

    public function rayonStore(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $data = $request->validate([
            'code' => 'nullable|string|max:30',
            'nom' => ['required', 'string', 'max:120', Rule::unique('rayons', 'nom')->where('boutique_id', $boutiqueId)],
            'description' => 'nullable|string|max:255',
            'icone' => 'nullable|string|max:60',
            'couleur' => 'nullable|string|max:20',
            'ordre' => 'nullable|integer|min:0|max:999',
            'is_active' => 'nullable|boolean',
        ]);

        $rayon = Rayon::create(array_merge($data, [
            'boutique_id' => $boutiqueId,
            'icone' => $data['icone'] ?? 'bi-grid-3x3-gap',
            'couleur' => $data['couleur'] ?? '#16A36A',
            'ordre' => $data['ordre'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]));

        return response()->json(['message' => 'Rayon créé avec succès.', 'rayon' => $rayon], 201);
    }

    public function rayonUpdate(Request $request, $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $rayon = Rayon::where('boutique_id', $boutiqueId)->findOrFail($id);

        $data = $request->validate([
            'code' => 'nullable|string|max:30',
            'nom' => ['sometimes', 'required', 'string', 'max:120', Rule::unique('rayons', 'nom')->where('boutique_id', $boutiqueId)->ignore($rayon->id)],
            'description' => 'nullable|string|max:255',
            'icone' => 'nullable|string|max:60',
            'couleur' => 'nullable|string|max:20',
            'ordre' => 'nullable|integer|min:0|max:999',
            'is_active' => 'nullable|boolean',
        ]);

        $rayon->update($data);
        return response()->json(['message' => 'Rayon mis à jour.', 'rayon' => $rayon->fresh()], 200);
    }

    public function rayonDestroy($id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $rayon = Rayon::where('boutique_id', $boutiqueId)->findOrFail($id);

        DB::transaction(function () use ($boutiqueId, $rayon) {
            Stock::where('boutique_id', $boutiqueId)->where('rayon_id', $rayon->id)->update(['rayon_id' => null]);
            $rayon->delete();
        });

        return response()->json(['message' => 'Rayon supprimé.'], 200);
    }

    public function rayonsSeedDefaults()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $created = 0;

        foreach (self::DEFAULT_RAYONS as $row) {
            $rayon = Rayon::firstOrCreate(
                ['boutique_id' => $boutiqueId, 'nom' => $row['nom']],
                array_merge($row, ['boutique_id' => $boutiqueId, 'is_active' => true])
            );
            if ($rayon->wasRecentlyCreated) {
                $created++;
            }
        }

        $rayons = Rayon::where('boutique_id', $boutiqueId)
            ->withCount('stocks as produits_count')
            ->withSum('stocks as quantite_totale', 'quantite')
            ->orderBy('ordre')
            ->orderBy('nom')
            ->get();

        return response()->json([
            'message' => $created > 0 ? "{$created} rayon(s) standard(s) ajouté(s)." : 'Tous les rayons standards existent déjà.',
            'created' => $created,
            'rayons' => $rayons,
        ], 200);
    }

    // ─── Marques ─────────────────────────────────────────────────
    public function marquesIndex()
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        if (!$boutiqueId) {
            return response()->json(['message' => 'Boutique non identifiée'], 400);
        }

        $marques = Marque::where('boutique_id', $boutiqueId)
            ->withCount('produits')
            ->orderBy('nom')
            ->get();

        return response()->json($marques, 200);
    }

    public function marqueStore(Request $request)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:120', Rule::unique('marques', 'nom')->where('boutique_id', $boutiqueId)],
            'logo' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        $marque = Marque::create(array_merge($data, [
            'boutique_id' => $boutiqueId,
            'is_active' => $data['is_active'] ?? true,
        ]));

        return response()->json(['message' => 'Marque créée avec succès.', 'marque' => $marque], 201);
    }

    public function marqueUpdate(Request $request, $id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $marque = Marque::where('boutique_id', $boutiqueId)->findOrFail($id);

        $data = $request->validate([
            'nom' => ['sometimes', 'required', 'string', 'max:120', Rule::unique('marques', 'nom')->where('boutique_id', $boutiqueId)->ignore($marque->id)],
            'logo' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        $marque->update($data);
        return response()->json(['message' => 'Marque mise à jour.', 'marque' => $marque->fresh()], 200);
    }

    public function marqueDestroy($id)
    {
        $boutiqueId = (int) $this->getBoutiqueId();
        $marque = Marque::where('boutique_id', $boutiqueId)->findOrFail($id);

        DB::transaction(function () use ($marque) {
            Produit::where('marque_id', $marque->id)->update(['marque_id' => null]);
            $marque->delete();
        });

        return response()->json(['message' => 'Marque supprimée.'], 200);
    }
}
