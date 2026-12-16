{{-- Where the open trips are. Every popout is drawn with the page and Alpine shows the picked one, so a tap asks nothing of the server. --}}
{{-- Nothing on the landing page when no open trip is on the map. --}}
<div @if($embedded && $total) id="trip-map" dusk="home-trip-map" @endif
     @class(['mx-auto max-w-6xl', 'px-4 py-4 sm:px-6 md:py-8' => ! $embedded, 'scroll-mt-0 md:scroll-mt-[68px] md:px-6 md:py-10' => $embedded, 'hidden' => $embedded && ! $total])
     x-data="{
        open: null,   // the province whose popout is showing
        town: null,   // one of its towns, or all of them
        title: '',
        hint: '',
        search: '', // narrows the list by province or town, in the browser: every row is already here
        // Whether any of these names holds what was typed, whatever the case or the marks on its letters.
        found(...names) {
            const plain = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
            const typed = plain(this.search.trim());
            return names.some((name) => plain(name).includes(typed));
        },
        drawer: false, // the list of provinces, which on a phone waits at the side
        trapped: false, // the drawer's focus trap, on once it is in sight. Not a scope of its own: pick() looks from this root
        pick(province, town = null) {
            const block = this.$root.querySelector(`[data-popout='${province}']`);
            if (! block) return;
            this.title = town === null ? block.dataset.name : block.querySelector(`[data-town='${town}']`).dataset.name;
            this.town = town;
            this.drawer = false;
            this.open = province;
            this.pin(province);
            this.reveal();
        },
        // Brings the pin into sight: on a phone the drawing slides, clear of the sheet; on a wider screen the page scrolls.
        reveal() {
            const mark = this.$root.querySelector('[data-pin]');
            if (! mark || mark.style.display === 'none') return;
            // On the landing page the map may be half off screen: line it up first. The sheet then holds the page still.
            if (@js($embedded) && window.innerWidth < 768) this.$root.scrollIntoView({ block: 'start', behavior: 'instant' });
            const { top, bottom } = mark.getBoundingClientRect();
            if (window.innerWidth >= 768) {
                if (top < 80 || bottom > window.innerHeight) window.scrollBy({ top: bottom - window.innerHeight * 0.7, behavior: 'instant' });
                return;
            }
            const floor = window.innerHeight * 0.45;
            if (top < 70 || bottom > floor) this.$refs.art.style.transform = `translateY(${floor * 0.7 - bottom}px)`;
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
            if (! province && this.$refs.art) this.$refs.art.style.transform = '';
            const mark = this.$root.querySelector('[data-pin]');
            if (! mark) return;
            const path = province ? this.$root.querySelector(`[data-province='${province}']`) : null;
            mark.style.display = path?.dataset.x ? '' : 'none';
            if (path?.dataset.x) mark.setAttribute('transform', `translate(${path.dataset.x} ${path.dataset.y - 14})`);
        },
     }"
     x-effect="pin(open); document.body.classList.toggle('map-over', !! (open || drawer))"
     x-on:keydown.escape.window="open = null; drawer = false"
     x-on:resize.window="if (window.innerWidth >= 768) drawer = false">

    @if($embedded)
        <h2 class="sr-only">Trips on the map</h2>
    @else
        <h1 class="sr-only">Trip map</h1>
    @endif

    @if($total === 0 && $embedded)
    @elseif($total === 0)
        @if(count($chips) > 1)
            <select wire:model.live="filter" x-on:change="hint = ''" aria-label="Trip type" dusk="map-filter"
                        class="min-h-[44px] rounded-xl border-0 bg-canvas py-2 pl-3 pr-9 text-sm font-semibold text-ink shadow-sm focus:ring-2 focus:ring-moss">
                    @foreach($chips as $key => $label)
                        <option value="{{ $key }}">{{ $key === 'all' ? 'All trips' : $label }}</option>
                    @endforeach
                </select>
        @endif
        <div class="mt-4 rounded-3xl border border-ink/10 bg-surface p-8 text-center" dusk="map-empty">
            <p class="font-semibold">No open trips on the map yet</p>
            <a href="{{ route('trips.index') }}" wire:navigate class="con-btn con-btn-primary mt-4">See all trips</a>
        </div>
    @else
        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start">
            {{-- On a phone the map is the whole screen and nothing scrolls (app.css drops the top bar and the footer):
                 the type sits top left, the provinces button top right, the tab bar over the foot. --}}
            <div @class(['map-sea relative max-md:overflow-hidden md:rounded-3xl md:p-4', 'max-md:fixed max-md:inset-0' => ! $embedded, 'max-md:h-[100svh]' => $embedded])
                 data-map-panel @unless($embedded) data-full-map @endunless>
                <div @class(['absolute inset-x-3 z-10 flex items-start justify-between gap-2', 'top-[calc(0.75rem+env(safe-area-inset-top))]' => ! $embedded, 'top-3 max-md:top-[calc(68px+0.75rem)]' => $embedded])>
                    <select wire:model.live="filter" x-on:change="hint = ''" aria-label="Trip type" dusk="map-filter"
                        class="min-h-[44px] rounded-xl border-0 bg-canvas py-2 pl-3 pr-9 text-sm font-semibold text-ink shadow-lg focus:ring-2 focus:ring-moss">
                    @foreach($chips as $key => $label)
                        <option value="{{ $key }}">{{ $key === 'all' ? 'All trips' : $label }}</option>
                    @endforeach
                </select>
                    <button type="button" x-on:click="drawer = true" x-bind:aria-expanded="drawer" aria-controls="map-list" dusk="map-provinces"
                            class="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-canvas px-3 text-sm font-semibold text-ink shadow-lg md:hidden">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/></svg>
                        Provinces
                    </button>
                </div>

                <div x-ref="art" wire:key="map-{{ $filter }}" dusk="trip-map"
                     @class(['transition-transform duration-200 max-md:absolute max-md:inset-x-2 md:pt-12', 'max-md:top-16 max-md:bottom-[calc(var(--tabbar-h)+var(--tabbar-gap)+4.5rem+env(safe-area-inset-bottom))]' => ! $embedded, 'max-md:top-32 max-md:bottom-[5.5rem]' => $embedded])
                     x-on:click="tap($event)" x-on:keydown.enter="tap($event)" x-on:keydown.space="tap($event)"
                     x-on:mouseover="name($event)" x-on:focusin="name($event); ring($event.target.matches(':focus-visible') ? $event.target.closest('[data-province]') : null)"
                     x-on:focusout="ring(null)">
                    <x-province-map :counts="array_map(fn ($p) => $p['count'], $provinces)" noun="open trip" none="no open trips" badges
                                    :class="'mx-auto block w-full max-md:h-full md:h-auto '.($embedded ? 'md:max-h-[max(calc(100svh-16rem),26rem)]' : 'md:max-h-[max(80vh,30rem)]')" />
                </div>

                <div @class(['pointer-events-none absolute inset-x-3 bottom-3 flex flex-col items-center gap-1 text-center md:static md:mt-3', 'max-md:bottom-[calc(var(--tabbar-h)+var(--tabbar-gap)+0.5rem+env(safe-area-inset-bottom))]' => ! $embedded])>
                    <p class="rounded-full bg-canvas px-3 py-1.5 text-sm font-semibold text-ink shadow-lg" aria-hidden="true" x-text="hint || '{{ $total }} open {{ \Illuminate\Support\Str::plural('trip', $total) }} on the map'">{{ $total }} open {{ \Illuminate\Support\Str::plural('trip', $total) }} on the map</p>
                    <p class="pointer-events-auto text-[10px] leading-tight text-cream/75">Boundaries: NAMRIA, PSA and OCHA Philippines via geoBoundaries, simplified. <a href="https://creativecommons.org/licenses/by/3.0/igo/" rel="license" class="whitespace-nowrap underline underline-offset-2">CC BY 3.0 IGO</a></p>
                </div>
            </div>

            <div x-show="drawer" x-cloak x-on:click="drawer = false" class="fixed inset-0 z-[45] bg-ink/40 md:hidden"></div>

            <section id="map-list" aria-label="Provinces with open trips" x-bind:data-open="drawer"
                     x-effect="if (drawer) $nextTick(() => trapped = drawer); else trapped = false" x-trap.inert.noscroll="trapped"
                     @class(['md:max-h-80 md:overflow-y-auto lg:max-h-[calc(100svh-8rem)]' => $embedded, 'max-md:invisible max-md:fixed max-md:inset-y-0 max-md:right-0 max-md:z-50 max-md:w-[82vw] max-md:max-w-xs max-md:translate-x-full max-md:overflow-y-auto max-md:overscroll-contain max-md:bg-canvas max-md:px-3 max-md:pb-[calc(1rem+env(safe-area-inset-bottom))] max-md:shadow-2xl max-md:transition-[transform,visibility] max-md:duration-200 max-md:data-[open=true]:visible max-md:data-[open=true]:translate-x-0'])>
                {{-- Stays put while the list under it scrolls. --}}
                <div class="sticky top-0 z-10 pb-2 max-md:-mx-3 max-md:bg-canvas max-md:px-3 max-md:pt-3 md:bg-canvas">
                    <div class="mb-2 flex items-center justify-between gap-3 pl-3 md:hidden">
                        <h2 class="text-lg font-semibold">Provinces</h2>
                        <button type="button" x-on:click="drawer = false" aria-label="Close" dusk="map-drawer-close"
                                class="grid h-11 w-11 place-items-center rounded-full hover:bg-ink/5">
                            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </div>
                    {{-- 16px text, or a phone zooms the page on focus. --}}
                    <input type="search" x-model="search" placeholder="Search province or town" aria-label="Search province or town" dusk="map-search"
                           class="min-h-[44px] w-full rounded-xl border-ink/15 bg-surface text-base focus:border-moss focus:ring-moss">
                </div>
                <ul class="divide-y divide-ink/10 rounded-2xl border border-ink/10 bg-surface">
                    @foreach($provinces as $key => $province)
                        @php($names = [$province['name'], ...array_column($province['towns'], 'name')])
                        <li class="px-1.5 py-1" wire:key="list-{{ $key }}" x-show="found(...{{ \Illuminate\Support\Js::from($names) }})">
                            <button type="button" x-on:click="pick('{{ $key }}')" dusk="list-{{ $key }}"
                                    class="flex min-h-[40px] w-full items-center justify-between gap-3 rounded-lg px-2.5 text-left text-[15px] font-semibold hover:bg-ink/5">
                                <span>{{ $province['name'] }}</span><span class="tabular-nums">{{ $province['count'] }}</span>
                            </button>
                            <ul>
                                @foreach($province['towns'] as $townId => $town)
                                    <li x-show="found({{ \Illuminate\Support\Js::from($province['name']) }}, {{ \Illuminate\Support\Js::from($town['name']) }})">
                                        <button type="button" x-on:click="pick('{{ $key }}', {{ $townId }})" dusk="town-{{ $townId }}"
                                                class="flex min-h-[36px] w-full items-center justify-between gap-3 rounded-lg pl-6 pr-2.5 text-left text-sm text-ink/75 hover:bg-ink/5">
                                            <span>{{ $town['name'] }}</span><span class="tabular-nums">{{ $town['count'] }}</span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
                <p class="px-3 py-4 text-sm text-ink/70" role="status"
                   x-show="! found(...{{ \Illuminate\Support\Js::from(collect($provinces)->flatMap(fn ($p) => [$p['name'], ...array_column($p['towns'], 'name')])->values()) }})">No province or town by that name.</p>
            </section>
        </div>
    @endif

    {{-- The popout: a short sheet from the bottom on a phone, a card from md up, to the side on a wide screen. Both
         leave the pin in sight, and the scrim is light so that it reads. --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center md:items-center md:p-6 lg:justify-end">
        <div class="absolute inset-0 bg-ink/25" x-on:click="open = null" dusk="map-scrim"></div>

        {{-- The trap starts once the dialog is on screen, so the focus can move into it, as in x-more-sheet. --}}
        <div role="dialog" aria-modal="true" aria-labelledby="map-popout-title" dusk="map-popout"
             x-data="{ onScreen: false }" x-effect="if (open) $nextTick(() => onScreen = !! open); else onScreen = false" x-trap.inert.noscroll="onScreen"
             class="relative flex max-h-[50vh] w-full max-w-lg flex-col rounded-t-3xl bg-canvas shadow-[0_24px_60px_-18px_rgba(31,28,21,.55)] md:max-h-[75vh] md:rounded-3xl">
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
