@php
    $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
    $p = $docTheme['primary'] ?? '#111827';
    $s = $docTheme['secondary'] ?? '#1e40af';
    $devise = $docTheme['devise'] ?? ($boutique->devise ?? 'FCFA');

    $docTitle = $docTitle ?? 'FACTURE N°';
    $docNumber = $docNumber ?? '';
    $docDateCarbon = isset($docDateRaw) ? \Carbon\Carbon::parse($docDateRaw) : now();
    $dateLongFr = $docDateCarbon->locale('fr')->translatedFormat('l d F Y');

    $party = \App\Support\DocumentTheme::resolvePartyVisibility($client ?? null);
    $items = $items ?? [];
    $totalMontant = (float) ($totalMontant ?? 0);
    $subTotal = (float) ($subTotal ?? $totalMontant);
    $remise = (float) ($remise ?? 0);
    $totalPaid = $totalPaid ?? null;
    $totalRestant = $totalRestant ?? null;
    $totalLabel = $totalLabel ?? 'TOTAL HT';
    $notesText = trim((string) ($notesText ?? ($docTheme['conditions_vente'] ?? ($boutique->footer_facture ?? ''))));
    $legalMention = trim((string) ($legalMention ?? ''));
    $isMultiPageTable = count($items) >= 10;
    $minFillerRows = !$isMultiPageTable ? max(0, 10 - count($items)) : 0;
    $fillerHeight = $minFillerRows > 0 ? ($minFillerRows * 22) : 0;
    $sigHeight = (strtoupper((string) ($paperSize ?? 'A4')) === 'A5') ? '38px' : '52px';
    $sigLeftLabel = $docTheme['libelle_signature_client'] ?? 'POUR ACQUIT';
    $sigRightLabel = $docTheme['libelle_signature_boutique'] ?? 'LE FOURNISSEUR';
    $genFont = (float) ($docTheme['taille_police_generale'] ?? 8.5);
    $enteteFont = (float) ($docTheme['taille_police_entete'] ?? 8.0);
    $enteteTitleFont = round($enteteFont * 1.45, 1);
    $enteteWeight = !empty($docTheme['entete_en_gras']) ? '700' : '400';
    $enteteTitleWeight = !empty($docTheme['entete_en_gras']) ? '900' : '600';
    $clientFont = (float) ($docTheme['taille_police_client'] ?? 8.0);
    $clientNameFont = round($clientFont * 1.2, 1);
    $clientWeight = !empty($docTheme['client_en_gras']) ? '700' : '400';
    $clientNameWeight = !empty($docTheme['client_en_gras']) ? '900' : '400';
    $tblFont = (float) ($docTheme['taille_police_tableau'] ?? 8.0);
    $tblHeadFont = round(max(6.0, $tblFont - 0.6), 1);
    $tblWeight = !empty($docTheme['tableau_en_gras']) ? '700' : '400';
    $desigWeight = !empty($docTheme['designation_en_gras']) ? '700' : '400';
    $totFont = (float) ($docTheme['taille_police_totaux'] ?? 8.5);
    $totWeight = !empty($docTheme['totaux_en_gras']) ? '700' : '400';
    $totStrongWeight = !empty($docTheme['totaux_en_gras']) ? '900' : '400';
    $sigFont = (float) ($docTheme['taille_police_signatures'] ?? 7.5);
    $sigWeight = !empty($docTheme['signatures_en_gras']) ? '700' : '400';
    $creditPayments = $creditPayments ?? null;
@endphp

