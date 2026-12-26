@php
    $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
    $m = $docTheme['modele'] ?? 'default';
    $p = $docTheme['primary'] ?? '#0f172a';
    $s = $docTheme['secondary'] ?? '#4f46e5';
    $bg = $docTheme['accent_bg'] ?? '#f8fafc';
    $partyTitle = $partyTitle ?? 'CLIENT';
    $partyName = $partyName ?? 'CLIENT DE PASSAGE';
    $partyLines = $partyLines ?? [];
    $detailsTitle = $detailsTitle ?? 'MODALITÉS';
    $detailsRows = $detailsRows ?? [];
    $docMetaRows = $docMetaRows ?? [];
    $adresseLine = trim(implode(' · ', array_filter([$docTheme['adresse'] ?? '', $docTheme['complement_adresse'] ?? ''])));
    $telDisplay = $docTheme['telephones_display'] ?? '';
    $clientFont = (float) ($docTheme['taille_police_client'] ?? 8.0);
    $clientNameFont = round($clientFont * 1.2, 1);
    $clientWeight = !empty($docTheme['client_en_gras']) ? '700' : '400';
    $clientNameWeight = !empty($docTheme['client_en_gras']) ? '900' : '400';
@endphp

@if($m === 'corporate_bandeau')
    {{-- Style Zoho Books / QuickBooks Modern : 2 cartes asymétriques teintées à liseré latéral --}}
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px;">
        <tr>
            <td style="width: 48%; vertical-align: top; background-color: {{ $bg }}; border-left: 3.5px solid {{ $s }}; border-radius: 0 5px 5px 0; padding: 8px 11px;">
                <div style="font-size: 6.5pt; font-weight: bold; color: {{ $s }}; text-transform: uppercase; letter-spacing: 0.7px; margin-bottom: 3px;">
                    {{ $partyTitle }}
                </div>
                <div style="font-size: {{ $clientNameFont }}pt; font-weight: {{ $clientNameWeight }}; color: {{ $p }}; text-transform: uppercase;">
                    {{ $partyName }}
                </div>
                <div style="font-size: {{ $clientFont }}pt; font-weight: {{ $clientWeight }}; color: #334155; margin-top: 3px; line-height: 1.4;">
                    @foreach($partyLines as $line)
                        <div>{!! $line !!}</div>
                    @endforeach
                </div>
            </td>
            <td style="width: 4%;"></td>
            <td style="width: 48%; vertical-align: top; background-color: {{ $bg }}; border-left: 3.5px solid {{ $p }}; border-radius: 0 5px 5px 0; padding: 8px 11px;">
                <div style="font-size: 6.5pt; font-weight: bold; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.7px; margin-bottom: 3px;">
                    {{ $detailsTitle }}
                </div>
                <table style="width: 100%; border: none; font-size: 7.4pt; margin-top: 2px;">
                    @foreach($detailsRows as $row)
                        <tr>
                            <td style="color: #64748b; padding: 1.5px 0;">{{ $row['label'] }} :</td>
                            <td style="text-align: right; font-weight: 700; color: {{ $row['color'] ?? '#0f172a' }}; padding: 1.5px 0;">
                                @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>
