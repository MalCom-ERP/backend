@php
    /** @var array{key:string,label:string,tone:string,days:?int} $state */
@endphp
<span class="badge tone-{{ $state['tone'] }}">
    <i class="bi {{ match($state['key']) {
        'active' => 'bi-check-circle-fill',
        'illimitee' => 'bi-infinity',
        'bientot' => 'bi-hourglass-split',
        'expiree' => 'bi-x-circle-fill',
        default => 'bi-pause-circle-fill',
    } }}"></i>
    {{ $state['label'] }}
</span>