{{-- 1. En-tête : Identité boutique à gauche / Cadre Client encadré à droite --}}
<table style="width: 100%; border-collapse: collapse; margin-bottom: 10px;">
    <tr>
        <td style="width: 50%; vertical-align: top; padding-right: 18px;">
            <div style="margin-bottom: 6px;">
                @if(!empty($docTheme['logo']))
                    <div style="display: inline-block; border: 1.5px solid {{ $p }}; padding: 4px 6px;">
                        <img src="{{ $docTheme['logo'] }}" style="max-height: 48px; max-width: 120px; object-fit: contain; display: block;">
                    </div>
                @else
                    <div style="display: inline-block; border: 2px solid {{ $p }}; padding: 6px 12px; font-size: 16pt; font-weight: 900; color: {{ $p }}; letter-spacing: 1px;">
                        {{ $docTheme['sigle'] ?? 'MB' }}
                    </div>
                @endif
            </div>
            <div style="font-size: {{ $enteteTitleFont }}pt; font-weight: {{ $enteteTitleWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px;">
                {{ $docTheme['nom'] ?? ($boutique->nom ?? 'MA BOUTIQUE') }}
            </div>
            <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: #1e293b; line-height: 1.45;">
                @if(!empty($docTheme['adresse']))
                    <div>{{ $docTheme['adresse'] }}</div>
                @endif
                @if(!empty($docTheme['complement_adresse']))
                    <div>{{ $docTheme['complement_adresse'] }}</div>
                @endif
                @if(!empty($docTheme['ville_pays']))
                    <div>{{ $docTheme['ville_pays'] }}</div>
                @endif
                @if(!empty($docTheme['telephones_display']))
                    <div>Tél : {{ $docTheme['telephones_display'] }}</div>
                @endif
                @if(!empty($docTheme['email']))
                    <div>Email : {{ $docTheme['email'] }}</div>
                @endif
                @if(!empty($docTheme['rccm']))
                    <div>RCCM : {{ $docTheme['rccm'] }}</div>
                @endif
                @if(!empty($docTheme['nif']))
                    <div>NIF : {{ $docTheme['nif'] }}</div>
                @endif
            </div>
            @if(!empty($docTheme['slogan']) || $legalMention !== '')
                <div style="font-size: 6.5pt; color: #475569; margin-top: 8px; line-height: 1.35;">
                    @if(!empty($docTheme['slogan'])) <div>{{ $docTheme['slogan'] }}</div> @endif
                    @if($legalMention !== '') <div>{{ $legalMention }}</div> @endif
                </div>
            @endif
        </td>

        <td style="width: 50%; vertical-align: top; padding-top: 26px;">
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="width: 100%; border: 1.2px solid {{ $p }}; padding: 10px 14px; min-height: 78px; vertical-align: top;">
                        @if($party['visible'])
                            <div style="font-size: {{ $clientNameFont }}pt; font-weight: {{ $clientNameWeight }}; color: {{ $p }}; text-transform: uppercase; margin-bottom: 4px;">
                                {{ $party['nom'] }}
                            </div>
                            @if($party['adresse'] !== '')
                                <div style="font-size: {{ $clientFont }}pt; font-weight: {{ $clientWeight }}; color: #0f172a; text-transform: uppercase; line-height: 1.35;">
                                    {{ $party['adresse'] }}
                                </div>
                            @endif
                            @if($party['telephone'] !== '')
                                <div style="font-size: {{ $clientFont }}pt; font-weight: {{ $clientWeight }}; color: #334155; margin-top: 6px;">
                                    Tél. : {{ $party['telephone'] }}
                                </div>
                            @endif
                        @else
                            <div style="font-size: 8pt; color: #64748b; padding: 18px 0;">&nbsp;</div>
                        @endif
                    </td>
                </tr>
            </table>
            @if($party['visible'] && ($party['rccm'] !== '' || $party['nif'] !== ''))
                <div style="margin-top: 5px; font-size: 7.3pt; color: #0f172a; line-height: 1.4;">
                    @if($party['rccm'] !== '')
                        <div><strong>N° RCCM :</strong> {{ $party['rccm'] }}</div>
                    @endif
                    @if($party['nif'] !== '')
                        <div><strong>N° NIF :</strong> {{ $party['nif'] }}</div>
                    @endif
                </div>
            @endif
        </td>
    </tr>
</table>

