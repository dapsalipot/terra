{{-- ═══════════════════════════════ PLACES AND YOUR MAP ═══════════════════════
     Places to go, then your own map with everything a joiner account does, below the real trips. Nothing here pretends
     to be a trip or counts what is not there yet. The pictures are close-ups of the real province outlines, as the project has photos of Mount Pulag
     only. --}}
<x-scroller title="Where to next?" :href="route('trips.index')" class="mt-10 max-md:hidden md:mt-14" dusk="destinations" data-repeats-map>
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

@php($total = count(\App\Support\Provinces::keys()))

<section id="joiners" class="mx-auto mt-14 max-w-7xl scroll-mt-20 px-3 md:mt-20 md:px-6" aria-labelledby="map-title" dusk="home-map">
    <div class="overflow-hidden rounded-[26px] bg-pine px-5 py-8 text-cream md:rounded-[32px] md:px-14 md:py-12">
        <div class="grid items-center gap-8 md:grid-cols-[1.1fr_.9fr]">
            <div class="text-center md:text-left">
                <p class="text-sm font-semibold uppercase tracking-[0.18em] text-cream/80">For joiners · Your Philippines</p>
                <h2 id="map-title" class="mt-3 text-balance text-3xl font-semibold tracking-tight text-cream md:text-5xl">{{ $total }} provinces. How many will you fill?</h2>
                <p class="mx-auto mt-4 max-w-md text-cream/90 md:mx-0">Every trip you finish marks a province on your own map, from Batanes to Tawi-Tawi.</p>
                <a href="{{ route('register') }}"
                   class="mt-7 inline-flex min-h-[48px] items-center rounded-full bg-cream px-6 font-semibold text-pine transition hover:bg-surface active:scale-[.98]">Start your map</a>
            </div>
            {{-- A phone gets the words and the way in: the real map is already further up. --}}
            <figure class="mx-auto max-md:hidden">
                {{-- Its room is held while it loads, at no more than 28rem tall. Without that the page grew under a
                     hero link's glide, which then stopped short of the section below. --}}
                <img src="{{ asset('images/ph-map-teaser.svg') }}" width="523" height="900" loading="lazy" class="mx-auto aspect-[523/900] h-auto w-full max-w-[16.27rem]"
                     alt="Example of a traveler's map with a few Philippine provinces coloured in">
                <figcaption class="mt-3 text-center text-xs text-cream/75">Example map. Maps on this page: NAMRIA, PSA and OCHA via geoBoundaries, simplified.
                    <a href="https://creativecommons.org/licenses/by/3.0/igo/" class="inline-block py-1 underline">CC BY 3.0 IGO</a></figcaption>
            </figure>
        </div>

        <div class="max-md:hidden"><x-home.steps role="joiner" /></div>
    </div>
</section>
