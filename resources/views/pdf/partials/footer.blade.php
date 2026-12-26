@php
    $docTheme = $docTheme ?? \App\Support\DocumentTheme::fromBoutique($boutique ?? null);
    $fiscalLine = trim((string) ($docTheme['fiscal_line'] ?? ''));
    $extraNote = trim((string) ($extraNote ?? ''));
    $boutiqueNom = trim((string) ($docTheme['nom'] ?? ($boutique->nom ?? 'MalCom')));
    $isLongNote = mb_strlen($extraNote, 'UTF-8') > 70 || str_contains($extraNote, "\n");
@endphp
<div class="doc-footer-fixed">
    @if($fiscalLine !== '')
        <div class="fiscal-line" style="font-weight: bold; color: {{ ($docTheme['modele'] ?? 'default') === 'carnet_uemoa' ? ($docTheme['primary'] ?? '#0b4ea2') : '#475569' }};">
            {{ $fiscalLine }}
        </div>
    @endif
    @if($extraNote !== '' && $isLongNote)
        <div style="margin-top: 2px;">{!! nl2br(e($extraNote)) !!}</div>
        <div style="margin-top: 1px; font-size: 6pt; color: #64748b;"><strong>{{ $boutiqueNom }}</strong></div>
    @else
        <div style="margin-top: 1px;">
            <strong>{{ $boutiqueNom }}</strong>
            @if($extraNote !== '')
                • {!! nl2br(e($extraNote)) !!}
            @endif
        </div>
    @endif
</div>
