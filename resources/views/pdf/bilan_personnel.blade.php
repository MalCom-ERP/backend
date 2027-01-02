@extends('pdf.layouts.base')

@section('title', 'Bilan des Ventes & Paie du Personnel')
@section('orientation', 'landscape')
@section('page_margin', '9mm 11mm 23mm 11mm')

@section('fixed_footer')
    @include('pdf.partials.footer', [
        'extraNote' => 'Bilan de performance & estimation de rémunération du personnel généré le ' . now()->format('d/m/Y à H:i')
    ])
@endsection

@section('content')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $p = $docTheme['primary'] ?? '#0f172a';
        $s = $docTheme['secondary'] ?? '#4f46e5';
        $bg = $docTheme['accent_bg'] ?? '#f8fafc';
        $devise = trim((string) ($boutique?->devise ?: 'FCFA'));
        $periodLabel = (!empty($period['start_date']) || !empty($period['end_date']))
            ? (($period['start_date'] ? \Carbon\Carbon::parse($period['start_date'])->format('d/m/Y') : '...') . ' → ' . ($period['end_date'] ? \Carbon\Carbon::parse($period['end_date'])->format('d/m/Y') : '...'))
            : 'Toutes les dates';
        $fmtQty = function ($val) {
            $n = (float) $val;
            return abs($n - round($n)) < 0.0001
                ? (string) ((int) round($n))
                : rtrim(rtrim(number_format($n, 3, ',', ' '), '0'), ',');
        };
    @endphp

    @include('pdf.partials.header', [
        'docTitle' => 'BILAN PERSONNEL & PAIE',
        'subtitleOverride' => 'Performances des vendeurs, livraisons et estimation des commissions',
        'metaRows' => array_values(array_filter([
            ['label' => 'Période', 'value' => $periodLabel],
            !empty($selected_personnel) ? ['label' => 'Membre', 'value' => $selected_personnel->nom] : null,
            ['label' => 'Édité le', 'value' => now()->format('d/m/Y H:i')],
        ])),
    ])

    {{-- Cartes de synthèse --}}
    <table style="width: 100%; border-collapse: separate; border-spacing: 6px; margin: 8px -6px 10px -6px;">
        <tr>
            <td style="width: 25%; border: 1px solid #cbd5e1; border-radius: 5px; padding: 7px 10px; background: {{ $bg }};">
                <div class="text-xs uppercase font-bold text-muted">Total ventes (Suivi + Caisse)</div>
                <div class="text-lg font-black" style="color: {{ $p }}; margin-top: 2px;">{{ number_format($synthese['total_ventes'] ?? 0, 0, ',', ' ') }}</div>
                <div class="text-xs text-slate">Suivi : {{ $synthese['total_ventes_suivi'] ?? 0 }} · Caisse : {{ $synthese['total_ventes_pos'] ?? 0 }}</div>
            </td>
            <td style="width: 25%; border: 1px solid #cbd5e1; border-radius: 5px; padding: 7px 10px; background: #f8fafc;">
                <div class="text-xs uppercase font-bold text-muted">Articles nets vendus</div>
                <div class="text-lg font-black text-dark" style="margin-top: 2px;">{{ $fmtQty($synthese['total_articles'] ?? 0) }}</div>
                <div class="text-xs text-slate">Annulations : {{ $fmtQty($synthese['total_annulations'] ?? 0) }} · Livraisons : {{ $synthese['total_livraisons'] ?? 0 }}</div>
            </td>
            <td style="width: 25%; border: 1px solid #a7f3d0; border-radius: 5px; padding: 7px 10px; background: #ecfdf5;">
                <div class="text-xs uppercase font-bold text-emerald">Chiffre d'affaires cumulé</div>
                <div class="text-lg font-black text-emerald" style="margin-top: 2px;">{{ number_format($synthese['total_montant'] ?? 0, 0, ',', ' ') }} {{ $devise }}</div>
                <div class="text-xs text-slate">Suivi {{ number_format($synthese['total_montant_suivi'] ?? 0, 0, ',', ' ') }} · Caisse {{ number_format($synthese['total_montant_pos'] ?? 0, 0, ',', ' ') }}</div>
            </td>
            @if(!empty($synthese['can_see_profit']))
                @php $bnGlobal = (float) ($synthese['total_benefice_net'] ?? 0); @endphp
                <td style="width: 25%; border: 1px solid {{ $bnGlobal >= 0 ? '#c7d2fe' : '#fecdd3' }}; border-radius: 5px; padding: 7px 10px; background: {{ $bnGlobal >= 0 ? '#eef2ff' : '#fff1f2' }};">
                    <div class="text-xs uppercase font-bold" style="color: {{ $bnGlobal >= 0 ? $s : '#be123c' }};">Bénéfice net</div>
                    <div class="text-lg font-black" style="color: {{ $bnGlobal >= 0 ? $s : '#be123c' }}; margin-top: 2px;">{{ number_format($bnGlobal, 0, ',', ' ') }} {{ $devise }}</div>
                    <div class="text-xs text-slate">Coût {{ number_format($synthese['total_cout_achat'] ?? 0, 0, ',', ' ') }} · Marge {{ number_format($synthese['taux_marge'] ?? 0, 1, ',', ' ') }} %</div>
                </td>
            @else
                <td style="width: 25%; border: 1px solid #c7d2fe; border-radius: 5px; padding: 7px 10px; background: #eef2ff;">
                    <div class="text-xs uppercase font-bold" style="color: {{ $s }};">Total à payer estimé</div>
                    <div class="text-lg font-black" style="color: {{ $s }}; margin-top: 2px;">{{ number_format($synthese['total_a_payer'] ?? 0, 0, ',', ' ') }} {{ $devise }}</div>
                    <div class="text-xs text-slate">Comm. {{ number_format($synthese['total_commissions'] ?? 0, 0, ',', ' ') }} · Base {{ number_format($synthese['total_salaires_base'] ?? 0, 0, ',', ' ') }}</div>
                </td>
            @endif
        </tr>
    </table>

    {{-- Tableau synthétique par membre du personnel --}}
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 17%;">Nom / Fonction</th>
                <th class="text-center" style="width: 8%;">Lignes Suivi</th>
                <th class="text-center" style="width: 8%;">Ventes Caisse</th>
                <th class="text-center" style="width: 9%;">Articles Nets</th>
                <th class="text-center" style="width: 8%;">Livraisons</th>
                <th class="text-right" style="width: 13%;">CA Suivi</th>
                <th class="text-right" style="width: 12%;">CA Total ({{ $devise }})</th>
                @if(!empty($synthese['can_see_profit']))
                    <th class="text-right" style="width: 12%;">Bénéfice Net</th>
                @endif
                <th class="text-center" style="width: 6%;">Comm. %</th>
                <th class="text-right" style="width: {{ !empty($synthese['can_see_profit']) ? '12%' : '17%' }};">À payer estimé</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows ?? [] as $r)
                <tr>
                    <td>
                        <div class="font-bold text-dark">{{ $r['nom'] }}</div>
                        <div class="text-xs text-muted">{{ $r['fonction_label'] }}@if(!empty($r['telephone'])) · {{ $r['telephone'] }}@endif</div>
                    </td>
                    <td class="text-center">
                        {{ $r['nb_ventes_suivi'] }}
                        @if(($r['articles_annules_suivi'] ?? 0) > 0)
                            <div class="text-xs" style="color: #be123c;">-{{ $fmtQty($r['articles_annules_suivi']) }} ann.</div>
                        @endif
                    </td>
                    <td class="text-center">
                        {{ $r['nb_ventes_pos'] }}
                        @if(($r['articles_annules_pos'] ?? 0) > 0)
                            <div class="text-xs" style="color: #be123c;">-{{ $fmtQty($r['articles_annules_pos']) }} ann.</div>
                        @endif
                    </td>
                    <td class="text-center font-bold">{{ $fmtQty($r['total_articles']) }}</td>
                    <td class="text-center">{{ $r['nb_livraisons'] }}</td>
                    <td class="text-right">{{ number_format($r['montant_suivi'], 0, ',', ' ') }}</td>
                    <td class="text-right font-bold text-dark">{{ number_format($r['total_montant'], 0, ',', ' ') }}</td>
                    @if(!empty($synthese['can_see_profit']))
                        @php $bnRow = (float) ($r['benefice_net'] ?? 0); @endphp
                        <td class="text-right font-bold" style="color: {{ $bnRow >= 0 ? '#047857' : '#be123c' }};">{{ number_format($bnRow, 0, ',', ' ') }}</td>
                    @endif
                    <td class="text-center">{{ number_format($r['taux_commission'], 1, ',', ' ') }}%</td>
                    <td class="text-right font-bold" style="color: {{ $s }};">{{ number_format($r['total_a_payer'], 0, ',', ' ') }} {{ $devise }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ !empty($synthese['can_see_profit']) ? 10 : 9 }}" class="text-center text-muted" style="padding: 16px;">Aucun membre du personnel trouvé pour cette période.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- Détail nominatif des articles si un vendeur précis est sélectionné --}}
    @if(!empty($selected_personnel) && !empty($details))
        <div style="margin-top: 14px;">
            <div style="font-size: 8.5pt; font-weight: 900; text-transform: uppercase; color: {{ $p }}; margin-bottom: 5px;">
                Détail des articles vendus par {{ $selected_personnel->nom }} ({{ count($details) }} ligne(s))
            </div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 10%;">Date</th>
                        <th style="width: 9%;">Source</th>
                        <th style="width: 12%;">Référence</th>
                        <th style="width: 28%;">Libellé</th>
                        <th class="text-center" style="width: 7%;">Qté</th>
                        <th class="text-center" style="width: 7%;">Annul.</th>
                        <th class="text-right" style="width: 12%;">P.U. ({{ $devise }})</th>
                        <th class="text-right" style="width: 15%;">Montant ({{ $devise }})</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($details as $d)
                        <tr>
                            <td>{{ $d['date'] ? \Carbon\Carbon::parse($d['date'])->format('d/m/Y') : '—' }}</td>
                            <td>{{ $d['source'] }}</td>
                            <td style="font-family: 'DejaVu Sans Mono', monospace; font-size: 7pt;">{{ $d['reference'] }}</td>
                            <td class="font-bold">{{ $d['libelle'] }}</td>
                            <td class="text-center">{{ $fmtQty($d['quantite']) }}</td>
                            <td class="text-center">{{ (float) $d['annulation'] > 0 ? $fmtQty($d['annulation']) : '—' }}</td>
                            <td class="text-right">{{ number_format($d['prix_unitaire'], 0, ',', ' ') }}</td>
                            <td class="text-right font-bold">{{ number_format($d['montant'], 0, ',', ' ') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Marchandises confiées pour livraison si un livreur / vendeur-livreur est sélectionné --}}
    @if(!empty($selected_personnel) && !empty($livraisons_details))
        @php
            $livTotQte = array_sum(array_map(fn ($x) => (float) ($x['quantite'] ?? 0), $livraisons_details));
            $livTotAnnul = array_sum(array_map(fn ($x) => (float) ($x['annulation'] ?? 0), $livraisons_details));
            $livTotNet = array_sum(array_map(fn ($x) => (float) ($x['quantite_nette'] ?? 0), $livraisons_details));
            $livTotMontant = array_sum(array_map(fn ($x) => (float) ($x['montant'] ?? 0), $livraisons_details));
        @endphp
        <div style="margin-top: 14px;">
            <div style="font-size: 8.5pt; font-weight: 900; text-transform: uppercase; color: {{ $s }}; margin-bottom: 5px;">
                Marchandises confiées pour livraison à {{ $selected_personnel->nom }} ({{ count($livraisons_details) }} ligne(s))
            </div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 9%;">Date</th>
                        <th style="width: 8%;">Source</th>
                        <th style="width: 11%;">Référence</th>
                        <th style="width: 24%;">Marchandise / Libellé</th>
                        <th class="text-center" style="width: 7%;">Qté</th>
                        <th class="text-center" style="width: 7%;">Annul.</th>
                        <th class="text-right" style="width: 10%;">P.U. ({{ $devise }})</th>
                        <th class="text-right" style="width: 12%;">Montant ({{ $devise }})</th>
                        <th style="width: 12%;">Vendeur</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($livraisons_details as $ld)
                        <tr>
                            <td>{{ !empty($ld['date']) ? \Carbon\Carbon::parse($ld['date'])->format('d/m/Y') : '—' }}</td>
                            <td>{{ $ld['source'] ?? 'Suivi' }}</td>
                            <td style="font-family: 'DejaVu Sans Mono', monospace; font-size: 7pt;">{{ $ld['reference'] ?? '—' }}</td>
                            <td class="font-bold">{{ $ld['libelle'] ?? '—' }}</td>
                            <td class="text-center">{{ $fmtQty($ld['quantite'] ?? 0) }}</td>
                            <td class="text-center">{{ (float) ($ld['annulation'] ?? 0) > 0 ? $fmtQty($ld['annulation']) : '—' }}</td>
                            <td class="text-right">{{ number_format($ld['prix_unitaire'] ?? 0, 0, ',', ' ') }}</td>
                            <td class="text-right font-bold">{{ number_format($ld['montant'] ?? 0, 0, ',', ' ') }}</td>
                            <td>{{ $ld['vendeur_nom'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr style="background: #f1f5f9; font-weight: 900;">
                        <td colspan="4" class="text-right uppercase" style="font-size: 7.5pt;">Total marchandises confiées (Net : {{ $fmtQty($livTotNet) }} art.)</td>
                        <td class="text-center">{{ $fmtQty($livTotQte) }}</td>
                        <td class="text-center" style="color: #be123c;">{{ $livTotAnnul > 0 ? $fmtQty($livTotAnnul) : '—' }}</td>
                        <td class="text-right">—</td>
                        <td class="text-right" style="color: {{ $p }};">{{ number_format($livTotMontant, 0, ',', ' ') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
@endsection
