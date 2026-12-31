@extends('pdf.layouts.base')

@section('title', 'Reçu de Crédit N° ' . str_pad($vente->id, 6, '0', STR_PAD_LEFT))

@section('page_margin')
    @php
        $dtMargin = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
    @endphp
    {{ ($dtMargin['modele'] ?? 'default') === 'dima_distribution' ? '5.5mm 8.5mm 13.5mm 8.5mm' : '12mm 14mm 26mm 14mm' }}
@endsection

@section('styles')
    @php
        $dtStyle = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
    @endphp
    @if(($dtStyle['modele'] ?? 'default') === 'dima_distribution')
        <style>
            .doc-footer-fixed {
                bottom: -9.5mm;
                font-size: 6pt;
                line-height: 1.2;
                padding-top: 2px;
            }
        </style>
    @endif
@endsection

@section('fixed_footer')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $notesFooter = !empty($docTheme['footer_facture'])
            ? $docTheme['footer_facture']
            : (!empty($docTheme['conditions_vente'])
                ? $docTheme['conditions_vente']
                : ($boutique->footer_recu ?? 'Reçu officiel de suivi de compte client • Document certifié MalCom Cloud v2.0'));
    @endphp
    @include('pdf.partials.footer', [
        'extraNote' => $notesFooter
    ])
@endsection

