{{-- ═══════════════════════════════ PLACES AND YOUR MAP ═══════════════════════
     Places to go, then your own map with everything a joiner account does, below the real trips. Nothing here pretends
     to be a trip or counts what is not there yet. The pictures are close-ups of the real province outlines, as the project has photos of Mount Pulag
     only. --}}
<x-scroller title="Where to next?" :href="route('trips.index')" class="mt-10 md:mt-14" dusk="destinations">
    @foreach([
        ['mt-pulag', 'Mt. Pulag', 'benguet', 'Benguet', 'Hiking'],
        ['el-nido', 'El Nido', 'palawan', 'Palawan', 'Islands'],
        ['siargao', 'Siargao', 'surigao-del-norte', 'Surigao del Norte', 'Surf'],
        ['boracay', 'Boracay', 'aklan', 'Aklan', 'Beaches'],
        ['mayon', 'Mayon Volcano', 'albay', 'Albay', 'Hiking'],
        ['moalboal', 'Moalboal', 'cebu', 'Cebu', 'Islands'],
    ] as [$art, $place, $province, $provinceName, $kind])
        <div class="{{ $tripSlot }} stagger-in" style="--i:{{ $loop->index }}">
            <a href="{{ route('trips.index', ['province' => $province]) }}" class="group block">
                <div class="aspect-square overflow-hidden rounded-2xl bg-pine">
                    <img src="{{ asset("images/places/{$art}.svg") }}" alt="" width="600" height="600" loading="lazy"
                         class="h-full w-full object-cover transition duration-500 group-hover:scale-105 motion-reduce:transform-none">
                </div>
                <h3 class="mt-3 font-semibold leading-snug">{{ $place }}</h3>
                <p class="text-sm text-ink/65">{{ $provinceName }} · {{ $kind }}</p>
            </a>
        </div>
    @endforeach
</x-scroller>

@php
    $mapViewer = auth()->user();
    $isJoiner = $mapViewer?->role === 'joiner';
    // Every province reached, filled or (on a free map) locked.
    $reached = count($visited) + count($lockedProvinces);
    $total = count(\App\Support\Provinces::keys());
    $lockedNote = $lockedProvinces ? ', '.count($lockedProvinces).' locked' : '';
@endphp

<section id="joiners" class="mx-auto mt-14 max-w-7xl scroll-mt-20 px-3 md:mt-20 md:px-6" aria-labelledby="map-title" dusk="home-map">
    <div class="overflow-hidden rounded-[26px] bg-pine px-5 py-8 text-cream md:rounded-[32px] md:px-14 md:py-12">
        <div class="grid items-center gap-8 md:grid-cols-[1.1fr_.9fr]">
            <div class="text-center md:text-left">
                <p class="text-sm font-semibold uppercase tracking-[0.18em] text-cream/80">For joiners · Your Philippines</p>
                @if($isJoiner)
                    <h2 id="map-title" class="mt-3 text-balance text-3xl font-semibold tracking-tight text-cream md:text-5xl">
                        @if($reached)<span class="tabular-nums">{{ $reached }}</span> of {{ $total }} provinces{{ $lockedNote ? $lockedNote.'.' : ' filled.' }}@else Your map is waiting.@endif
                    </h2>
                    <div class="mx-auto mt-6 h-2 w-full max-w-sm overflow-hidden rounded-full bg-cream/15 md:mx-0" aria-hidden="true">
                        <div class="h-full rounded-full bg-terra" style="width: {{ max($reached ? 2 : 0, round($reached / $total * 100, 1)) }}%"></div>
                    </div>
                @else
                    <h2 id="map-title" class="mt-3 text-balance text-3xl font-semibold tracking-tight text-cream md:text-5xl">{{ $total }} provinces. How many will you fill?</h2>
                @endif
                <p class="mx-auto mt-4 max-w-md text-cream/90 md:mx-0">Every trip you finish marks a province on your own map, from Batanes to Tawi-Tawi.</p>
                @if(! $mapViewer || $isJoiner)
                    <a href="{{ $isJoiner ? route('my.map') : route('register') }}"
                       class="mt-7 inline-flex min-h-[48px] items-center rounded-full bg-cream px-6 font-semibold text-pine transition hover:bg-surface active:scale-[.98]">{{ $isJoiner ? 'Open your map' : 'Start your map' }}</a>
                @endif
            </div>
            <figure class="mx-auto">
                @if($isJoiner)
                    {{-- The joiner's own map, drawn still: tapping and the province list live on /my-map. --}}
                    {{-- The same colours as /my-map (--map-* in app.css), set as styles because attributes cannot use var(). --}}
                    @php($shade = function (string $key) use ($visited, $lockedProvinces) {
                        $level = \App\Livewire\Joiner\Map::level($visited[$key] ?? 0);

                        return 'fill: '.match (true) {
                            in_array($key, $lockedProvinces, true) => 'url(#home-map-locked)',
                            $level > 0 => "var(--map-{$level})",
                            default => 'var(--map-empty)',
                        };
                    })
                    <svg viewBox="{{ \App\Support\Provinces::VIEWBOX }}" width="523" height="900" class="mx-auto h-auto max-h-[28rem] w-auto"
                         role="img" aria-label="Your map: {{ $reached }} of {{ $total }} provinces{{ $lockedNote ?: ' filled' }}">
                        @if($lockedProvinces)
                            <defs>
                                <pattern id="home-map-locked" patternUnits="userSpaceOnUse" width="9" height="9" patternTransform="rotate(45)">
                                    <rect width="9" height="9" fill="#E3DCCB"/>
                                    <line x1="0" y1="0" x2="0" y2="9" stroke="#6F6A5E" stroke-width="5"/>
                                </pattern>
                            </defs>
                        @endif
                        <rect x="4" y="502" width="110" height="74" rx="6" fill="none" stroke="#F7F4EC" stroke-opacity=".5" stroke-dasharray="4 3"/>
                        <circle cx="59" cy="518" r="6" style="{{ $shade('palawan') }}" stroke="#F7F4EC"/>
                        <text x="59" y="545" text-anchor="middle" font-size="17" font-weight="500" fill="#F7F4EC"><tspan x="59">Pag-asa,</tspan><tspan x="59" dy="1.1em">Kalayaan</tspan></text>
                        @foreach(\App\Support\Provinces::paths() as $shape)
                            <path d="{{ $shape['d'] }}" style="{{ $shade($shape['key']) }}" stroke="#2C3826" stroke-width=".7"/>
                        @endforeach
                    </svg>
                @else
                    {{-- Its room is held while it loads, at no more than 28rem tall. Without that the page grew under a
                         hero link's glide, which then stopped short of the section below. --}}
                    <img src="{{ asset('images/ph-map-teaser.svg') }}" width="523" height="900" loading="lazy" class="mx-auto aspect-[523/900] h-auto w-full max-w-[16.27rem]"
                         alt="Example of a traveler's map with a few Philippine provinces coloured in">
                @endif
                <figcaption class="mt-3 text-center text-xs text-cream/75">@unless($isJoiner)Example map. @endunless Maps on this page: NAMRIA, PSA and OCHA via geoBoundaries, simplified.
                    <a href="https://creativecommons.org/licenses/by/3.0/igo/" class="underline">CC BY 3.0 IGO</a></figcaption>
            </figure>
        </div>

        <x-home.steps role="joiner" />
    </div>
</section>
