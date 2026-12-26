@php
    $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
    $m = $docTheme['modele'] ?? 'default';
    $p = $docTheme['primary'] ?? '#0f172a';
    $s = $docTheme['secondary'] ?? '#4f46e5';
    $bg = $docTheme['accent_bg'] ?? '#f8fafc';
    $metaRows = $metaRows ?? [];
    $subtitleText = !empty($subtitleOverride) ? $subtitleOverride : ($docTheme['slogan'] ?? '');
    $adresseLine = trim(implode(' · ', array_filter([$docTheme['adresse'] ?? '', $docTheme['complement_adresse'] ?? ''])));
    $telDisplay = $docTheme['telephones_display'] ?? ($boutique->telephone ?? '');
    $heroAmount = $heroAmount ?? null;
    $heroAmountLabel = $heroAmountLabel ?? 'NET À PAYER';
    $hideHeaderMeta = $hideHeaderMeta ?? false;
    $enteteFont = (float) ($docTheme['taille_police_entete'] ?? 8.0);
    $enteteTitleFont = round($enteteFont * 1.7, 1);
    $enteteWeight = !empty($docTheme['entete_en_gras']) ? '700' : '400';
    $enteteTitleWeight = !empty($docTheme['entete_en_gras']) ? '900' : '600';
@endphp

@if($m === 'carnet_uemoa')
    <div class="carnet-header-box">
        <table style="width: 100%; border: none; border-collapse: collapse;">
            <tr>
                <td style="width: 24%; vertical-align: middle; text-align: left; padding-right: 8px;">
                    @if(!empty($docTheme['logo']))
                        <img src="{{ $docTheme['logo'] }}" style="max-height: 44px; max-width: 110px; object-fit: contain;">
                    @else
                        <span class="carnet-oval-badge">{{ $docTheme['sigle'] }}</span>
                    @endif
                </td>
                <td style="width: 76%; vertical-align: middle; text-align: center;">
                    <div style="font-size: {{ $enteteTitleFont }}pt; font-weight: {{ $enteteTitleWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.6px; line-height: 1.1;">
                        {{ $docTheme['nom'] }}
                    </div>
                    @if($subtitleText !== '')
                        <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: {{ $p }}; text-transform: uppercase; margin-top: 2px; line-height: 1.25;">
                            {{ $subtitleText }}
                        </div>
                    @endif
                    @if($adresseLine !== '')
                        <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: {{ $p }}; margin-top: 2px;">{{ $adresseLine }}</div>
                    @endif
                    <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: {{ $p }};">
                        @if($telDisplay !== '') Tél. : {{ $telDisplay }} @endif
                        @if(!empty($docTheme['ville_pays'])) &nbsp;—&nbsp; {{ $docTheme['ville_pays'] }} @endif
                    </div>
                </td>
            </tr>
        </table>
    </div>
    <table style="width: 100%; border: none; border-collapse: collapse; margin-bottom: 10px;">
        <tr>
            <td style="width: 58%; vertical-align: middle;">
                <span style="font-size: 12pt; font-weight: 900; color: {{ $p }}; text-transform: uppercase;">{{ $docTitle }}</span>
                @if(!empty($docNumber))
                    <span class="carnet-stamp-num">{{ $docNumber }}</span>
                @endif
            </td>
            <td style="width: 42%; text-align: right; vertical-align: middle; font-size: 7.5pt; color: {{ $p }};">
                <div>{{ $docTheme['ville'] }}, le <strong>{{ $docDate ?? now()->format('d/m/Y') }}</strong></div>
                @foreach($metaRows as $row)
                    <div>
                        {{ $row['label'] }} :
                        @if(!empty($row['is_html'])) {!! $row['value'] !!} @else <strong>{{ $row['value'] }}</strong> @endif
                    </div>
                @endforeach
            </td>
        </tr>
    </table>
