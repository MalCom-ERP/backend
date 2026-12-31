@extends('pdf.layouts.base')

@section('title', 'Facture Pro-Forma N° PRO-' . \Carbon\Carbon::parse($vente->date_vente)->format('Y') . '-' . str_pad($vente->id, 5, '0', STR_PAD_LEFT))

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
                : 'Facture Pro-Forma / Devis Commercial • Offre valable 30 jours sans déstockage physique');
    @endphp
    @include('pdf.partials.footer', [
        'extraNote' => $notesFooter
    ])
@endsection

@section('content')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $activeModele = $docTheme['modele'] ?? 'default';
        $proNum = 'PRO-' . \Carbon\Carbon::parse($vente->date_vente)->format('Y') . '-' . str_pad($vente->id, 5, '0', STR_PAD_LEFT);
        $party = \App\Support\DocumentTheme::resolvePartyVisibility($vente->client ?? null);
        $notesBas = !empty($docTheme['conditions_vente']) ? $docTheme['conditions_vente'] : ($boutique->footer_facture ?? '');
        $desigWeight = !empty($docTheme['designation_en_gras']) ? '700' : '400';
        $tblWeight = !empty($docTheme['tableau_en_gras']) ? '700' : '400';
    @endphp
    @if($activeModele === 'dima_distribution')
        @php
            $dimaItems = [];
            $calcSub = 0;
            foreach ($vente->detailVentes as $det) {
                $lt = (float) $det->quantite * (float) $det->prix_unitaire;
                $calcSub += $lt;
                $dimaItems[] = [
                    'ref' => $det->reference_libre ?: ($det->produit ? ($det->produit->reference ?: '#' . str_pad((string) $det->produit->id, 4, '0', STR_PAD_LEFT)) : '#' . str_pad((string) $det->id, 4, '0', STR_PAD_LEFT)),
                    'label' => $det->designation ?: ($det->produit?->nom ?? 'Article'),
                    'sub' => '',
                    'qty' => $det->quantite,
                    'unit_price' => $det->prix_unitaire,
                    'total' => $lt,
                ];
            }
            $rem = (float) ($vente->remise ?? 0);
            $netC = ($vente->montant_total > 0) ? (float) $vente->montant_total : ($calcSub - $rem);
        @endphp
        @include('pdf.partials.dima_distribution', [
            'docTitle' => 'PRO-FORMA N°',
            'docNumber' => $proNum,
            'saleRef' => $vente->id,
            'docDateRaw' => $vente->date_vente,
            'client' => $vente->client,
            'items' => $dimaItems,
            'subTotal' => $calcSub,
            'remise' => $rem,
            'totalMontant' => $netC,
            'totalLabel' => 'TOTAL PRO-FORMA',
            'notesText' => $notesBas,
            'legalMention' => 'Offre valable 30 jours. Sans déstockage physique.',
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
            'carnetTitle' => 'PRO-FORMA N°',
            'carnetNumber' => str_pad((string) $vente->id, 6, '0', STR_PAD_LEFT),
            'carnetDate' => \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y'),
            'carnetPartyLabel' => 'Client / Prospect :',
            'carnetPartyName' => $party['nom'],
            'carnetPartyAddress' => $party['adresse'],
            'carnetPartyPhone' => $party['telephone'],
            'carnetItems' => $carnetItems,
            'carnetShowPrices' => true,
            'carnetRemise' => (float) ($vente->remise ?? 0),
            'carnetTotal' => (float) $vente->montant_total,
            'carnetAmountPrefix' => 'Arrêté la présente pro-forma à la somme de :',
            'carnetExtraInfo' => 'Offre valable 30 jours. Sans valeur de reçu fiscal ni déstockage physique.',
        ])
    @else
    @php
        $proMetaRows = [
            ['label' => 'Numéro Pro-Forma', 'value' => $proNum],
            ['label' => "Date d'émission", 'value' => \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y H:i')],
            ['label' => 'Validité', 'value' => '<span class="badge badge-info">30 JOURS</span>', 'is_html' => true],
        ];
        $proPartyLines = [];
        if ($party['visible']) {
            if ($party['telephone'] !== '') {
                $proPartyLines[] = 'Tél : <strong>' . e($party['telephone']) . '</strong>';
            }
            if ($party['adresse'] !== '') {
                $proPartyLines[] = 'Adresse : ' . e($party['adresse']);
            }
        }
        $proDetailsRows = [
            ['label' => 'Agent commercial', 'value' => $vente->user->name ?? 'Service Vente'],
            ['label' => 'Déstockage physique', 'value' => 'À confirmation', 'color' => '#4f46e5'],
            ['label' => 'Devise', 'value' => ($boutique->devise ?? 'FCFA') . ' (Zone UEMOA)', 'color' => '#b45309'],
        ];
    @endphp
    @include('pdf.partials.header', [
        'docTitle' => 'FACTURE PRO-FORMA',
        'docNumber' => $activeModele === 'default' ? null : $proNum,
        'metaRows' => $proMetaRows,
        'hideHeaderMeta' => ($activeModele === 'minimal_swiss'),
        'heroAmountLabel' => 'TOTAL PRO-FORMA',
        'heroAmount' => number_format((float) $vente->montant_total, 0, ',', ' ') . ' ' . ($boutique->devise ?? 'FCFA'),
    ])

    @include('pdf.partials.parties_block', [
        'partyTitle' => $party['visible'] ? 'PROPOSITION DESTINÉE À (CLIENT)' : 'DESTINATAIRE',
        'partyName' => $party['nom'],
        'partyLines' => $proPartyLines,
        'detailsTitle' => 'CONDITIONS COMMERCIALES',
        'detailsRows' => $proDetailsRows,
        'docMetaRows' => $proMetaRows,
    ])

    <!-- Line Items Table (Using standard .table-data) -->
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
            @php 
                $lineIndex = 1;
                $calcSubtotal = 0;
            @endphp
            @foreach ($vente->detailVentes as $detail)
                @php 
                    $lineTotal = ($detail->quantite * $detail->prix_unitaire);
                    $calcSubtotal += $lineTotal;
                @endphp
                <tr>
                    <td style="text-align: center; color: #94a3b8; font-size: 7pt;">{{ $lineIndex++ }}</td>
                    <td style="text-align: center; font-size: 7.5pt; color: #64748b; font-weight: 600;">
                        {{ $detail->reference_libre ?: ($detail->produit ? '#' . str_pad($detail->produit->reference ?? $detail->produit->id, 4, '0', STR_PAD_LEFT) : '#' . str_pad((string) $detail->id, 4, '0', STR_PAD_LEFT)) }}
                    </td>
                    <td>
                        <div style="font-weight: {{ $desigWeight }}; color: #0f172a; text-transform: uppercase;">
                            {{ $detail->designation ?: ($detail->produit?->nom ?? 'Article') }}
                        </div>
                        @if(!empty($detail->produit?->categorie))
                            <div style="font-size: 6.5pt; color: #94a3b8;">
                                Catégorie : {{ $detail->produit->categorie->nom }}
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
                        {{ number_format($lineTotal, 0, ',', ' ') }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @php
        $remise = (float)($vente->remise ?? 0);
        $netCommercial = ($vente->montant_total > 0) ? (float)$vente->montant_total : ($calcSubtotal - $remise);
    @endphp
    <div class="doc-closing-block">
    <table style="width: 100%; border-collapse: collapse; margin-top: 6px;">
        <tr>
            <td style="width: 52%; vertical-align: top; padding-right: 15px;">
                <div style="font-size: 6.3pt; color: #64748b; line-height: 1.35; padding-top: 4px;">
                    Offre valable 30 jours sans déstockage physique. Moyens acceptés à la confirmation : Espèces, Wave, Orange Money, Moov Money, Virement ou Chèque.
                </div>
            </td>
            <td style="width: 48%; vertical-align: top;">
                <table class="totals-table">
                    <tr>
                        <td class="total-label">SOUS-TOTAL BRUT</td>
                        <td class="total-amount">{{ number_format($calcSubtotal, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                    </tr>
                    @if($remise > 0)
                        <tr>
                            <td class="total-label" style="color: #dc2626;">REMISE COMMERCIALE (-)</td>
                            <td class="total-amount" style="color: #dc2626;">- {{ number_format($remise, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}</td>
                        </tr>
                    @endif
                    <tr class="highlight-row">
                        <td class="total-label" style="color: #4f46e5; font-size: 8.5pt;">NET COMMERCIAL À PAYER</td>
                        <td class="total-amount" style="color: #4f46e5; font-size: 11pt; font-weight: 900;">
                            {{ number_format($netCommercial, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    @include('pdf.partials.amount_and_signatures', [
        'amountWords' => $netCommercial,
        'amountWordsPrefix' => 'Arrêté la présente pro-forma à la somme de :',
        'sigClientLabel' => 'Bon pour accord & confirmation',
        'sigBoutiqueLabel' => 'Pour la Boutique / Service Commercial',
    ])
    </div>
    @endif
@endsection