{{-- 2. Barre Numéro de Document & Date --}}
<table style="width: 100%; border-collapse: collapse; margin-top: 6px; margin-bottom: 0;">
    <tr>
        <td style="width: 45%; padding: 0; vertical-align: bottom;">
            <table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }}; border-bottom: none;">
                <tr>
                    <td style="padding: 4px 10px; font-size: 8.2pt; font-weight: 900; color: {{ $p }}; text-transform: uppercase; width: 48%;">
                        {{ $docTitle }}
                    </td>
                    <td style="padding: 4px 10px; font-size: 8.5pt; font-weight: 900; color: {{ $p }}; font-family: 'DejaVu Sans Mono', monospace; text-align: right;">
                        {{ $docNumber }}
                    </td>
                </tr>
            </table>
        </td>
        <td style="width: 55%; text-align: right; vertical-align: bottom; padding: 0 2px 5px 8px; font-size: 8.2pt; font-weight: 700; font-style: italic; color: {{ $p }};">
            {{ $dateLongFr }}
        </td>
    </tr>
</table>

{{-- 3. Tableau encadré strictement 5 colonnes : Référence | Désignation | Qté | P.U. | Montant --}}
<table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }};">
    <thead>
        <tr style="border-bottom: 1px solid {{ $p }}; background-color: #f8fafc;">
            <th style="width: 14%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: 5px 6px; font-size: {{ $tblHeadFont }}pt; font-weight: 800; color: {{ $p }}; text-align: left;">Référence</th>
            <th style="width: 46%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: 5px 7px; font-size: {{ $tblHeadFont }}pt; font-weight: 800; color: {{ $p }}; text-align: left;">Désignation</th>
            <th style="width: 10%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: 5px 6px; font-size: {{ $tblHeadFont }}pt; font-weight: 800; color: {{ $p }}; text-align: center;">Qté</th>
            <th style="width: 14%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: 5px 6px; font-size: {{ $tblHeadFont }}pt; font-weight: 800; color: {{ $p }}; text-align: right;">P.U.</th>
            <th style="width: 16%; border-bottom: 1px solid {{ $p }}; padding: 5px 7px; font-size: {{ $tblHeadFont }}pt; font-weight: 800; color: {{ $p }}; text-align: right;">Montant</th>
        </tr>
    </thead>
    <tbody>
        @foreach($items as $it)
            <tr>
                <td style="border-right: 1px solid {{ $p }}; @if($isMultiPageTable) border-bottom: 0.6px solid #cbd5e1; @endif padding: 5px 6px; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; color: #334155; vertical-align: top; font-family: 'DejaVu Sans Mono', monospace;">
                    {{ $it['ref'] }}
                </td>
                <td style="border-right: 1px solid {{ $p }}; @if($isMultiPageTable) border-bottom: 0.6px solid #cbd5e1; @endif padding: 5px 7px; font-size: {{ $tblFont }}pt; color: #0f172a; vertical-align: top;">
                    <div style="font-weight: {{ $desigWeight }}; text-transform: uppercase;">{{ $it['label'] }}</div>
                    @if(!empty($it['sub']))
                        <div style="font-size: 6.4pt; color: #64748b; margin-top: 1px;">{{ $it['sub'] }}</div>
                    @endif
                </td>
                <td style="border-right: 1px solid {{ $p }}; @if($isMultiPageTable) border-bottom: 0.6px solid #cbd5e1; @endif padding: 5px 6px; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; color: #0f172a; text-align: center; vertical-align: top;">
                    {{ rtrim(rtrim(number_format((float) $it['qty'], 3, ',', ' '), '0'), ',') }}
                </td>
                <td style="border-right: 1px solid {{ $p }}; @if($isMultiPageTable) border-bottom: 0.6px solid #cbd5e1; @endif padding: 5px 6px; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; color: #1e293b; text-align: right; vertical-align: top;">
                    {{ number_format((float) $it['unit_price'], 0, ',', ' ') }}
                </td>
                <td style="@if($isMultiPageTable) border-bottom: 0.6px solid #cbd5e1; @endif padding: 5px 7px; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; color: #0f172a; text-align: right; vertical-align: top;">
                    {{ number_format((float) $it['total'], 0, ',', ' ') }}
                </td>
            </tr>
        @endforeach

        @if($fillerHeight > 0)
        {{-- Ligne de prolongement des filets verticaux uniquement sur les factures courtes (1 page) --}}
        <tr>
            <td style="border-right: 1px solid {{ $p }}; height: {{ $fillerHeight }}px;">&nbsp;</td>
            <td style="border-right: 1px solid {{ $p }}; height: {{ $fillerHeight }}px;">&nbsp;</td>
            <td style="border-right: 1px solid {{ $p }}; height: {{ $fillerHeight }}px;">&nbsp;</td>
            <td style="border-right: 1px solid {{ $p }}; height: {{ $fillerHeight }}px;">&nbsp;</td>
            <td style="height: {{ $fillerHeight }}px;">&nbsp;</td>
        </tr>
        @endif
    </tbody>
