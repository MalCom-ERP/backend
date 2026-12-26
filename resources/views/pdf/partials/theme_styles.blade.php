@php
    $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
    $m = $docTheme['modele'] ?? 'default';
    $p = $docTheme['primary'] ?? '#0f172a';
    $s = $docTheme['secondary'] ?? '#4f46e5';
    $bg = $docTheme['accent_bg'] ?? '#f8fafc';
    $font = $docTheme['font_family'] ?? "'DejaVu Sans', Helvetica, Arial, sans-serif";
    $tblFont = (float) ($docTheme['taille_police_tableau'] ?? 8.0);
    $tblHeadFont = round(max(6.0, $tblFont - 0.6), 1);
    $tblWeight = !empty($docTheme['tableau_en_gras']) ? '700' : '400';
    $totFont = (float) ($docTheme['taille_police_totaux'] ?? 8.5);
    $totWeight = !empty($docTheme['totaux_en_gras']) ? '700' : '400';
    $totStrongWeight = !empty($docTheme['totaux_en_gras']) ? '900' : '400';
    $sigFont = (float) ($docTheme['taille_police_signatures'] ?? 7.5);
    $sigWeight = !empty($docTheme['signatures_en_gras']) ? '700' : '400';
@endphp

/* Utilitaires communs à tous les modèles */
.amount-words-bar {
    margin-top: 8px;
    padding: 6px 8px;
    border-bottom: 1px dotted {{ $p }};
    font-size: {{ $totFont }}pt;
    font-weight: {{ $totWeight }};
    color: #0f172a;
    line-height: 1.45;
}
.amount-words-label {
    font-weight: bold;
    color: {{ $p }};
}
.fiscal-line {
    font-size: 6.5pt;
    color: #475569;
    letter-spacing: 0.2px;
}
.carnet-oval-badge {
    display: inline-block;
    background-color: {{ $p }};
    color: #ffffff;
    font-weight: 900;
    font-style: italic;
    font-size: 13pt;
    padding: 5px 14px;
    border-radius: 50%;
    letter-spacing: 0.5px;
    vertical-align: middle;
}
.carnet-stamp-num {
    font-family: 'DejaVu Sans Mono', monospace;
    font-size: 11.5pt;
    font-weight: 900;
    color: {{ $s }};
    letter-spacing: 1.5px;
    margin-left: 6px;
}
.carnet-header-box {
    border: 2px solid {{ $p }};
    border-radius: 14px;
    padding: 8px 12px;
    margin-bottom: 8px;
    background-color: #ffffff;
}
.carnet-dotted-row {
    border-bottom: 1px dotted {{ $p }};
    padding: 2px 2px 1.5px 2px;
    margin-bottom: 4px;
    font-size: 8.5pt;
    color: {{ $p }};
}
.carnet-grid {
    width: 100%;
    border-collapse: collapse;
    border: 1.8px solid {{ $p }};
    margin-top: 6px;
    margin-bottom: 6px;
}
.carnet-grid th {
    border: 1.2px solid {{ $p }};
    padding: 5px 6px;
    font-size: {{ $tblHeadFont }}pt;
    font-weight: 900;
    color: {{ $p }};
    text-transform: uppercase;
    letter-spacing: 0.5px;
    background-color: {{ $bg }};
}
.carnet-grid td {
    border-left: 1.2px solid {{ $p }};
    border-right: 1.2px solid {{ $p }};
    border-top: 0.8px solid {{ $p }};
    border-bottom: 0.8px solid {{ $p }};
    padding: 5px 6px;
    font-size: {{ $tblFont }}pt;
    font-weight: {{ $tblWeight }};
    color: #0f172a;
    vertical-align: middle;
}
.carnet-grid tr.carnet-empty-row td {
    height: 19px;
}
.carnet-grid tr.carnet-total-row td {
    border-top: 1.8px solid {{ $p }};
    font-weight: {{ $totStrongWeight }};
    font-size: {{ round($totFont + 1.0, 1) }}pt;
    color: {{ $p }};
    background-color: {{ $bg }};
    padding: 6px 6px;
}
.carnet-sig-label {
    font-size: {{ $sigFont }}pt;
    font-weight: {{ $sigWeight }};
    color: {{ $p }};
    text-transform: uppercase;
    text-decoration: underline;
    letter-spacing: 0.4px;
}

