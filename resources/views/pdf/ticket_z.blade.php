<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Ticket Z - Clôture de Caisse</title>
    <style>
        @page { margin: 5mm 4mm; }
        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 7.5pt;
            color: #0f172a;
            line-height: 1.35;
            margin: 0;
        }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; }
        .sep { border-top: 1px dashed #64748b; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 1.5px 0; vertical-align: top; }
        .kpi { font-size: 9.5pt; font-weight: bold; }
    </style>
</head>
<body>
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
    @endphp
    <div class="center">
        <div class="bold" style="font-size: 10pt; text-transform: uppercase;">{{ $docTheme['nom'] ?? ($boutique->nom ?? 'MALCOM') }}</div>
        @if (!empty($docTheme['slogan']))
            <div style="font-size: 6pt; color: #475569;">{{ $docTheme['slogan'] }}</div>
        @endif
        @if (!empty($docTheme['adresse']))
            <div style="font-size: 6.5pt; color: #475569;">{{ $docTheme['adresse'] }}</div>
        @endif
        @if (!empty($docTheme['telephones_display']))
            <div style="font-size: 6.5pt; color: #475569;">Tél : {{ $docTheme['telephones_display'] }}</div>
        @endif
        @if (!empty($docTheme['fiscal_line']))
            <div style="font-size: 5.8pt; color: #64748b; margin-top: 1px;">{{ $docTheme['fiscal_line'] }}</div>
        @endif
        <div class="bold" style="margin-top: 4px; font-size: 8.5pt; letter-spacing: 0.6px;">TICKET Z &bull; CLÔTURE CAISSE</div>
    </div>

    <div class="sep"></div>

    <table style="font-size: 7pt;">
        <tr>
            <td>Période :</td>
            <td class="right bold">
                @if (!empty($filters['start_date']) || !empty($filters['end_date']))
                    {{ $filters['start_date'] ? \Carbon\Carbon::parse($filters['start_date'])->format('d/m/Y') : '...' }}
                    -
                    {{ $filters['end_date'] ? \Carbon\Carbon::parse($filters['end_date'])->format('d/m/Y') : '...' }}
                @elseif (!empty($filters['annee']))
                    Année {{ $filters['annee'] }}
                @else
                    Toutes périodes
                @endif
            </td>
        </tr>
        <tr>
            <td>Édité le :</td>
            <td class="right">{{ now()->format('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td>Opérateur :</td>
            <td class="right">{{ auth()->user()->name ?? 'Système' }}</td>
        </tr>
    </table>

    <div class="sep"></div>

    <table>
        <tr>
            <td>Nombre de ventes</td>
            <td class="right bold mono">{{ $summary['nombre_ventes'] }}</td>
        </tr>
        <tr>
            <td>&nbsp;&nbsp;&bull; Comptant</td>
            <td class="right mono">{{ $summary['ventes_comptant'] }}</td>
        </tr>
        <tr>
            <td>&nbsp;&nbsp;&bull; Crédit</td>
            <td class="right mono">{{ $summary['ventes_credit'] }}</td>
        </tr>
        <tr>
            <td>Articles vendus</td>
            <td class="right bold mono">{{ rtrim(rtrim(number_format($summary['articles_vendus'], 3, ',', ' '), '0'), ',') ?: '0' }}</td>
        </tr>
    </table>

    <div class="sep"></div>

    <table>
        <tr>
            <td>Total facturé</td>
            <td class="right bold mono">{{ number_format($summary['montant_facture'], 0, ',', ' ') }} F</td>
        </tr>
        @if ($summary['reste_credit'] > 0)
            <tr>
                <td>Reste crédit dû</td>
                <td class="right mono">-{{ number_format($summary['reste_credit'], 0, ',', ' ') }} F</td>
            </tr>
        @endif
        <tr>
            <td class="kpi">MONTANT ACQUIS</td>
            <td class="right kpi mono">{{ number_format($summary['montant_acquis'], 0, ',', ' ') }} F</td>
        </tr>
        @if ($isAdmin)
            <tr>
                <td>Coût d'achat</td>
                <td class="right mono">{{ number_format($summary['cout_achat'], 0, ',', ' ') }} F</td>
            </tr>
            <tr>
                <td class="bold">BÉNÉFICE NET</td>
                <td class="right bold mono">{{ number_format($summary['benefice_net'], 0, ',', ' ') }} F</td>
            </tr>
        @endif
    </table>

    @if (!empty($summary['par_moyen_paiement']))
        <div class="sep"></div>
        <div class="bold" style="font-size: 7pt; margin-bottom: 2px;">VENTILATION PAR MOYEN DE PAIEMENT</div>
        <table style="font-size: 7pt;">
            @foreach ($summary['par_moyen_paiement'] as $mode => $montant)
                <tr>
                    <td>{{ ucfirst((string) $mode) }}</td>
                    <td class="right mono bold">{{ number_format($montant, 0, ',', ' ') }} F</td>
                </tr>
            @endforeach
        </table>
    @endif

    <div class="sep"></div>
    <div class="center" style="font-size: 6.5pt; color: #64748b;">
        MalCom POS &bull; Document de synthèse interne
    </div>
</body>
</html>
