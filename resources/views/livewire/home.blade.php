<div class="trail-bg" data-home>
    {{-- With nothing listed yet, the strip offers the main kinds, so the page still reads as a place to browse. It holds five at most, the ones with the most trips. --}}
    @php($types = \App\Support\PlaceCategories::resolve($soon->isEmpty() ? \App\Support\PlaceCategories::HEADLINE : $tripTypes->keys()->take(5)))

    {{-- The page opens on a full screen of photo with the search on it; what is below scrolls up to meet it. --}}
    @include('home.hero')

    {{-- Where the trips are, a screen of its own straight after the photo. It draws nothing with no trip to put on it. --}}
    @if($soon->isNotEmpty())
        <livewire:trips.map :embedded="true" key="home-trip-map" />
    @endif

    {{-- ═══════════════════════════════ TRIPS ═══════════════════════════════ --}}
    @php($tripSlot = 'shrink-0 snap-start w-[72vw] sm:w-[calc(50%-10px)] md:w-[calc(33.333%-13.34px)] lg:w-[calc(25%-15px)]')
    {{-- Narrower on a phone, where a departing trip is a glance. --}}
    @php($glanceSlot = 'shrink-0 snap-start w-[44vw] md:w-[calc(33.333%-13.34px)] lg:w-[calc(25%-15px)]')

    @if($soon->isNotEmpty())
        <x-scroller id="departing" title="Departing soon" :href="route('trips.index')" class="mt-8 scroll-mt-20 max-md:mt-5" dusk="departing-soon" compact>
            @foreach($soon as $trip)
                <div class="{{ $glanceSlot }} stagger-in" style="--i:{{ $loop->index }}"><x-trip-tile :trip="$trip" compact /></div>
            @endforeach
        </x-scroller>
    @endif

    {{-- ═══════════════════════════════ HOSTS ═══════════════════════════════ --}}
    @if($hosts->isNotEmpty())
        <x-scroller id="top-hosts" title="Top hosts" :href="route('hosts.index')" class="mt-10 scroll-mt-20 max-md:mt-5 md:mt-14" compact>
            @foreach($hosts as $host)
                <div class="w-[72vw] shrink-0 snap-start sm:w-[calc(50%-10px)] md:w-[calc(33.333%-13.34px)] lg:w-[calc(25%-15px)] stagger-in" style="--i:{{ $loop->index }}"><x-host-card :host="$host" :extras="$hostExtras" compact /></div>
            @endforeach
        </x-scroller>
    @endif

    {{-- more rows, one per kind of trip that has enough to fill it --}}
    @php($rowTitles = ['hike' => 'Hikes', 'island' => 'Islands', 'beach' => 'Beaches', 'surf' => 'Surf trips', 'city' => 'City trips'])
    @foreach($rows as $category => $trips)
        <x-scroller :title="$rowTitles[$category] ?? ucfirst($category)" :href="route('trips.index', ['category' => $category])" class="mt-10 max-md:hidden md:mt-14" data-repeats-map>
            @foreach($trips as $trip)
                <div class="{{ $tripSlot }}"><x-trip-tile :trip="$trip" /></div>
            @endforeach
        </x-scroller>
    @endforeach

    @include('home.places-and-map')

    @include('home.hosting')

    {{-- Local only: shows that this is the new-site preview, with a way back to the real data. --}}
    @if(app()->isLocal() && $preview === 'launch')
        <nav aria-label="Design preview" class="fixed bottom-24 left-3 z-50 flex items-center gap-1 rounded-full bg-ink p-1 pl-4 text-xs font-semibold text-cream shadow-xl md:bottom-5 md:left-5">
            <span>New-site preview</span>
            <a href="{{ url('/') }}" class="rounded-full bg-cream px-3 py-2 text-ink">Live data</a>
        </nav>
    @endif
</div>
