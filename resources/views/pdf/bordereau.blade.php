@extends('pdf.layouts.base')

@section('title', 'Bordereau de Livraison N° ' . str_pad((string) $vente->id, 6, '0', STR_PAD_LEFT))

@section('fixed_footer')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $notesFooter = !empty($docTheme['footer_facture'])
            ? $docTheme['footer_facture']
            : ($boutique->footer_bordereau ?? "Bordereau officiel de livraison • Vérifiez les quantités et l'état des articles à la réception");
    @endphp
    @include('pdf.partials.footer', [
        'extraNote' => $notesFooter
    ])
@endsection

@section('content')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $activeModele = $docTheme['modele'] ?? 'default';
        $p = $docTheme['primary'] ?? '#0f172a';
        $s = $docTheme['secondary'] ?? '#4f46e5';
        $bg = $docTheme['accent_bg'] ?? '#f8fafc';
        $blColor = ($activeModele === 'default' && strtolower($p) === '#0f172a') ? '#155e75' : $p;

        $blSerial = str_pad((string) $vente->id, 6, '0', STR_PAD_LEFT);
        $blNum = 'BL-' . \Carbon\Carbon::parse($vente->date_vente)->format('Y') . '-' . str_pad((string) $vente->id, 5, '0', STR_PAD_LEFT);
        $tblFont = (float) ($docTheme['taille_police_tableau'] ?? 8.2);
        $tblHeadFont = round(max(6.0, $tblFont - 0.6), 1);
        $tblWeight = !empty($docTheme['tableau_en_gras']) ? '700' : '400';
        $desigWeight = !empty($docTheme['designation_en_gras']) ? '700' : '400';
        $sigFont = (float) ($docTheme['taille_police_signatures'] ?? 8.0);
        $sigWeight = !empty($docTheme['signatures_en_gras']) ? '700' : '400';
        $factureLinkedId = optional($vente->factureVentes?->first())->facture_id ?: $vente->id;
        $refFacture = str_pad((string) $factureLinkedId, 6, '0', STR_PAD_LEFT);
        $dateLiv = \Carbon\Carbon::parse($vente->date_vente)->format('d/m/Y');

        $party = \App\Support\DocumentTheme::resolvePartyVisibility($vente->client ?? null);
        $clientNom = $party['visible'] && $party['nom'] !== 'CLIENT DE PASSAGE' ? $party['nom'] : '';
        $clientAdresse = $party['adresse'];
        $clientTel = $party['telephone'];

        $outerBorder = match ($activeModele) {
            'carnet_uemoa' => "1.8px solid {$p}",
            'industriel_grille' => "1.6px solid {$p}",
            'dima_distribution' => "1.2px solid {$p}",
            'prestige_or' => "1.2px solid {$s}",
            'minimal_swiss' => "1px solid {$p}",
            default => "1.4px solid {$blColor}",
        };
        $cellBorder = match ($activeModele) {
            'carnet_uemoa' => "1px dotted {$p}",
            'industriel_grille' => "1px solid #64748b",
            'dima_distribution' => "1px solid {$p}",
            'prestige_or' => "0.8px solid #d6d3d1",
            'minimal_swiss' => "0.8px solid #d4d4d8",
            default => "0.8px solid #cbd5e1",
        };
        $infoBg = in_array($activeModele, ['corporate_bandeau', 'prestige_or'], true) ? $bg : '#ffffff';

        $thBg = match ($activeModele) {
            'carnet_uemoa', 'minimal_swiss', 'prestige_or', 'dima_distribution' => ($activeModele === 'dima_distribution' ? '#f8fafc' : $bg),
            'industriel_grille' => '#e2e8f0',
            default => $blColor,
        };
        $thColor = match ($activeModele) {
            'carnet_uemoa', 'minimal_swiss', 'industriel_grille', 'prestige_or', 'dima_distribution' => $p,
            default => '#ffffff',
        };
        $thBorder = match ($activeModele) {
            'carnet_uemoa' => "1.2px solid {$p}",
            'minimal_swiss' => "1px solid #d4d4d8",
            'industriel_grille', 'dima_distribution' => "1px solid {$p}",
            'prestige_or' => "1px solid #d6d3d1",
            default => "1px solid {$blColor}",
        };
        $tdBorder = match ($activeModele) {
            'carnet_uemoa', 'industriel_grille', 'dima_distribution' => "1px solid {$p}",
            'minimal_swiss' => "0.8px solid #d4d4d8",
            'prestige_or' => "0.8px solid #d6d3d1",
            default => "0.9px solid #94a3b8",
        };

        $carnetMinRows = (int) ($docTheme['nb_lignes_carnet'] ?? 8);
        $showEmptyRows = ($activeModele === 'carnet_uemoa' && !empty($docTheme['afficher_lignes_vides']));
        $itemsCount = count($vente->detailVentes ?? []);
        $emptyRowsCount = ($showEmptyRows && $itemsCount < $carnetMinRows) ? ($carnetMinRows - $itemsCount) : 0;
        $isDima = ($activeModele === 'dima_distribution');
        $dimaFillerHeight = ($isDima && $itemsCount < 10) ? ((10 - $itemsCount) * 22) : 0;

        $sigHeight = (strtoupper((string) ($paperSize ?? 'A4')) === 'A5') ? '42px' : '54px';
        $rawCfg = (is_array($boutique?->facture_config ?? null)) ? $boutique->facture_config : [];
        $sigLeftLabel = !empty(trim((string) ($rawCfg['libelle_signature_client'] ?? '')))
            ? $docTheme['libelle_signature_client']
            : 'POUR ACQUIT';
        $sigRightLabel = !empty(trim((string) ($rawCfg['libelle_signature_boutique'] ?? '')))
            ? $docTheme['libelle_signature_boutique']
            : 'LE FOURNISSEUR';
    @endphp

    {{-- 1. En-tête dynamique de la boutique selon le modèle actif (sans montant) --}}
    @include('pdf.partials.header', [
        'docTitle' => $isDima ? 'BORDEREAU DE LIVRAISON N°' : 'BORDEREAU DE LIVRAISON',
        'docNumber' => $activeModele === 'carnet_uemoa' ? $blSerial : ($activeModele === 'default' ? null : $blNum),
        'docDate' => $dateLiv,
        'docDateRaw' => $vente->date_vente,
        'headerClientBox' => $isDima ? $party : null,
        'dimaAttachToTable' => $isDima,
        'metaRows' => [],
        'hideHeaderMeta' => true,
        'heroAmount' => null,
    ])

    @if($isDima)
        <div style="border: 1.2px solid {{ $p }}; border-bottom: none; background-color: #ffffff; padding: 4px 10px; font-size: 7.6pt; color: #334155;">
            <strong style="color: {{ $p }};">Référence facture :</strong>
            <span style="font-family: 'DejaVu Sans Mono', monospace; font-weight: 800; color: {{ $p }};">{{ $refFacture }}</span>
        </div>
    @else
    {{-- 2. Cartouche d'informations de livraison (grille 2 colonnes x 3 lignes, sans prix) --}}
    <table style="width: 100%; border-collapse: collapse; border: {{ $outerBorder }}; background-color: {{ $infoBg }}; margin-top: 6px; margin-bottom: 12px;">
        <tr>
            <td style="width: 50%; border-bottom: {{ $cellBorder }}; border-right: {{ $cellBorder }}; padding: 6px 9px; font-size: 8.2pt; color: #0f172a;">
                <strong style="color: {{ $activeModele === 'default' ? $blColor : $p }};">N° Bordereau :</strong>
                <span style="font-family: 'DejaVu Sans Mono', monospace; font-weight: bold; margin-left: 4px;">{{ $blNum }}</span>
            </td>
            <td style="width: 50%; border-bottom: {{ $cellBorder }}; padding: 6px 9px; font-size: 8.2pt; color: #0f172a;">
                <strong style="color: {{ $activeModele === 'default' ? $blColor : $p }};">Date :</strong>
                <span style="margin-left: 4px; font-weight: bold;">{{ $dateLiv }}</span>
            </td>
        </tr>
        <tr>
            <td style="border-bottom: {{ $cellBorder }}; border-right: {{ $cellBorder }}; padding: 6px 9px; font-size: 8.2pt; color: #0f172a;">
                <strong style="color: {{ $activeModele === 'default' ? $blColor : $p }};">Référence facture :</strong>
                <span style="font-family: 'DejaVu Sans Mono', monospace; font-weight: bold; margin-left: 4px; color: {{ $activeModele === 'carnet_uemoa' ? $s : '#0f172a' }};">{{ $refFacture }}</span>
            </td>
            <td style="border-bottom: {{ $cellBorder }}; padding: 6px 9px; font-size: 8.2pt; color: #0f172a;">
                <strong style="color: {{ $activeModele === 'default' ? $blColor : $p }};">Client :</strong>
                @if($clientNom !== '')
                    <span style="margin-left: 4px; font-weight: bold;">{{ $clientNom }}</span>
                @else
                    <span style="display: inline-block; width: 145px; border-bottom: 0.9px solid #64748b; margin-left: 4px;">&nbsp;</span>
                @endif
            </td>
        </tr>
        <tr>
            <td style="border-right: {{ $cellBorder }}; padding: 6px 9px; font-size: 8.2pt; color: #0f172a;">
                <strong style="color: {{ $activeModele === 'default' ? $blColor : $p }};">Adresse :</strong>
                @if($clientAdresse !== '')
                    <span style="margin-left: 4px;">{{ $clientAdresse }}</span>
                @else
                    <span style="display: inline-block; width: 155px; border-bottom: 0.9px solid #64748b; margin-left: 4px;">&nbsp;</span>
                @endif
            </td>
            <td style="padding: 6px 9px; font-size: 8.2pt; color: #0f172a;">
                <strong style="color: {{ $activeModele === 'default' ? $blColor : $p }};">Tél. :</strong>
                @if($clientTel !== '')
                    <span style="margin-left: 4px; font-weight: bold;">{{ $clientTel }}</span>
                @else
                    <span style="display: inline-block; width: 135px; border-bottom: 0.9px solid #64748b; margin-left: 4px;">&nbsp;</span>
                @endif
            </td>
        </tr>
    </table>

    {{-- 3. Titre de section --}}
    <div style="font-size: 8.5pt; font-weight: 900; color: {{ $activeModele === 'default' ? $blColor : $p }}; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 5px;">
        DÉTAIL DES ARTICLES À LIVRER
    </div>
    @endif

    {{-- 4. Tableau quadrillé 5 colonnes (AUCUN prix ni montant) --}}
    <table style="width: 100%; border-collapse: collapse; border: {{ $outerBorder }}; margin-bottom: 10px;">
        <thead>
            <tr>
                <th style="width: 7%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $thBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.5px solid {{ $p }}; border-bottom: 1.8px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.6px solid {{ $s }}; border-bottom: 1.6px solid {{ $s }}; @endif padding: 7px 6px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-transform: uppercase; text-align: center;">
                    N°
                </th>
                <th style="width: 14%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $thBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.5px solid {{ $p }}; border-bottom: 1.8px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.6px solid {{ $s }}; border-bottom: 1.6px solid {{ $s }}; @endif padding: 7px 6px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-transform: uppercase; text-align: center;">
                    QUANTITÉ
                </th>
                <th style="width: 45%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $thBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.5px solid {{ $p }}; border-bottom: 1.8px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.6px solid {{ $s }}; border-bottom: 1.6px solid {{ $s }}; @endif padding: 7px 8px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-transform: uppercase; text-align: left;">
                    DÉSIGNATION
                </th>
                <th style="width: 14%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $thBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.5px solid {{ $p }}; border-bottom: 1.8px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.6px solid {{ $s }}; border-bottom: 1.6px solid {{ $s }}; @endif padding: 7px 6px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-transform: uppercase; text-align: center;">
                    QTÉ LIVRÉE
                </th>
                <th style="width: 20%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $thBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.5px solid {{ $p }}; border-bottom: 1.8px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.6px solid {{ $s }}; border-bottom: 1.6px solid {{ $s }}; @endif padding: 7px 8px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-transform: uppercase; text-align: left;">
                    OBSERVATIONS
                </th>
            </tr>
        </thead>
        <tbody>
            @php $bIndex = 1; @endphp
            @foreach ($vente->detailVentes as $detail)
                @php
                    $qRaw = (float) $detail->quantite;
                    $isIntQty = abs($qRaw - round($qRaw)) < 0.0001;
                    $qtyDisplay = ($isIntQty && $qRaw >= 0 && $qRaw < 10)
                        ? str_pad((string) ((int) round($qRaw)), 2, '0', STR_PAD_LEFT)
                        : ($isIntQty ? (string) ((int) round($qRaw)) : rtrim(rtrim(number_format($qRaw, 3, ',', ' '), '0'), ','));
                    $uBase = trim((string) ($detail->unite_vente ?: ($detail->produit?->unite_base ?? '')));
                    $showUnit = $uBase !== '' && strtolower($uBase) !== 'unité' && strtolower($uBase) !== 'unite';

                    $subs = [];
                    $rawImeis = $detail->numeros_serie ?? [];
                    if (is_string($rawImeis)) {
                        $dec = json_decode($rawImeis, true);
                        $rawImeis = is_array($dec) ? $dec : [];
                    }
                    $imeisList = array_values(array_filter(is_array($rawImeis) ? $rawImeis : []));
                    if (!empty($detail->numero_lot)) { $subs[] = 'Lot: ' . $detail->numero_lot; }
                    if (!empty($imeisList)) { $subs[] = 'Série/IMEI: ' . implode(', ', $imeisList); }
                    if ((int) ($detail->garantie_mois ?? 0) > 0) { $subs[] = 'Garantie: ' . $detail->garantie_mois . ' mois'; }
                @endphp
                <tr @if($activeModele === 'corporate_bandeau' && $bIndex % 2 === 0) style="background-color: {{ $bg }};" @endif>
                    <td style="border: {{ $tdBorder }}; padding: 7px 6px; text-align: center; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; color: #0f172a;">
                        {{ $bIndex++ }}
                    </td>
                    <td style="border: {{ $tdBorder }}; padding: 7px 6px; text-align: center; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; color: #0f172a;">
                        {{ $qtyDisplay }}@if($showUnit) <span style="font-size: 6.5pt; color: #64748b; font-weight: 600;">{{ $uBase }}</span>@endif
                    </td>
                    <td style="border: {{ $tdBorder }}; padding: 7px 8px; text-align: left; font-size: {{ $tblFont }}pt; color: #0f172a;">
                        <div style="font-weight: {{ $desigWeight }};">{{ $detail->designation ?: ($detail->produit?->nom ?? 'Article') }}</div>
                        @if(!empty($subs))
                            <div style="font-size: 6.5pt; color: #64748b; margin-top: 2px;">{{ implode(' · ', $subs) }}</div>
                        @endif
                    </td>
                    <td style="border: {{ $tdBorder }}; padding: 7px 6px; text-align: center; font-size: {{ $tblFont }}pt;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; padding: 7px 8px; text-align: left; font-size: {{ $tblFont }}pt;">&nbsp;</td>
                </tr>
            @endforeach

            @for($er = 0; $er < $emptyRowsCount; $er++)
                <tr>
                    <td style="border: {{ $tdBorder }}; height: 22px; text-align: center;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; height: 22px;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; height: 22px;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; height: 22px;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; height: 22px;">&nbsp;</td>
                </tr>
            @endfor

            @if($dimaFillerHeight > 0)
                <tr>
                    <td style="border-left: 1px solid {{ $p }}; border-right: 1px solid {{ $p }}; height: {{ $dimaFillerHeight }}px;">&nbsp;</td>
                    <td style="border-right: 1px solid {{ $p }}; height: {{ $dimaFillerHeight }}px;">&nbsp;</td>
                    <td style="border-right: 1px solid {{ $p }}; height: {{ $dimaFillerHeight }}px;">&nbsp;</td>
                    <td style="border-right: 1px solid {{ $p }}; height: {{ $dimaFillerHeight }}px;">&nbsp;</td>
                    <td style="border-right: 1px solid {{ $p }}; height: {{ $dimaFillerHeight }}px;">&nbsp;</td>
                </tr>
            @endif
        </tbody>
    </table>

    {{-- 5. Bloc de clôture groupé (Observations + Double cadre Signatures POUR ACQUIT / LE FOURNISSEUR) --}}
    <div class="doc-closing-block">
        <div style="margin-top: 10px; margin-bottom: 14px; font-size: 8.2pt; color: #0f172a;">
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="width: 14%; font-weight: bold; vertical-align: bottom; padding-bottom: 2px;">Observations :</td>
                    <td style="width: 86%; border-bottom: 0.9px solid #64748b; height: 15px;">&nbsp;</td>
                </tr>
                <tr>
                    <td colspan="2" style="border-bottom: 0.9px solid #64748b; height: 18px;">&nbsp;</td>
                </tr>
            </table>
        </div>

        <table style="width: 100%; border-collapse: collapse; border: {{ $outerBorder }}; margin-top: 8px;">
            <tr>
                <td style="width: 50%; border-right: {{ $outerBorder }}; @if($activeModele === 'corporate_bandeau') border-top: 2.5px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 2px solid {{ $s }}; @endif padding: 8px 10px; vertical-align: top;">
                    <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; color: {{ $activeModele === 'default' ? $blColor : $p }}; text-transform: uppercase; letter-spacing: 0.4px;">
                        {{ $sigLeftLabel }}
                    </div>
                    <div style="height: {{ $sigHeight }};">&nbsp;</div>
                    <div style="font-size: {{ round(max(6.0, $sigFont - 0.6), 1) }}pt; color: #475569;">Signature et cachet</div>
                </td>
                <td style="width: 50%; @if($activeModele === 'corporate_bandeau') border-top: 2.5px solid {{ $s }}; @elseif($activeModele === 'prestige_or') border-top: 2px solid {{ $s }}; @endif padding: 8px 10px; vertical-align: top;">
                    <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; color: {{ $activeModele === 'default' ? $blColor : ($activeModele === 'corporate_bandeau' ? $s : $p) }}; text-transform: uppercase; letter-spacing: 0.4px;">
                        {{ $sigRightLabel }}
                    </div>
                    <div style="height: {{ $sigHeight }};">&nbsp;</div>
                    <div style="font-size: {{ round(max(6.0, $sigFont - 0.6), 1) }}pt; color: #475569;">Signature et cachet</div>
                </td>
            </tr>
        </table>
    </div>
@endsection