@if($m === 'carnet_uemoa')
    body {
        font-family: {{ $font }};
        color: {{ $p }};
    }
    h1, h2, h3, h4, h5, h6 {
        color: {{ $p }};
    }
    .doc-title-badge {
        color: {{ $p }};
        font-weight: 900;
        font-size: 13pt;
        letter-spacing: 0.6px;
    }
    .header-table {
        border: 2px solid {{ $p }};
        border-radius: 12px;
        padding: 8px 10px;
        margin-bottom: 10px;
    }
    .info-card-title {
        color: {{ $p }};
        border-bottom: 1px dotted {{ $p }};
    }
    .table-data, .data-table, .excel-table {
        border: 1.5px solid {{ $p }};
    }
    .table-data th, .data-table th, .excel-table th {
        background-color: {{ $bg }};
        color: {{ $p }};
        border: 1px solid {{ $p }};
    }
    .table-data td, .data-table td, .excel-table td {
        border: 0.8px solid {{ $p }};
        color: #0f172a;
    }
    .table-data tr:nth-child(even) td {
        background-color: #f8fbff;
    }
    .totals-table .highlight-row td,
    .totals-table .grand-total td {
        border-top: 1.8px solid {{ $p }};
        background-color: {{ $bg }};
    }
    .totals-table .highlight-row .total-label,
    .totals-table .grand-total .total-label,
    .totals-table .highlight-row .total-amount,
    .totals-table .grand-total .total-amount {
        color: {{ $p }};
    }
    .doc-footer-fixed {
        color: {{ $p }};
        border-top: 1.2px solid {{ $p }};
    }
    .signature-title {
        color: {{ $p }};
        text-decoration: underline;
    }
    .signature-line {
        border-bottom: 1px dotted {{ $p }};
    }
@elseif($m === 'corporate_bandeau')
    body {
        font-family: {{ $font }};
    }
    .header-banner {
        background-color: {{ $p }};
        color: #ffffff;
        padding: 12px 14px;
        border-radius: 6px;
        margin-bottom: 12px;
    }
    .header-banner td {
        color: #ffffff;
        vertical-align: top;
    }
    .doc-title-badge {
        color: #ffffff;
        font-size: 13pt;
        font-weight: 900;
        letter-spacing: 0.8px;
    }
    .info-card {
        border-left: 3px solid {{ $s }};
        padding: 4px 0 4px 10px;
        background-color: {{ $bg }};
    }
    .info-card-title {
        color: {{ $p }};
        border-bottom: none;
        padding-bottom: 1px;
    }
    .table-data th, .data-table th, .excel-table th {
        background-color: {{ $p }};
        color: #ffffff;
        border-top: 1px solid {{ $p }};
        border-bottom: 1px solid {{ $p }};
        padding: 7px 8px;
    }
    .table-data tr:nth-child(even) td,
    .data-table tr:nth-child(even) td {
        background-color: {{ $bg }};
    }
    .totals-table .highlight-row td,
    .totals-table .grand-total td {
        background-color: {{ $p }};
        color: #ffffff;
        border-top: none;
        padding: 6px 8px;
    }
    .totals-table .highlight-row .total-label,
    .totals-table .grand-total .total-label,
    .totals-table .highlight-row .total-amount,
    .totals-table .grand-total .total-amount {
        color: #ffffff !important;
    }
    .doc-footer-fixed {
        border-top: 2px solid {{ $p }};
        color: #475569;
    }
@elseif($m === 'minimal_swiss')
    body {
        font-family: {{ $font }};
        color: #18181b;
    }
    .swiss-top-rule {
        height: 4px;
        background-color: {{ $p }};
        margin-bottom: 12px;
    }
    .doc-title-badge {
        color: {{ $p }};
        font-size: 13pt;
        font-weight: 900;
        letter-spacing: 2px;
    }
    .info-card-title {
        color: {{ $s }};
        letter-spacing: 1.2px;
        border-bottom: 1px solid #d4d4d8;
    }
    .table-data th, .data-table th, .excel-table th {
        background-color: transparent;
        color: {{ $p }};
        border-top: none;
        border-bottom: 1.5px solid {{ $p }};
        border-left: none;
        border-right: none;
        letter-spacing: 0.9px;
    }
    .table-data td, .data-table td {
        border-bottom: 0.6px solid #e4e4e7;
    }
    .table-data tr:nth-child(even) td {
        background-color: transparent;
    }
    .totals-table .highlight-row td,
    .totals-table .grand-total td {
        border-top: 2px solid {{ $p }};
        border-bottom: 2px solid {{ $p }};
    }
    .totals-table .highlight-row .total-label,
    .totals-table .grand-total .total-label,
    .totals-table .highlight-row .total-amount,
    .totals-table .grand-total .total-amount {
        color: {{ $p }};
    }
    .doc-footer-fixed {
        border-top: 1px solid #18181b;
        color: #52525b;
    }