@elseif($m === 'corporate_bandeau')
    {{-- Style Zoho Books / QuickBooks Modern : Hero bandeau + KPI montant + ruban horizontal de métadonnées --}}
    <table class="header-banner" style="width: 100%; border-collapse: collapse; margin-bottom: 8px;">
        <tr>
            <td style="width: 58%; vertical-align: middle;">
                @if(!empty($docTheme['logo']))
                    <div style="margin-bottom: 5px; background: #ffffff; display: inline-block; padding: 3px 6px; border-radius: 4px;">
                        <img src="{{ $docTheme['logo'] }}" style="max-height: 36px; max-width: 130px; object-fit: contain;">
                    </div>
                @endif
                <div style="font-size: {{ $enteteTitleFont }}pt; font-weight: {{ $enteteTitleWeight }}; color: #ffffff; text-transform: uppercase; letter-spacing: 0.5px;">
                    {{ $docTheme['nom'] }}
                </div>
                <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: #e2e8f0; text-transform: uppercase; letter-spacing: 0.7px; margin-top: 2px;">
                    {{ $subtitleText }}
                </div>
                <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: #e2e8f0; margin-top: 3px; line-height: 1.35;">
                    @if($adresseLine !== '') {{ $adresseLine }}<br> @endif
                    @if($telDisplay !== '') Tél : {{ $telDisplay }} @endif
                    @if(!empty($docTheme['email'])) &nbsp;|&nbsp; {{ $docTheme['email'] }} @endif
                </div>
            </td>
            <td style="width: 42%; text-align: right; vertical-align: middle;">
                <div class="doc-title-badge" style="color: #ffffff; text-align: right;">{{ $docTitle }}</div>
                @if(!empty($docNumber))
                    <div style="font-size: 8.8pt; font-weight: 800; color: #e2e8f0; margin-top: 2px; font-family: 'DejaVu Sans Mono', monospace;">{{ $docNumber }}</div>
                @endif
                @if(!empty($heroAmount))
                    <div style="display: inline-block; margin-top: 7px; background-color: #ffffff; border-left: 4px solid {{ $s }}; border-radius: 4px; padding: 5px 10px; text-align: right;">
                        <div style="font-size: 5.8pt; font-weight: 900; color: {{ $s }}; text-transform: uppercase; letter-spacing: 0.7px;">{{ $heroAmountLabel }}</div>
                        <div style="font-size: 11.5pt; font-weight: 900; color: {{ $p }}; margin-top: 1px;">{{ $heroAmount }}</div>
                    </div>
                @endif
            </td>
        </tr>
    </table>
    @if(!empty($metaRows))
        @php
            $mCols = array_slice($metaRows, 0, 4);
            $mWidth = round(100 / max(1, count($mCols)), 2);
        @endphp
        <table style="width: 100%; border-collapse: collapse; background-color: {{ $bg }}; border: 1px solid #cbd5e1; margin-bottom: 12px;">
            <tr>
                @foreach($mCols as $idx => $row)
                    <td style="width: {{ $mWidth }}%; padding: 5px 8px; vertical-align: top; @if($idx > 0) border-left: 1px solid #cbd5e1; @endif">
                        <div style="font-size: 5.8pt; font-weight: bold; color: {{ $s }}; text-transform: uppercase; letter-spacing: 0.6px;">{{ $row['label'] }}</div>
                        <div style="font-size: 7.4pt; font-weight: 800; color: {{ $p }}; margin-top: 1px;">
                            @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif
