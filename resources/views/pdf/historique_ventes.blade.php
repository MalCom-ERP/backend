@extends('pdf.layouts.base')

@section('title', 'Historique & Synthèse des Ventes')

@section('fixed_footer')
    @include('pdf.partials.footer', ['extraNote' => 'Journal officiel des ventes généré le ' . now()->format('d/m/Y à H:i')])
@endsection

@section('content')
    @php
        $periodeHist = (!empty($filters['start_date']) || !empty($filters['end_date']))
            ? (($filters['start_date'] ? \Carbon\Carbon::parse($filters['start_date'])->format('d/m/Y') : '...') . ' → ' . ($filters['end_date'] ? \Carbon\Carbon::parse($filters['end_date'])->format('d/m/Y') : '...'))
            : (!empty($filters['annee']) ? 'Année ' . $filters['annee'] : 'Toutes les ventes');
    @endphp
    @include('pdf.partials.header', [
        'docTitle' => 'HISTORIQUE VENTES',
        'subtitleOverride' => 'Journal des Ventes & Synthèse de Période',
        'metaRows' => array_values(array_filter([
            ['label' => 'Période', 'value' => $periodeHist],
            !empty($filters['status']) ? ['label' => 'Statut', 'value' => strtoupper($filters['status'])] : null,
            !empty($filters['vendeur_label']) ? ['label' => 'Vendeur', 'value' => $filters['vendeur_label']] : null,
            !empty($filters['moyen_paiement']) ? ['label' => 'Paiement', 'value' => ucfirst(str_replace('_', ' ', $filters['moyen_paiement']))] : null,
            ['label' => 'Édité le', 'value' => now()->format('d/m/Y H:i')],
        ])),
    ])

    {{-- Cartes de synthèse --}}
    <table style="width: 100%; border-collapse: separate; border-spacing: 6px; margin: 10px -6px 12px -6px;">
        <tr>
            <td style="border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 10px; background: #f8fafc; width: {{ $isAdmin ? '25%' : '33.33%' }};">
                <div class="text-xs text-muted uppercase font-bold">Nombre de ventes</div>
                <div class="text-lg font-black text-dark" style="margin-top: 2px;">{{ number_format($summary['nombre_ventes'], 0, ',', ' ') }}</div>
                <div class="text-xs text-slate">{{ $summary['ventes_comptant'] }} comptant &bull; {{ $summary['ventes_credit'] }} crédit</div>
            </td>
            <td style="border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 10px; background: #f8fafc; width: {{ $isAdmin ? '25%' : '33.33%' }};">
                <div class="text-xs text-muted uppercase font-bold">Articles vendus</div>
                <div class="text-lg font-black text-dark" style="margin-top: 2px;">{{ rtrim(rtrim(number_format($summary['articles_vendus'], 3, ',', ' '), '0'), ',') ?: '0' }}</div>
                <div class="text-xs text-slate">Quantités cumulées</div>
            </td>
            <td style="border: 1px solid #a7f3d0; border-radius: 6px; padding: 8px 10px; background: #ecfdf5; width: {{ $isAdmin ? '25%' : '33.33%' }};">
                <div class="text-xs text-emerald uppercase font-bold">Montant acquis</div>
                <div class="text-lg font-black text-emerald" style="margin-top: 2px;">{{ number_format($summary['montant_acquis'], 0, ',', ' ') }} F</div>
                <div class="text-xs text-slate">Facturé {{ number_format($summary['montant_facture'], 0, ',', ' ') }} F</div>
            </td>
            @if ($isAdmin)
                <td style="border: 1px solid #c7d2fe; border-radius: 6px; padding: 8px 10px; background: #eef2ff; width: 25%;">
                    <div class="text-xs uppercase font-bold" style="color: #4338ca;">Bénéfice net</div>
                    <div class="text-lg font-black" style="margin-top: 2px; color: {{ $summary['benefice_net'] >= 0 ? '#3730a3' : '#be123c' }};">
                        {{ number_format($summary['benefice_net'], 0, ',', ' ') }} F
                    </div>
                    <div class="text-xs text-slate">Marge {{ number_format($summary['taux_marge'], 1, ',', ' ') }} %</div>
                </td>
            @endif
        </tr>
    </table>

    @if(!empty($summary['par_moyen_paiement']))
        <table style="width: 100%; border-collapse: collapse; margin: 0 0 12px 0; border: 1px solid #cbd5e1; background: #f8fafc;">
            <tr>
                <td style="padding: 6px 10px; font-size: 7.5pt; font-weight: 900; text-transform: uppercase; color: #334155; border-bottom: 1px solid #cbd5e1;" colspan="{{ max(1, count($summary['par_moyen_paiement'])) }}">
                    Répartition par moyen de paiement
                </td>
            </tr>
            <tr>
                @foreach ($summary['par_moyen_paiement'] as $modeLabel => $modeTotal)
                    <td style="padding: 6px 10px; border-right: 1px solid #e2e8f0; text-align: center;">
                        <div class="text-xs text-muted uppercase font-bold">{{ $modeLabel }}</div>
                        <div style="font-size: 9pt; font-weight: 900; color: #0f172a; margin-top: 2px;">{{ number_format((float) $modeTotal, 0, ',', ' ') }} F</div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    {{-- Tableau des ventes --}}
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 14%;">Réf / Date</th>
                <th style="width: 24%;">Client / Vendeur</th>
                <th class="text-center" style="width: 10%;">Articles</th>
                <th class="text-center" style="width: 14%;">Statut / Mode</th>
                <th class="text-right" style="width: 19%;">Facturé / Acquis</th>
                @if ($isAdmin)
                    <th class="text-right" style="width: 19%;">Bénéfice net</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($ventes as $v)
                @php
                    $isCredit = $v->type_paiement === 'credit' || $v->statut === 'credit';
                    $qteArt = (float) ($v->articles_vendus_qte ?? $v->detailVentes->sum('quantite'));
                    $acq = (float) ($v->montant_acquis ?? $v->montant_total);
                @endphp
                <tr>
                    <td>
                        <div class="font-bold text-dark">#{{ str_pad((string) $v->id, 4, '0', STR_PAD_LEFT) }}</div>
                        <div class="text-xs text-muted">{{ $v->date_vente ? \Carbon\Carbon::parse($v->date_vente)->format('d/m/Y') : '—' }}</div>
                    </td>
                    <td>
                        <div class="font-bold">{{ $v->client->nom ?? $v->client_nom ?? 'Client comptoir' }}</div>
                        <div class="text-xs text-muted">Par {{ $v->user->name ?? 'Vendeur' }}</div>
                    </td>
                    <td class="text-center font-bold">{{ rtrim(rtrim(number_format($qteArt, 3, ',', ' '), '0'), ',') ?: '0' }}</td>
                    <td class="text-center">
                        <span class="badge {{ $isCredit ? 'badge-amber' : 'badge-emerald' }}">
                            {{ $isCredit ? 'Crédit' : 'Payée' }}
                        </span>
                        <div class="text-xs text-muted" style="margin-top: 2px;">{{ ucfirst((string) ($v->moyen_paiement ?? 'espèces')) }}</div>
                    </td>
                    <td class="text-right">
                        <div class="font-bold text-dark">{{ number_format((float) $v->montant_total, 0, ',', ' ') }} F</div>
                        @if ($isCredit)
                            <div class="text-xs text-amber">Acquis : {{ number_format($acq, 0, ',', ' ') }} F</div>
                        @endif
                    </td>
                    @if ($isAdmin)
                        @php $bn = (float) ($v->benefice_net ?? 0); @endphp
                        <td class="text-right font-bold {{ $bn >= 0 ? 'text-emerald' : 'text-rose' }}">
                            {{ number_format($bn, 0, ',', ' ') }} F
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $isAdmin ? 6 : 5 }}" class="text-center text-muted" style="padding: 18px;">
                        Aucune vente enregistrée pour les critères sélectionnés.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