@elseif($m === 'industriel_grille')
    body {
        font-family: {{ $font }};
    }
    .ind-cartouche {
        width: 100%;
        border-collapse: collapse;
        border: 1.5px solid {{ $p }};
        margin-bottom: 10px;
    }
    .ind-cartouche td {
        border: 1px solid {{ $p }};
        padding: 7px 9px;
        vertical-align: middle;
    }
    .doc-title-badge {
        color: {{ $s }};
        font-size: 11.5pt;
        font-weight: 900;
        letter-spacing: 0.5px;
    }
    .info-card {
        border: 1px solid #94a3b8;
        padding: 6px 8px;
        background-color: #f8fafc;
    }
    .info-card-title {
        color: {{ $p }};
        border-bottom: 1px solid #94a3b8;
    }
    .table-data, .data-table, .excel-table {
        border: 1.2px solid {{ $p }};
    }
    .table-data th, .data-table th, .excel-table th {
        background-color: #e2e8f0;
        color: {{ $p }};
        border: 1px solid #64748b;
    }
    .table-data td, .data-table td, .excel-table td {
        border: 0.8px solid #94a3b8;
    }
    .totals-table {
        border: 1.2px solid {{ $p }};
    }
    .totals-table td {
        border: 0.7px solid #94a3b8;
        padding: 4.5px 7px;
    }
    .totals-table .highlight-row td,
    .totals-table .grand-total td {
        border: 1.5px solid {{ $p }};
        background-color: {{ $bg }};
    }
    .totals-table .highlight-row .total-label,
    .totals-table .grand-total .total-label,
    .totals-table .highlight-row .total-amount,
    .totals-table .grand-total .total-amount {
        color: {{ $p }};
    }
    .visa-box td {
        border: 1px solid #64748b;
        padding: 6px 8px;
        height: 48px;
        vertical-align: top;
        text-align: center;
        font-size: 6.5pt;
        font-weight: bold;
        color: {{ $p }};
        text-transform: uppercase;
    }
    .doc-footer-fixed {
        border-top: 1.5px solid {{ $p }};
        color: #334155;
    }
@elseif($m === 'prestige_or')
    body {
        font-family: {{ $font }};
        color: #1c1917;
    }
    h1, h2, h3, h4, h5, h6 {
        color: {{ $p }};
        font-family: {{ $font }};
    }
    .prestige-header {
        text-align: center;
        padding-bottom: 8px;
        border-bottom: 2px solid {{ $s }};
        margin-bottom: 4px;
    }
    .prestige-subrule {
        border-top: 0.8px solid {{ $p }};
        margin-bottom: 10px;
    }
    .doc-title-badge {
        color: {{ $s }};
        text-align: center;
        font-size: 13pt;
        letter-spacing: 2px;
        font-weight: 900;
    }
    .info-card-title {
        color: {{ $s }};
        border-bottom: 1px solid {{ $s }};
        letter-spacing: 1px;
    }
    .table-data th, .data-table th, .excel-table th {
        background-color: {{ $bg }};
        color: {{ $p }};
        border-top: 1.5px solid {{ $s }};
        border-bottom: 1.5px solid {{ $s }};
    }
    .table-data td, .data-table td {
        border-bottom: 0.6px solid #e7e5e4;
    }
    .totals-table .highlight-row td,
    .totals-table .grand-total td {
        border-top: 1.8px solid {{ $s }};
        border-bottom: 1.8px solid {{ $s }};
        background-color: {{ $bg }};
    }
    .totals-table .highlight-row .total-label,
    .totals-table .grand-total .total-label,
    .totals-table .highlight-row .total-amount,
    .totals-table .grand-total .total-amount {
        color: {{ $p }};
    }
    .doc-footer-fixed {
        border-top: 1.2px solid {{ $s }};
        color: #57534e;
    }
@elseif($m === 'dima_distribution')
    body {
        font-family: {{ $font }};
        color: #0f172a;
    }
    .doc-title-badge {
        color: {{ $p }};
        font-size: 11pt;
        font-weight: 900;
        letter-spacing: 0.4px;
    }
    .info-card-title {
        color: {{ $p }};
        border-bottom: 1px solid {{ $p }};
    }
    .table-data, .data-table, .excel-table {
        border: 1.2px solid {{ $p }};
    }
    .table-data th, .data-table th, .excel-table th {
        background-color: #f8fafc;
        color: {{ $p }};
        border: 1px solid {{ $p }};
        font-weight: 800;
    }
    .table-data td, .data-table td, .excel-table td {
        border-left: 1px solid {{ $p }};
        border-right: 1px solid {{ $p }};
        border-bottom: 0.6px solid #cbd5e1;
        border-top: none;
        color: #0f172a;
    }
    .table-data tr:nth-child(even) td,
    .data-table tr:nth-child(even) td {
        background-color: #ffffff;
    }
    .totals-table {
        border: 1.2px solid {{ $p }};
    }
    .totals-table td {
        border: none;
        padding: 5px 10px;
    }
    .totals-table .highlight-row td,
    .totals-table .grand-total td {
        border-top: 1px solid {{ $p }};
        background-color: #ffffff;
    }
    .totals-table .highlight-row .total-label,
    .totals-table .grand-total .total-label,
    .totals-table .highlight-row .total-amount,
    .totals-table .grand-total .total-amount {
        color: {{ $p }};
    }
    .doc-footer-fixed {
        border-top: 1px solid {{ $p }};
        color: #334155;
    }
@endif
