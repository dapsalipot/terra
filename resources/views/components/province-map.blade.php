@props([
    'counts' => [],     // province key => trips there, for the visited ones only
    'veiled' => [],     // provinces only older trips reached, on a free traveler's map: striped, with no count
    'selected' => null, // the province to mark as the current one
    'noun' => 'trip',           // what a count is a count of, as the path's name says it
    'none' => 'not visited',    // and what it says for none
    'badges' => false,          // the count drawn on each province that has one, and a pin to drop on one
])

{{--
    The country, a path to a province. One the traveler has not been to is locked: dark, dotted moss. One they have is
    unlocked: filled by how often, a shade deeper for each trip up to five, with a pale edge and a soft glow. On a free
    map, one only older trips reached is veiled: terracotta stripes over the locked moss. Texture as well as colour tells
    the three apart, and every path is a button named with its province and count, so neither is the only cue.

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
    $marks = $badges ? \App\Support\Provinces::marks($counts) : [];
@endphp

<svg {{ $attributes->class('province-map') }} viewBox="{{ \App\Support\Provinces::VIEWBOX }}"
     role="group" aria-label="Map of the Philippines, a button for each province">
    {{-- Always here, as every province's fill points at one of them. Their colours are in the stylesheet (--map-empty and the rest). --}}
    <defs>
        <pattern id="map-locked" patternUnits="userSpaceOnUse" width="6" height="6">
            <rect width="6" height="6" class="map-tile" />
            <circle cx="3" cy="3" r=".9" class="map-tile-dot" />
        </pattern>
        {{-- The same under a pointer: a shade lighter, as a province is lit when it is about to be picked. --}}
        <pattern id="map-locked-lit" patternUnits="userSpaceOnUse" width="6" height="6" style="--map-empty: #566649; --map-dot: #7B8D66">
            <rect width="6" height="6" class="map-tile" />
            <circle cx="3" cy="3" r=".9" class="map-tile-dot" />
        </pattern>
        <pattern id="map-veiled" patternUnits="userSpaceOnUse" width="8" height="8" patternTransform="rotate(45)">
            <rect width="8" height="8" class="map-tile" />
            <rect width="3.2" height="8" class="map-tile-veil" />
        </pattern>
        {{-- The light round a visited province. Its region is wide, as a thin island's box is only a few units across. --}}
        <filter id="map-glow" x="-40%" y="-40%" width="180%" height="180%" color-interpolation-filters="sRGB">
            <feGaussianBlur in="SourceAlpha" stdDeviation="2.4" result="blur" />
            <feFlood flood-color="#ECA98C" flood-opacity=".55" />
            <feComposite in2="blur" operator="in" result="glow" />
            <feMerge><feMergeNode in="glow" /><feMergeNode in="SourceGraphic" /></feMerge>
        </filter>
    </defs>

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
            $isVeiled = in_array($key, $veiled, true);
            $at = $marks[$province['key']] ?? null;
            // With badges, only a province with something in it opens anything: the rest are not buttons or tab stops.
            $press = ! $badges || $trips;
        @endphp
        <path d="{{ $province['d'] }}{{ $key === 'palawan' ? $pagasa : '' }}"
              class="province{{ $level ? " is-visited level-{$level}" : ($isVeiled ? ' is-veiled' : '') }}"
              data-province="{{ $key }}" @if($at) data-x="{{ $at[0] }}" data-y="{{ $at[1] }}" @endif dusk="province-{{ $key }}" @if($press) role="button" tabindex="0" @endif
              aria-label="{{ $province['name'] }}, {{ $isVeiled ? 'from an earlier trip' : ($trips ? $trips.' '.\Illuminate\Support\Str::plural($noun, $trips) : $none) }}"
              @if($level) style="--i: {{ $reveal++ }}" @endif
              @if($key === 'palawan') aria-describedby="map-inset-pagasa" @endif
              @if($selected === $key) aria-current="true" @endif />
    @endforeach

    {{-- Over every province, so a neighbour never covers a number. They take no pointer: a tap goes to the province. --}}
    @if($badges)
        @foreach($marks as $key => [$x, $y])
            <g class="map-badge" aria-hidden="true" transform="translate({{ $x }} {{ $y }})">
                <circle r="14" /><text text-anchor="middle" dominant-baseline="central">{{ $counts[$key] }}</text>
            </g>
        @endforeach
        <g class="map-pin" data-pin aria-hidden="true" style="display: none">
            <path d="M0 0C-4-10-13-16-13-27a13 13 0 0 1 26 0C13-16 4-10 0 0Z" /><circle cy="-27" r="4.5" />
        </g>
    @endif

    {{-- Last, so no neighbour covers them. Two strokes each, so that one of them shows on sand, terracotta and sea. --}}
    <g class="map-ring map-ring-selected" data-ring="selected" aria-hidden="true"><path /><path /></g>
    <g class="map-ring map-ring-focus" data-ring="focus" aria-hidden="true"><path /><path /></g>
</svg>
