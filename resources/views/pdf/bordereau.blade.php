@extends('pdf.layouts.base')

@section('title', 'Bordereau N° ' . str_pad($vente->id, 6, '0', STR_PAD_LEFT))

@section('fixed_footer')
    @include('pdf.partials.footer', [
        'extraNote' => $boutique->footer_bordereau ?? 'Bordereau officiel de livraison de marchandises • Conforme MalCom Cloud v2.0'
    ])
@endsection

@section('content')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $activeModele = $docTheme['modele'] ?? 'default';
        $blNum = 'BL-' . \Carbon\Carbon::parse($vente->date_vente)->format('Y') . '-' . str_pad($vente->id, 5, '0', STR_PAD_LEFT);
    @endphp
    @if($activeModele === 'carnet_uemoa')
        @php
            $carnetItems = [];
            $totQ = 0;
            foreach ($vente->detailVentes as $det) {
                $totQ += (float) $det->quantite;
                $carnetItems[] = [
                    'qty' => $det->quantite,
                    'label' => $det->designation ?: ($det->produit?->nom ?? 'Article hors-stock'),
                    'sub' => '',
                    'unit_price' => $det->prix_unitaire,
                    'total' => $det->montant_total,
                ];
            }
        @endphp
        @include('pdf.partials.carnet_commercial', [
            'carnetTitle' => 'BORDEREAU BL N°',
            'carnetNumber' => str_pad((string) $vente->id, 6, '0', STR_PAD_LEFT),
            'carnetDate' => \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y'),
            'carnetPartyLabel' => 'Destinataire :',
            'carnetPartyName' => ($vente->client && $vente->client->nom !== 'ANONYME') ? $vente->client->nom : 'CLIENT DE PASSAGE',
            'carnetPartyAddress' => $vente->client->adresse ?? '',
            'carnetPartyPhone' => $vente->client->telephone ?? '',
            'carnetItems' => $carnetItems,
            'carnetShowPrices' => true,
            'carnetTotal' => (float) $vente->montant_total,
            'carnetAmountPrefix' => 'Valeur totale déclarée :',
            'carnetSigLeft' => 'RÉCEPTIONNAIRE / CLIENT',
            'carnetSigRight' => 'EXPÉDITEUR / LIVREUR',
        ])
    @else
    @php
        $blMetaRows = [
            ['label' => 'Numéro BL', 'value' => $blNum],
            ['label' => 'Date de livraison', 'value' => \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y H:i')],
            ['label' => 'Type', 'value' => '<span class="badge badge-info">LIVRAISON CLIENT</span>', 'is_html' => true],
        ];
        $blPartyLines = ['Contact : ' . e($vente->client->telephone ?? 'Non spécifié')];
        if (!empty($vente->client->adresse)) {
            $blPartyLines[] = 'Lieu de livraison : ' . e($vente->client->adresse);
        }
        $blDetailsRows = [
            ['label' => 'Agent préparateur', 'value' => $vente->user->name ?? 'Admin'],
            ['label' => "Mode d'expédition", 'value' => 'Retrait magasin / Livraison'],
            ['label' => 'Total Articles', 'value' => count($vente->detailVentes) . ' référence(s)'],
        ];
    @endphp
    @include('pdf.partials.header', [
        'docTitle' => 'BORDEREAU DE LIVRAISON',
        'docNumber' => $activeModele === 'default' ? null : $blNum,
        'metaRows' => $blMetaRows,
        'hideHeaderMeta' => ($activeModele === 'minimal_swiss'),
        'heroAmountLabel' => 'VALEUR DÉCLARÉE',
        'heroAmount' => number_format((float) $vente->montant_total, 0, ',', ' ') . ' ' . ($boutique->devise ?? 'FCFA'),
    ])

    @include('pdf.partials.parties_block', [
        'partyTitle' => 'DESTINATAIRE / RÉCEPTIONNAIRE',
        'partyName' => ($vente->client && $vente->client->nom !== 'ANONYME') ? $vente->client->nom : 'CLIENT DE PASSAGE',
        'partyLines' => $blPartyLines,
        'detailsTitle' => 'EXPÉDITION & CONTRÔLE',
        'detailsRows' => $blDetailsRows,
        'docMetaRows' => $blMetaRows,
    ])

    <!-- Items Table (NO vertical grid borders) -->
    <table class="table-data">
        <thead>
            <tr>
                <th style="width: 5%; text-align: center;">N°</th>
                <th style="width: 14%; text-align: center;">RÉFÉRENCE</th>
                <th style="width: 45%; text-align: left;">DÉSIGNATION DU COLIS / ARTICLE</th>
                <th style="width: 10%; text-align: center;">QTÉ EXP.</th>
                <th style="width: 13%; text-align: right;">VALEUR UNIT.</th>
                <th style="width: 13%; text-align: right;">TOTAL VALEUR</th>
            </tr>
        </thead>
        <tbody>
            @php 
                $bIndex = 1; 
                $totalQty = 0;
            @endphp
            @foreach ($vente->detailVentes as $detail)
                @php $totalQty += $detail->quantite; @endphp
                <tr>
                    <td style="text-align: center; color: #94a3b8; font-size: 7pt;">{{ $bIndex++ }}</td>
                    <td style="text-align: center; font-size: 7.5pt; color: #64748b; font-weight: 600;">
                        {{ $detail->reference_libre ?: ($detail->produit ? '#' . str_pad($detail->produit->reference ?? $detail->produit->id, 4, '0', STR_PAD_LEFT) : 'VOLÉE') }}
                    </td>
                    <td>
                        <div style="font-weight: 700; color: #0f172a; text-transform: uppercase;">
                            {{ $detail->designation ?: ($detail->produit?->nom ?? 'Article hors-stock') }}
                        </div>
                    </td>
                    <td style="text-align: center; font-weight: 700; color: #0f172a;">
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
                    <td style="text-align: right; color: #475569;">
                        {{ number_format($detail->prix_unitaire, 0, ',', ' ') }}
                    </td>
                    <td style="text-align: right; font-weight: 700; color: #0f172a;">
                        {{ number_format($detail->montant_total, 0, ',', ' ') }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Summary & Notes -->
    <div class="doc-closing-block">
    <table style="width: 100%; border-collapse: collapse; margin-top: 4px;">
        <tr>
            <td style="width: 52%; vertical-align: top; padding-right: 15px;">
                <div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px;">
                    <div style="font-size: 6.5pt; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 3px;">
                        RÉSERVE & DÉCHARGE DE RÉCEPTION
                    </div>
                    <div style="font-size: 6.5pt; color: #64748b; line-height: 1.35;">
                        {{ $boutique->footer_bordereau ?? 'Le client atteste avoir reçu en bon état et conforme la totalité des marchandises décrites sur ce bordereau. Toute anomalie ou avarie doit être signalée sous 24h.' }}
                    </div>
                </div>
            </td>
            <td style="width: 48%; vertical-align: top;">
                <table class="totals-table">
                    <tr>
                        <td class="total-label">QUANTITÉ TOTALE COLIS</td>
                        <td class="total-amount">{{ $totalQty }} unité(s)</td>
                    </tr>
                    <tr class="highlight-row">
                        <td class="total-label" style="font-weight: 900;">VALEUR TOTALE DÉCLARÉE</td>
                        <td class="total-amount" style="font-size: 10pt;">
                            {{ number_format($vente->montant_total, 0, ',', ' ') }} {{ $boutique->devise ?? 'FCFA' }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    @include('pdf.partials.amount_and_signatures', [
        'amountWords' => $vente->montant_total,
        'amountWordsPrefix' => 'Valeur totale déclarée :',
        'sigClientLabel' => 'Destinataire (Date, Cachet & Signature)',
        'sigBoutiqueLabel' => 'Expéditeur / Transporteur (Signature & Date)',
    ])
    </div>
    @endif
@endsection
