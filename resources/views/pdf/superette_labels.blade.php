<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Étiquettes Superette — {{ $boutique->nom }}</title>
  <style>
    @page {
      margin: 8mm;
      size: A4 portrait;
    }
    * {
      box-sizing: border-box;
    }
    body {
      font-family: DejaVu Sans, Arial, sans-serif;
      font-size: 9pt;
      color: #172033;
      margin: 0;
      padding: 0;
    }
    .sheet-meta {
      font-size: 7pt;
      color: #64748B;
      border-bottom: 0.5pt solid #CBD5E1;
      padding-bottom: 3pt;
      margin-bottom: 6pt;
    }
    table.grid {
      width: 100%;
      border-collapse: separate;
      border-spacing: 5pt;
      table-layout: fixed;
    }
    table.grid tr {
      page-break-inside: avoid;
    }
    td.cell {
      border: 0.75pt dashed #CBD5E1;
      border-radius: 4pt;
      vertical-align: top;
      background: #FFFFFF;
      padding: 5pt;
      page-break-inside: avoid;
    }
    td.cell-empty {
      border: none;
      background: transparent;
    }
    td.cell-promo {
      border: 1.2pt solid #16A36A;
      padding: 8pt;
    }
    .promo-banner {
      background: #16A36A;
      color: #FFFFFF;
      font-size: 7.5pt;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.5pt;
      padding: 2pt 5pt;
      margin: -8pt -8pt 5pt -8pt;
      border-radius: 3pt 3pt 0 0;
    }
    .rayon-tag {
      font-size: 6pt;
      font-weight: 700;
      text-transform: uppercase;
      color: #087A4B;
      letter-spacing: 0.3pt;
      margin-bottom: 2pt;
    }
    .prod-name {
      font-weight: 700;
      line-height: 1.15;
      color: #172033;
      overflow: hidden;
    }
    .fmt-petite_rayon .prod-name { font-size: 7.2pt; min-height: 18pt; }
    .fmt-produit .prod-name { font-size: 7.2pt; min-height: 18pt; }
    .fmt-standard .prod-name { font-size: 8.5pt; min-height: 22pt; }
    .fmt-promo .prod-name { font-size: 11pt; min-height: 28pt; }

    .prod-meta {
      font-size: 6pt;
      color: #64748B;
      margin-top: 1pt;
    }
    .price-row {
      margin-top: 3pt;
      margin-bottom: 3pt;
    }
    .price-main {
      font-weight: 800;
      color: #087A4B;
    }
    .fmt-petite_rayon .price-main { font-size: 11.5pt; }
    .fmt-produit .price-main { font-size: 9.5pt; }
    .fmt-standard .price-main { font-size: 12pt; }
    .fmt-promo .price-main { font-size: 17pt; color: #DC2626; }

    .price-old {
      font-size: 9pt;
      color: #64748B;
      text-decoration: line-through;
      margin-right: 6pt;
    }
    .devise {
      font-size: 6.5pt;
      font-weight: 700;
      color: #475569;
    }
    .bc-wrap {
      text-align: center;
      margin-top: 2pt;
    }
    .bc-wrap img {
      max-width: 100%;
      height: auto;
    }
    .internal-tag {
      font-size: 5.2pt;
      font-weight: 700;
      color: #B45309;
      text-transform: uppercase;
      letter-spacing: 0.4pt;
      text-align: center;
      margin-top: 1pt;
    }
  </style>
</head>
<body class="fmt-{{ $format }}">
  <div class="sheet-meta">
    <strong>{{ $boutique->nom }}</strong> — Planche d'étiquettes ({{ str_replace('_', ' ', $format) }}) · {{ $totalLabels }} étiquette(s) · Généré le {{ $generatedAt }}
  </div>

  <table class="grid">
    @foreach ($rows as $row)
      <tr>
        @foreach ($row as $label)
          <td class="cell {{ $format === 'promo' ? 'cell-promo' : '' }}" style="width: {{ round(100 / $cols, 2) }}%;">
            @if ($format === 'promo')
              <div class="promo-banner">OFFRE PROMOTIONNELLE · {{ $boutique->nom }}</div>
            @endif

            @if (($format === 'petite_rayon' || $format === 'standard' || $format === 'promo') && !empty($label['rayon']))
              <div class="rayon-tag">{{ $label['rayon'] }}</div>
            @endif

            <div class="prod-name">{{ $label['nom'] }}</div>

            @if ($format === 'standard' || $format === 'promo')
              <div class="prod-meta">
                @if (!empty($label['reference'])) Réf. {{ $label['reference'] }} @endif
                @if (!empty($label['libelle'])) · {{ $label['libelle'] }} @endif
              </div>
            @elseif (!empty($label['libelle']))
              <div class="prod-meta">{{ $label['libelle'] }}</div>
            @endif

            <div class="price-row">
              @if ($format === 'promo' && $label['prix_promo'] !== null && $label['prix_promo'] < $label['prix'])
                <span class="price-old">{{ number_format($label['prix'], 0, ',', ' ') }} {{ $label['devise'] }}</span>
                <span class="price-main">{{ number_format($label['prix_promo'], 0, ',', ' ') }}</span>
                <span class="devise">{{ $label['devise'] }}</span>
              @else
                <span class="price-main">{{ number_format($label['prix'], 0, ',', ' ') }}</span>
                <span class="devise">{{ $label['devise'] }}</span>
              @endif
            </div>

            @if (!empty($label['svg_uri']))
              <div class="bc-wrap">
                <img src="{{ $label['svg_uri'] }}" alt="{{ $label['code'] }}">
              </div>
            @endif

            @if (!empty($label['is_internal']))
              <div class="internal-tag">CODE INTERNE</div>
            @endif
          </td>
        @endforeach

        @for ($pad = count($row); $pad < $cols; $pad++)
          <td class="cell-empty" style="width: {{ round(100 / $cols, 2) }}%;"></td>
        @endfor
      </tr>
    @endforeach
  </table>
</body>
</html>
