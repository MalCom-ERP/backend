@extends('pdf.layouts.base')

@section('title', 'Bon d\'Enlèvement N° ' . $bon->reference)

@section('fixed_footer')
    @include('pdf.partials.footer', [
        'extraNote' => $boutique->footer_bordereau ?? "Bon officiel d'enlèvement et de sortie de marchandises • Conforme MalCom"
    ])
@endsection

@section('content')
    @php
        $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
        $activeModele = $docTheme['modele'] ?? 'default';
        $statutLabel = match($bon->statut) {
            'livre' => 'LIVRÉ / ENLEVÉ',
            'partiel' => 'ENLÈVEMENT PARTIEL',
            'annule' => 'ANNULÉ',
            default => 'EN ATTENTE DE RETRAIT',
        };
        $statutClass = match($bon->statut) {
            'livre' => 'badge-success',
            'partiel' => 'badge-warning',
            'annule' => 'badge-danger',
            default => 'badge-info',
        };
        $emetteur = $bon->boutiqueEmettrice ?: $boutique;
        $entrepot = $bon->entrepot ?: $emetteur;
        $party = \App\Support\DocumentTheme::resolvePartyVisibility($bon->client ?? null);
    @endphp

    @if($activeModele === 'carnet_uemoa')
        @php
            $carnetItems = [];
            $totQ = 0;
            foreach ($bon->details as $det) {
                $totQ += (float) $det->quantite_commandee;
                $carnetItems[] = [
                    'qty' => $det->quantite_commandee,
                    'label' => $det->produit->nom ?? 'Article',
                    'sub' => 'Dépôt : ' . ($entrepot->nom ?? ''),
                    'obs' => 'Livré: ' . $det->quantite_livree,
                ];
            }
        @endphp
        @include('pdf.partials.carnet_commercial', [
            'carnetTitle' => "BON D'ENLÈVEMENT N°",
            'carnetNumber' => $bon->reference,
            'carnetDate' => \Carbon\Carbon::parse($bon->date_emission ?? $bon->created_at)->format('d/m/Y'),
            'carnetPartyLabel' => 'Client / Porteur :',
            'carnetPartyName' => $party['visible'] ? (($party['nom'] !== 'CLIENT DE PASSAGE') ? $party['nom'] : ($bon->recepteur_nom ?: 'CLIENT / PORTEUR')) : '',
            'carnetPartyAddress' => $entrepot->adresse ?? '',
            'carnetPartyPhone' => $party['visible'] ? ($bon->recepteur_telephone ?: $party['telephone']) : '',
            'carnetItems' => $carnetItems,
            'carnetShowPrices' => false,
            'carnetTotalQty' => $totQ,
            'carnetSigLeft' => 'DÉCHARGE CLIENT / CHAUFFEUR',
            'carnetSigRight' => 'VISA MAGASINIER',
        ])
    @else
    @php
        $beMetaRows = [
            ['label' => 'Référence Bon', 'value' => $bon->reference],
            ['label' => "Date d'Émission", 'value' => \Carbon\Carbon::parse($bon->date_emission ?? $bon->created_at)->format('d/m/Y H:i')],
            ['label' => 'Statut Retrait', 'value' => '<span class="badge ' . $statutClass . '">' . $statutLabel . '</span>', 'is_html' => true],
        ];
        $bePartyLines = [];
        if ($party['visible']) {
            $bePartyLines[] = 'Porteur / Réceptionnaire : <strong>' . e($bon->recepteur_nom ?: 'Non renseigné') . '</strong>';
            $bePartyLines[] = 'Téléphone : ' . e($bon->recepteur_telephone ?: ($party['telephone'] !== '' ? $party['telephone'] : 'Non renseigné'));
        }
        if (!empty($bon->chauffeur_immatriculation)) {
            $bePartyLines[] = 'Véhicule / Plaque : <strong>' . e($bon->chauffeur_immatriculation) . '</strong>';
        }
        if ($bon->validePar) {
            $bePartyLines[] = 'Validé en dépôt par : <strong>' . e($bon->validePar->name) . '</strong> (' . \Carbon\Carbon::parse($bon->date_enlevement)->format('d/m/Y H:i') . ')';
        }
        $beDetailsRows = [
            ['label' => 'Dépôt / Entrepôt', 'value' => $entrepot->nom],
            ['label' => 'Adresse dépôt', 'value' => $entrepot->adresse ?: 'Non précisée'],
            ['label' => 'Contact dépôt', 'value' => $entrepot->telephone ?: 'Non précisé'],
            ['label' => 'Émis par', 'value' => ($bon->user->name ?? 'Caisse') . ' (' . $emetteur->nom . ')'],
        ];
    @endphp
    @include('pdf.partials.header', [
        'docTitle' => "BON D'ENLÈVEMENT",
        'docNumber' => $activeModele === 'default' ? null : $bon->reference,
        'metaRows' => $beMetaRows,
        'hideHeaderMeta' => ($activeModele === 'minimal_swiss'),
    ])

    @include('pdf.partials.parties_block', [
        'partyTitle' => $party['visible'] ? 'CLIENT & RÉCEPTIONNAIRE / CHAUFFEUR' : 'RETRAIT',
        'partyName' => $party['visible'] ? (($party['nom'] !== 'CLIENT DE PASSAGE') ? $party['nom'] : ($bon->recepteur_nom ?: 'CLIENT / PORTEUR')) : '',
        'partyLines' => $bePartyLines,
        'detailsTitle' => 'DÉPÔT / ENTREPÔT DE RETRAIT',
        'detailsRows' => $beDetailsRows,
        'docMetaRows' => $beMetaRows,
    ])

    <!-- Items Table (Quantities & Warehouse Locations - No prices shown for depot confidentiality) -->
    <table class="table-data">
        <thead>
            <tr>
                <th style="width: 6%; text-align: center;">N°</th>
                <th style="width: 14%; text-align: center;">RÉFÉRENCE</th>
                <th style="width: 38%; text-align: left;">DÉSIGNATION ARTICLE</th>
                <th style="width: 18%; text-align: left;">EMPLACEMENT DÉPÔT</th>
                <th style="width: 8%; text-align: center;">CMDÉE</th>
                <th style="width: 8%; text-align: center;">LIVRÉE</th>
                <th style="width: 8%; text-align: center;">RESTE</th>
            </tr>
        </thead>
        <tbody>
            @php
                $idx = 1;
                $totalCommandee = 0;
                $totalLivree = 0;
            @endphp
            @foreach ($bon->details as $detail)
                @php
                    $totalCommandee += $detail->quantite_commandee;
                    $totalLivree += $detail->quantite_livree;
                    $reste = max(0, $detail->quantite_commandee - $detail->quantite_livree);
                @endphp
                <tr>
                    <td style="text-align: center; color: #94a3b8; font-size: 7pt;">{{ $idx++ }}</td>
                    <td style="text-align: center; font-size: 7.5pt; color: #64748b; font-weight: 600;">
                        #{{ $detail->produit->reference ?? str_pad($detail->produit->id ?? $detail->produit_id, 4, '0', STR_PAD_LEFT) }}
                    </td>
                    <td>
                        <div style="font-weight: 700; color: #0f172a; text-transform: uppercase;">
                            {{ $detail->produit->nom ?? ('Article #' . $detail->produit_id) }}
                        </div>
                    </td>
                    <td style="font-size: 7.5pt; color: #475569; font-weight: 600;">
                        {{ $detail->emplacement ?: 'Zone standard' }}
                    </td>
                    @php
                        $qCond = (int)($detail->produit?->quantite_conditionnement ?? 1);
                        $uCond = $detail->produit?->unite_conditionnement;
                        $uBase = $detail->produit?->unite_base ?? '';
                        $nbColisCmd = ($qCond > 1 && !empty($uCond) && $detail->quantite_commandee >= $qCond) ? intdiv((int)$detail->quantite_commandee, $qCond) : 0;
                        $resteCmd = ($nbColisCmd > 0) ? ((int)$detail->quantite_commandee % $qCond) : 0;
                    @endphp
                    <td style="text-align: center; font-weight: 700; color: #0f172a;">
                        <div>{{ $detail->quantite_commandee }}@if(!empty($uBase) && $uBase !== 'Unité') <span style="font-size: 6.5pt; color: #64748b; font-weight: 600;">{{ $uBase }}</span>@endif</div>
                        @if($nbColisCmd > 0)
                            <div style="font-size: 6pt; color: #4f46e5; font-weight: 600;">
                                ({{ $nbColisCmd }} {{ $uCond }}@if($resteCmd > 0) + {{ $resteCmd }} {{ $uBase ?: 'u' }}@endif)
                            </div>
                        @endif
                    </td>
                    <td style="text-align: center; font-weight: 700; color: #059669;">
                        {{ $detail->quantite_livree }}
                    </td>
                    <td style="text-align: center; font-weight: 800; color: {{ $reste > 0 ? '#d97706' : '#059669' }};">
                        {{ $reste }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Summary, Observations & Triple Signatures -->
    <div class="doc-closing-block">
    <table style="width: 100%; border-collapse: collapse; margin-top: 6px;">
        <tr>
            <td style="width: 55%; vertical-align: top; padding-right: 15px;">
                <div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px;">
                    <div style="font-size: 6.5pt; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 3px;">
                        OBSERVATIONS &amp; INSTRUCTIONS MAGASINIER
                    </div>
                    <div style="font-size: 7pt; color: #475569; line-height: 1.4;">
                        {{ $bon->motif_ou_note ?: 'Présentez ce bon au chef de dépôt pour contrôler et décharger les quantités avant chargement.' }}
                    </div>
                </div>
            </td>
            <td style="width: 45%; vertical-align: top;">
                <table class="totals-table">
                    <tr>
                        <td class="total-label">TOTAL UNITÉS À ENLEVER</td>
                        <td class="total-amount">{{ $totalCommandee }}</td>
                    </tr>
                    <tr>
                        <td class="total-label">DÉJÀ LIVRÉES / SORTIES</td>
                        <td class="total-amount" style="color: #059669;">{{ $totalLivree }}</td>
                    </tr>
                    <tr class="highlight-row">
                        <td class="total-label" style="font-weight: 900;">RESTE À ENLEVER</td>
                        <td class="total-amount" style="font-size: 10pt;">
                            {{ max(0, $totalCommandee - $totalLivree) }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    @include('pdf.partials.amount_and_signatures', [
        'amountWords' => null,
        'threeVisas' => ['Visa Caisse / Émetteur', 'Visa Magasinier / Chef Dépôt', 'Décharge Client / Chauffeur'],
    ])
    </div>
    @endif
@endsection
