@php
    $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
    $m = $docTheme['modele'] ?? 'default';
    $p = $docTheme['primary'] ?? '#0f172a';
    $s = $docTheme['secondary'] ?? '#4f46e5';
    $bg = $docTheme['accent_bg'] ?? '#f8fafc';
    $devise = $docTheme['devise'] ?? 'FCFA';
    $sigClient = $sigClientLabel ?? ($docTheme['libelle_signature_client'] ?? 'Pour le Client');
    $sigBoutique = $sigBoutiqueLabel ?? ($docTheme['libelle_signature_boutique'] ?? 'Pour la Boutique');
    $amountWordsValue = $amountWords ?? null;
    $threeVisas = $threeVisas ?? null;
    $sigHeight = (strtoupper((string) ($paperSize ?? 'A4')) === 'A5') ? '48px' : '58px';
    $sigFont = (float) ($docTheme['taille_police_signatures'] ?? 7.5);
    $sigWeight = !empty($docTheme['signatures_en_gras']) ? '700' : '400';
@endphp

<div class="doc-closing-block">
    @if(!empty($docTheme['afficher_montant_lettres']) && $amountWordsValue !== null)
        <div class="amount-words-bar">
            <span class="amount-words-label">{{ $amountWordsPrefix ?? 'Arrêté le présent document à la somme de :' }}</span>
            <strong>{{ \App\Support\DocumentTheme::montantEnLettres((float) $amountWordsValue, $devise) }}</strong>
        </div>
    @endif

    <div class="signatures-pinned-bottom">
        @if($m === 'industriel_grille')
            @php
                $visaTitles = is_array($threeVisas) && count($threeVisas) === 3
                    ? $threeVisas
                    : ['Visa Magasin / Préparation', $sigBoutique, $sigClient];
            @endphp
            <table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }};">
                <tr>
                    @foreach($visaTitles as $vt)
                        <th style="width: 33.33%; background-color: #e2e8f0; color: {{ $p }}; border: 1px solid #64748b; padding: 4px 6px; font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; text-transform: uppercase; text-align: center;">
                            {{ $vt }}
                        </th>
                    @endforeach
                </tr>
                <tr>
                    <td style="border: 1px solid #64748b; height: {{ $sigHeight }}; background-color: #ffffff;">&nbsp;</td>
                    <td style="border: 1px solid #64748b; height: {{ $sigHeight }}; background-color: #ffffff;">&nbsp;</td>
                    <td style="border: 1px solid #64748b; height: {{ $sigHeight }}; background-color: #ffffff;">&nbsp;</td>
                </tr>
            </table>
        @elseif(is_array($threeVisas) && count($threeVisas) === 3)
            <table class="signatures-table">
                <tr>
                    @foreach($threeVisas as $vt)
                        <td style="width: 33.33%;">
                            <div class="signature-title">{{ $vt }}</div>
                            <div class="signature-line" style="width: 135px; margin-top: {{ $sigHeight }};"></div>
                        </td>
                    @endforeach
                </tr>
            </table>
        @elseif($m === 'corporate_bandeau')
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="width: 47%; vertical-align: top; background-color: {{ $bg }}; border: 1px solid #cbd5e1; border-top: 2.5px solid {{ $p }}; border-radius: 5px; padding: 7px 10px;">
                        <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; text-transform: uppercase; color: {{ $p }}; letter-spacing: 0.4px; text-align: center;">{{ $sigClient }}</div>
                        <div style="height: 54px; border-bottom: 1px dashed #94a3b8; margin: 4px 12px 2px 12px;"></div>
                    </td>
                    <td style="width: 6%;"></td>
                    <td style="width: 47%; vertical-align: top; background-color: {{ $bg }}; border: 1px solid #cbd5e1; border-top: 2.5px solid {{ $s }}; border-radius: 5px; padding: 7px 10px;">
                        <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; text-transform: uppercase; color: {{ $s }}; letter-spacing: 0.4px; text-align: center;">{{ $sigBoutique }}</div>
                        <div style="height: 54px; border-bottom: 1px dashed #94a3b8; margin: 4px 12px 2px 12px;"></div>
                    </td>
                </tr>
            </table>
        @elseif($m === 'prestige_or')
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="width: 47%; vertical-align: top; border: 1px solid #d6d3d1; border-bottom: 2px solid {{ $s }}; background-color: #ffffff; padding: 7px 10px;">
                        <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; text-transform: uppercase; color: {{ $p }}; letter-spacing: 0.8px; text-align: center;">{{ $sigClient }}</div>
                        <div style="height: 56px;"></div>
                    </td>
                    <td style="width: 6%;"></td>
                    <td style="width: 47%; vertical-align: top; border: 1px solid #d6d3d1; border-bottom: 2px solid {{ $s }}; background-color: #ffffff; padding: 7px 10px;">
                        <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; text-transform: uppercase; color: {{ $p }}; letter-spacing: 0.8px; text-align: center;">{{ $sigBoutique }}</div>
                        <div style="height: 56px;"></div>
                    </td>
                </tr>
            </table>
        @elseif($m === 'minimal_swiss')
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="width: 46%; text-align: left; vertical-align: top; padding: 0;">
                        <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; text-transform: uppercase; color: {{ $s }}; letter-spacing: 0.9px;">{{ $sigClient }}</div>
                        <div style="height: 56px; border-bottom: 1px solid {{ $p }};"></div>
                    </td>
                    <td style="width: 8%;"></td>
                    <td style="width: 46%; text-align: left; vertical-align: top; padding: 0;">
                        <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; text-transform: uppercase; color: {{ $s }}; letter-spacing: 0.9px;">{{ $sigBoutique }}</div>
                        <div style="height: 56px; border-bottom: 1px solid {{ $p }};"></div>
                    </td>
                </tr>
            </table>
        @elseif($m === 'dima_distribution')
            @php
                $dimaSigH = (strtoupper((string) ($paperSize ?? 'A4')) === 'A5') ? '38px' : '52px';
            @endphp
            <table style="width: 100%; border-collapse: collapse; border: 1.2px solid {{ $p }}; margin-top: 4px;">
                <tr>
                    <td style="width: 50%; border-right: 1.2px solid {{ $p }}; padding: 7px 10px; vertical-align: top;">
                        <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.4px;">
                            {{ $sigClient }}
                        </div>
                        <div style="height: {{ $dimaSigH }};">&nbsp;</div>
                        <div style="font-size: {{ round(max(6.0, $sigFont - 0.6), 1) }}pt; color: #475569;">Signature et cachet</div>
                    </td>
                    <td style="width: 50%; padding: 7px 10px; vertical-align: top;">
                        <div style="font-size: {{ $sigFont }}pt; font-weight: {{ $sigWeight }}; color: {{ $p }}; text-transform: uppercase; letter-spacing: 0.4px;">
                            {{ $sigBoutique }}
                        </div>
                        <div style="height: {{ $dimaSigH }};">&nbsp;</div>
                        <div style="font-size: {{ round(max(6.0, $sigFont - 0.6), 1) }}pt; color: #475569;">Signature et cachet</div>
                    </td>
                </tr>
            </table>
        @else
            <table class="signatures-table">
                <tr>
                    <td>
                        <div class="signature-title">{{ $sigClient }}</div>
                        <div class="signature-line" style="margin-top: {{ $sigHeight }};"></div>
                    </td>
                    <td>
                        <div class="signature-title">{{ $sigBoutique }}</div>
                        <div class="signature-line" style="margin-top: {{ $sigHeight }};"></div>
                    </td>
                </tr>
            </table>
        @endif
    </div>
</div>
