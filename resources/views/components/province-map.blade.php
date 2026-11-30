@props([
    'counts' => [],     // province key => trips there, for the visited ones only
    'locked' => [],     // provinces only older trips reached, on a free traveler's map: striped, with no count
    'selected' => null, // the province to mark as the current one
])

{{--
    The country, a path to a province, filled by how often the traveler has been there, a shade deeper for each trip up
    to five. Every path is a button named with its province and count, so colour is never the only cue.

    It only draws. Clicks, keys, focus and the picked province are the wrapper's work (livewire/joiner/map-canvas),
    which also copies a province's outline into the empty rings at the end. Styles: "Your Philippines" in app.css.

    The outline data leaves out Pag-asa (Thitu), the inhabited seat of Kalayaan, Palawan: out at 114.3°E it is far
    off this box and would be under a pixel. It is drawn here as an inset instead, boxed at its own latitude in the
    empty sea west of northern Palawan. Its dot is one more island on Palawan's path, so it takes Palawan's fill,
    ring and click, and is no tab stop of its own.
--}}
@php
    // A circle of radius 6 around (59, 518), inside the frame below.
    $pagasa = 'M53 518a6 6 0 1 0 12 0a6 6 0 1 0-12 0Z';
    $reveal = 0; // the visited ones fill in one after another
@endphp

<svg {{ $attributes->class('province-map') }} viewBox="{{ \App\Support\Provinces::VIEWBOX }}"
     role="group" aria-label="Map of the Philippines, a button for each province">
    @if($locked)
        <defs>
            <pattern id="map-locked" patternUnits="userSpaceOnUse" width="9" height="9" patternTransform="rotate(45)">
                <rect width="9" height="9" fill="#E3DCCB" />
                <line x1="0" y1="0" x2="0" y2="9" stroke="#6F6A5E" stroke-width="5" />
            </pattern>
        </defs>
    @endif

    {{-- Under the provinces, so the dot is drawn over the frame. A tap on the frame or its label means Palawan. --}}
    <g class="map-inset" data-inset-of="palawan">
        <rect x="4" y="502" width="110" height="74" rx="6" />
        {{-- Hidden on its own, and read as the description of Palawan's button. --}}
        <text id="map-inset-pagasa" aria-hidden="true" x="59" y="545" text-anchor="middle"><tspan x="59">Pag-asa,</tspan> <tspan x="59" dy="1.1em">Kalayaan</tspan></text>
    </g>

    @foreach(\App\Support\Provinces::paths() as $province)
        @php
            $key = $province['key'];
            $trips = $counts[$key] ?? 0;
            $level = \App\Livewire\Joiner\Map::level($trips);
            $isLocked = in_array($key, $locked, true);
        @endphp
        <path d="{{ $province['d'] }}{{ $key === 'palawan' ? $pagasa : '' }}"
              class="province{{ $level ? " is-visited level-{$level}" : ($isLocked ? ' is-locked' : '') }}"
              data-province="{{ $key }}" dusk="province-{{ $key }}" role="button" tabindex="0"
              aria-label="{{ $province['name'] }}, {{ $isLocked ? 'locked, from an earlier trip' : ($trips ? $trips.' '.\Illuminate\Support\Str::plural('trip', $trips) : 'not visited') }}"
              @if($level) style="--i: {{ $reveal++ }}" @endif
              @if($key === 'palawan') aria-describedby="map-inset-pagasa" @endif
              @if($selected === $key) aria-current="true" @endif />
    @endforeach

    {{-- Last, so no neighbour covers them. Two strokes each, so that one of them shows on sand, terracotta and sea. --}}
    <g class="map-ring map-ring-selected" data-ring="selected" aria-hidden="true"><path /><path /></g>
    <g class="map-ring map-ring-focus" data-ring="focus" aria-hidden="true"><path /><path /></g>
</svg>