@elseif($m === 'minimal_swiss')
    {{-- Style Pennylane / Factur-X : Liseré vertical gauche + grand titre éditorial à droite --}}
    <table style="width: 100%; border-collapse: collapse; border-bottom: 1px solid #e4e4e7; padding-bottom: 10px; margin-bottom: 12px;">
        <tr>
            <td style="width: 56%; vertical-align: top; border-left: 4px solid {{ $p }}; padding: 2px 0 6px 11px;">
                @if(!empty($docTheme['logo']))
                    <div style="margin-bottom: 4px;">
                        <img src="{{ $docTheme['logo'] }}" style="max-height: 36px; max-width: 130px; object-fit: contain;">
                    </div>
                @endif
                <div style="font-size: {{ $enteteTitleFont }}pt; font-weight: {{ $enteteTitleWeight }}; color: {{ $p }}; letter-spacing: 0.2px; text-transform: uppercase;">
                    {{ $docTheme['nom'] }}
                </div>
                <div style="font-size: {{ round(max(6.0, $enteteFont - 0.8), 1) }}pt; font-weight: {{ $enteteWeight }}; color: {{ $s }}; text-transform: uppercase; letter-spacing: 1.3px; margin-top: 2px;">
                    {{ $subtitleText }}
                </div>
                <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: #71717a; margin-top: 4px; line-height: 1.35;">
                    @if($adresseLine !== '') {{ $adresseLine }}<br> @endif
                    @if($telDisplay !== '') {{ $telDisplay }} @endif
                    @if(!empty($docTheme['email'])) · {{ $docTheme['email'] }} @endif
                    @if(!empty($docTheme['fiscal_line'])) <div style="margin-top: 2px; color: #52525b;">{{ $docTheme['fiscal_line'] }}</div> @endif
                </div>
            </td>
            <td style="width: 44%; text-align: right; vertical-align: top; padding-bottom: 6px;">
                <div class="doc-title-badge" style="font-size: 15pt; letter-spacing: 2px; color: {{ $p }};">{{ $docTitle }}</div>
                @if(!empty($docNumber))
                    <div style="display: inline-block; margin-top: 5px; background-color: {{ $bg }}; border: 1px solid #d4d4d8; border-radius: 3px; padding: 3px 8px; font-family: 'DejaVu Sans Mono', monospace; font-size: 8.5pt; font-weight: bold; color: {{ $p }};">
                        {{ $docNumber }}
                    </div>
                @endif
                @if(!$hideHeaderMeta && !empty($metaRows))
                    <div style="font-size: 6.8pt; color: #52525b; margin-top: 5px; line-height: 1.45;">
                        @foreach($metaRows as $row)
                            <div>
                                <span style="text-transform: uppercase; font-size: 5.8pt; letter-spacing: 0.5px; color: #71717a;">{{ $row['label'] }}</span>
                                &nbsp;
                                @if(!empty($row['is_html'])) {!! $row['value'] !!} @else <strong style="color: {{ $p }};">{{ $row['value'] }}</strong> @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </td>
        </tr>
    </table>
@elseif($m === 'industriel_grille')
    {{-- Style Sage 100 / Dolibarr B2B : Identité émetteur à gauche + Boîte de référence épaisse à droite --}}
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 10px;">
        <tr>
            <td style="width: 58%; vertical-align: middle; padding-right: 12px;">
                <table style="width: 100%; border: none; border-collapse: collapse;">
                    <tr>
                        <td style="width: 22%; vertical-align: middle; padding-right: 8px;">
                            @if(!empty($docTheme['logo']))
                                <img src="{{ $docTheme['logo'] }}" style="max-height: 44px; max-width: 96px; object-fit: contain;">
                            @else
                                <div style="font-size: 12pt; font-weight: 900; color: {{ $p }}; border: 2px solid {{ $p }}; padding: 6px 4px; text-align: center; background-color: {{ $bg }};">
                                    {{ $docTheme['sigle'] }}
                                </div>
                            @endif
                        </td>
                        <td style="width: 78%; vertical-align: middle;">
                            <div style="font-size: {{ $enteteTitleFont }}pt; font-weight: {{ $enteteTitleWeight }}; color: {{ $p }}; text-transform: uppercase; line-height: 1.15;">{{ $docTheme['nom'] }}</div>
                            <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: {{ $s }}; text-transform: uppercase; margin-top: 2px;">{{ $subtitleText }}</div>
                            <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: #475569; margin-top: 2px;">
                                @if($adresseLine !== '') {{ $adresseLine }} @endif
                                @if($telDisplay !== '') · Tél : {{ $telDisplay }} @endif
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="width: 42%; vertical-align: top; border: 1.8px solid {{ $p }}; background-color: {{ $bg }}; padding: 7px 10px;">
                <div class="doc-title-badge" style="text-align: left; color: {{ $s }}; font-size: 11pt; margin-bottom: 2px;">{{ $docTitle }}</div>
                @if(!empty($docNumber))
                    <div style="font-family: 'DejaVu Sans Mono', monospace; font-size: 9pt; font-weight: 900; color: {{ $p }}; border-bottom: 1px solid #94a3b8; padding-bottom: 3px; margin-bottom: 3px;">
                        N° : {{ $docNumber }}
                    </div>
                @endif
                <table style="width: 100%; border: none; font-size: 6.9pt; color: #334155;">
                    @foreach($metaRows as $row)
                        <tr>
                            <td style="color: #64748b; padding: 1px 0;">{{ $row['label'] }} :</td>
                            <td style="text-align: right; font-weight: 700; color: {{ $p }}; padding: 1px 0;">
                                @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>