</table>

{{-- Optional Credit Payments History Table --}}
@if(is_array($creditPayments) && count($creditPayments) > 0)
    <div style="margin-top: 8px; margin-bottom: 4px; font-size: {{ $tblHeadFont }}pt; font-weight: 800; color: {{ $p }}; text-transform: uppercase;">
        RELEVÉ DES RÈGLEMENTS &amp; VERSEMENTS ENCAISSÉS
    </div>
    <table style="width: 100%; border-collapse: collapse; border: 1.1px solid {{ $p }}; margin-bottom: 6px;">
        <thead>
            <tr style="background-color: #f8fafc;">
                <th style="width: 18%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: 4px 6px; font-size: {{ $tblHeadFont }}pt; color: {{ $p }}; text-align: center;">Date</th>
                <th style="width: 24%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: 4px 6px; font-size: {{ $tblHeadFont }}pt; color: {{ $p }}; text-align: left;">Mode</th>
                <th style="width: 38%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: 4px 6px; font-size: {{ $tblHeadFont }}pt; color: {{ $p }}; text-align: left;">Détails / Quittance</th>
                <th style="width: 20%; border-bottom: 1px solid {{ $p }}; padding: 4px 6px; font-size: {{ $tblHeadFont }}pt; color: {{ $p }}; text-align: right;">Montant</th>
            </tr>
        </thead>
        <tbody>
            @foreach($creditPayments as $cp)
                <tr>
                    <td style="border-right: 1px solid {{ $p }}; border-bottom: 0.6px solid #cbd5e1; padding: 4px 6px; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; text-align: center;">{{ $cp['date'] }}</td>
                    <td style="border-right: 1px solid {{ $p }}; border-bottom: 0.6px solid #cbd5e1; padding: 4px 6px; font-size: {{ $tblFont }}pt; font-weight: {{ $desigWeight }}; text-transform: uppercase;">{{ $cp['mode'] }}</td>
                    <td style="border-right: 1px solid {{ $p }}; border-bottom: 0.6px solid #cbd5e1; padding: 4px 6px; font-size: {{ $tblFont }}pt; font-weight: {{ $tblWeight }}; color: #334155;">{{ $cp['note'] }}</td>
                    <td style="border-bottom: 0.6px solid #cbd5e1; padding: 4px 6px; font-size: {{ $tblFont }}pt; font-weight: 700; color: #047857; text-align: right;">+ {{ number_format((float) $cp['amount'], 0, ',', ' ') }} {{ $devise }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- 4. Bloc Totaux encadré aligné à droite + Notes de bas de facture --}}
