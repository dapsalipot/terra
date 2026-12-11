@props(['spots'])

{{-- Where to meet, for the emails that say when: each pickup point with its time, address, note and a way to get there. Links only, no map image and never the key. --}}
@foreach($spots as $spot)
    <p style="margin:14px 0;">
        @if($spot->time_label)<strong>Meet at {{ $spot->time_label }}</strong><br>@endif
        {{ $spot->label }}@if($where = $spot->fullAddress()) · {{ $where }}@endif
        @if($spot->note)<br><span style="color:#8A857A;">{{ $spot->note }}</span>@endif
        @if($spot->directions_link)<br><a href="{{ $spot->directions_link }}" style="color:#2C3826;">Directions</a>@endif
    </p>
@endforeach