@elseif($m === 'minimal_swiss')
    {{-- Style Pennylane / Factur-X : Références & RIB à gauche, Destinataire en fenêtre enveloppe à droite --}}
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 14px;">
        <tr>
            <td style="width: 48%; vertical-align: top; padding-right: 12px;">
                <div style="font-size: 6.2pt; font-weight: bold; color: {{ $s }}; text-transform: uppercase; letter-spacing: 1.1px; border-bottom: 1px solid #d4d4d8; padding-bottom: 2px; margin-bottom: 4px;">
                    RÉFÉRENCES &amp; {{ $detailsTitle }}
                </div>
                <table style="width: 100%; border: none; font-size: 7.3pt;">
                    @foreach($docMetaRows as $row)
                        <tr>
                            <td style="color: #71717a; padding: 1.5px 0; text-transform: uppercase; font-size: 6.4pt;">{{ $row['label'] }}</td>
                            <td style="text-align: right; font-weight: 700; color: {{ $p }}; padding: 1.5px 0;">
                                @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                            </td>
                        </tr>
                    @endforeach
                    @foreach($detailsRows as $row)
                        <tr>
                            <td style="color: #71717a; padding: 1.5px 0; text-transform: uppercase; font-size: 6.4pt;">{{ $row['label'] }}</td>
                            <td style="text-align: right; font-weight: 700; color: {{ $row['color'] ?? $p }}; padding: 1.5px 0;">
                                @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
                @if(!empty($docTheme['compte_bancaire']))
                    <div style="margin-top: 6px; padding: 4px 7px; border-left: 2.5px solid {{ $s }}; background-color: {{ $bg }}; font-size: 6.5pt; color: #3f3f46;">
                        <strong style="color: {{ $p }};">RIB / Règlement :</strong> {{ $docTheme['compte_bancaire'] }}
                    </div>
                @endif
            </td>
            <td style="width: 4%;"></td>
            <td style="width: 48%; vertical-align: top; border: 1.2px solid #d4d4d8; border-radius: 6px; background-color: #fafafa; padding: 10px 13px;">
                <div style="font-size: 6.2pt; font-weight: bold; color: {{ $s }}; text-transform: uppercase; letter-spacing: 1.2px; margin-bottom: 4px;">
                    DESTINATAIRE / {{ $partyTitle }}
                </div>
                <div style="font-size: {{ $clientNameFont }}pt; font-weight: {{ $clientNameWeight }}; color: {{ $p }}; text-transform: uppercase; line-height: 1.2;">
                    {{ $partyName }}
                </div>
                <div style="font-size: {{ $clientFont }}pt; font-weight: {{ $clientWeight }}; color: #52525b; margin-top: 4px; line-height: 1.45;">
                    @foreach($partyLines as $line)
                        <div>{!! $line !!}</div>
                    @endforeach
                </div>
            </td>
        </tr>
    </table>
@elseif($m === 'industriel_grille')
    {{-- Style Sage 100 / Dolibarr B2B : Double cadre Émetteur/Client + barre grille horizontale de métadonnées --}}
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 8px;">
        <tr>
            <td style="width: 48%; vertical-align: top; background-color: #f1f5f9; border: 1px solid #94a3b8; padding: 7px 10px;">
                <div style="font-size: 6.4pt; font-weight: 900; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.6px; border-bottom: 1px solid #94a3b8; padding-bottom: 2px; margin-bottom: 4px;">
                    ÉMETTEUR / ÉTABLISSEMENT
                </div>
                <div style="font-size: 9pt; font-weight: 900; color: {{ $p }}; text-transform: uppercase;">
                    {{ $docTheme['nom'] }}
                </div>
                <div style="font-size: 7.2pt; color: #334155; margin-top: 2px; line-height: 1.38;">
                    @if($adresseLine !== '') <div>{{ $adresseLine }}</div> @endif
                    @if($telDisplay !== '') <div>Tél : {{ $telDisplay }}</div> @endif
                    @if(!empty($docTheme['nif'])) <div>NIF : <strong>{{ $docTheme['nif'] }}</strong></div> @endif
                    @if(!empty($docTheme['rccm'])) <div>RCCM : <strong>{{ $docTheme['rccm'] }}</strong></div> @endif
                </div>
            </td>
            <td style="width: 4%;"></td>
            <td style="width: 48%; vertical-align: top; background-color: #ffffff; border: 1.6px solid {{ $p }}; padding: 7px 10px;">
                <div style="font-size: 6.4pt; font-weight: 900; color: {{ $s }}; text-transform: uppercase; letter-spacing: 0.6px; border-bottom: 1px solid {{ $p }}; padding-bottom: 2px; margin-bottom: 4px;">
                    {{ $partyTitle }}
                </div>
                <div style="font-size: {{ $clientNameFont }}pt; font-weight: {{ $clientNameWeight }}; color: {{ $p }}; text-transform: uppercase;">
                    {{ $partyName }}
                </div>
                <div style="font-size: {{ $clientFont }}pt; font-weight: {{ $clientWeight }}; color: #334155; margin-top: 2px; line-height: 1.38;">
                    @foreach($partyLines as $line)
                        <div>{!! $line !!}</div>
                    @endforeach
                </div>
            </td>
        </tr>
    </table>
    @php
        $gridCols = array_slice($detailsRows, 0, 4);
        $colCount = max(1, count($gridCols));
        $colWidth = round(100 / $colCount, 2);
    @endphp
    @if(!empty($gridCols))
        <table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }}; margin-bottom: 10px;">
            <tr>
                @foreach($gridCols as $row)
                    <th style="width: {{ $colWidth }}%; background-color: #e2e8f0; color: {{ $p }}; font-size: 6.2pt; font-weight: 900; text-transform: uppercase; border: 1px solid #64748b; padding: 3.5px 6px; text-align: left;">
                        {{ $row['label'] }}
                    </th>
                @endforeach
            </tr>
            <tr>
                @foreach($gridCols as $row)
                    <td style="border: 1px solid #64748b; padding: 4px 6px; font-size: 7.3pt; font-weight: 700; color: {{ $row['color'] ?? '#0f172a' }}; background-color: #ffffff;">
                        @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                    </td>
                @endforeach
            </tr>
        </table>
    @endif
