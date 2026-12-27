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
    $items = array_values($items ?? []);
    $totalMontant = (float) ($totalMontant ?? 0);
    $subTotal = (float) ($subTotal ?? $totalMontant);
    $remise = (float) ($remise ?? 0);
    $totalPaid = $totalPaid ?? null;
    $totalRestant = $totalRestant ?? null;
    $totalLabel = $totalLabel ?? 'TOTAL NET';
    $legalMention = trim((string) ($legalMention ?? ''));
    $creditPayments = $creditPayments ?? null;

    $sigLeftLabel = $docTheme['libelle_signature_client'] ?? 'POUR ACQUIT';
    $sigMiddleLabel = $docTheme['libelle_signature_receptionneur'] ?? 'LE RÉCEPTIONNEUR';
    $sigRightLabel = $docTheme['libelle_signature_boutique'] ?? 'LE FOURNISSEUR';

    $enteteFont = (float) ($docTheme['taille_police_entete'] ?? 8.0);
    $enteteWeight = !empty($docTheme['entete_en_gras']) ? '700' : '400';
    $enteteTitleWeight = !empty($docTheme['entete_en_gras']) ? '900' : '700';
    $clientFont = (float) ($docTheme['taille_police_client'] ?? 8.0);
    $clientWeight = !empty($docTheme['client_en_gras']) ? '700' : '400';
    $clientNameWeight = !empty($docTheme['client_en_gras']) ? '900' : '700';
    $tblFont = (float) ($docTheme['taille_police_tableau'] ?? 8.0);
    $tblWeight = !empty($docTheme['tableau_en_gras']) ? '700' : '400';
    $desigWeight = !empty($docTheme['designation_en_gras']) ? '700' : '400';
    $totFont = (float) ($docTheme['taille_police_totaux'] ?? 8.5);
    $totWeight = !empty($docTheme['totaux_en_gras']) ? '700' : '400';
    $totStrongWeight = !empty($docTheme['totaux_en_gras']) ? '900' : '700';
    $sigFont = (float) ($docTheme['taille_police_signatures'] ?? 7.5);
    $sigWeight = !empty($docTheme['signatures_en_gras']) ? '700' : '600';

    $isA5 = strtoupper((string) ($paperSize ?? 'A4')) === 'A5';

    // Pagination métier stricte : maximum 58 articles par facture sur 1 seule page A4 plein cadre.
    // Au-delà de 58, l'article #59 démarre sur une nouvelle facture liée à la même vente.
    $maxPerSheet = 58;
    $itemChunks = count($items) > 0 ? array_chunk($items, $maxPerSheet) : [[]];
    $totalSheets = count($itemChunks);
@endphp

