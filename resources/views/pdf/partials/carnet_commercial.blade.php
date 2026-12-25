@php
    $p = $docTheme['primary'] ?? '#0b4ea2';
    $s = $docTheme['secondary'] ?? '#c81e1e';
    $bg = $docTheme['accent_bg'] ?? '#eef5fd';
    $devise = $docTheme['devise'] ?? 'FCFA';
    $adresseLine = trim(implode(' · ', array_filter([$docTheme['adresse'] ?? '', $docTheme['complement_adresse'] ?? ''])));
    $telDisplay = $docTheme['telephones_display'] ?? '';
    $carnetItems = $carnetItems ?? [];
    $carnetShowPrices = $carnetShowPrices ?? true;
    $carnetTotal = (float) ($carnetTotal ?? 0);
    $carnetSubTotal = $carnetSubTotal ?? null;
    $carnetRemise = (float) ($carnetRemise ?? 0);
    $carnetPaid = $carnetPaid ?? null;
    $carnetRestant = $carnetRestant ?? null;
    $carnetMinRows = (int) ($docTheme['nb_lignes_carnet'] ?? 8);
    $carnetFillEmpty = (bool) ($docTheme['afficher_lignes_vides'] ?? true);
    $emptyRowsCount = ($carnetFillEmpty && count($carnetItems) < $carnetMinRows)
        ? ($carnetMinRows - count($carnetItems))
        : 0;
    $amountPrefix = $carnetAmountPrefix ?? 'Arrêté la présente facture à la somme de :';
    $enteteFont = (float) ($docTheme['taille_police_entete'] ?? 8.0);
    $enteteTitleFont = round($enteteFont * 1.9, 1);
    $enteteWeight = !empty($docTheme['entete_en_gras']) ? '700' : '400';
    $enteteTitleWeight = !empty($docTheme['entete_en_gras']) ? '900' : '600';
    $clientFont = (float) ($docTheme['taille_police_client'] ?? 8.0);
    $clientWeight = !empty($docTheme['client_en_gras']) ? '700' : '400';
    $tblWeight = !empty($docTheme['tableau_en_gras']) ? '700' : '400';
    $desigWeight = !empty($docTheme['designation_en_gras']) ? '700' : '400';
    $totFont = (float) ($docTheme['taille_police_totaux'] ?? 8.5);
    $totWeight = !empty($docTheme['totaux_en_gras']) ? '700' : '400';
    $totStrongWeight = !empty($docTheme['totaux_en_gras']) ? '900' : '400';
@endphp

{{-- Cartouche supérieur arrondi façon Carnet Facturier Commercial UEMOA --}}
<div class="carnet-header-box">
    <table style="width: 100%; border: none; border-collapse: collapse;">
        <tr>
            <td style="width: 24%; vertical-align: middle; text-align: left; padding-right: 10px;">
                @if(!empty($docTheme['logo']))
                    <img src="{{ $docTheme['logo'] }}" style="max-height: 46px; max-width: 115px; object-fit: contain;">
                @else
                    <span class="carnet-oval-badge">{{ $docTheme['sigle'] }}</span>
                @endif
            </td>
            <td style="width: 76%; vertical-align: middle; text-align: center;">
                <div style="font-size: {{ $enteteTitleFont }}pt; font-weight: {{ $enteteTitleWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.8px; line-height: 1.1;">
                    {{ $docTheme['nom'] }}
                </div>
                @if(!empty($docTheme['slogan']))
                    <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: {{ $p }}; text-transform: uppercase; margin-top: 2px; line-height: 1.25;">
                        {{ $docTheme['slogan'] }}
                    </div>
                @endif
                @if($adresseLine !== '')
                    <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: {{ $p }}; margin-top: 2px;">{{ $adresseLine }}</div>
                @endif
                <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: {{ $p }};">
                    @if($telDisplay !== '') Tél. : {{ $telDisplay }} @endif
                    @if(!empty($docTheme['email'])) &nbsp;·&nbsp; {{ $docTheme['email'] }} @endif
                </div>
                @if(!empty($docTheme['ville_pays']))
                    <div style="font-size: 7.4pt; font-weight: 700; color: {{ $p }};">{{ $docTheme['ville_pays'] }}</div>
                @endif
            </td>
        </tr>
    </table>
</div>