<div class="doc-closing-block">
    <table style="width: 100%; border-collapse: collapse; margin-top: 8px;">
        <tr>
            <td style="width: 56%; vertical-align: bottom; padding-right: 14px;">
                @if(!empty($docTheme['afficher_montant_lettres']))
                    <div style="font-size: {{ round(max(6.5, $totFont - 0.8), 1) }}pt; font-weight: {{ $totWeight }}; color: #334155; font-style: italic;">
                        <strong>Arrêté à la somme de :</strong> {{ \App\Support\DocumentTheme::montantEnLettres($totalMontant, $devise) }}
                    </div>
                @endif
            </td>
            <td style="width: 44%; vertical-align: top;">
                <table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }};">
                    @if($remise > 0)
                        <tr>
                            <td style="padding: 5px 10px; font-size: {{ $totFont }}pt; font-weight: {{ $totWeight }}; color: #475569;">Sous-total</td>
                            <td style="padding: 5px 10px; font-size: {{ $totFont }}pt; font-weight: {{ $totWeight }}; color: #0f172a; text-align: right;">{{ number_format($subTotal, 0, ',', ' ') }} {{ $devise }}</td>
                        </tr>
                        <tr>
                            <td style="padding: 4px 10px; font-size: {{ $totFont }}pt; font-weight: {{ $totWeight }}; color: #dc2626;">Remise</td>
                            <td style="padding: 4px 10px; font-size: {{ $totFont }}pt; font-weight: {{ $totWeight }}; color: #dc2626; text-align: right;">- {{ number_format($remise, 0, ',', ' ') }} {{ $devise }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td style="padding: 7px 10px; font-size: {{ $totFont }}pt; font-weight: {{ $totStrongWeight }}; color: {{ $p }};">{{ $totalLabel }}</td>
                        <td style="padding: 7px 10px; font-size: {{ round($totFont + 0.7, 1) }}pt; font-weight: {{ $totStrongWeight }}; color: {{ $p }}; text-align: right;">{{ number_format($totalMontant, 0, ',', ' ') }} {{ $devise }}</td>
                    </tr>
                    @if($totalPaid !== null)
                        <tr>
                            <td style="padding: 5px 10px; font-size: {{ $totFont }}pt; font-weight: {{ $totWeight }}; color: #334155;">Montant payé</td>
                            <td style="padding: 5px 10px; font-size: {{ $totFont }}pt; font-weight: {{ $totWeight }}; color: #047857; text-align: right;">{{ number_format((float) $totalPaid, 0, ',', ' ') }} {{ $devise }}</td>
                        </tr>
                    @endif
                    @if($totalRestant !== null)
                        <tr>
                            <td style="padding: 7px 10px; font-size: {{ $totFont }}pt; font-weight: {{ $totStrongWeight }}; color: {{ $p }};">Reste à payer</td>
                            <td style="padding: 7px 10px; font-size: {{ round($totFont + 0.3, 1) }}pt; font-weight: {{ $totStrongWeight }}; color: {{ (float) $totalRestant > 0 ? '#dc2626' : '#047857' }}; text-align: right;">{{ number_format((float) $totalRestant, 0, ',', ' ') }} {{ $devise }}</td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    @if($notesText !== '')
        <div style="margin-top: 10px; border-top: 1px solid {{ $p }}; padding-top: 6px; font-size: {{ round(max(6.5, $totFont - 1.2), 1) }}pt; font-weight: {{ $totWeight }}; color: #334155; line-height: 1.4;">
            {!! nl2br(e($notesText)) !!}
        </div>
    @endif

    {{-- Double bloc signatures (POUR ACQUIT / LE FOURNISSEUR) en fin de dernière page --}}
    <table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }}; margin-top: 12px;">
        <tr>
            <td style="width: 50%; border-right: 1.2px solid {{ $p }}; padding: 7px 10px; vertical-align: top;">
                <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.4px;">
                    {{ $sigLeftLabel }}
                </div>
                <div style="height: {{ $sigHeight }};">&nbsp;</div>
                <div style="font-size: {{ round(max(6.0, $sigFont - 0.6), 1) }}pt; color: #475569;">Signature et cachet</div>
            </td>
            <td style="width: 50%; padding: 7px 10px; vertical-align: top;">
                <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.4px;">
                    {{ $sigRightLabel }}
                </div>
                <div style="height: {{ $sigHeight }};">&nbsp;</div>
                <div style="font-size: {{ round(max(6.0, $sigFont - 0.6), 1) }}pt; color: #475569;">Signature et cachet</div>
            </td>
        </tr>
    </table>
</div>
