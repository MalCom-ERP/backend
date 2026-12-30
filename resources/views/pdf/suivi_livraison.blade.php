@extends('pdf.layouts.base')

@section('title', !empty($suivi) ? ('Tableau de Suivi ' . $suivi->reference) : 'Tableau de suivi des articles et livraisons')
@section('orientation', 'landscape')
@section('page_margin', '9mm 11mm 17mm 11mm')

@section('fixed_footer')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $notesFooter = !empty($docTheme['footer_facture'])
            ? $docTheme['footer_facture']
            : 'Tableau de suivi interne des articles et livraisons • Sans impact direct sur le stock informatique';
    @endphp
    @include('pdf.partials.footer', [
        'extraNote' => $notesFooter,
    ])
@endsection

@section('content')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $activeModele = $docTheme['modele'] ?? 'default';
        $p = $docTheme['primary'] ?? '#1e293b';
        $s = $docTheme['secondary'] ?? '#4f46e5';
        $bg = $docTheme['accent_bg'] ?? '#f8fafc';
        $devise = trim((string) ($boutique?->devise ?: 'FCFA'));
        $isBlank = !empty($isBlank) || empty($suivi);
        $lignes = $isBlank ? collect() : ($suivi->lignes ?? collect());
        $minRows = 10;
        $emptyRowsCount = max(0, $minRows - $lignes->count());

        $tblFont = (float) ($docTheme['taille_police_tableau'] ?? 8.2);
        $tblHeadFont = round(max(6.4, $tblFont - 0.5), 1);
        $tblWeight = !empty($docTheme['tableau_en_gras']) ? '700' : '400';
        $desigWeight = !empty($docTheme['designation_en_gras']) ? '700' : '400';

        $outerBorder = match ($activeModele) {
            'carnet_uemoa' => "1.8px solid {$p}",
            'industriel_grille' => "1.5px solid {$p}",
            'dima_distribution' => "1.3px solid {$p}",
            'prestige_or' => "1.2px solid {$s}",
            'minimal_swiss' => "1px solid {$p}",
            default => "1.2px solid {$p}",
        };
        $thBg = match ($activeModele) {
            'carnet_uemoa', 'minimal_swiss', 'prestige_or', 'dima_distribution' => ($activeModele === 'dima_distribution' ? '#f8fafc' : $bg),
            'industriel_grille' => '#e2e8f0',
            default => $p,
        };
        $thColor = match ($activeModele) {
            'carnet_uemoa', 'minimal_swiss', 'industriel_grille', 'prestige_or', 'dima_distribution' => $p,
            default => '#ffffff',
        };
        $tdBorder = match ($activeModele) {
            'carnet_uemoa' => "1px solid {$p}",
            'industriel_grille', 'dima_distribution' => "0.9px solid {$p}",
            'minimal_swiss' => "0.8px solid #d4d4d8",
            'prestige_or' => "0.8px solid #d6d3d1",
            default => "0.85px solid #cbd5e1",
        };
        $totalBg = match ($activeModele) {
            'carnet_uemoa', 'corporate_bandeau', 'prestige_or' => $bg,
            default => '#f1f5f9',
        };

        $dateFormatted = (!$isBlank && $suivi?->date_suivi)
            ? \Carbon\Carbon::parse($suivi->date_suivi)->format('d/m/Y')
            : null;
        $totalMontant = $isBlank ? 0.0 : (float) ($suivi->total_montant ?? $lignes->sum('montant'));
        $totalQteNette = $isBlank ? 0.0 : (float) ($suivi->total_quantite_nette ?? $lignes->sum('quantite_nette'));
        $totalAnnul = $isBlank ? 0.0 : (float) ($suivi->total_annulations ?? $lignes->sum('annulation'));

        $fmtQty = function ($val) {
            $n = (float) $val;
            if (abs($n - round($n)) < 0.0001) {
                return (string) ((int) round($n));
            }
            return rtrim(rtrim(number_format($n, 3, ',', ' '), '0'), ',');
        };
    @endphp

    {{-- En-tête boutique dynamique suivant le modèle de facture actif --}}
    @include('pdf.partials.header', [
        'docTitle' => 'TABLEAU DE SUIVI DES ARTICLES ET LIVRAISONS',
        'docNumber' => !$isBlank ? $suivi->reference : null,
        'docDate' => $dateFormatted,
        'hideHeaderMeta' => true,
        'metaRows' => [],
        'heroAmount' => null,
    ])

    <div style="text-align: center; margin: 4px 0 8px 0; font-size: 8.5pt; font-weight: 800; letter-spacing: 0.7px; text-transform: uppercase; color: {{ $activeModele === 'prestige_or' ? $s : $p }};">
        TABLEAU DE SUIVI DES ARTICLES ET LIVRAISONS
        @if(!$isBlank && $suivi?->reference)
            <span style="font-family: 'DejaVu Sans Mono', monospace; font-size: 7.8pt; color: #475569; margin-left: 8px;">({{ $suivi->reference }})</span>
        @endif
    </div>

    {{-- Tableau 8 colonnes fidèle au document de référence --}}
    <table style="width: 100%; border-collapse: collapse; border: {{ $outerBorder }};">
        <thead>
            <tr>
                <th style="width: 4.5%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $tdBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.6px solid {{ $p }}; border-bottom: 1.6px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.5px solid {{ $s }}; border-bottom: 1.5px solid {{ $s }}; @endif padding: 7px 4px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-align: center;">
                    N°
                </th>
                <th style="width: 28.5%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $tdBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.6px solid {{ $p }}; border-bottom: 1.6px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.5px solid {{ $s }}; border-bottom: 1.5px solid {{ $s }}; @endif padding: 7px 8px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-align: left;">
                    Libellés
                </th>
                <th style="width: 8%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $tdBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.6px solid {{ $p }}; border-bottom: 1.6px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.5px solid {{ $s }}; border-bottom: 1.5px solid {{ $s }}; @endif padding: 7px 5px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-align: center;">
                    Quantité
                </th>
                <th style="width: 9%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $tdBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.6px solid {{ $p }}; border-bottom: 1.6px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.5px solid {{ $s }}; border-bottom: 1.5px solid {{ $s }}; @endif padding: 7px 5px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-align: center;">
                    Annulation
                </th>
                <th style="width: 12%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $tdBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.6px solid {{ $p }}; border-bottom: 1.6px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.5px solid {{ $s }}; border-bottom: 1.5px solid {{ $s }}; @endif padding: 7px 6px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-align: center;">
                    Prix unitaire<br>({{ $devise }})
                </th>
                <th style="width: 12%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $tdBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.6px solid {{ $p }}; border-bottom: 1.6px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.5px solid {{ $s }}; border-bottom: 1.5px solid {{ $s }}; @endif padding: 7px 6px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-align: center;">
                    Montant<br>({{ $devise }})
                </th>
                <th style="width: 13%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $tdBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.6px solid {{ $p }}; border-bottom: 1.6px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.5px solid {{ $s }}; border-bottom: 1.5px solid {{ $s }}; @endif padding: 7px 6px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-align: center;">
                    Vendeur
                </th>
                <th style="width: 13%; background-color: {{ $thBg }}; color: {{ $thColor }}; border: {{ $tdBorder }}; @if($activeModele === 'minimal_swiss') border-top: 1.6px solid {{ $p }}; border-bottom: 1.6px solid {{ $p }}; @elseif($activeModele === 'prestige_or') border-top: 1.5px solid {{ $s }}; border-bottom: 1.5px solid {{ $s }}; @endif padding: 7px 6px; font-size: {{ $tblHeadFont }}pt; font-weight: 900; text-align: center;">
                    Livreur
                </th>
            </tr>
        </thead>
        <tbody>
            @php $rowNum = 1; @endphp
            @foreach ($lignes as $l)
                <tr @if($activeModele === 'corporate_bandeau' && $rowNum % 2 === 0) style="background-color: {{ $bg }};" @endif>
                    <td style="border: {{ $tdBorder }}; height: 26px; padding: 4px 4px; text-align: center; font-size: {{ $tblFont }}pt; font-weight: 700; color: #0f172a;">
                        {{ $rowNum++ }}
                    </td>
                    <td style="border: {{ $tdBorder }}; height: 26px; padding: 4px 8px; text-align: left; font-size: {{ $tblFont }}pt; font-weight: {{ $desigWeight }}; color: #0f172a;">
                        {{ $l->libelle }}
                    </td>
                    <td style="border: {{ $tdBorder }}; height: 26px; padding: 4px 5px; text-align: center; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; color: #0f172a;">
                        {{ $fmtQty($l->quantite) }}
                    </td>
                    <td style="border: {{ $tdBorder }}; height: 26px; padding: 4px 5px; text-align: center; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; color: {{ (float) $l->annulation > 0 ? '#b91c1c' : '#64748b' }};">
                        {{ (float) $l->annulation > 0 ? $fmtQty($l->annulation) : '—' }}
                    </td>
                    <td style="border: {{ $tdBorder }}; height: 26px; padding: 4px 6px; text-align: right; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; color: #0f172a;">
                        {{ number_format((float) $l->prix_unitaire, 0, ',', ' ') }}
                    </td>
                    <td style="border: {{ $tdBorder }}; height: 26px; padding: 4px 6px; text-align: right; font-size: {{ $tblFont }}pt; font-weight: 700; color: #0f172a;">
                        {{ number_format((float) $l->montant, 0, ',', ' ') }}
                    </td>
                    <td style="border: {{ $tdBorder }}; height: 26px; padding: 4px 6px; text-align: center; font-size: {{ max(6.8, $tblFont - 0.4) }}pt; color: #1e293b;">
                        {{ $l->vendeur_nom ?: ($l->vendeur?->nom ?? '—') }}
                    </td>
                    <td style="border: {{ $tdBorder }}; height: 26px; padding: 4px 6px; text-align: center; font-size: {{ max(6.8, $tblFont - 0.4) }}pt; color: #1e293b;">
                        {{ $l->livreur_nom ?: ($l->livreur?->nom ?? '—') }}
                    </td>
                </tr>
            @endforeach

            @for ($i = 0; $i < $emptyRowsCount; $i++)
                <tr>
                    <td style="border: {{ $tdBorder }}; height: 27px; text-align: center; font-size: {{ $tblFont }}pt; color: #0f172a;">{{ $rowNum++ }}</td>
                    <td style="border: {{ $tdBorder }}; height: 27px;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; height: 27px;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; height: 27px;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; height: 27px;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; height: 27px;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; height: 27px;">&nbsp;</td>
                    <td style="border: {{ $tdBorder }}; height: 27px;">&nbsp;</td>
                </tr>
            @endfor

            {{-- Ligne TOTAL --}}
            <tr style="background-color: {{ $totalBg }};">
                <td style="border: {{ $tdBorder }}; height: 28px;">&nbsp;</td>
                <td style="border: {{ $tdBorder }}; height: 28px; padding: 4px 8px; font-size: 7.4pt; color: #475569; font-weight: 700;">
                    @if(!$isBlank)
                        Net : {{ $fmtQty($totalQteNette) }} art.
                    @else
                        &nbsp;
                    @endif
                </td>
                <td style="border: {{ $tdBorder }}; height: 28px; text-align: center; font-size: 7.4pt; font-weight: 700; color: #334155;">
                    @if(!$isBlank){{ $fmtQty($lignes->sum('quantite')) }}@else &nbsp; @endif
                </td>
                <td style="border: {{ $tdBorder }}; height: 28px; text-align: center; font-size: 7.4pt; font-weight: 700; color: #b91c1c;">
                    @if(!$isBlank && $totalAnnul > 0){{ $fmtQty($totalAnnul) }}@else &nbsp; @endif
                </td>
                <td style="border: {{ $tdBorder }}; height: 28px; padding: 4px 6px; text-align: center; font-size: 8.2pt; font-weight: 900; color: {{ $p }}; text-transform: uppercase;">
                    TOTAL
                </td>
                <td style="border: {{ $tdBorder }}; height: 28px; padding: 4px 6px; text-align: right; font-size: 8.5pt; font-weight: 900; color: {{ $activeModele === 'carnet_uemoa' ? $s : $p }};">
                    {{ number_format($totalMontant, 0, ',', ' ') }} {{ $devise }}
                </td>
                <td style="border: {{ $tdBorder }}; height: 28px;">&nbsp;</td>
                <td style="border: {{ $tdBorder }}; height: 28px;">&nbsp;</td>
            </tr>
        </tbody>
    </table>

    {{-- Ligne Date & Observations gardée sur la même page --}}
    <div style="page-break-inside: avoid; margin-top: 12px;">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="width: 24%; font-size: 8.4pt; color: #0f172a; padding-right: 14px; vertical-align: bottom; white-space: nowrap;">
                    <strong style="color: {{ $p }};">Date :</strong>
                    @if($dateFormatted)
                        <span style="display: inline-block; min-width: 105px; border-bottom: 0.9px solid #475569; padding: 0 4px 1px 4px; font-weight: 700;">{{ $dateFormatted }}</span>
                    @else
                        <span style="display: inline-block; width: 120px; border-bottom: 0.9px solid #475569;">&nbsp;</span>
                    @endif
                </td>
                <td style="width: 76%; font-size: 8.4pt; color: #0f172a; vertical-align: bottom;">
                    <strong style="color: {{ $p }};">Observations :</strong>
                    @if(!$isBlank && !empty(trim((string) ($suivi?->observations ?? ''))))
                        <span style="display: inline-block; width: 84%; border-bottom: 0.9px solid #475569; padding: 0 4px 1px 4px;">{{ $suivi->observations }}</span>
                    @else
                        <span style="display: inline-block; width: 84%; border-bottom: 0.9px solid #475569;">&nbsp;</span>
                    @endif
                </td>
            </tr>
        </table>
    </div>
@endsection
