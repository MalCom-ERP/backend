@php
    $fiscalLine = $docTheme['fiscal_line'] ?? '';
    $extraNote = $extraNote ?? '';
@endphp
<div class="doc-footer-fixed">
    @if($fiscalLine !== '')
        <div class="fiscal-line" style="font-weight: bold; color: {{ ($docTheme['modele'] ?? 'default') === 'carnet_uemoa' ? ($docTheme['primary'] ?? '#0b4ea2') : '#475569' }};">
            {{ $fiscalLine }}
        </div>
    @endif
    <div style="margin-top: 1px;">
        <strong>{{ $docTheme['nom'] ?? ($boutique->nom ?? 'MalCom') }}</strong>
        @if($extraNote !== '')
            • {{ $extraNote }}
        @endif
    </div>
</div>