@elseif($m === 'prestige_or')
    {{-- Style Odoo Prestige Centré : Blason monogramme centré Serif + double filet + ruban titre encadré --}}
    <div class="prestige-header">
        @if(!empty($docTheme['logo']))
            <div style="margin-bottom: 5px;">
                <img src="{{ $docTheme['logo'] }}" style="max-height: 44px; max-width: 140px; object-fit: contain;">
            </div>
        @else
            <div style="margin-bottom: 4px;">
                <span style="display: inline-block; border: 1.5px solid {{ $s }}; padding: 3px 10px; font-size: 10pt; font-weight: bold; color: {{ $s }}; letter-spacing: 2px;">
                    {{ $docTheme['sigle'] }}
                </span>
            </div>
        @endif
        <div style="font-size: {{ $enteteTitleFont }}pt; font-weight: {{ $enteteTitleWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 2px;">
            {{ $docTheme['nom'] }}
        </div>
        <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: {{ $s }}; text-transform: uppercase; letter-spacing: 1.8px; margin-top: 2px;">
            {{ $subtitleText }}
        </div>
        <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: #57534e; margin-top: 3px;">
            @if($adresseLine !== '') {{ $adresseLine }} @endif
            @if($telDisplay !== '') · Tél : {{ $telDisplay }} @endif
            @if(!empty($docTheme['email'])) · {{ $docTheme['email'] }} @endif
        </div>
    </div>
    <div class="prestige-subrule" style="margin-bottom: 6px;"></div>
    <div style="background-color: {{ $bg }}; border-top: 1.2px solid {{ $s }}; border-bottom: 1.2px solid {{ $s }}; padding: 5px 10px; text-align: center; margin-bottom: 10px;">
        <div class="doc-title-badge" style="text-align: center; color: {{ $s }}; font-size: 11.5pt; letter-spacing: 2px; margin-bottom: 2px;">
            — {{ $docTitle }}@if(!empty($docNumber)) &nbsp;&bull;&nbsp; {{ $docNumber }}@endif —
        </div>
        @if(!empty($metaRows))
            <div style="font-size: 7pt; color: #44403c;">
                @foreach($metaRows as $idx => $row)
                    @if($idx > 0) &nbsp;&bull;&nbsp; @endif
                    <span style="color: #78716c;">{{ $row['label'] }} :</span>
                    @if(!empty($row['is_html'])) {!! $row['value'] !!} @else <strong>{{ $row['value'] }}</strong> @endif
                @endforeach
            </div>
        @endif
    </div>