@foreach($itemChunks as $sheetIdx => $sheetItems)
    @php
        $sheetCount = count($sheetItems);
        $sheetNum = $sheetIdx + 1;
        $isLastSheet = ($sheetNum === $totalSheets);
        $startNumber = ($sheetIdx * $maxPerSheet) + 1;
        $sheetDocNumber = $totalSheets > 1 ? ($docNumber . '-' . $sheetNum) : $docNumber;

        $sheetTotal = 0.0;
        foreach ($sheetItems as $si) {
            $sheetTotal += (float) ($si['total'] ?? 0);
        }

        // Calibration de densité par feuille pour remplir proprement 1 page A4 (jusqu'à 58 articles)
        $isUltraDense = ($sheetCount >= 36);
        $isMediumDense = (!$isUltraDense && $sheetCount >= 18);

        if ($isUltraDense) {
            $headerMarginBottom = '4px';
            $logoMaxH = '26px';
            $logoMaxW = '85px';
            $titleFs = round(max(9.0, min(11.0, $enteteFont * 1.2)), 1);
            $sloganFs = 7.8;
            $infoFs = 6.3;
            $infoLh = 1.18;
            $clientPad = '5px 8px';
            $clientNameFs = round(max(8.0, min(9.5, $clientFont * 1.08)), 1);
            $clientInfoFs = round(max(6.4, min(7.5, $clientFont * 0.9)), 1);
            $barPad = '2px 7px';
            $barFs = 7.2;
            $rowPad = '0.95px 3.5px';
            $rowFs = round(min($tblFont, 6.2), 1);
            $rowLh = 1.06;
            $headPad = '2px 3.5px';
            $headFs = 6.1;
            $totWidth = '34%';
            $wordsWidth = '66%';
            $totPad = '2px 6px';
            $totEffFs = round(min($totFont, 6.8), 1);
            $totMarginTop = '4px';
            $sigMarginTop = '5px';
            $sigPad = '3px 6px';
            $sigHeight = $isA5 ? '18px' : '22px';
            $sigEffFs = round(min($sigFont, 6.4), 1);
            $fillerHeight = 0;
        } elseif ($isMediumDense) {
            $headerMarginBottom = '6px';
            $logoMaxH = '34px';
            $logoMaxW = '100px';
            $titleFs = round(max(9.5, min(12.0, $enteteFont * 1.3)), 1);
            $sloganFs = 8.4;
            $infoFs = round(min($enteteFont, 7.0), 1);
            $infoLh = 1.26;
            $clientPad = '7px 10px';
            $clientNameFs = round(max(8.5, min(10.5, $clientFont * 1.12)), 1);
            $clientInfoFs = round(max(6.8, min(8.0, $clientFont * 0.95)), 1);
            $barPad = '2.8px 8px';
            $barFs = 7.6;
            $rowPad = '2.2px 4px';
            $rowFs = round(min($tblFont, 7.1), 1);
            $rowLh = 1.18;
            $headPad = '3.5px 4px';
            $headFs = round(max(6.0, min($tblFont, 7.1) - 0.3), 1);
            $totWidth = '35%';
            $wordsWidth = '65%';
            $totPad = '3px 7px';
            $totEffFs = round(min($totFont, 7.5), 1);
            $totMarginTop = '6px';
            $sigMarginTop = '7px';
            $sigPad = '4px 7px';
            $sigHeight = $isA5 ? '22px' : '28px';
            $sigEffFs = round(min($sigFont, 6.8), 1);
            $fillerHeight = 0;
        } else {
            $headerMarginBottom = '8px';
            $logoMaxH = '42px';
            $logoMaxW = '115px';
            $titleFs = round($enteteFont * 1.4, 1);
            $sloganFs = round(max(8.6, $enteteFont + 0.8), 1);
            $infoFs = $enteteFont;
            $infoLh = 1.35;
            $clientPad = '9px 12px';
            $clientNameFs = round($clientFont * 1.18, 1);
            $clientInfoFs = $clientFont;
            $barPad = '3.5px 9px';
            $barFs = 8.0;
            $rowPad = '3.8px 5px';
            $rowFs = $tblFont;
            $rowLh = 1.25;
            $headPad = '4.5px 5px';
            $headFs = round(max(6.2, $tblFont - 0.5), 1);
            $totWidth = '36%';
            $wordsWidth = '64%';
            $totPad = '4px 8px';
            $totEffFs = round(min($totFont, 8.2), 1);
            $totMarginTop = '8px';
            $sigMarginTop = '10px';
            $sigPad = '5px 8px';
            $sigHeight = $isA5 ? '28px' : '38px';
            $sigEffFs = $sigFont;
            $minFillerRows = max(0, 8 - $sheetCount);
            $fillerHeight = min(120, $minFillerRows * 16);
        }

        $displayCreditPayments = ($isLastSheet && is_array($creditPayments) && count($creditPayments) > 0)
            ? $creditPayments
            : [];
    @endphp

    <div class="dima-invoice-sheet" style="@if($sheetIdx > 0) page-break-before: always; @endif">
        {{-- 1. En-tête : Boutique + Slogan bien visible à gauche / Cadre Client centré à droite --}}
        <table style="width: 100%; border-collapse: collapse; margin-bottom: {{ $headerMarginBottom }};">
            <tr>
                <td style="width: 54%; vertical-align: top; padding-right: 12px;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr>
                            <td style="width: 1%; vertical-align: top; padding-right: 8px; white-space: nowrap;">
                                @if(!empty($docTheme['logo']))
                                    <div style="display: inline-block; border: 1.2px solid {{ $p }}; padding: 2px 4px;">
                                        <img src="{{ $docTheme['logo'] }}" style="max-height: {{ $logoMaxH }}; max-width: {{ $logoMaxW }}; object-fit: contain; display: block;">
                                    </div>
                                @else
                                    <div style="display: inline-block; border: 1.6px solid {{ $p }}; padding: {{ $isUltraDense ? '3px 7px' : '5px 10px' }}; font-size: {{ $isUltraDense ? '11pt' : '14pt' }}; font-weight: 900; color: {{ $p }}; letter-spacing: 0.8px;">
                                        {{ $docTheme['sigle'] ?? 'MB' }}
                                    </div>
                                @endif
                            </td>
                            <td style="vertical-align: top;">
                                <div style="font-size: {{ $titleFs }}pt; font-weight: {{ $enteteTitleWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.3px; line-height: 1.15;">
                                    {{ $docTheme['nom'] ?? ($boutique->nom ?? 'MA BOUTIQUE') }}
                                </div>
                                @if(!empty($docTheme['slogan']))
                                    <div style="font-size: {{ $sloganFs }}pt; font-weight: 700; color: {{ $s }}; line-height: 1.2; margin-top: 2px; margin-bottom: 3px;">
                                        {{ $docTheme['slogan'] }}
                                    </div>
                                @endif
                            </td>
                        </tr>
                    </table>
                    <div style="font-size: {{ $infoFs }}pt; font-weight: {{ $enteteWeight }}; color: #1e293b; line-height: {{ $infoLh }}; margin-top: 2px;">
                        @if($isUltraDense)
                            @php
                                $locParts = array_values(array_filter([
                                    $docTheme['adresse'] ?? '',
                                    $docTheme['complement_adresse'] ?? '',
                                    $docTheme['ville_pays'] ?? '',
                                ]));
                                $contactParts = array_values(array_filter([
                                    !empty($docTheme['telephones_display']) ? 'Tél : ' . $docTheme['telephones_display'] : '',
                                    !empty($docTheme['email']) ? 'Email : ' . $docTheme['email'] : '',
                                ]));
                                $fiscParts = array_values(array_filter([
                                    !empty($docTheme['rccm']) ? 'RCCM : ' . $docTheme['rccm'] : '',
                                    !empty($docTheme['nif']) ? 'NIF : ' . $docTheme['nif'] : '',
                                ]));
                            @endphp
                            @if(!empty($locParts)) <div>{{ implode(' · ', $locParts) }}</div> @endif
                            @if(!empty($contactParts)) <div>{{ implode(' · ', $contactParts) }}</div> @endif
                            @if(!empty($fiscParts)) <div>{{ implode(' · ', $fiscParts) }}</div> @endif
                        @else
                            @if(!empty($docTheme['adresse'])) <div>{{ $docTheme['adresse'] }}</div> @endif
                            @if(!empty($docTheme['complement_adresse'])) <div>{{ $docTheme['complement_adresse'] }}</div> @endif
                            @if(!empty($docTheme['ville_pays'])) <div>{{ $docTheme['ville_pays'] }}</div> @endif
                            @if(!empty($docTheme['telephones_display'])) <div>Tél : {{ $docTheme['telephones_display'] }}</div> @endif
                            @if(!empty($docTheme['email'])) <div>Email : {{ $docTheme['email'] }}</div> @endif
                            @if(!empty($docTheme['rccm']) || !empty($docTheme['nif']))
                                <div>
                                    @if(!empty($docTheme['rccm'])) RCCM : {{ $docTheme['rccm'] }} @endif
                                    @if(!empty($docTheme['rccm']) && !empty($docTheme['nif'])) · @endif
                                    @if(!empty($docTheme['nif'])) NIF : {{ $docTheme['nif'] }} @endif
                                </div>
                            @endif
                        @endif
                        @if($legalMention !== '')
                            <div style="font-size: 6pt; color: #475569; margin-top: 2px;">{{ $legalMention }}</div>
                        @endif
                    </div>
                </td>

                <td style="width: 46%; vertical-align: middle; text-align: center;">
                    <table style="width: 96%; margin: 0 auto; border-collapse: collapse;">
                        <tr>
                            <td style="border: 1.2px solid {{ $p }}; padding: {{ $clientPad }}; text-align: center; vertical-align: middle;">
                                @if($party['visible'])
                                    <div style="font-size: {{ $clientNameFs }}pt; font-weight: {{ $clientNameWeight }}; color: {{ $p }}; text-transform: uppercase; line-height: 1.2;">
                                        {{ $party['nom'] }}
                                    </div>
                                    @if($party['adresse'] !== '')
                                        <div style="font-size: {{ $clientInfoFs }}pt; font-weight: {{ $clientWeight }}; color: #0f172a; text-transform: uppercase; line-height: 1.2; margin-top: 2px;">
                                            {{ $party['adresse'] }}
                                        </div>
                                    @endif
                                    @if($party['telephone'] !== '')
                                        <div style="font-size: {{ $clientInfoFs }}pt; font-weight: {{ $clientWeight }}; color: #334155; margin-top: 2px;">
                                            Tél. : {{ $party['telephone'] }}
                                        </div>
                                    @endif
                                @else
                                    <div style="font-size: 7.5pt; color: #64748b; padding: 8px 0;">&nbsp;</div>
                                @endif
                            </td>
                        </tr>
                    </table>
                    @if($party['visible'] && ($party['rccm'] !== '' || $party['nif'] !== ''))
                        <div style="margin-top: 2px; font-size: 6.4pt; color: #0f172a; text-align: center; line-height: 1.2;">
                            @if($party['rccm'] !== '') <span><strong>RCCM :</strong> {{ $party['rccm'] }}</span> @endif
                            @if($party['rccm'] !== '' && $party['nif'] !== '') <span> · </span> @endif
                            @if($party['nif'] !== '') <span><strong>NIF :</strong> {{ $party['nif'] }}</span> @endif
                        </div>
                    @endif
                </td>
            </tr>
        </table>

        {{-- 2. Barre Numéro de Document & Date --}}
        <table style="width: 100%; border-collapse: collapse; margin-top: 2px; margin-bottom: 0;">
            <tr>
                <td style="width: 56%; padding: 0; vertical-align: bottom;">
                    <table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }}; border-bottom: none;">
                        <tr>
                            <td style="padding: {{ $barPad }}; font-size: {{ $barFs }}pt; font-weight: 900; color: {{ $p }}; text-transform: uppercase; white-space: nowrap;">
                                {{ $docTitle }}
                            </td>
                            <td style="padding: {{ $barPad }}; font-size: {{ round($barFs + 0.3, 1) }}pt; font-weight: 900; color: {{ $p }}; font-family: 'DejaVu Sans Mono', monospace; text-align: right; white-space: nowrap;">
                                {{ $sheetDocNumber }}
                                @if($totalSheets > 1)
                                    <span style="font-family: 'DejaVu Sans', sans-serif; font-size: 6.2pt; font-weight: 700; color: {{ $s }}; margin-left: 4px;">
                                        (Facture {{ $sheetNum }}/{{ $totalSheets }})
                                    </span>
                                @endif
                            </td>
                        </tr>
                    </table>
                </td>
                <td style="width: 44%; text-align: right; vertical-align: bottom; padding: 0 2px 3px 6px; font-size: {{ $barFs }}pt; font-weight: 700; font-style: italic; color: {{ $p }};">
                    {{ $dateLongFr }}
                </td>
            </tr>
        </table>

        {{-- 3. Tableau encadré strictement 6 colonnes : N° | Référence | Désignation | Qté | P.U. | Montant --}}
        <table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }};">
            <thead>
                <tr style="background-color: #f8fafc;">
                    <th style="width: 5%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: {{ $headPad }}; font-size: {{ $headFs }}pt; font-weight: 800; color: {{ $p }}; text-align: center;">N°</th>
                    <th style="width: 13%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: {{ $headPad }}; font-size: {{ $headFs }}pt; font-weight: 800; color: {{ $p }}; text-align: left;">Référence</th>
                    <th style="width: 44%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: {{ $headPad }}; font-size: {{ $headFs }}pt; font-weight: 800; color: {{ $p }}; text-align: left;">Désignation</th>
                    <th style="width: 8%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: {{ $headPad }}; font-size: {{ $headFs }}pt; font-weight: 800; color: {{ $p }}; text-align: center;">Qté</th>
                    <th style="width: 14%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: {{ $headPad }}; font-size: {{ $headFs }}pt; font-weight: 800; color: {{ $p }}; text-align: right;">P.U.</th>
                    <th style="width: 16%; border-bottom: 1px solid {{ $p }}; padding: {{ $headPad }}; font-size: {{ $headFs }}pt; font-weight: 800; color: {{ $p }}; text-align: right;">Montant</th>
                </tr>
            </thead>
            <tbody>
                @foreach($sheetItems as $it)
                    @php
                        $lineNo = $startNumber + $loop->index;
                        $showRowBorder = ($isUltraDense || $isMediumDense || $sheetCount >= 10);
                    @endphp
                    <tr>
                        <td style="border-right: 1px solid {{ $p }}; @if($showRowBorder) border-bottom: 0.5px solid #cbd5e1; @endif padding: {{ $rowPad }}; font-size: {{ $rowFs }}pt; font-weight: 600; color: #475569; text-align: center; vertical-align: middle; line-height: {{ $rowLh }}; white-space: nowrap;">
                            {{ $lineNo }}
                        </td>
                        <td style="border-right: 1px solid {{ $p }}; @if($showRowBorder) border-bottom: 0.5px solid #cbd5e1; @endif padding: {{ $rowPad }}; font-size: {{ $rowFs }}pt; font-weight: {{ $tblWeight }}; color: #334155; vertical-align: middle; line-height: {{ $rowLh }}; font-family: 'DejaVu Sans Mono', monospace; white-space: nowrap;">
                            {{ $it['ref'] }}
                        </td>
                        <td style="border-right: 1px solid {{ $p }}; @if($showRowBorder) border-bottom: 0.5px solid #cbd5e1; @endif padding: {{ $rowPad }}; font-size: {{ $rowFs }}pt; color: #0f172a; vertical-align: middle; line-height: {{ $rowLh }};">
                            <span style="font-weight: {{ $desigWeight }}; text-transform: uppercase;">{{ $it['label'] }}</span>
                            @if(!empty($it['sub']) && !$isUltraDense)
                                <div style="font-size: 5.8pt; color: #64748b; line-height: 1.08;">{{ $it['sub'] }}</div>
                            @elseif(!empty($it['sub']) && $isUltraDense)
                                <span style="font-size: 5.5pt; color: #64748b;"> ({{ $it['sub'] }})</span>
                            @endif
                        </td>
                        <td style="border-right: 1px solid {{ $p }}; @if($showRowBorder) border-bottom: 0.5px solid #cbd5e1; @endif padding: {{ $rowPad }}; font-size: {{ $rowFs }}pt; font-weight: {{ $tblWeight }}; color: #0f172a; text-align: center; vertical-align: middle; line-height: {{ $rowLh }}; white-space: nowrap;">
                            {{ rtrim(rtrim(number_format((float) $it['qty'], 3, ',', ' '), '0'), ',') }}
                        </td>
                        <td style="border-right: 1px solid {{ $p }}; @if($showRowBorder) border-bottom: 0.5px solid #cbd5e1; @endif padding: {{ $rowPad }}; font-size: {{ $rowFs }}pt; font-weight: {{ $tblWeight }}; color: #1e293b; text-align: right; vertical-align: middle; line-height: {{ $rowLh }}; white-space: nowrap;">
                            {{ number_format((float) $it['unit_price'], 0, ',', ' ') }}
                        </td>
                        <td style="@if($showRowBorder) border-bottom: 0.5px solid #cbd5e1; @endif padding: {{ $rowPad }}; font-size: {{ $rowFs }}pt; font-weight: {{ $tblWeight }}; color: #0f172a; text-align: right; vertical-align: middle; line-height: {{ $rowLh }}; white-space: nowrap;">
                            {{ number_format((float) $it['total'], 0, ',', ' ') }}
                        </td>
                    </tr>
                @endforeach

                @if($fillerHeight > 0)
                    <tr>
                        <td style="border-right: 1px solid {{ $p }}; height: {{ $fillerHeight }}px;">&nbsp;</td>
                        <td style="border-right: 1px solid {{ $p }}; height: {{ $fillerHeight }}px;">&nbsp;</td>
                        <td style="border-right: 1px solid {{ $p }}; height: {{ $fillerHeight }}px;">&nbsp;</td>
                        <td style="border-right: 1px solid {{ $p }}; height: {{ $fillerHeight }}px;">&nbsp;</td>
                        <td style="border-right: 1px solid {{ $p }}; height: {{ $fillerHeight }}px;">&nbsp;</td>
                        <td style="height: {{ $fillerHeight }}px;">&nbsp;</td>
                    </tr>
                @endif
            </tbody>
        </table>

        {{-- Relevé des règlements crédit (uniquement sur la dernière facture) --}}
        @if(count($displayCreditPayments) > 0)
            <div style="margin-top: 5px; margin-bottom: 2px; font-size: {{ $headFs }}pt; font-weight: 800; color: {{ $p }}; text-transform: uppercase;">
                RELEVÉ DES RÈGLEMENTS &amp; VERSEMENTS ENCAISSÉS
            </div>
            <table style="width: 100%; border-collapse: collapse; border: 1.0px solid {{ $p }}; margin-bottom: 3px;">
                <thead>
                    <tr style="background-color: #f8fafc;">
                        <th style="width: 18%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: 2.5px 5px; font-size: {{ $headFs }}pt; color: {{ $p }}; text-align: center;">Date</th>
                        <th style="width: 24%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: 2.5px 5px; font-size: {{ $headFs }}pt; color: {{ $p }}; text-align: left;">Mode</th>
                        <th style="width: 38%; border-right: 1px solid {{ $p }}; border-bottom: 1px solid {{ $p }}; padding: 2.5px 5px; font-size: {{ $headFs }}pt; color: {{ $p }}; text-align: left;">Détails / Quittance</th>
                        <th style="width: 20%; border-bottom: 1px solid {{ $p }}; padding: 2.5px 5px; font-size: {{ $headFs }}pt; color: {{ $p }}; text-align: right;">Montant</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($displayCreditPayments as $cp)
                        <tr>
                            <td style="border-right: 1px solid {{ $p }}; border-bottom: 0.5px solid #cbd5e1; padding: 2px 5px; font-size: {{ $rowFs }}pt; text-align: center;">{{ $cp['date'] }}</td>
                            <td style="border-right: 1px solid {{ $p }}; border-bottom: 0.5px solid #cbd5e1; padding: 2px 5px; font-size: {{ $rowFs }}pt; font-weight: 700; text-transform: uppercase;">{{ $cp['mode'] }}</td>
                            <td style="border-right: 1px solid {{ $p }}; border-bottom: 0.5px solid #cbd5e1; padding: 2px 5px; font-size: {{ $rowFs }}pt; color: #334155;">{{ $cp['note'] }}</td>
                            <td style="border-bottom: 0.5px solid #cbd5e1; padding: 2px 5px; font-size: {{ $rowFs }}pt; font-weight: 700; color: #047857; text-align: right;">+ {{ number_format((float) $cp['amount'], 0, ',', ' ') }} {{ $devise }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        {{-- 4. Bloc Totaux compact (colonnes réduites) + Arrêté en lettres --}}
        <div style="page-break-inside: avoid; margin-top: {{ $totMarginTop }}; width: 100%;">
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="width: {{ $wordsWidth }}; vertical-align: bottom; padding-right: 10px;">
                        @if(!empty($docTheme['afficher_montant_lettres']))
                            @if($totalSheets > 1 && !$isLastSheet)
                                <div style="font-size: {{ round(max(6.2, $totEffFs - 0.5), 1) }}pt; font-weight: {{ $totWeight }}; color: #334155; font-style: italic; line-height: 1.25;">
                                    <strong>Arrêté cette facture à la somme de :</strong> {{ \App\Support\DocumentTheme::montantEnLettres($sheetTotal, $devise) }}
                                </div>
                                <div style="font-size: 6.2pt; font-weight: 700; color: {{ $s }}; margin-top: 2px;">
                                    Suite des articles sur la facture {{ $sheetNum + 1 }}/{{ $totalSheets }} (même vente)
                                </div>
                            @elseif($totalSheets > 1 && $isLastSheet)
                                <div style="font-size: {{ round(max(6.2, $totEffFs - 0.5), 1) }}pt; font-weight: {{ $totWeight }}; color: #334155; font-style: italic; line-height: 1.25;">
                                    <strong>Arrêté la vente à la somme totale de :</strong> {{ \App\Support\DocumentTheme::montantEnLettres($totalMontant, $devise) }}
                                </div>
                            @else
                                <div style="font-size: {{ round(max(6.2, $totEffFs - 0.5), 1) }}pt; font-weight: {{ $totWeight }}; color: #334155; font-style: italic; line-height: 1.25;">
                                    <strong>Arrêté à la somme de :</strong> {{ \App\Support\DocumentTheme::montantEnLettres($totalMontant, $devise) }}
                                </div>
                            @endif
                        @endif
                    </td>
                    <td style="width: {{ $totWidth }}; vertical-align: top;">
                        <table style="width: 100%; border-collapse: collapse; border: 1.1px solid {{ $p }};">
                            @if($totalSheets > 1 && !$isLastSheet)
                                <tr>
                                    <td style="padding: {{ $totPad }}; font-size: {{ $totEffFs }}pt; font-weight: {{ $totStrongWeight }}; color: {{ $p }}; white-space: nowrap;">TOTAL FACT. {{ $sheetNum }}/{{ $totalSheets }}</td>
                                    <td style="padding: {{ $totPad }}; font-size: {{ round($totEffFs + 0.3, 1) }}pt; font-weight: {{ $totStrongWeight }}; color: {{ $p }}; text-align: right; white-space: nowrap;">{{ number_format($sheetTotal, 0, ',', ' ') }} {{ $devise }}</td>
                                </tr>
                            @else
                                @if($totalSheets > 1)
                                    <tr>
                                        <td style="padding: {{ $totPad }}; font-size: {{ $totEffFs }}pt; font-weight: {{ $totWeight }}; color: #475569; white-space: nowrap;">Sous-total fact. {{ $sheetNum }}</td>
                                        <td style="padding: {{ $totPad }}; font-size: {{ $totEffFs }}pt; font-weight: {{ $totWeight }}; color: #0f172a; text-align: right; white-space: nowrap;">{{ number_format($sheetTotal, 0, ',', ' ') }} {{ $devise }}</td>
                                    </tr>
                                @endif
                                @if($remise > 0)
                                    <tr>
                                        <td style="padding: {{ $totPad }}; font-size: {{ $totEffFs }}pt; font-weight: {{ $totWeight }}; color: #dc2626; white-space: nowrap;">Remise</td>
                                        <td style="padding: {{ $totPad }}; font-size: {{ $totEffFs }}pt; font-weight: {{ $totWeight }}; color: #dc2626; text-align: right; white-space: nowrap;">- {{ number_format($remise, 0, ',', ' ') }} {{ $devise }}</td>
                                    </tr>
                                @endif
                                <tr>
                                    <td style="padding: {{ $totPad }}; font-size: {{ $totEffFs }}pt; font-weight: {{ $totStrongWeight }}; color: {{ $p }}; white-space: nowrap;">{{ $totalSheets > 1 ? 'TOTAL GÉNÉRAL' : $totalLabel }}</td>
                                    <td style="padding: {{ $totPad }}; font-size: {{ round($totEffFs + 0.4, 1) }}pt; font-weight: {{ $totStrongWeight }}; color: {{ $p }}; text-align: right; white-space: nowrap;">{{ number_format($totalMontant, 0, ',', ' ') }} {{ $devise }}</td>
                                </tr>
                                @if($totalPaid !== null)
                                    <tr>
                                        <td style="padding: {{ $totPad }}; font-size: {{ $totEffFs }}pt; font-weight: {{ $totWeight }}; color: #334155; white-space: nowrap;">Montant payé</td>
                                        <td style="padding: {{ $totPad }}; font-size: {{ $totEffFs }}pt; font-weight: {{ $totWeight }}; color: #047857; text-align: right; white-space: nowrap;">{{ number_format((float) $totalPaid, 0, ',', ' ') }} {{ $devise }}</td>
                                    </tr>
                                @endif
                                @if($totalRestant !== null)
                                    <tr>
                                        <td style="padding: {{ $totPad }}; font-size: {{ $totEffFs }}pt; font-weight: {{ $totStrongWeight }}; color: {{ $p }}; white-space: nowrap;">Reste à payer</td>
                                        <td style="padding: {{ $totPad }}; font-size: {{ round($totEffFs + 0.2, 1) }}pt; font-weight: {{ $totStrongWeight }}; color: {{ (float) $totalRestant > 0 ? '#dc2626' : '#047857' }}; text-align: right; white-space: nowrap;">{{ number_format((float) $totalRestant, 0, ',', ' ') }} {{ $devise }}</td>
                                    </tr>
                                @endif
                            @endif
                        </table>
                    </td>
                </tr>
            </table>

            {{-- 5. Triple bloc signatures compact : POUR ACQUIT | LE RÉCEPTIONNEUR | LE FOURNISSEUR --}}
            <table style="width: 100%; border-collapse: collapse; border: 1.1px solid {{ $p }}; margin-top: {{ $sigMarginTop }};">
                <tr>
                    <td style="width: 33.33%; border-right: 1.1px solid {{ $p }}; padding: {{ $sigPad }}; vertical-align: top;">
                        <div style="font-size: {{ $sigEffFs }}pt; font-weight: {{ $sigWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.3px;">
                            {{ $sigLeftLabel }}
                        </div>
                        <div style="height: {{ $sigHeight }};">&nbsp;</div>
                        <div style="font-size: {{ round(max(5.6, $sigEffFs - 0.8), 1) }}pt; color: #475569;">Signature et cachet</div>
                    </td>
                    <td style="width: 33.34%; border-right: 1.1px solid {{ $p }}; padding: {{ $sigPad }}; vertical-align: top;">
                        <div style="font-size: {{ $sigEffFs }}pt; font-weight: {{ $sigWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.3px;">
                            {{ $sigMiddleLabel }}
                        </div>
                        <div style="height: {{ $sigHeight }};">&nbsp;</div>
                        <div style="font-size: {{ round(max(5.6, $sigEffFs - 0.8), 1) }}pt; color: #475569;">Signature et cachet</div>
                    </td>
                    <td style="width: 33.33%; padding: {{ $sigPad }}; vertical-align: top;">
                        <div style="font-size: {{ $sigEffFs }}pt; font-weight: {{ $sigWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.3px;">
                            {{ $sigRightLabel }}
                        </div>
                        <div style="height: {{ $sigHeight }};">&nbsp;</div>
                        <div style="font-size: {{ round(max(5.6, $sigEffFs - 0.8), 1) }}pt; color: #475569;">Signature et cachet</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>
@endforeach
