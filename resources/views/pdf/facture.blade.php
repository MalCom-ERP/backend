@extends('pdf.layouts.base')

@section('title', 'Facture N° ' . str_pad($vente->id, 6, '0', STR_PAD_LEFT))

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
                : ($boutique->footer_facture ?? 'Document officiel certifié conforme émis par MalCom Cloud v2.0 • Facture originale'));
    @endphp
    @include('pdf.partials.footer', [
        'extraNote' => $notesFooter
    ])
@endsection

@section('content')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $activeModele = $docTheme['modele'] ?? 'default';
        $consigneTotal = (float) ($vente->montant_consigne_total ?? 0);
        $subTotal = ($vente->montant_total - $consigneTotal) + ($vente->remise ?? 0);
        $totalPaid = $vente->montant_total - ($vente->montant_restant ?? 0);
        $isCredit = ($vente->type_paiement === 'credit');
        $facNum = 'FAC-' . \Carbon\Carbon::parse($vente->date_vente)->format('Y') . '-' . str_pad($vente->id, 5, '0', STR_PAD_LEFT);
        $facSerial = str_pad((string) $vente->id, 6, '0', STR_PAD_LEFT);
        $party = \App\Support\DocumentTheme::resolvePartyVisibility($vente->client ?? null);
        $notesBas = !empty($docTheme['conditions_vente']) ? $docTheme['conditions_vente'] : ($boutique->footer_facture ?? '');
        $desigWeight = !empty($docTheme['designation_en_gras']) ? '700' : '400';
        $tblWeight = !empty($docTheme['tableau_en_gras']) ? '700' : '400';
    @endphp

    @if($activeModele === 'dima_distribution')
        @php
            $dimaItems = [];
            foreach ($vente->detailVentes as $det) {
                $subs = [];
                $rawImeis = $det->numeros_serie ?? [];
                if (is_string($rawImeis)) {
                    $dec = json_decode($rawImeis, true);
                    $rawImeis = is_array($dec) ? $dec : [];
                }
                $imeisList = array_values(array_filter(is_array($rawImeis) ? $rawImeis : []));
                if (!empty($det->numero_lot)) { $subs[] = 'Lot: ' . $det->numero_lot; }
                if (($det->garantie_mois ?? 0) > 0) { $subs[] = 'Garantie: ' . $det->garantie_mois . ' mois'; }
                if (!empty($imeisList)) { $subs[] = 'Série/IMEI: ' . implode(', ', $imeisList); }
                $dimaItems[] = [
                    'ref' => $det->reference_libre ?: ($det->produit ? ($det->produit->reference ?: '#' . str_pad((string) $det->produit->id, 4, '0', STR_PAD_LEFT)) : '#' . str_pad((string) $det->id, 4, '0', STR_PAD_LEFT)),
                    'label' => $det->designation ?: ($det->produit?->nom ?? 'Article'),
                    'sub' => implode(' · ', $subs),
                    'qty' => $det->quantite,
                    'unit_price' => $det->prix_unitaire,
                    'total' => $det->montant_total,
                ];
            }
        @endphp
        @include('pdf.partials.dima_distribution', [
            'docTitle' => 'FACTURE N°',
            'docNumber' => $facNum,
            'saleRef' => $vente->id,
            'docDateRaw' => $vente->date_vente,
            'client' => $vente->client,
            'items' => $dimaItems,
            'subTotal' => $subTotal,
            'remise' => (float) ($vente->remise ?? 0),
            'totalMontant' => (float) $vente->montant_total,
            'totalPaid' => $isCredit ? $totalPaid : (float) $vente->montant_total,
            'totalRestant' => $isCredit ? (float) ($vente->montant_restant ?? 0) : 0,
            'totalLabel' => 'TOTAL NET',
            'notesText' => $notesBas,
        ])
    @elseif($activeModele === 'carnet_uemoa')
        @php
            $carnetItems = [];
            foreach ($vente->detailVentes as $det) {
                $subs = [];
                $rawImeis = $det->numeros_serie ?? [];
                if (is_string($rawImeis)) {
                    $dec = json_decode($rawImeis, true);
                    $rawImeis = is_array($dec) ? $dec : [];
                }
                $imeisList = array_values(array_filter(is_array($rawImeis) ? $rawImeis : []));
                if (!empty($det->numero_lot)) { $subs[] = 'Lot: ' . $det->numero_lot; }
                if (!empty($det->date_peremption)) { $subs[] = 'Exp: ' . \Carbon\Carbon::parse($det->date_peremption)->format('d/m/Y'); }
                if (($det->garantie_mois ?? 0) > 0) { $subs[] = 'Garantie: ' . $det->garantie_mois . ' mois'; }
                if (!empty($imeisList)) { $subs[] = 'Série/IMEI: ' . implode(', ', $imeisList); }
                if (($det->montant_consigne ?? 0) > 0) { $subs[] = 'Consigne: +' . number_format($det->montant_consigne, 0, ',', ' ') . ' ' . ($docTheme['devise'] ?? 'FCFA'); }
                $carnetItems[] = [
                    'qty' => $det->quantite,
                    'label' => $det->designation ?: ($det->produit?->nom ?? 'Article'),
                    'sub' => implode(' · ', $subs),
                    'unit_price' => $det->prix_unitaire,
                    'total' => $det->montant_total,
                ];
            }
        @endphp
        @include('pdf.partials.carnet_commercial', [
            'carnetTitle' => 'FACTURE N°',
            'carnetNumber' => $facSerial,
            'carnetDate' => \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y'),
            'carnetPartyLabel' => 'Doit :',
            'carnetPartyName' => $party['nom'],
            'carnetPartyAddress' => $party['adresse'],
            'carnetPartyPhone' => $party['telephone'],
            'carnetItems' => $carnetItems,
            'carnetShowPrices' => true,
            'carnetSubTotal' => $subTotal,
            'carnetRemise' => (float) ($vente->remise ?? 0),
            'carnetTotal' => (float) $vente->montant_total,
            'carnetPaid' => $isCredit ? $totalPaid : null,
            'carnetRestant' => $isCredit ? (float) ($vente->montant_restant ?? 0) : null,
            'carnetAmountPrefix' => 'Arrêté la présente facture à la somme de :',
        ])
    @else
    @php
        $facMetaRows = [
            ['label' => 'Numéro', 'value' => $facNum],
            ['label' => "Date d'émission", 'value' => \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y H:i')],
            [
                'label' => 'Statut',
                'value' => ($isCredit && ($vente->montant_restant ?? 0) > 0)
                    ? '<span class="badge badge-warning">EN CRÉDIT (SOLDE DÛ)</span>'
                    : '<span class="badge badge-success">PAYÉ / SOLDÉ</span>',
                'is_html' => true,
            ],
        ];
        $heroAmountVal = ($isCredit && ($vente->montant_restant ?? 0) > 0) ? (float) $vente->montant_restant : (float) $vente->montant_total;
        $heroAmountLbl = ($isCredit && ($vente->montant_restant ?? 0) > 0) ? 'SOLDE DÛ' : 'NET À PAYER';
        $deviseLbl = $boutique->devise ?? 'FCFA';
        $modeBrut = strtolower((string)($vente->moyen_paiement ?: ($vente->type_paiement ?: 'especes')));
        $modeLibelle = match(true) {
            $modeBrut === 'mixte' => 'PAIEMENT MIXTE (FRACTIONNÉ)',
            str_contains($modeBrut, 'orange') => 'ORANGE MONEY',
            str_contains($modeBrut, 'wave') => 'WAVE',
            str_contains($modeBrut, 'moov') => 'MOOV MONEY',
            str_contains($modeBrut, 'carte') => 'CARTE / VIREMENT',
            $vente->type_paiement === 'credit' => 'À CRÉDIT',
            default => 'ESPÈCES (COMPTANT)',
        };
        $dpPdf = is_array($vente->details_paiement) ? $vente->details_paiement : null;
        $facPartyLines = [];
        if ($party['visible']) {
            $facPartyLines[] = 'Contact : ' . e($party['telephone'] !== '' ? $party['telephone'] : 'Non spécifié');
            if ($party['adresse'] !== '') {
                $facPartyLines[] = 'Adresse : ' . e($party['adresse']);
            }
            if ($party['nif'] !== '') {
                $facPartyLines[] = '<span style="font-size: 7pt; color: #64748b;">NIF Client : ' . e($party['nif']) . '</span>';
            }
        }
        $facDetailsRows = [
            ['label' => 'Mode de paiement', 'value' => $modeLibelle],
        ];
        if (!empty($vente->reference_paiement)) {
            $facDetailsRows[] = ['label' => 'Référence transaction', 'value' => $vente->reference_paiement, 'color' => '#4338ca'];
        }
        if ($dpPdf && $modeBrut === 'mixte') {
            $parts = [];
            if (($dpPdf['especes'] ?? 0) > 0) { $parts[] = 'Espèces: ' . number_format($dpPdf['especes'], 0, ',', ' ') . ' F'; }
            if (($dpPdf['orange_money'] ?? 0) > 0) { $parts[] = 'OM: ' . number_format($dpPdf['orange_money'], 0, ',', ' ') . ' F'; }
            if (($dpPdf['wave'] ?? 0) > 0) { $parts[] = 'Wave: ' . number_format($dpPdf['wave'], 0, ',', ' ') . ' F'; }
            if (($dpPdf['moov_money'] ?? 0) > 0) { $parts[] = 'Moov: ' . number_format($dpPdf['moov_money'], 0, ',', ' ') . ' F'; }
            if (($dpPdf['carte'] ?? 0) > 0) { $parts[] = 'Carte: ' . number_format($dpPdf['carte'], 0, ',', ' ') . ' F'; }
            if (($dpPdf['credit'] ?? 0) > 0) { $parts[] = 'Crédit: ' . number_format($dpPdf['credit'], 0, ',', ' ') . ' F'; }
            if (!empty($parts)) {
                $facDetailsRows[] = ['label' => 'Détail mixte', 'value' => implode(' · ', $parts)];
            }
        }
        $facDetailsRows[] = ['label' => 'Opérateur / Caisse', 'value' => $vente->user->name ?? 'Admin'];
        $facDetailsRows[] = ['label' => 'Devise', 'value' => $deviseLbl . ' (Zone UEMOA)', 'color' => '#b45309'];
    @endphp
    @include('pdf.partials.header', [
        'docTitle' => 'FACTURE COMMERCIALE',
        'docNumber' => $activeModele === 'default' ? null : $facNum,
        'metaRows' => $facMetaRows,
        'hideHeaderMeta' => ($activeModele === 'minimal_swiss'),
        'heroAmountLabel' => $heroAmountLbl,
        'heroAmount' => number_format($heroAmountVal, 0, ',', ' ') . ' ' . $deviseLbl,
    ])

    @include('pdf.partials.parties_block', [
        'partyTitle' => $party['visible'] ? 'FACTURÉ À (CLIENT)' : 'DESTINATAIRE',
        'partyName' => $party['nom'],
        'partyLines' => $facPartyLines,
        'detailsTitle' => 'MODALITÉS DE RÈGLEMENT',
        'detailsRows' => $facDetailsRows,
        'docMetaRows' => $facMetaRows,
    ])

    <!-- Line Items Table (NO vertical grid borders) -->
    <table class="table-data">
        <thead>
            <tr>
                <th style="width: 5%; text-align: center;">N°</th>
                <th style="width: 14%; text-align: center;">RÉF</th>
                <th style="width: 45%; text-align: left;">DÉSIGNATION DE L'ARTICLE</th>
                <th style="width: 8%; text-align: center;">QTÉ</th>
                <th style="width: 14%; text-align: right;">PRIX UNIT.</th>
                <th style="width: 14%; text-align: right;">TOTAL ({{ $boutique->devise ?? 'FCFA' }})</th>
            </tr>
        </thead>
        <tbody>
            @php $lineIndex = 1; @endphp
            @foreach ($vente->detailVentes as $detail)
                <tr>
                    <td style="text-align: center; color: #94a3b8; font-size: 7pt;">{{ $lineIndex++ }}</td>
                    <td style="text-align: center; font-size: 7.5pt; color: #64748b; font-weight: 600;">
                        {{ $detail->reference_libre ?: ($detail->produit ? '#' . str_pad($detail->produit->reference ?? $detail->produit->id, 4, '0', STR_PAD_LEFT) : '#' . str_pad((string) $detail->id, 4, '0', STR_PAD_LEFT)) }}
                    </td>
                    <td>
                        <div style="font-weight: {{ $desigWeight }}; color: #0f172a; text-transform: uppercase;">
                            {{ $detail->designation ?: ($detail->produit?->nom ?? 'Article') }}
                        </div>
                        @if(!empty($detail->produit->categorie))
                            <div style="font-size: 6.5pt; color: #94a3b8;">
                                Catégorie : {{ $detail->produit->categorie->nom }}
                            </div>
                        @endif
                        @php
                            $rawImeis = $detail->numeros_serie ?? [];
                            if (is_string($rawImeis)) {
                                $decodedImeis = json_decode($rawImeis, true);
                                $rawImeis = is_array($decodedImeis) ? $decodedImeis : [];
                            }
                            $imeisList = array_values(array_filter(is_array($rawImeis) ? $rawImeis : []));
                        @endphp
                        @if(!empty($detail->numero_lot) || !empty($detail->date_peremption))
                            <div style="font-size: 6.5pt; color: #475569; margin-top: 1px;">
                                @if(!empty($detail->numero_lot))
                                    Lot : <strong>{{ $detail->numero_lot }}</strong>
                                @endif
                                @if(!empty($detail->numero_lot) && !empty($detail->date_peremption))
                                    &nbsp;|&nbsp;
                                @endif
                                @if(!empty($detail->date_peremption))
                                    Exp. : <strong>{{ \Carbon\Carbon::parse($detail->date_peremption)->format('d/m/Y') }}</strong>
                                @endif
                            </div>
                        @endif
                        @if(($detail->garantie_mois ?? 0) > 0 || !empty($imeisList))
                            <div style="font-size: 6.5pt; color: #4338ca; margin-top: 1px;">
                                @if(($detail->garantie_mois ?? 0) > 0)
                                    Garantie : <strong>{{ $detail->garantie_mois }} mois</strong>
                                @endif
                                @if(($detail->garantie_mois ?? 0) > 0 && !empty($imeisList))
                                    &nbsp;|&nbsp;
                                @endif
                                @if(!empty($imeisList))
                                    IMEI / N° Série : <strong>{{ implode(', ', $imeisList) }}</strong>
                                @endif
                            </div>
                        @endif
                        @if(($detail->montant_consigne ?? 0) > 0)
                            <div style="font-size: 6.5pt; color: #0369a1; margin-top: 1px;">
                                Consigne ({{ $detail->quantite_consigne }} {{ $detail->produit->type_emballage ?? 'emb.' }}) :
                                <strong>+ {{ number_format($detail->montant_consigne, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</strong>
                            </div>
                        @endif
                    </td>
                    <td style="text-align: center; font-weight: {{ $tblWeight }}; color: #0f172a;">
                        @php
                            $qCond = (int)($detail->quantite_conditionnement ?? $detail->produit?->quantite_conditionnement ?? 1);
                            $uCond = $detail->produit?->unite_conditionnement;
                            $uBase = $detail->unite_vente ?: ($detail->produit?->unite_base ?? '');
                            $nbColis = ($qCond > 1 && !empty($uCond) && $detail->quantite >= $qCond) ? intdiv((int)$detail->quantite, $qCond) : 0;
                            $resteU = ($nbColis > 0) ? ((int)$detail->quantite % $qCond) : 0;
                        @endphp
                        <div>{{ $detail->quantite }}@if(!empty($uBase) && $uBase !== 'Unité') <span style="font-size: 6.5pt; color: #64748b; font-weight: 600;">{{ $uBase }}</span>@endif</div>
                        @if($nbColis > 0)
                            <div style="font-size: 6pt; color: #4f46e5; font-weight: 600;">
                                ({{ $nbColis }} {{ $uCond }}@if($resteU > 0) + {{ $resteU }} {{ $uBase ?: 'u' }}@endif)
                            </div>
                        @endif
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

    <!-- Summary & Totals Block (INCLUDING ADVANCE & BALANCE IF CREDIT) -->
    @php
        $consigneTotal = (float) ($vente->montant_consigne_total ?? 0);
        $subTotal = ($vente->montant_total - $consigneTotal) + ($vente->remise ?? 0);
        $totalPaid = $vente->montant_total - ($vente->montant_restant ?? 0);
        $isCredit = ($vente->type_paiement === 'credit');
    @endphp
    <div class="doc-closing-block">
    <table style="width: 100%; border-collapse: collapse; margin-top: 4px;">
        <tr>
            <td style="width: 52%; vertical-align: top; padding-right: 15px;">
                <div style="font-size: 6.3pt; color: #64748b; line-height: 1.35; padding-top: 4px;">
                    Régime fiscal : Exonération de TVA selon réglementation UEMOA / Commerce de détail.
                </div>
            </td>
            <td style="width: 48%; vertical-align: top;">
                <table class="totals-table">
                    <tr>
                        <td class="total-label">SOUS-TOTAL BRUT</td>
                        <td class="total-amount">{{ number_format($subTotal, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                    </tr>
                    @if($consigneTotal > 0)
                        <tr>
                            <td class="total-label" style="color: #0369a1;">CONSIGNES EMBALLAGES (+)</td>
                            <td class="total-amount" style="color: #0369a1;">+ {{ number_format($consigneTotal, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                        </tr>
                    @endif
                    @if(($vente->remise ?? 0) > 0)
                        <tr>
                            <td class="total-label" style="color: #dc2626;">REMISE COMMERCIALE (-)</td>
                            <td class="total-amount" style="color: #dc2626;">- {{ number_format($vente->remise, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td class="total-label" style="font-weight: 600; color: #1e293b;">MONTANT NET DE LA VENTE</td>
                        <td class="total-amount" style="font-weight: 700;">{{ number_format($vente->montant_total, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                    </tr>

                    {{-- Si vente à crédit, afficher clairement l'avance payée et le solde restant --}}
                    @if($isCredit)
                        @if(($vente->montant_avance ?? 0) > 0)
                            <tr>
                                <td class="total-label" style="color: #047857;">AVANCE INITIALE PAYÉE</td>
                                <td class="total-amount" style="color: #047857;">- {{ number_format($vente->montant_avance, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                            </tr>
                        @endif
                        @if($totalPaid > ($vente->montant_avance ?? 0))
                            <tr>
                                <td class="total-label" style="color: #047857;">VERSEMENTS ULTÉRIEURS</td>
                                <td class="total-amount" style="color: #047857;">- {{ number_format($totalPaid - $vente->montant_avance, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                            </tr>
                        @endif
                        <tr>
                            <td class="total-label" style="font-weight: 700; color: #047857;">TOTAL DÉJÀ RÉGLÉ</td>
                            <td class="total-amount" style="font-weight: 700; color: #047857;">{{ number_format($totalPaid, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                        </tr>
                        <tr class="highlight-row">
                            <td class="total-label" style="color: {{ ($vente->montant_restant ?? 0) <= 0 ? '#047857' : '#dc2626' }};">RESTE À PAYER (SOLDE DÛ)</td>
                            <td class="total-amount" style="color: {{ ($vente->montant_restant ?? 0) <= 0 ? '#047857' : '#dc2626' }};">
                                {{ number_format($vente->montant_restant ?? 0, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}
                            </td>
                        </tr>
                    @else
                        <tr class="highlight-row">
                            <td class="total-label" style="color: #047857;">NET ENCAISSÉ (COMPTANT)</td>
                            <td class="total-amount" style="color: #047857;">
                                {{ number_format($vente->montant_total, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}
                            </td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    @include('pdf.partials.amount_and_signatures', [
        'amountWords' => $vente->montant_total,
        'amountWordsPrefix' => 'Arrêté la présente facture à la somme de :',
    ])
    </div>
    @endif
@endsection
