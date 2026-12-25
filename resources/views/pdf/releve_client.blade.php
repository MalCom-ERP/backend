@extends('pdf.layouts.base')

@section('title', 'Relevé Client — ' . ($client->nom ?? 'Client'))

@section('fixed_footer')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $notesFooter = !empty($docTheme['footer_facture'])
            ? $docTheme['footer_facture']
            : 'Relevé de compte & historique des transactions client • Généré par MalCom';
    @endphp
    @include('pdf.partials.footer', [
        'extraNote' => $notesFooter
    ])
@endsection

@section('content')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $activeModele = $docTheme['modele'] ?? 'default';
        $isDima = ($activeModele === 'dima_distribution');
        $p = $docTheme['primary'] ?? '#0f172a';
        $s = $docTheme['secondary'] ?? '#4f46e5';
        $devise = $docTheme['devise'] ?? ($boutique->devise ?? 'FCFA');
        $desigWeight = !empty($docTheme['designation_en_gras']) ? '700' : '400';
        $tblWeight = !empty($docTheme['tableau_en_gras']) ? '700' : '400';
        $periodeTxt = 'Toutes les périodes';
        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $periodeTxt = 'Du ' . \Carbon\Carbon::parse($filters['start_date'])->format('d/m/Y')
                . ' au ' . \Carbon\Carbon::parse($filters['end_date'])->format('d/m/Y');
        } elseif (!empty($filters['start_date'])) {
            $periodeTxt = 'À partir du ' . \Carbon\Carbon::parse($filters['start_date'])->format('d/m/Y');
        } elseif (!empty($filters['end_date'])) {
            $periodeTxt = "Jusqu'au " . \Carbon\Carbon::parse($filters['end_date'])->format('d/m/Y');
        }

        $party = \App\Support\DocumentTheme::resolvePartyVisibility($client ?? null);
        $metaRows = [
            ['label' => 'Période', 'value' => $periodeTxt],
            ['label' => "Date d'édition", 'value' => now()->format('d/m/Y H:i')],
            ['label' => 'Transactions', 'value' => count($ventes) . ' vente(s) / ' . count($paiements) . ' règlement(s)'],
        ];
        $partyLines = [];
        if ($party['visible']) {
            if ($party['telephone'] !== '') $partyLines[] = 'Tél. : <strong>' . e($party['telephone']) . '</strong>';
            if ($party['adresse'] !== '') $partyLines[] = 'Adresse : ' . e($party['adresse']);
            if (!empty($client->email)) $partyLines[] = 'Email : ' . e($client->email);
            if ($party['nif'] !== '') $partyLines[] = 'NIF : ' . e($party['nif']);
            if ($party['rccm'] !== '') $partyLines[] = 'RCCM : ' . e($party['rccm']);
        }
    @endphp

    @include('pdf.partials.header', [
        'docTitle' => $isDima ? 'RELEVÉ CLIENT N°' : 'RELEVÉ DE COMPTE CLIENT',
        'docNumber' => 'REL-' . str_pad((string) $client->id, 4, '0', STR_PAD_LEFT),
        'docDateRaw' => now(),
        'headerClientBox' => $isDima ? $party : null,
        'metaRows' => $metaRows,
        'heroAmountLabel' => 'SOLDE DÛ PÉRIODE',
        'heroAmount' => number_format((float) $totalDette, 0, ',', ' ') . ' ' . $devise,
    ])

    @include('pdf.partials.parties_block', [
        'skipPartyCard' => $isDima,
        'partyTitle' => $party['visible'] ? 'DOSSIER CLIENT' : 'DESTINATAIRE',
        'partyName' => $party['nom'],
        'partyLines' => $partyLines,
        'detailsTitle' => 'SYNTHÈSE DE LA PÉRIODE',
        'detailsRows' => [
            ['label' => 'Période filtrée', 'value' => $periodeTxt],
            ['label' => 'Total Achats', 'value' => number_format((float) $totalAchats, 0, ',', ' ') . ' ' . $devise],
            ['label' => 'Règlements Crédit', 'value' => number_format((float) $totalReglements, 0, ',', ' ') . ' ' . $devise, 'color' => '#047857'],
            ['label' => 'Reste Dû (Total)', 'value' => number_format((float) $totalDette, 0, ',', ' ') . ' ' . $devise, 'color' => $totalDette > 0 ? '#dc2626' : '#047857'],
        ],
        'docMetaRows' => $metaRows,
    ])

    <div style="font-size: 8pt; font-weight: 800; color: {{ $p }}; text-transform: uppercase; margin: 10px 0 4px;">
        1. Historique des Factures, Ventes &amp; Pro-formas ({{ count($ventes) }})
    </div>
    <table class="table-data" style="margin-bottom: 12px;">
        <thead>
            <tr>
                <th style="width: 14%; text-align: left;">DATE</th>
                <th style="width: 14%; text-align: center;">RÉFÉRENCE</th>
                <th style="width: 30%; text-align: left;">ARTICLES</th>
                <th style="width: 10%; text-align: center;">TYPE</th>
                <th style="width: 16%; text-align: right;">MONTANT ({{ $devise }})</th>
                <th style="width: 16%; text-align: right;">RESTE DÛ</th>
            </tr>
        </thead>
        <tbody>
            @forelse($ventes as $v)
                @php
                    $itemsLabel = $v->detailVentes->map(fn ($d) => ($d->designation ?: ($d->produit?->nom ?? 'Article')) . ' (x' . $d->quantite . ')')->take(3)->implode(', ');
                    if ($v->detailVentes->count() > 3) $itemsLabel .= '...';
                @endphp
                <tr>
                    <td style="font-weight: {{ $tblWeight }};">{{ \Carbon\Carbon::parse($v->date_vente)->format('d/m/Y') }}</td>
                    <td style="text-align: center; font-family: 'DejaVu Sans Mono', monospace; font-weight: {{ $tblWeight }};">
                        {{ $v->statut === 'proforma' ? 'PRO-' : 'FAC-' }}{{ str_pad((string) $v->id, 5, '0', STR_PAD_LEFT) }}
                    </td>
                    <td style="color: #334155; font-weight: {{ $desigWeight }};">{{ $itemsLabel ?: '—' }}</td>
                    <td style="text-align: center; text-transform: uppercase; font-weight: {{ $desigWeight }};">
                        {{ $v->statut === 'proforma' ? 'Pro-forma' : ($v->type_paiement === 'credit' ? 'Crédit' : 'Comptant') }}
                    </td>
                    <td style="text-align: right; font-weight: {{ $tblWeight }};">{{ number_format((float) $v->montant_total, 0, ',', ' ') }}</td>
                    <td style="text-align: right; font-weight: 700; color: {{ ($v->montant_restant ?? 0) > 0 ? '#dc2626' : '#047857' }};">
                        {{ number_format((float) ($v->montant_restant ?? 0), 0, ',', ' ') }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" style="text-align: center; color: #64748b; padding: 12px;">Aucune transaction sur cette période.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div style="font-size: 8pt; font-weight: 800; color: {{ $p }}; text-transform: uppercase; margin: 10px 0 4px;">
        2. Règlements de Crédit Enregistrés ({{ count($paiements) }})
    </div>
    <table class="table-data" style="margin-bottom: 12px;">
        <thead>
            <tr>
                <th style="width: 18%; text-align: left;">DATE</th>
                <th style="width: 18%; text-align: center;">FACTURE LIÉE</th>
                <th style="width: 18%; text-align: center;">MODE</th>
                <th style="width: 26%; text-align: left;">NOTES</th>
                <th style="width: 20%; text-align: right;">MONTANT ({{ $devise }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($paiements as $pay)
                <tr>
                    <td style="font-weight: {{ $tblWeight }};">{{ \Carbon\Carbon::parse($pay->date_paiement)->format('d/m/Y') }}</td>
                    <td style="text-align: center; font-family: 'DejaVu Sans Mono', monospace; font-weight: {{ $tblWeight }};">FAC-{{ str_pad((string) $pay->vente_id, 5, '0', STR_PAD_LEFT) }}</td>
                    <td style="text-align: center; font-weight: {{ $desigWeight }};">{{ strtoupper((string) ($pay->mode_paiement ?: 'ESPECES')) }}</td>
                    <td style="color: #475569; font-weight: {{ $tblWeight }};">{{ $pay->notes ?: '—' }}</td>
                    <td style="text-align: right; font-weight: 700; color: #047857;">{{ number_format((float) $pay->montant, 0, ',', ' ') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" style="text-align: center; color: #64748b; padding: 12px;">Aucun règlement de crédit sur cette période.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @include('pdf.partials.amount_and_signatures', [
        'amountWords' => null,
        'sigClientLabel' => $docTheme['libelle_signature_client'] ?? 'Signature Client',
        'sigBoutiqueLabel' => $docTheme['libelle_signature_boutique'] ?? 'Pour la Boutique',
    ])
@endsection