@elseif($m === 'prestige_or')
    {{-- Style Odoo Prestige Centré : 2 cartouches symétriques encadrés à filet or supérieur --}}
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px;">
        <tr>
            <td style="width: 48%; vertical-align: top; border: 1px solid #d6d3d1; border-top: 2.5px solid {{ $s }}; background-color: #ffffff; padding: 8px 11px;">
                <div style="font-size: 6.4pt; font-weight: bold; color: {{ $s }}; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 3px;">
                    {{ $partyTitle }}
                </div>
                <div style="font-size: {{ $clientNameFont }}pt; font-weight: {{ $clientNameWeight }}; color: {{ $p }}; text-transform: uppercase;">
                    {{ $partyName }}
                </div>
                <div style="font-size: {{ $clientFont }}pt; font-weight: {{ $clientWeight }}; color: #57534e; margin-top: 3px; line-height: 1.4;">
                    @foreach($partyLines as $line)
                        <div>{!! $line !!}</div>
                    @endforeach
                </div>
            </td>
            <td style="width: 4%;"></td>
            <td style="width: 48%; vertical-align: top; border: 1px solid #d6d3d1; border-top: 2.5px solid {{ $s }}; background-color: #ffffff; padding: 8px 11px;">
                <div style="font-size: 6.4pt; font-weight: bold; color: {{ $s }}; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 3px;">
                    {{ $detailsTitle }}
                </div>
                <table style="width: 100%; border: none; font-size: 7.3pt; margin-top: 2px;">
                    @foreach($detailsRows as $row)
                        <tr>
                            <td style="color: #78716c; padding: 1.5px 0;">{{ $row['label'] }} :</td>
                            <td style="text-align: right; font-weight: bold; color: {{ $row['color'] ?? $p }}; padding: 1.5px 0;">
                                @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>