@elseif($m === 'dima_distribution')
    {{-- Style Distribution & Négoce : identité encadrée gauche + cadre client/métadonnées droite + onglet n° & date longue --}}
    @php
        $dimaDateCarbon = isset($docDateRaw) ? \Carbon\Carbon::parse($docDateRaw) : now();
        $dimaDateLongFr = $dimaDateCarbon->locale('fr')->translatedFormat('l d F Y');
        $dimaAttach = !empty($dimaAttachToTable);
        $dimaClientBox = is_array($headerClientBox ?? null) ? $headerClientBox : null;
        $clientFontH = (float) ($docTheme['taille_police_client'] ?? 8.0);
        $clientNameFontH = round($clientFontH * 1.2, 1);
        $clientWeightH = !empty($docTheme['client_en_gras']) ? '700' : '400';
        $clientNameWeightH = !empty($docTheme['client_en_gras']) ? '900' : '400';
    @endphp
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 8px;">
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
                <div style="font-size: {{ round($enteteFont * 1.45, 1) }}pt; font-weight: {{ $enteteTitleWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 5px;">
                    {{ $docTheme['nom'] ?? ($boutique->nom ?? 'MA BOUTIQUE') }}
                </div>
                <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: #1e293b; line-height: 1.42;">
                    @if(!empty($docTheme['adresse']))
                        <div>{{ $docTheme['adresse'] }}</div>
                    @endif
                    @if(!empty($docTheme['complement_adresse']))
                        <div>{{ $docTheme['complement_adresse'] }}</div>
                    @endif
                    @if(!empty($docTheme['ville_pays']))
                        <div>{{ $docTheme['ville_pays'] }}</div>
                    @endif
                    @if($telDisplay !== '')
                        <div>Tél : {{ $telDisplay }}</div>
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
                @if($subtitleText !== '')
                    <div style="font-size: 6.5pt; color: #475569; margin-top: 6px; line-height: 1.35;">
                        {{ $subtitleText }}
                    </div>
                @endif
            </td>

            <td style="width: 50%; vertical-align: top; padding-top: 22px;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 100%; border: 1.2px solid {{ $p }}; padding: 10px 14px; vertical-align: top;">
                            @if($dimaClientBox !== null)
                                @if(!empty($dimaClientBox['visible']))
                                    <div style="font-size: {{ $clientNameFontH }}pt; font-weight: {{ $clientNameWeightH }}; color: {{ $p }}; text-transform: uppercase; margin-bottom: 4px;">
                                        {{ $dimaClientBox['nom'] ?? '' }}
                                    </div>
                                    @if(!empty($dimaClientBox['adresse']))
                                        <div style="font-size: {{ $clientFontH }}pt; font-weight: {{ $clientWeightH }}; color: #0f172a; text-transform: uppercase; line-height: 1.35;">
                                            {{ $dimaClientBox['adresse'] }}
                                        </div>
                                    @endif
                                    @if(!empty($dimaClientBox['telephone']))
                                        <div style="font-size: {{ $clientFontH }}pt; font-weight: {{ $clientWeightH }}; color: #334155; margin-top: 5px;">
                                            Tél. : {{ $dimaClientBox['telephone'] }}
                                        </div>
                                    @endif
                                @else
                                    <div style="font-size: 8pt; color: #64748b; padding: 16px 0;">&nbsp;</div>
                                @endif
                            @else
                                @if(!empty($metaRows))
                                    <table style="width: 100%; border: none; font-size: 7.6pt; color: #1e293b;">
                                        @foreach($metaRows as $row)
                                            <tr>
                                                <td style="color: #475569; padding: 2px 6px 2px 0; font-weight: 600;">{{ $row['label'] }} :</td>
                                                <td style="text-align: right; font-weight: 800; color: {{ $p }}; padding: 2px 0;">
                                                    @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </table>
                                @endif
                                @if(!empty($heroAmount))
                                    <div style="margin-top: 6px; padding-top: 5px; border-top: 1px solid {{ $p }}; text-align: right;">
                                        <span style="font-size: 6.4pt; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.4px;">{{ $heroAmountLabel }} :</span>
                                        <strong style="font-size: 10pt; font-weight: 900; color: {{ $p }}; margin-left: 6px;">{{ $heroAmount }}</strong>
                                    </div>
                                @endif
                            @endif
                        </td>
                    </tr>
                </table>
                @if($dimaClientBox !== null && !empty($dimaClientBox['visible']) && (!empty($dimaClientBox['rccm']) || !empty($dimaClientBox['nif'])))
                    <div style="margin-top: 5px; font-size: 7.3pt; color: #0f172a; line-height: 1.4;">
                        @if(!empty($dimaClientBox['rccm']))
                            <div><strong>N° RCCM :</strong> {{ $dimaClientBox['rccm'] }}</div>
                        @endif
                        @if(!empty($dimaClientBox['nif']))
                            <div><strong>N° NIF :</strong> {{ $dimaClientBox['nif'] }}</div>
                        @endif
                    </div>
                @endif
            </td>
        </tr>
    </table>

    <table style="width: 100%; border-collapse: collapse; margin-top: 6px; margin-bottom: {{ $dimaAttach ? '0' : '10px' }};">
        <tr>
            <td style="width: 52%; padding: 0; vertical-align: bottom;">
                <table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }}; @if($dimaAttach) border-bottom: none; @endif">
                    <tr>
                        <td style="padding: 4px 10px; font-size: 8.2pt; font-weight: 900; color: {{ $p }}; text-transform: uppercase; {{ !empty($docNumber) ? 'width: 60%;' : 'width: 100%;' }}">
                            {{ $docTitle }}
                        </td>
                        @if(!empty($docNumber))
                            <td style="padding: 4px 10px; font-size: 8.4pt; font-weight: 900; color: {{ $p }}; font-family: 'DejaVu Sans Mono', monospace; text-align: right; white-space: nowrap;">
                                {{ $docNumber }}
                            </td>
                        @endif
                    </tr>
                </table>
            </td>
            <td style="width: 48%; text-align: right; vertical-align: bottom; padding: 0 2px 5px 8px; font-size: 8.2pt; font-weight: 700; font-style: italic; color: {{ $p }};">
                {{ $dimaDateLongFr }}
            </td>
        </tr>
    </table>
