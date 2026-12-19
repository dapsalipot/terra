@php($total = count(\App\Support\Provinces::keys()))

{{--
    The panel's script. open() is asked for by the map (province-picked) and by the list. The panel is below the
    map on a phone, and from the keyboard the rest of the map stands between, so once it is drawn it is brought
    into view and its title takes the focus. close() hands the focus back.

    Livewire draws the answer a few microtasks after the promise resolves, so a timer is late enough. Not an
    animation frame: those stop while a tab is hidden.
--}}
<div class="mx-auto w-full max-w-6xl px-5 py-8 sm:px-8"
     x-data="{
        opener: null,
        async open(key, opener) {
            this.opener = opener;
            await this.$wire.select(key);
            setTimeout(() => {
                const panel = this.$refs.panel;
                panel.scrollTop = 0;
                panel.querySelector('[data-panel-title]')?.focus({ preventScroll: true });
                panel.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            });
        },
        async close() {
            const key = this.$wire.selected;
            if (! key) return;
            // The panel's own buttons and links are about to go, so a focus that is on one goes back to what opened it.
            const inside = this.$refs.panel.contains(document.activeElement);
            // A page that Back brings back has no opener to remember, so then it is the province's own path. Looked up
            // before the panel goes: $root is found from the Close button, which goes with it.
            const back = this.opener ?? this.$root.querySelector(`[data-province='${key}']`);
            await this.$wire.select(null);
            if (inside) setTimeout(() => back?.focus());
        },
     }"
     x-on:province-picked="open($event.detail, $event.target)"
     x-on:keydown.escape.window="close()">

    <header class="mb-6">
        <h1 class="mb-1 text-3xl font-semibold tracking-tight">Your Philippines</h1>
        <a href="{{ route('my.passport') }}" wire:navigate dusk="map-passport" class="float-right inline-flex min-h-[44px] items-center text-sm font-semibold text-terra-deep underline underline-offset-4">Your passport</a>
        <p class="text-ink/65"><span class="font-semibold text-ink">{{ $visited }}</span> of {{ $total }} provinces unlocked{{ $veiled ? ', '.count($veiled).' from earlier trips' : '' }}</p>
        <div class="mt-3 h-1.5 w-full max-w-xs overflow-hidden rounded-full bg-ink/10" aria-hidden="true">
            <div class="h-full rounded-full bg-terra" style="width: {{ round($visited / $total * 100, 1) }}%"></div>
        </div>
    </header>

    @if($share)
        @include('livewire.joiner.partials.share-map')
    @endif

    @unless($visited)
        <div dusk="map-empty" class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-dashed border-ink/15 px-5 py-4">
            <p class="font-semibold">Book your first trip to start filling it in</p>
            <a href="{{ route('trips.index') }}" wire:navigate dusk="map-explore"
               class="inline-flex min-h-[48px] items-center rounded-full bg-pine px-6 font-semibold text-cream transition-colors hover:bg-pine/90">Explore trips</a>
        </div>
    @endunless

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-8">
        <div class="min-w-0">
            <ul aria-label="What the colours mean" class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-ink/70">
                <li class="flex items-center gap-1.5"><span class="map-swatch" aria-hidden="true"></span>Locked</li>
                {{-- One scale: a shade deeper for each trip, up to five. --}}
                <li class="flex items-center gap-1.5">
                    1 trip
                    <span class="flex gap-0.5" aria-hidden="true">
                        @foreach(range(1, 5) as $level)<span class="map-swatch level-{{ $level }}"></span>@endforeach
                    </span>
                    <span class="sr-only">to, a shade deeper with each trip,</span>
                    5 or more trips
                </li>
                @if($veiled)
                    <li class="flex items-center gap-1.5"><span class="map-swatch is-veiled" aria-hidden="true"></span>Earlier trip</li>
                @endif
            </ul>

            {{-- 82 provinces are 82 tab stops, so the keyboard is given a way past them. --}}
            <a href="#province-list"
               class="sr-only focus:not-sr-only focus:mb-3 focus:inline-flex focus:min-h-[44px] focus:items-center focus:rounded-full focus:bg-pine focus:px-5 focus:text-sm focus:font-semibold focus:text-cream">Skip to the list of provinces</a>

            {{-- The sea is pine, lit from a corner, so that the provinces unlocked stand out from the dim, dotted moss of the locked ones. --}}
            <div class="map-sea rounded-3xl p-2 sm:p-4">
                {{-- A child, so that picking a province does not send the outlines again. --}}
                <livewire:joiner.map-canvas :counts="$counts" :veiled="$veiled" :selected="$selected" key="map-canvas" />
            </div>

            <p class="mt-2 text-xs text-ink/65">Boundaries: NAMRIA, PSA and OCHA Philippines via geoBoundaries, simplified for this map. <a href="https://creativecommons.org/licenses/by/3.0/igo/" rel="license" class="whitespace-nowrap underline underline-offset-2 hover:text-ink">CC BY 3.0 IGO</a></p>
        </div>

        <section x-ref="panel" aria-label="Selected province" dusk="map-panel"
                 class="mt-4 scroll-mb-24 scroll-mt-24 rounded-2xl border border-ink/10 bg-surface p-5 lg:sticky lg:top-[calc(var(--nav-h)+1.5rem)] lg:mt-0 lg:max-h-[calc(100vh-var(--nav-h)-3rem)] lg:overflow-y-auto">
            @if($selected)
                @php($name = \App\Support\Provinces::label($selected))
                @php($count = $counts[$selected] ?? 0)
                @php($isVeiled = in_array($selected, $veiled, true))
                <div wire:key="panel-{{ $selected }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 data-panel-title tabindex="-1" class="text-xl font-semibold tracking-tight">{{ $name }}</h2>
                            <p class="flex items-center gap-1.5 text-sm text-ink/65">
                                @if($isVeiled)
                                    From an earlier trip.
                                @elseif($count)
                                    {{ $count }} {{ \Illuminate\Support\Str::plural('trip', $count) }}
                                @else
                                    {{-- A padlock, as the province on the map is dim and dotted. --}}
                                    <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                                    Locked
                                @endif
                            </p>
                        </div>
                        <button type="button" x-on:click="close()" aria-label="Close" dusk="map-close"
                                class="-mr-2 -mt-2 grid h-11 w-11 shrink-0 place-items-center rounded-full text-ink/65 transition-colors hover:bg-ink/5 hover:text-ink">
                            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                        </button>
                    </div>

                    @if($isVeiled)
                        {{-- A veiled province names no trip. --}}
                        <p class="mt-3 text-sm text-ink/70">Premium shows every trip on your map.</p>
                        <div class="mt-3"><livewire:premium.go-button :key="'go-premium-'.$selected" /></div>
                    @elseif($count)
                        <ul class="mt-3 divide-y divide-ink/10">
                            @foreach($trips as $reservation)
                                <li wire:key="trip-{{ $reservation->id }}">
                                    <a href="{{ route('reservations.show', ['token' => $reservation->public_token]) }}" wire:navigate
                                       class="group flex min-h-[56px] items-center gap-3 py-2.5">
                                        <span class="min-w-0 flex-1">
                                            <span class="block break-words font-semibold underline-offset-4 group-hover:underline">{{ $reservation->departure->trip->title }}</span>
                                            <span class="block text-sm text-ink/65">{{ $reservation->departure->starts_at->format('D j M Y') }}</span>
                                        </span>
                                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/40 group-hover:text-ink" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        @if($earlier[$selected] ?? 0)
                            <div class="mt-3 border-t border-ink/10 pt-3">
                                <p class="text-sm font-semibold">{{ $earlier[$selected] }} earlier {{ \Illuminate\Support\Str::plural('trip', $earlier[$selected]) }} with Premium</p>
                                <div class="mt-2"><livewire:premium.go-button :key="'go-premium-earlier-'.$selected" /></div>
                            </div>
                        @endif
                    @else
                        <p class="mt-3 text-sm text-ink/70">Join a trip here to unlock it.</p>
                        <a href="{{ route('trips.index', ['province' => $selected]) }}" wire:navigate dusk="map-see-trips"
                           class="mt-4 inline-flex min-h-[48px] items-center rounded-full bg-pine px-6 font-semibold text-cream transition-colors hover:bg-pine/90">See trips in {{ $name }}</a>
                    @endif
                    <div class="mt-4"><livewire:save-wish :province="$selected" label="Tell me about trips here" :key="'wish-'.$selected" /></div>
                </div>
            @else
                @if($veiled)
                    <div class="mb-4 border-b border-ink/10 pb-4" dusk="map-veiled-notice">
                        <p class="text-sm font-semibold">Striped provinces are from earlier trips. Premium shows them all.</p>
                        <div class="mt-3"><livewire:premium.go-button key="go-premium-notice" /></div>
                    </div>
                @endif
                <p class="text-sm text-ink/65">Pick a province on the map or in the list below to see your trips there, or to find a trip that unlocks it.</p>
            @endif
        </section>
    </div>

    <section id="province-list" tabindex="-1" aria-labelledby="province-list-title" class="mt-10 scroll-mt-24">
        <h2 id="province-list-title" class="text-xl font-semibold tracking-tight">All provinces</h2>
        <ul class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
            @foreach($provinces as $key => $name)
                @php($count = $counts[$key] ?? 0)
                @php($isVeiled = in_array($key, $veiled, true))
                <li wire:key="list-{{ $key }}" data-list-province="{{ $key }}" class="min-w-0">
                    <button type="button" class="map-row" x-on:click="open('{{ $key }}', $el)" @if($selected === $key) aria-current="true" @endif>
                        <span class="map-swatch {{ $isVeiled ? 'is-veiled' : 'level-'.\App\Livewire\Joiner\Map::level($count) }}" aria-hidden="true"></span>
                        <span class="min-w-0">
                            <span class="map-row-name">{{ $name }}</span>
                            <span class="map-row-count">{{ $isVeiled ? 'Earlier trip' : ($count ? $count.' '.\Illuminate\Support\Str::plural('trip', $count) : 'Locked') }}</span>
                        </span>
                    </button>
                </li>
            @endforeach
        </ul>
    </section>
</div>