@elseif($m === 'dima_distribution')
    @if(!empty($skipPartyCard))
        @php
            $dimaCols = array_slice($detailsRows, 0, 4);
            $dimaColW = round(100 / max(1, count($dimaCols)), 2);
        @endphp
        @if(!empty($dimaCols))
            <table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }}; margin-bottom: 10px;">
                <tr>
                    @foreach($dimaCols as $idx => $row)
                        <th style="width: {{ $dimaColW }}%; background-color: #f8fafc; color: {{ $p }}; font-size: 6.3pt; font-weight: 800; text-transform: uppercase; border-bottom: 1px solid {{ $p }}; @if($idx > 0) border-left: 1px solid {{ $p }}; @endif padding: 4px 7px; text-align: left;">
                            {{ $row['label'] }}
                        </th>
                    @endforeach
                </tr>
                <tr>
                    @foreach($dimaCols as $idx => $row)
                        <td style="@if($idx > 0) border-left: 1px solid {{ $p }}; @endif padding: 5px 7px; font-size: 7.6pt; font-weight: 800; color: {{ $row['color'] ?? '#0f172a' }}; background-color: #ffffff;">
                            @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                        </td>
                    @endforeach
                </tr>
            </table>
        @endif
    @else
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 10px;">
            <tr>
                <td style="width: 48%; vertical-align: top; border: 1.2px solid {{ $p }}; background-color: #ffffff; padding: 8px 11px;">
                    <div style="font-size: 6.4pt; font-weight: 800; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid {{ $p }}; padding-bottom: 2px; margin-bottom: 4px;">
                        {{ $partyTitle }}
                    </div>
                    <div style="font-size: {{ $clientNameFont }}pt; font-weight: {{ $clientNameWeight }}; color: {{ $p }}; text-transform: uppercase;">
                        {{ $partyName }}
                    </div>
                    <div style="font-size: {{ $clientFont }}pt; font-weight: {{ $clientWeight }}; color: #334155; margin-top: 3px; line-height: 1.4;">
                        @foreach($partyLines as $line)
                            <div>{!! $line !!}</div>
                        @endforeach
                    </div>
                </td>
                <td style="width: 4%;"></td>
                <td style="width: 48%; vertical-align: top; border: 1.2px solid {{ $p }}; background-color: #ffffff; padding: 8px 11px;">
                    <div style="font-size: 6.4pt; font-weight: 800; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid {{ $p }}; padding-bottom: 2px; margin-bottom: 4px;">
                        {{ $detailsTitle }}
                    </div>
                    <table style="width: 100%; border: none; font-size: 7.4pt; margin-top: 2px;">
                        @foreach($detailsRows as $row)
                            <tr>
                                <td style="color: #475569; padding: 1.5px 0;">{{ $row['label'] }} :</td>
                                <td style="text-align: right; font-weight: 700; color: {{ $row['color'] ?? $p }}; padding: 1.5px 0;">
                                    @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            </tr>
        </table>
    @endif
@else
    {{-- Modèle Classique MalCom (default) --}}
    <table class="info-card-table">
        <tr>
            <td style="width: 48%; padding-right: 15px;">
                <div class="info-card">
                    <div class="info-card-title">{{ $partyTitle }}</div>
                    <div style="font-size: {{ $clientNameFont }}pt; font-weight: {{ $clientNameWeight }}; color: #0f172a; text-transform: uppercase; margin-top: 4px;">
                        {{ $partyName }}
                    </div>
                    <div style="font-size: {{ $clientFont }}pt; font-weight: {{ $clientWeight }}; color: #475569; margin-top: 3px; line-height: 1.35;">
                        @foreach($partyLines as $line)
                            <div>{!! $line !!}</div>
                        @endforeach
                    </div>
                </div>
            </td>
            <td style="width: 4%;"></td>
            <td style="width: 48%; padding-left: 15px;">
                <div class="info-card">
                    <div class="info-card-title">{{ $detailsTitle }}</div>
                    <table style="width: 100%; border: none; font-size: 7.5pt; margin-top: 4px;">
                        @foreach($detailsRows as $row)
                            <tr>
                                <td style="color: #64748b; padding: 1.5px 0;">{{ $row['label'] }} :</td>
                                <td style="text-align: right; font-weight: 700; color: {{ $row['color'] ?? '#0f172a' }}; padding: 1.5px 0;">
                                    @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            </td>
        </tr>
    </table>
@endif