@else
    {{-- Modèle Classique MalCom (default) --}}
    <table class="header-table">
        <tr>
            <td style="width: 58%;">
                @if(!empty($docTheme['logo']))
                    <div style="margin-bottom: 6px;">
                        <img src="{{ $docTheme['logo'] }}" style="max-height: 44px; max-width: 150px; object-fit: contain;">
                    </div>
                @endif
                <div style="font-size: {{ $enteteTitleFont }}pt; font-weight: {{ $enteteTitleWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.5px;">
                    {{ $docTheme['nom'] }}
                </div>
                <div style="font-size: {{ $enteteFont }}pt; color: {{ $s }}; font-weight: {{ $enteteWeight }}; text-transform: uppercase; letter-spacing: 0.8px; margin-top: 2px;">
                    {{ $subtitleText }}
                </div>
                <div style="font-size: {{ $enteteFont }}pt; font-weight: {{ $enteteWeight }}; color: #64748b; margin-top: 5px; line-height: 1.4;">
                    @if($adresseLine !== '') <div>{{ $adresseLine }}</div> @endif
                    <div>Tél : {{ $telDisplay !== '' ? $telDisplay : '+223 00 00 00 00' }} @if(!empty($docTheme['email'])) | Email : {{ $docTheme['email'] }} @endif</div>
                    @if(!empty($docTheme['nif']) || !empty($docTheme['rccm']) || !empty($docTheme['compte_bancaire']))
                        <div style="font-size: 7pt; color: #94a3b8; margin-top: 2px;">
                            @if(!empty($docTheme['nif'])) <span>NIF : <strong>{{ $docTheme['nif'] }}</strong></span> @endif
                            @if(!empty($docTheme['rccm'])) <span style="margin-left: 8px;">RCCM : <strong>{{ $docTheme['rccm'] }}</strong></span> @endif
                            @if(!empty($docTheme['compte_bancaire'])) <span style="margin-left: 8px;">Compte : <strong>{{ $docTheme['compte_bancaire'] }}</strong></span> @endif
                        </div>
                    @endif
                </div>
            </td>
            <td style="width: 42%; text-align: right;">
                <div class="doc-title-badge">{{ $docTitle }}</div>
                <table style="width: 100%; border: none; font-size: 7.5pt; margin-top: 5px;">
                    @foreach($metaRows as $row)
                        <tr>
                            <td style="text-align: right; color: #64748b; padding: 1.5px 4px;">{{ $row['label'] }} :</td>
                            <td style="text-align: right; font-weight: 700; color: #0f172a; padding: 1.5px 0;">
                                @if(!empty($row['is_html'])) {!! $row['value'] !!} @else {{ $row['value'] }} @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>
@endif