@section('content')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $activeModele = $docTheme['modele'] ?? 'default';
        $crdNum = 'CRD-' . \Carbon\Carbon::parse($vente->date_vente)->format('Y') . '-' . str_pad($vente->id, 5, '0', STR_PAD_LEFT);
        $party = \App\Support\DocumentTheme::resolvePartyVisibility($vente->client ?? null);
        $desigWeight = !empty($docTheme['designation_en_gras']) ? '700' : '400';
        $tblWeight = !empty($docTheme['tableau_en_gras']) ? '700' : '400';
        $totalPaidC = max(0, (float) $vente->montant_total - (float) ($vente->montant_restant ?? 0));
        $notesBas = !empty($docTheme['conditions_vente']) ? $docTheme['conditions_vente'] : ($boutique->footer_recu ?? '');
        $paymentsList = $paiements ?? ($vente->paiementsCredit ?? collect());
        $dimaCreditPayments = [];
        if (($vente->montant_avance ?? 0) > 0) {
            $dimaCreditPayments[] = [
                'date' => \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y'),
                'mode' => 'AVANCE INITIALE',
                'note' => 'Acompte versé à la vente',
                'amount' => (float) $vente->montant_avance,
            ];
        }
        foreach ($paymentsList as $cpRow) {
            $dimaCreditPayments[] = [
                'date' => \Carbon\Carbon::parse($cpRow->date_paiement)->format('d/m/Y H:i'),
                'mode' => (string) ($cpRow->mode_paiement ?? 'Espèces'),
                'note' => (string) ($cpRow->notes ?: 'Versement régulier'),
                'amount' => (float) ($cpRow->montant ?? 0),
            ];
        }
    @endphp
    @if($activeModele === 'dima_distribution')
        @php
            $dimaItems = [];
            foreach ($vente->detailVentes as $det) {
                $dimaItems[] = [
                    'ref' => $det->reference_libre ?: ($det->produit ? ($det->produit->reference ?: '#' . str_pad((string) $det->produit->id, 4, '0', STR_PAD_LEFT)) : '#' . str_pad((string) $det->id, 4, '0', STR_PAD_LEFT)),
                    'label' => $det->designation ?: ($det->produit?->nom ?? 'Article'),
                    'sub' => '',
                    'qty' => $det->quantite,
                    'unit_price' => $det->prix_unitaire,
                    'total' => $det->montant_total,
                ];
            }
        @endphp
        @include('pdf.partials.dima_distribution', [
            'docTitle' => 'FACTURE / CRÉDIT N°',
            'docNumber' => $crdNum,
            'saleRef' => $vente->id,
            'docDateRaw' => $vente->date_vente,
            'client' => $vente->client,
            'items' => $dimaItems,
            'subTotal' => (float) $vente->montant_total + (float) ($vente->remise ?? 0),
            'remise' => (float) ($vente->remise ?? 0),
            'totalMontant' => (float) $vente->montant_total,
            'totalPaid' => $totalPaidC,
            'totalRestant' => (float) ($vente->montant_restant ?? 0),
            'totalLabel' => 'TOTAL FACTURE',
            'creditPayments' => $dimaCreditPayments,
            'notesText' => $notesBas,
        ])
    @elseif($activeModele === 'carnet_uemoa')
        @php
            $carnetItems = [];
            foreach ($vente->detailVentes as $det) {
                $carnetItems[] = [
                    'qty' => $det->quantite,
                    'label' => $det->designation ?: ($det->produit?->nom ?? 'Article'),
                    'sub' => '',
                    'unit_price' => $det->prix_unitaire,
                    'total' => $det->montant_total,
                ];
            }
        @endphp
        @include('pdf.partials.carnet_commercial', [
            'carnetTitle' => 'REÇU CRÉDIT N°',
            'carnetNumber' => str_pad((string) $vente->id, 6, '0', STR_PAD_LEFT),
            'carnetDate' => \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y'),
            'carnetPartyLabel' => 'Client / Débiteur :',
            'carnetPartyName' => $party['nom'],
            'carnetPartyAddress' => $party['adresse'],
            'carnetPartyPhone' => $party['telephone'],
            'carnetItems' => $carnetItems,
            'carnetShowPrices' => true,
            'carnetTotal' => (float) $vente->montant_total,
            'carnetPaid' => $totalPaidC,
            'carnetRestant' => (float) ($vente->montant_restant ?? 0),
            'carnetAmountPrefix' => 'Arrêté le présent état de crédit à la somme de :',
        ])
    @else
    @php
        $crdMetaRows = [
            ['label' => 'Réf. Vente', 'value' => $crdNum],
            ['label' => "Date d'opération", 'value' => \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y')],
            [
                'label' => 'Situation',
                'value' => $vente->montant_restant <= 0
                    ? '<span class="badge badge-success">INTÉGRALEMENT SOLDÉ</span>'
                    : '<span class="badge badge-danger">SOLDE EN COURS</span>',
                'is_html' => true,
            ],
        ];
        $crdPartyLines = [];
        if ($party['visible']) {
            $crdPartyLines[] = 'Téléphone : <strong>' . e($party['telephone'] !== '' ? $party['telephone'] : 'Non spécifié') . '</strong>';
            if ($party['adresse'] !== '') {
                $crdPartyLines[] = 'Adresse : ' . e($party['adresse']);
            }
        }
        $crdDetailsRows = [
            ['label' => 'Agent / Caissier', 'value' => $vente->user->name ?? 'Admin'],
            ['label' => 'Total Titre de Vente', 'value' => number_format($vente->montant_total, 0, ',', ' ') . ' ' . ($boutique->devise ?? 'FCFA')],
            ['label' => 'Zone Monétaire', 'value' => 'FCFA (UEMOA)', 'color' => '#b45309'],
        ];
    @endphp
    @include('pdf.partials.header', [
        'docTitle' => 'REÇU & ÉTAT DE CRÉDIT',
        'docNumber' => $activeModele === 'default' ? null : $crdNum,
        'metaRows' => $crdMetaRows,
        'hideHeaderMeta' => ($activeModele === 'minimal_swiss'),
        'heroAmountLabel' => $vente->montant_restant <= 0 ? 'SOLDÉ' : 'SOLDE RESTANT DÛ',
        'heroAmount' => number_format($vente->montant_restant <= 0 ? (float) $vente->montant_total : (float) $vente->montant_restant, 0, ',', ' ') . ' ' . ($boutique->devise ?? 'FCFA'),
    ])

    @include('pdf.partials.parties_block', [
        'partyTitle' => $party['visible'] ? 'CLIENT / DÉBITEUR' : 'DESTINATAIRE',
        'partyName' => $party['nom'],
        'partyLines' => $crdPartyLines,
        'detailsTitle' => 'DOSSIER DE CRÉANCE',
        'detailsRows' => $crdDetailsRows,
        'docMetaRows' => $crdMetaRows,
    ])

    <!-- Section 1: Articles Purchased -->
    <div style="font-size: 7.5pt; font-weight: 700; color: #0f172a; text-transform: uppercase; margin-top: 8px; margin-bottom: 2px;">
        1. Détail des Articles Facturés
    </div>
    <table class="table-data" style="margin-top: 4px; margin-bottom: 12px;">
        <thead>
            <tr>
                <th style="width: 5%; text-align: center;">N°</th>
                <th style="width: 14%; text-align: center;">RÉFÉRENCE</th>
                <th style="width: 45%; text-align: left;">DÉSIGNATION DE L'ARTICLE</th>
                <th style="width: 8%; text-align: center;">QTÉ</th>
                <th style="width: 14%; text-align: right;">PRIX UNIT.</th>
                <th style="width: 14%; text-align: right;">TOTAL ({{ $boutique->devise ?? 'FCFA' }})</th>
            </tr>
        </thead>
        <tbody>
            @php $itemIndex = 1; @endphp
            @foreach ($vente->detailVentes as $detail)
                <tr>
                    <td style="text-align: center; color: #94a3b8; font-size: 7pt;">{{ $itemIndex++ }}</td>
                    <td style="text-align: center; font-size: 7.5pt; color: #64748b; font-weight: 600;">
                        {{ $detail->reference_libre ?: ($detail->produit ? '#' . str_pad($detail->produit->reference ?? $detail->produit->id, 4, '0', STR_PAD_LEFT) : '#' . str_pad((string) $detail->id, 4, '0', STR_PAD_LEFT)) }}
                    </td>
                    <td>
                        <div style="font-weight: {{ $desigWeight }}; color: #0f172a; text-transform: uppercase;">
                            {{ $detail->designation ?: ($detail->produit?->nom ?? 'Article') }}
                        </div>
                    </td>
                    <td style="text-align: center; font-weight: {{ $tblWeight }}; color: #0f172a;">
                        {{ $detail->quantite }}
                    </td>
                    <td style="text-align: right; font-weight: {{ $tblWeight }}; color: #475569;">
                        {{ number_format($detail->prix_unitaire, 0, ',', ' ') }}
                    </td>
                    <td style="text-align: right; font-weight: {{ $tblWeight }}; color: #0f172a;">
                        {{ number_format($detail->montant_total, 0, ',', ' ') }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Section 2: Payments / Installments History (INCLUDING INITIAL ADVANCE) -->
    <div style="font-size: 7.5pt; font-weight: 700; color: #0f172a; text-transform: uppercase; margin-top: 8px; margin-bottom: 2px;">
        2. Relevé des Règlements & Versements Encaissés
    </div>
    <table class="table-data" style="margin-top: 4px; margin-bottom: 12px;">
        <thead>
            <tr>
                <th style="width: 5%; text-align: center;">N°</th>
                <th style="width: 18%; text-align: center;">DATE & HEURE</th>
                <th style="width: 25%; text-align: left;">TYPE / MODE DE PAIEMENT</th>
                <th style="width: 32%; text-align: left;">DÉTAILS / QUITTANCE</th>
                <th style="width: 20%; text-align: right;">MONTANT ENCAISSÉ</th>
            </tr>
        </thead>
        <tbody>
            @php 
                $payIndex = 1; 
                $hasAnyPayment = false;
            @endphp

            {{-- 1. Avance initiale payée lors de la vente --}}
            @if (($vente->montant_avance ?? 0) > 0)
                @php $hasAnyPayment = true; @endphp
                <tr style="background-color: #f0fdf4;">
                    <td style="text-align: center; color: #047857; font-size: 7pt; font-weight: bold;">{{ $payIndex++ }}</td>
                    <td style="text-align: center; font-size: 7.5pt; color: #0f172a; font-weight: bold;">
                        {{ \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y') }}
                    </td>
                    <td>
                        <strong style="text-transform: uppercase; color: #047857;">AVANCE INITIALE (À LA VENTE)</strong>
                    </td>
                    <td style="font-size: 7.5pt; color: #047857;">
                        Acompte versé à la validation de la commande
                    </td>
                    <td style="text-align: right; font-weight: 900; color: #047857;">
                        + {{ number_format($vente->montant_avance, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}
                    </td>
                </tr>
            @endif

            {{-- 2. Versements ultérieurs enregistrés --}}
            @php $paymentsList = $paiements ?? ($vente->paiementsCredit ?? collect()); @endphp
            @if ($paymentsList && count($paymentsList) > 0)
                @php $hasAnyPayment = true; @endphp
                @foreach ($paymentsList as $p)
                    <tr>
                        <td style="text-align: center; color: #94a3b8; font-size: 7pt;">{{ $payIndex++ }}</td>
                        <td style="text-align: center; font-size: 7.5pt; color: #475569;">
                            {{ \Carbon\Carbon::parse($p->date_paiement)->format('d/m/Y H:i') }}
                        </td>
                        <td>
                            <strong style="text-transform: uppercase; color: #0f172a;">{{ $p->mode_paiement }}</strong>
                        </td>
                        <td style="font-size: 7.5pt; color: #64748b;">
                            {{ $p->notes ?: 'Versement régulier' }}
                            @if($p->user) <span style="font-size: 6.5pt; color: #94a3b8;">(Agent: {{ $p->user->name }})</span> @endif
                        </td>
                        <td style="text-align: right; font-weight: 700; color: #047857;">
                            + {{ number_format($p->montant, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}
                        </td>
                    </tr>
                @endforeach
            @endif

            @if (!$hasAnyPayment)
                <tr>
                    <td colspan="5" style="text-align: center; padding: 12px; color: #94a3b8; font-style: italic;">
                        Aucun paiement ni acompte n'a été enregistré à ce jour.
                    </td>
                </tr>
            @endif
        </tbody>
    </table>

    <!-- Section 3: Balance & Recap -->
    @php
        $totalPaid = $vente->montant_total - $vente->montant_restant;
        $versementsUlterieurs = max(0, $totalPaid - ($vente->montant_avance ?? 0));
    @endphp
    <div class="doc-closing-block">
    <table style="width: 100%; border-collapse: collapse; margin-top: 4px;">
        <tr>
            <td style="width: 52%; vertical-align: top; padding-right: 15px;">
                <div style="font-size: 6.3pt; color: #64748b; line-height: 1.35; padding-top: 4px;">
                    Règlement direct auprès de notre caisse ou via nos canaux Mobile Money certifiés.
                </div>
            </td>
            <td style="width: 48%; vertical-align: top;">
                <table class="totals-table">
                    <tr>
                        <td class="total-label">MONTANT TOTAL DE LA FACTURE</td>
                        <td class="total-amount">{{ number_format($vente->montant_total, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                    </tr>
                    @if (($vente->montant_avance ?? 0) > 0)
                        <tr>
                            <td class="total-label" style="color: #047857;">AVANCE INITIALE PAYÉE</td>
                            <td class="total-amount" style="color: #047857;">- {{ number_format($vente->montant_avance, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                        </tr>
                    @endif
                    @if ($versementsUlterieurs > 0)
                        <tr>
                            <td class="total-label" style="color: #047857;">VERSEMENTS ULTÉRIEURS</td>
                            <td class="total-amount" style="color: #047857;">- {{ number_format($versementsUlterieurs, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td class="total-label" style="font-weight: 700; color: #047857;">TOTAL DÉJÀ RÉGLÉ / ENCAISSÉ</td>
                        <td class="total-amount" style="color: #047857; font-weight: 700;">{{ number_format($totalPaid, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                    </tr>
                    <tr class="highlight-row">
                        <td class="total-label" style="color: {{ $vente->montant_restant <= 0 ? '#047857' : '#dc2626' }};">
                            {{ $vente->montant_restant <= 0 ? 'SOLDE (INTÉGRALEMENT RÉGLÉ)' : 'RESTE À PAYER (SOLDE DÛ)' }}
                        </td>
                        <td class="total-amount" style="color: {{ $vente->montant_restant <= 0 ? '#047857' : '#dc2626' }};">
                            {{ number_format($vente->montant_restant, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    @include('pdf.partials.amount_and_signatures', [
        'amountWords' => $vente->montant_restant > 0 ? $vente->montant_restant : $vente->montant_total,
        'amountWordsPrefix' => $vente->montant_restant > 0 ? 'Solde restant dû arrêté à la somme de :' : 'Montant intégralement soldé :',
        'sigClientLabel' => 'Pour le Client (Reconnaissance / Reçu)',
        'sigBoutiqueLabel' => 'Pour la Caisse / Établissement',
    ])
    </div>
    @endif
@endsection
