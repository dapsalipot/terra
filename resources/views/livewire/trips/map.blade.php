{{-- Where the open trips are. Every popout is drawn with the page and Alpine shows the picked one, so a tap asks nothing of the server. --}}
<div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 sm:py-10"
     x-data="{
        open: null,   // the province whose popout is showing
        town: null,   // one of its towns, or all of them
        title: '',
        hint: '',
        pick(province, town = null) {
            const block = this.$root.querySelector(`[data-popout='${province}']`);
            if (! block) return;
            this.title = town === null ? block.dataset.name : block.querySelector(`[data-town='${town}']`).dataset.name;
            this.town = town;
            this.open = province;
            this.pin(province);
            this.reveal();
        },
        // Scrolls the page so the pin shows: clear of the bar at the top, and on a phone above the sheet.
        reveal() {
            const mark = this.$root.querySelector('[data-pin]');
            if (! mark || mark.style.display === 'none') return;
            const { top, bottom } = mark.getBoundingClientRect();
            const floor = window.innerWidth < 640 ? window.innerHeight * 0.45 : window.innerHeight;
            if (top < 80 || bottom > floor) window.scrollBy({ top: bottom - floor * 0.7, behavior: 'instant' });
        },
        // A click, Enter or Space on the drawing.
        tap(event) {
            const hit = event.target.closest('[data-province], [data-inset-of]');
            if (! hit) return;
            event.preventDefault(); // Space would scroll the page
            const key = hit.dataset.province ?? hit.dataset.insetOf;
            const path = this.$root.querySelector(`[data-province='${key}']`);
            this.hint = path.getAttribute('aria-label');
            path.focus({ preventScroll: true }); // so that closing the popout has somewhere to give the focus back to
            this.pick(key);
        },
        // The province in hand from the keyboard is drawn again on top with its outline, as on Your Philippines.
        ring(path) {
            const level = path?.getAttribute('class').match(/level-(\d)/)?.[1];
            this.$root.querySelectorAll(`[data-ring='focus'] path`).forEach((line) => {
                line.setAttribute('d', path?.getAttribute('d') ?? '');
                line.style.fill = level ? `var(--map-${level})` : 'url(#map-locked)';
            });
        },
        name(event) {
            const path = event.target.closest('[data-province]');
            if (path) this.hint = path.getAttribute('aria-label');
        },
        // The pin drops on the picked province, over its badge.
        pin(province) {
            const mark = this.$root.querySelector('[data-pin]');
            if (! mark) return;
            const path = province ? this.$root.querySelector(`[data-province='${province}']`) : null;
            mark.style.display = path?.dataset.x ? '' : 'none';
            if (path?.dataset.x) mark.setAttribute('transform', `translate(${path.dataset.x} ${path.dataset.y - 14})`);
        },
     }"
     x-effect="pin(open)"
     x-on:keydown.escape.window="open = null">

    <header>
        <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">Trip map</h1>
        <p class="mt-1 text-ink/70">{{ $total }} open {{ \Illuminate\Support\Str::plural('trip', $total) }} on the map</p>
    </header>

    @if(count($chips) > 1)
        <div class="mt-4" x-on:click="hint = ''"><x-filter-chips :options="$chips" :current="$filter" /></div>
    @endif

    @if($total === 0)
        <div class="mt-6 rounded-3xl border border-ink/10 bg-surface p-8 text-center" dusk="map-empty">
            <p class="font-semibold">No open trips on the map yet</p>
            <a href="{{ route('trips.index') }}" wire:navigate class="con-btn con-btn-primary mt-4">See all trips</a>
        </div>
    @else
        <div class="mt-5 grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start">
            <div>
                <p class="mb-2 min-h-[1.25rem] text-sm font-semibold" aria-hidden="true" x-text="hint || 'Tap a lit province to see its trips'"></p>
                <div class="map-sea rounded-3xl p-2 sm:p-4" dusk="trip-map" wire:key="map-{{ $filter }}"
                     x-on:click="tap($event)" x-on:keydown.enter="tap($event)" x-on:keydown.space="tap($event)"
                     x-on:mouseover="name($event)" x-on:focusin="name($event); ring($event.target.matches(':focus-visible') ? $event.target.closest('[data-province]') : null)"
                     x-on:focusout="ring(null)">
                    <x-province-map :counts="array_map(fn ($p) => $p['count'], $provinces)" noun="open trip" none="no open trips" badges
                                    class="mx-auto block h-auto max-h-[max(80vh,30rem)] w-full" />
                </div>
                <p class="mt-2 text-xs text-ink/65">Boundaries: NAMRIA, PSA and OCHA Philippines via geoBoundaries, simplified for this map. <a href="https://creativecommons.org/licenses/by/3.0/igo/" rel="license" class="whitespace-nowrap underline underline-offset-2 hover:text-ink">CC BY 3.0 IGO</a></p>
            </div>

            <section aria-label="Provinces with open trips">
                <ul class="divide-y divide-ink/10 rounded-3xl border border-ink/10 bg-surface">
                    @foreach($provinces as $key => $province)
                        <li class="p-2" wire:key="list-{{ $key }}">
                            <button type="button" x-on:click="pick('{{ $key }}')" dusk="list-{{ $key }}"
                                    class="flex min-h-[44px] w-full items-center justify-between gap-3 rounded-xl px-3 text-left font-semibold hover:bg-ink/5">
                                <span>{{ $province['name'] }}</span><span class="tabular-nums">{{ $province['count'] }}</span>
                            </button>
                            <ul>
                                @foreach($province['towns'] as $townId => $town)
                                    <li>
                                        <button type="button" x-on:click="pick('{{ $key }}', {{ $townId }})" dusk="town-{{ $townId }}"
                                                class="flex min-h-[44px] w-full items-center justify-between gap-3 rounded-xl py-1 pl-7 pr-3 text-left text-sm text-ink/75 hover:bg-ink/5">
                                            <span>{{ $town['name'] }}</span><span class="tabular-nums">{{ $town['count'] }}</span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    @endif

    {{-- The popout: a short sheet from the bottom on a phone, a card from sm up, to the side on a wide screen. Both
         leave the pin in sight, and the scrim is light so that it reads. --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-6 lg:justify-end">
        <div class="absolute inset-0 bg-ink/25" x-on:click="open = null" dusk="map-scrim"></div>

        {{-- The trap starts once the dialog is on screen, so the focus can move into it, as in x-more-sheet. --}}
        <div role="dialog" aria-modal="true" aria-labelledby="map-popout-title" dusk="map-popout"
             x-data="{ onScreen: false }" x-effect="if (open) $nextTick(() => onScreen = !! open); else onScreen = false" x-trap.inert.noscroll="onScreen"
             class="relative flex max-h-[50vh] w-full max-w-lg flex-col rounded-t-3xl bg-canvas shadow-[0_24px_60px_-18px_rgba(31,28,21,.55)] sm:max-h-[75vh] sm:rounded-3xl">
            <div class="flex items-center justify-between gap-3 border-b border-ink/10 px-5 py-3">
                <h2 id="map-popout-title" class="text-lg font-semibold" x-text="title"></h2>
                <button type="button" x-on:click="open = null" aria-label="Close" dusk="map-close"
                        class="grid h-11 w-11 shrink-0 place-items-center rounded-full hover:bg-ink/5">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>

            <div class="overflow-y-auto overscroll-contain px-3 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-2">
                @foreach($provinces as $key => $province)
                    <div x-show="open === '{{ $key }}'" data-popout="{{ $key }}" data-name="{{ $province['name'] }}" wire:key="popout-{{ $filter }}-{{ $key }}">
                        @foreach($province['towns'] as $townId => $town)
                            <section x-show="town === null || town === {{ $townId }}" data-town="{{ $townId }}" data-name="{{ $town['name'].', '.$province['name'] }}">
                                <h3 x-show="town === null" class="px-2 pb-1 pt-3 text-sm font-semibold text-ink/70">{{ $town['name'] }}</h3>
                                <ul>
                                    @foreach($town['trips'] as $id)
                                        @php($trip = $trips[$id])
                                        @php($next = $trip->departures->min('starts_at'))
                                        <li>
                                            <a href="{{ route('trips.show', $trip) }}" class="flex items-center gap-3 rounded-2xl p-2 hover:bg-ink/5">
                                                <img src="{{ $trip->cover_url }}" alt="" loading="lazy" class="h-16 w-20 shrink-0 rounded-xl object-cover">
                                                <span class="min-w-0">
                                                    <span class="block truncate font-semibold">{{ $trip->title }}</span>
                                                    <span class="block text-sm text-ink/70">{{ $next ? \Illuminate\Support\Carbon::parse($next)->format('M j') : '' }}</span>
                                                    <span class="block text-sm text-ink/70">{{ $trip->host->hostProfile?->currency ?? 'PHP' }} {{ number_format($trip->current_price) }} / person</span>
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