{{-- Ligne Titre + Numéro tampon rouge + Date --}}
<table style="width: 100%; border: none; border-collapse: collapse; margin: 8px 0 8px 0;">
    <tr>
        <td style="width: 60%; vertical-align: middle;">
            <span style="font-size: 13pt; font-weight: 900; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.5px;">
                {{ $carnetTitle ?? 'FACTURE N°' }}
            </span>
            <span class="carnet-stamp-num">{{ $carnetNumber ?? '000001' }}</span>
        </td>
        <td style="width: 40%; text-align: right; vertical-align: middle; font-size: 8.5pt; color: {{ $p }};">
            {{ $docTheme['ville'] }} le, <strong>{{ $carnetDate ?? now()->format('d/m/Y') }}</strong>
        </td>
    </tr>
</table>

{{-- Lignes pointillées Client / Destinataire --}}
<div class="carnet-dotted-row" style="font-size: {{ $clientFont }}pt;">
    <strong style="margin-right: 4px;">{{ $carnetPartyLabel ?? 'Doit :' }}</strong>
    <span style="color: #0f172a; font-weight: {{ $clientWeight }}; text-transform: uppercase;">{{ $carnetPartyName ?? 'CLIENT DE PASSAGE' }}</span>
</div>
<table style="width: 100%; border: none; border-collapse: collapse; margin-bottom: 6px;">
    <tr>
        <td style="width: 58%; border-bottom: 1px dotted {{ $p }}; padding: 2px 2px 1.5px 2px; font-size: {{ $clientFont }}pt; color: {{ $p }};">
            <strong>Adresse :</strong> <span style="color: #0f172a; font-weight: {{ $clientWeight }};">{{ $carnetPartyAddress ?? '' }}</span>
        </td>
        <td style="width: 2%;"></td>
        <td style="width: 40%; border-bottom: 1px dotted {{ $p }}; padding: 2px 2px 1.5px 2px; font-size: {{ $clientFont }}pt; color: {{ $p }};">
            <strong>Tél :</strong> <span style="color: #0f172a; font-weight: {{ $clientWeight }};">{{ $carnetPartyPhone ?? '' }}</span>
        </td>
    </tr>
</table>

{{-- Grille encadrée du Carnet Facturier --}}
<table class="carnet-grid">
    <thead>
        <tr>
            <th style="width: 11%; text-align: center;">QUANT.</th>
            <th style="width: {{ $carnetShowPrices ? '53%' : '69%' }}; text-align: left;">DÉSIGNATION</th>
            @if($carnetShowPrices)
                <th style="width: 17%; text-align: right;">PRIX UNIT.</th>
                <th style="width: 19%; text-align: right;">MONTANT</th>
            @else
                <th style="width: 20%; text-align: center;">OBSERVATION</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach($carnetItems as $item)
            <tr>
                <td style="text-align: center; font-weight: {{ $tblWeight }};">{{ $item['qty'] }}</td>
                <td>
                    <div style="font-weight: {{ $desigWeight }}; text-transform: uppercase;">{{ $item['label'] }}</div>
                    @if(!empty($item['sub']))
                        <div style="font-size: 6.5pt; color: #475569; margin-top: 1px;">{{ $item['sub'] }}</div>
                    @endif
                </td>
                @if($carnetShowPrices)
                    <td style="text-align: right; font-weight: {{ $tblWeight }};">{{ number_format((float) $item['unit_price'], 0, ',', ' ') }}</td>
                    <td style="text-align: right; font-weight: {{ $tblWeight }};">{{ number_format((float) $item['total'], 0, ',', ' ') }}</td>
                @else
                    <td style="text-align: center; font-size: 7pt; color: #475569;">{{ $item['obs'] ?? '' }}</td>
                @endif
            </tr>
        @endforeach

        @for($i = 0; $i < $emptyRowsCount; $i++)
            <tr class="carnet-empty-row">
                <td>&nbsp;</td>
                <td>&nbsp;</td>
                @if($carnetShowPrices)
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                @else
                    <td>&nbsp;</td>
                @endif
            </tr>
        @endfor
    </tbody>
</table>

