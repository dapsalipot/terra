<div class="trail-bg">
    {{-- With nothing listed yet, the strip offers every kind, so the page still reads as a place to browse. --}}
    @php($types = \App\Support\PlaceCategories::resolve($soon->isEmpty() ? collect(array_keys(\App\Support\PlaceCategories::CATALOG)) : $tripTypes->keys()))

    {{-- While the site is new, the page opens on a full screen of photo; with enough trips, on search and rows. --}}
    @if($sparse)
        @include('home.hero')
    @else
        {{-- ═══════════════════════════════ SEARCH ═══════════════════════════════
             No hero photograph. The page opens on the thing people came to do, and the first row of trips is
             already on screen below it. --}}
        <section class="mx-auto max-w-3xl px-6 pt-8 text-center md:pt-12">
            <h1 class="text-balance text-3xl font-semibold tracking-tight md:text-4xl">Find your next group trip</h1>
            <p class="mt-2 text-balance text-ink/65">Join a departure led by a local host. Pick a trip, reserve a seat, and show up.</p>

            <div class="mt-7">@include('home.search')</div>
        </section>

        {{-- the kinds of trip, as a strip you can swipe --}}
        @if(count($types))
            <nav aria-label="Trip types" class="mt-6 border-b border-ink/10">
                <ul class="no-scrollbar mx-auto flex max-w-7xl gap-8 overflow-x-auto px-6 md:justify-center">
                    @foreach($types as $type)
                        <li class="shrink-0">
                            <a href="{{ route('trips.index', ['category' => $type['key']]) }}"
                               class="flex flex-col items-center gap-2 border-b-2 border-transparent py-3 text-xs font-semibold text-ink/65 transition-colors hover:border-ink/25 hover:text-ink">
                                <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $type['icon'] }}"/></svg>
                                {{ $type['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
    @endif

    {{-- ═══════════════════════════════ TRIPS ═══════════════════════════════ --}}
    @php($tripSlot = 'shrink-0 snap-start w-[72vw] sm:w-[calc(50%-10px)] md:w-[calc(33.333%-13.34px)] lg:w-[calc(25%-15px)]')

    @if($soon->isNotEmpty())
        <x-scroller title="Departing soon" :href="route('trips.index')" class="mt-8" dusk="departing-soon">
            @foreach($soon as $trip)
                <div class="{{ $tripSlot }} stagger-in" style="--i:{{ $loop->index }}"><x-trip-tile :trip="$trip" /></div>
            @endforeach
        </x-scroller>
    @endif

    {{-- ═══════════════════════════════ HOSTS ═══════════════════════════════ --}}
    @if($hosts->isNotEmpty())
        <x-scroller title="Top hosts" :href="route('hosts.index')" class="mt-10 md:mt-14">
            @foreach($hosts as $host)
                <div class="w-[78vw] shrink-0 snap-start sm:w-[calc(50%-10px)] md:w-[calc(33.333%-13.34px)] lg:w-[calc(25%-15px)] stagger-in" style="--i:{{ $loop->index }}"><x-host-card :host="$host" :extras="$hostExtras" /></div>
            @endforeach
        </x-scroller>
    @endif

    {{-- more rows, one per kind of trip that has enough to fill it --}}
    @php($rowTitles = ['hike' => 'Hikes', 'island' => 'Islands', 'beach' => 'Beaches', 'surf' => 'Surf trips', 'city' => 'City trips'])
    @foreach($rows as $category => $trips)
        <x-scroller :title="$rowTitles[$category] ?? ucfirst($category)" :href="route('trips.index', ['category' => $category])" class="mt-10 md:mt-14">
            @foreach($trips as $trip)
                <div class="{{ $tripSlot }}"><x-trip-tile :trip="$trip" /></div>
            @endforeach
        </x-scroller>
    @endforeach

    @if($sparse)
        @include('home.launch-sections')
    @endif

    {{-- ═══════════════════════════════ HOSTING ═══════════════════════════════
         Organisers do not know they can register and post for free, so this section says so and shows the
         steps. A guest is invited to host; a host is offered their next trip; a joiner chose their side. --}}
    @php($hostViewer = auth()->user())
    @if(! $hostViewer || $hostViewer->role === 'host')
        <section @unless($hostViewer) id="host" @endunless class="mx-auto mt-16 max-w-7xl px-6 md:mt-24">
            <div class="grid overflow-hidden rounded-3xl bg-sand md:grid-cols-2">
                <div class="p-8 md:p-12 lg:p-14">
                    <h2 class="text-3xl font-semibold tracking-tight md:text-4xl">{{ $hostViewer ? 'Create your next trip' : 'Host your Trips on joinr.ph' }}</h2>
                    <p class="mt-3 max-w-md text-ink/70">{{ $hostViewer ? 'Post it in a few minutes. Joiners reserve with you and pay you directly.' : 'List your trips for free, fill your seats, and get paid directly by your guests. joinr.ph takes no cut.' }}</p>

                    <ol class="mt-8 space-y-5">
                        @foreach(array_slice([
                            ['Create your host account', 'Sign up with your name and email. No fee, no card.'],
                            ['Post your trip', 'Add the destination, dates, price and what is included, then publish.'],
                            ['Welcome your guests', 'Guests reserve with you and pay you directly. Run the roster and check-in in one place.'],
                        ], $hostViewer ? 1 : 0) as $i => $step)
                            <li class="flex gap-4">
                                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-ink text-sm font-semibold text-cream" aria-hidden="true">{{ $i + 1 }}</span>
                                <span>
                                    <span class="block font-semibold">{{ $step[0] }}</span>
                                    <span class="block text-sm text-ink/70">{{ $step[1] }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ol>

                    <div class="mt-9 flex flex-wrap items-center gap-x-6 gap-y-3">
                        @if($hostViewer)
                            <a href="{{ route('host.trips.create') }}"
                               class="inline-flex items-center rounded-full bg-terra px-7 py-3.5 font-semibold text-cream transition hover:bg-terra-deep active:scale-[.98]">Create a trip</a>
                        @else
                            <a href="{{ route('register', ['role' => 'host']) }}"
                               class="inline-flex items-center rounded-full bg-terra px-7 py-3.5 font-semibold text-cream transition hover:bg-terra-deep active:scale-[.98]">Host your Trips</a>
                            {{-- No counts while there is little to count: "0 hosts" tells an organiser the place is empty. --}}
                            @if($sparse)
                                <p class="text-sm text-ink/65">Be one of the first hosts joiners see.</p>
                            @else
                                <p class="text-sm text-ink/65">
                                    <span class="font-semibold text-ink tabular-nums" data-count="{{ $stats['hosts'] }}">{{ $stats['hosts'] }}</span> {{ Str::plural('host', $stats['hosts']) }} already {{ $stats['hosts'] === 1 ? 'runs' : 'run' }}
                                    <span class="font-semibold text-ink tabular-nums" data-count="{{ $stats['trips'] }}">{{ $stats['trips'] }}</span> open {{ Str::plural('trip', $stats['trips']) }} here.
                                </p>
                            @endif
                        @endif
                    </div>
                </div>

                <div class="relative min-h-[16rem] md:min-h-full">
                    <img src="{{ asset('images/stock/pulag-climb.jpg') }}" alt="" aria-hidden="true" loading="lazy" class="absolute inset-0 h-full w-full object-cover">
                </div>
            </div>
        </section>
    @endif

    {{-- Local only: shows that this is the new-site preview, with a way back to the real data. --}}
    @if(app()->isLocal() && $preview === 'launch')
        <nav aria-label="Design preview" class="fixed bottom-24 left-3 z-50 flex items-center gap-1 rounded-full bg-ink p-1 pl-4 text-xs font-semibold text-cream shadow-xl md:bottom-5 md:left-5">
            <span>New-site preview</span>
            <a href="{{ url('/') }}" class="rounded-full bg-cream px-3 py-2 text-ink">Live data</a>
        </nav>
    @endif
</div>
