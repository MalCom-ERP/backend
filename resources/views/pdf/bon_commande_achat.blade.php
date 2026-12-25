@extends('pdf.layouts.base')

@section('title', ($achat->statut === 'en_commande' ? 'Bon de Commande Fournisseur ' : 'Bordereau de Réception ') . $achat->reference)

@section('fixed_footer')
    @include('pdf.partials.footer', [
        'extraNote' => 'Document Achats & Approvisionnements Fournisseurs • Conforme SYSCOHADA (401 / 601 / 611)'
    ])
@endsection

@section('content')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $activeModele = $docTheme['modele'] ?? 'default';
        $isPending = $achat->statut === 'en_commande';
        $docTitle = $isPending ? 'BON DE COMMANDE FOURNISSEUR' : "BORDEREAU DE RÉCEPTION D'ACHAT";
        $statutLabel = match($achat->statut) {
            'recu' => 'RÉCEPTIONNÉ EN STOCK',
            'annule' => 'ANNULÉ',
            default => 'EN ATTENTE DE LIVRAISON',
        };
        $statutClass = match($achat->statut) {
            'recu' => 'badge-success',
            'annule' => 'badge-danger',
            default => 'badge-warning',
        };
        $fournisseur = $achat->fournisseur;
        $totalFrais = (float)$achat->frais_transport + (float)$achat->frais_douane + (float)$achat->frais_manutention;
    @endphp

    @if($activeModele === 'carnet_uemoa')
        @php
            $carnetItems = [];
            foreach ($achat->details as $det) {
                $carnetItems[] = [
                    'qty' => $det->quantite_recue > 0 ? $det->quantite_recue : $det->quantite_commandee,
                    'label' => $det->produit->nom ?? ('Article #' . $det->produit_id),
                    'sub' => $det->unite_achat ? ('Conditionnement : ' . $det->unite_achat) : '',
                    'unit_price' => $det->prix_achat_unitaire,
                    'total' => $det->montant_ligne,
                ];
            }
        @endphp
        @include('pdf.partials.carnet_commercial', [
            'carnetTitle' => $isPending ? 'COMMANDE N°' : 'RÉCEPTION N°',
            'carnetNumber' => $achat->reference,
            'carnetDate' => \Carbon\Carbon::parse($achat->date_commande)->format('d/m/Y'),
            'carnetPartyLabel' => 'Fournisseur :',
            'carnetPartyName' => $fournisseur ? ($fournisseur->entreprise ?: $fournisseur->nom) : 'Fournisseur divers',
            'carnetPartyAddress' => $fournisseur->pays_ville ?? '',
            'carnetPartyPhone' => $fournisseur->telephone ?? '',
            'carnetItems' => $carnetItems,
            'carnetShowPrices' => true,
            'carnetSubTotal' => (float) $achat->sous_total_ht,
            'carnetRemise' => (float) ($achat->remise ?? 0),
            'carnetTotal' => (float) $achat->montant_total,
            'carnetPaid' => (float) $achat->montant_paye,
            'carnetRestant' => (float) $achat->montant_restant,
            'carnetAmountPrefix' => 'Arrêté le présent bon à la somme de :',
            'carnetSigLeft' => 'FOURNISSEUR / LIVREUR',
            'carnetSigRight' => 'RESPONSABLE ACHATS',
        ])
    @else
    @php
        $achMetaRows = array_values(array_filter([
            ['label' => 'Référence Interne', 'value' => $achat->reference],
            !empty($achat->numero_facture_fournisseur) ? ['label' => 'Facture / BL Fournisseur', 'value' => $achat->numero_facture_fournisseur] : null,
            ['label' => 'Date Commande', 'value' => \Carbon\Carbon::parse($achat->date_commande)->format('d/m/Y')],
            ['label' => 'Statut', 'value' => '<span class="badge ' . $statutClass . '">' . $statutLabel . '</span>', 'is_html' => true],
        ]));
        $achPartyLines = [];
        if ($fournisseur) {
            if ($fournisseur->entreprise && $fournisseur->nom) {
                $achPartyLines[] = 'Contact : ' . e($fournisseur->nom);
            }
            if ($fournisseur->pays_ville) {
                $achPartyLines[] = 'Origine : ' . e($fournisseur->pays_ville);
            }
            if ($fournisseur->telephone) {
                $achPartyLines[] = 'Tél : ' . e($fournisseur->telephone);
            }
            if ($fournisseur->nif || $fournisseur->rccm) {
                $achPartyLines[] = 'NIF : ' . e($fournisseur->nif ?: '-') . ' | RCCM : ' . e($fournisseur->rccm ?: '-');
            }
        }
        $achDetailsRows = [
            ['label' => 'Site de réception', 'value' => $achat->boutique->nom ?? $boutique->nom],
            ['label' => 'Mode', 'value' => strtoupper($achat->type_paiement) . ' (' . ucfirst(str_replace('_', ' ', $achat->moyen_paiement)) . ')'],
            $achat->date_echeance && (float) $achat->montant_restant > 0
                ? ['label' => 'Échéance (401)', 'value' => \Carbon\Carbon::parse($achat->date_echeance)->format('d/m/Y'), 'color' => '#b45309']
                : ['label' => 'Situation', 'value' => ((float) $achat->montant_restant <= 0) ? 'Entièrement soldée' : 'Solde dû', 'color' => ((float) $achat->montant_restant <= 0) ? '#059669' : '#b91c1c'],
            ['label' => 'Établi par', 'value' => $achat->user->name ?? 'Système'],
        ];
    @endphp
    @include('pdf.partials.header', [
        'docTitle' => $docTitle,
        'docNumber' => $activeModele === 'default' ? null : $achat->reference,
        'metaRows' => $achMetaRows,
        'hideHeaderMeta' => ($activeModele === 'minimal_swiss'),
        'heroAmountLabel' => 'TOTAL DÉBARQUÉ',
        'heroAmount' => number_format((float) $achat->montant_total, 0, ',', ' ') . ' ' . ($boutique->devise ?? 'FCFA'),
    ])

    @include('pdf.partials.parties_block', [
        'partyTitle' => 'FOURNISSEUR / EXPÉDITEUR',
        'partyName' => $fournisseur ? ($fournisseur->entreprise ?: $fournisseur->nom) : 'Fournisseur divers / Achat direct',
        'partyLines' => $achPartyLines,
        'detailsTitle' => 'RÈGLEMENT & DESTINATION',
        'detailsRows' => $achDetailsRows,
        'docMetaRows' => $achMetaRows,
    ])

    <!-- Tableau des articles -->
    <table class="table-data">
        <thead>
            <tr>
                <th style="width: 28%;">Désignation Article</th>
                <th style="width: 14%; text-align: center;">Conditionnement</th>
                <th style="width: 11%; text-align: center;">Qté Base</th>
                <th style="width: 13%; text-align: right;">P.A. Unitaire HT</th>
                <th style="width: 11%; text-align: right;">Frais / u</th>
                <th style="width: 11%; text-align: right;">Revient / u</th>
                <th style="width: 12%; text-align: right;">Total HT</th>
            </tr>
        </thead>
        <tbody>
            @foreach($achat->details as $detail)
                @php
                    $prod = $detail->produit;
                    $uBase = $prod?->unite_base ?: 'Unité';
                    $qCond = (int)($detail->quantite_conditionnement ?: 1);
                    $nbColis = $detail->nombre_colis;
                @endphp
                <tr>
                    <td>
                        <div style="font-weight: {{ !empty($docTheme['designation_en_gras'] ?? true) ? '700' : '400' }}; color: #0f172a;">{{ $prod->nom ?? ('Article #' . $detail->produit_id) }}</div>
                        @if(!empty($prod?->reference))
                            <div style="font-size: 6.5pt; color: #64748b;">Réf : {{ $prod->reference }}</div>
                        @endif
                    </td>
                    <td style="text-align: center; font-size: 7.5pt; color: #4f46e5; font-weight: 600;">
                        @if($nbColis && $qCond > 1)
                            {{ $nbColis }} {{ $detail->unite_achat ?: 'Colis' }} (×{{ $qCond }})
                        @else
                            {{ $detail->unite_achat ?: $uBase }}
                        @endif
                    </td>
                    <td style="text-align: center; font-weight: 700; color: #0f172a;">
                        {{ number_format($detail->quantite_commandee, 0, ',', ' ') }}
                        <span style="font-size: 6.5pt; color: #64748b;">{{ $uBase }}</span>
                    </td>
                    <td style="text-align: right;">{{ number_format($detail->prix_achat_unitaire, 0, ',', ' ') }} F</td>
                    <td style="text-align: right; color: #64748b;">
                        +{{ number_format($detail->frais_approche_unitaire, 0, ',', ' ') }} F
                    </td>
                    <td style="text-align: right; font-weight: 700; color: #0f766e;">
                        {{ number_format($detail->cout_revient_unitaire, 0, ',', ' ') }} F
                    </td>
                    <td style="text-align: right; font-weight: 700;">
                        {{ number_format($detail->montant_ligne, 0, ',', ' ') }} F
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Totaux & Frais d'approche -->
    <div class="doc-closing-block">
    <table style="width: 100%; border-collapse: collapse; margin-top: 8px;">
        <tr>
            <td style="width: 52%; vertical-align: top; padding-right: 14px;">
                <div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px;">
                    <div style="font-size: 6.5pt; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 3px;">
                        OBSERVATIONS &amp; ANALYSE DES FRAIS D'APPROCHE
                    </div>
                    <div style="font-size: 7pt; color: #475569; line-height: 1.4;">
                        {{ $achat->note ?: 'Les frais de transport, douane et manutention sont automatiquement intégrés au coût de revient unitaire débarqué et imputés au compte SYSCOHADA 611.' }}
                    </div>
                    @if($achat->paiements && $achat->paiements->count() > 0)
                        <div style="margin-top: 6px; border-top: 1px dashed #cbd5e1; padding-top: 5px;">
                            <div style="font-size: 6.5pt; font-weight: 700; color: #334155; text-transform: uppercase;">Historique des Règlements :</div>
                            @foreach($achat->paiements as $p)
                                <div style="font-size: 6.5pt; color: #475569;">
                                    • {{ \Carbon\Carbon::parse($p->date_paiement)->format('d/m/Y') }} : <strong>{{ number_format($p->montant, 0, ',', ' ') }} FCFA</strong> ({{ ucfirst(str_replace('_', ' ', $p->moyen_paiement)) }})
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </td>
            <td style="width: 48%; vertical-align: top;">
                <table class="totals-table">
                    <tr>
                        <td class="total-label">Sous-Total Marchandises HT</td>
                        <td class="total-amount">{{ number_format($achat->sous_total_ht, 0, ',', ' ') }} FCFA</td>
                    </tr>
                    @if((float)$achat->frais_transport > 0)
                    <tr>
                        <td class="total-label">Frais de Transport (611)</td>
                        <td class="total-amount">+{{ number_format($achat->frais_transport, 0, ',', ' ') }} FCFA</td>
                    </tr>
                    @endif
                    @if((float)$achat->frais_douane > 0)
                    <tr>
                        <td class="total-label">Frais de Douane / Transit</td>
                        <td class="total-amount">+{{ number_format($achat->frais_douane, 0, ',', ' ') }} FCFA</td>
                    </tr>
                    @endif
                    @if((float)$achat->frais_manutention > 0)
                    <tr>
                        <td class="total-label">Frais de Manutention</td>
                        <td class="total-amount">+{{ number_format($achat->frais_manutention, 0, ',', ' ') }} FCFA</td>
                    </tr>
                    @endif
                    @if((float)$achat->remise > 0)
                    <tr>
                        <td class="total-label">Remise Fournisseur</td>
                        <td class="total-amount" style="color: #059669;">-{{ number_format($achat->remise, 0, ',', ' ') }} FCFA</td>
                    </tr>
                    @endif
                    <tr class="highlight-row">
                        <td class="total-label" style="font-weight: 900;">TOTAL GÉNÉRAL DÉBARQUÉ</td>
                        <td class="total-amount" style="font-size: 10pt;">{{ number_format($achat->montant_total, 0, ',', ' ') }} FCFA</td>
                    </tr>
                    <tr>
                        <td class="total-label">Montant Payé</td>
                        <td class="total-amount" style="color: #059669;">{{ number_format($achat->montant_paye, 0, ',', ' ') }} FCFA</td>
                    </tr>
                    <tr>
                        <td class="total-label" style="font-weight: 800; color: {{ (float)$achat->montant_restant > 0 ? '#b91c1c' : '#059669' }};">
                            SOLDE DÛ FOURNISSEUR (401)
                        </td>
                        <td class="total-amount" style="font-weight: 900; color: {{ (float)$achat->montant_restant > 0 ? '#b91c1c' : '#059669' }};">
                            {{ number_format($achat->montant_restant, 0, ',', ' ') }} FCFA
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    @include('pdf.partials.amount_and_signatures', [
        'amountWords' => $achat->montant_total,
        'amountWordsPrefix' => 'Arrêté le présent bon à la somme de :',
        'sigClientLabel' => 'Fournisseur / Livreur',
        'sigBoutiqueLabel' => 'Responsable Achats / Réception',
    ])
    </div>
    @endif
@endsection