{{-- Bloc de clôture (totaux + arrêté + notes + signatures gardés ensemble sur la dernière page) --}}
<div class="doc-closing-block" style="margin-top: 0;">
    <table class="carnet-grid" style="margin-top: -1px; border-top: none;">
        <tbody>
        @if($carnetShowPrices)
            @if($carnetRemise > 0 && $carnetSubTotal !== null)
                <tr>
                    <td style="width: 81%; text-align: right; font-size: 7.5pt; color: {{ $p }};">SOUS-TOTAL / REMISE</td>
                    <td style="width: 19%; text-align: right; font-size: 7.5pt; color: #b91c1c; font-weight: bold;">-{{ number_format($carnetRemise, 0, ',', ' ') }}</td>
                </tr>
            @endif
            <tr class="carnet-total-row">
                <td style="width: 81%; text-align: right; letter-spacing: 0.8px;">TOTAL ({{ $devise }})</td>
                <td style="width: 19%; text-align: right;">{{ number_format($carnetTotal, 0, ',', ' ') }}</td>
            </tr>
            @if($carnetPaid !== null && $carnetRestant !== null && (float) $carnetRestant > 0.01)
                <tr>
                    <td style="width: 81%; text-align: right; font-size: {{ $totFont }}pt; color: #047857; font-weight: {{ $totWeight }};">DÉJÀ RÉGLÉ / ACOMPTE</td>
                    <td style="width: 19%; text-align: right; font-size: {{ $totFont }}pt; color: #047857; font-weight: {{ $totWeight }};">{{ number_format((float) $carnetPaid, 0, ',', ' ') }}</td>
                </tr>
                <tr>
                    <td style="width: 81%; text-align: right; font-size: {{ $totFont }}pt; color: {{ $s }}; font-weight: {{ $totStrongWeight }};">RESTE À PAYER ({{ $devise }})</td>
                    <td style="width: 19%; text-align: right; font-size: {{ round($totFont + 0.5, 1) }}pt; color: {{ $s }}; font-weight: {{ $totStrongWeight }};">{{ number_format((float) $carnetRestant, 0, ',', ' ') }}</td>
                </tr>
            @endif
        @else
            <tr class="carnet-total-row">
                <td style="width: 11%; text-align: center;">{{ $carnetTotalQty ?? '' }}</td>
                <td style="width: 89%; text-align: left; letter-spacing: 0.5px;">TOTAL ARTICLES / QUANTITÉS</td>
            </tr>
        @endif
        </tbody>
    </table>
    {{-- Arrêté en toutes lettres --}}
    @if($carnetShowPrices && !empty($docTheme['afficher_montant_lettres']))
        <div style="margin-top: 8px; border-bottom: 1px dotted {{ $p }}; padding-bottom: 3px; font-size: {{ $totFont }}pt; font-weight: {{ $totWeight }}; color: {{ $p }}; line-height: 1.5;">
            <strong>{{ $amountPrefix }}</strong>
            <span style="color: #0f172a; font-weight: bold; font-style: italic;">
                {{ \App\Support\DocumentTheme::montantEnLettres($carnetTotal, $devise) }}
            </span>
        </div>
    @endif

    @if(!empty($carnetExtraInfo))
        <div style="margin-top: 6px; font-size: 7pt; color: #475569; line-height: 1.35;">
            {{ $carnetExtraInfo }}
        </div>
    @endif

    @if(!empty($docTheme['conditions_vente']))
        <div style="margin-top: 5px; font-size: 6.5pt; color: #475569; font-style: italic; line-height: 1.35;">
            {{ $docTheme['conditions_vente'] }}
        </div>
    @endif

    {{-- Signatures Soulignées avec espace généreux pour signature & cachet des deux côtés --}}
    @php
        $sigSpaceHeight = (strtoupper((string) ($paperSize ?? 'A4')) === 'A5') ? '48px' : '68px';
    @endphp
    <div class="signatures-pinned-bottom" style="margin-top: 18px;">
        <table style="width: 100%; border: none; border-collapse: collapse;">
            <tr>
                <td style="width: 46%; text-align: center; vertical-align: top; padding: 0;">
                    <span class="carnet-sig-label">{{ $carnetSigLeft ?? $docTheme['libelle_signature_client'] }}</span>
                    <div style="height: {{ $sigSpaceHeight }}; border-bottom: 1px dotted {{ $p }}; margin-top: 4px;"></div>
                </td>
                <td style="width: 8%;"></td>
                <td style="width: 46%; text-align: center; vertical-align: top; padding: 0;">
                    <span class="carnet-sig-label">{{ $carnetSigRight ?? $docTheme['libelle_signature_boutique'] }}</span>
                    <div style="height: {{ $sigSpaceHeight }}; border-bottom: 1px dotted {{ $p }}; margin-top: 4px;"></div>
                </td>
            </tr>
        </table>
    </div>
</div>
