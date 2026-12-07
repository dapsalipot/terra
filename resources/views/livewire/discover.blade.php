{{-- Discover: one full screen per swipe, hosts you follow first, then places new to you. On a phone each screen fills the space
     above the bottom bar with the top bar clear over the photo; on a wide screen the feed is a phone-width column on a dark
     page, stepped with the arrow keys. The host's reviews slide up as a panel over the feed. --}}
<div data-discover dusk="discover"
     class="bg-ink text-cream md:min-h-svh md:pb-3.5 md:pt-[82px]"
     x-data="{
        reviews: false, onScreen: false,
        close() { this.reviews = false; Livewire.dispatch('close-reviews'); },
        step(event) {
            const down = event.key === 'ArrowDown';
            if (this.reviews || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || (! down && event.key !== 'ArrowUp')
                || event.target.closest('input, textarea, select, [contenteditable]')) return;
            event.preventDefault();
            const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            $refs.feed.scrollBy({ top: (down ? 1 : -1) * $refs.feed.clientHeight, behavior: still ? 'auto' : 'smooth' });
        },
     }"
     x-on:keydown.window="step($event)"
     x-on:keydown.escape.window="if (reviews) close()">

    <div x-ref="feed" tabindex="-1"
         class="h-[calc(100svh-60px)] snap-y snap-mandatory overflow-y-auto overscroll-contain focus:outline-none [scrollbar-width:none] [&::-webkit-scrollbar]:hidden md:mx-auto md:h-[calc(100svh-96px)] md:max-w-[420px] md:overflow-x-hidden md:rounded-[24px] md:shadow-[0_0_0_1px_rgba(247,244,236,.08),0_32px_64px_-24px_rgba(0,0,0,.65)]">

        {{-- the keyboard ring every link and button here wears, and the host's round picture --}}
        @php($ring = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cream')
        @php($face = 'grid h-9 w-9 shrink-0 place-items-center overflow-hidden rounded-full bg-pine text-xs font-semibold text-cream ring-1 ring-cream/35')

        @foreach($screens as $screen)
            @php($host = $screen['host'])
            @php($post = $screen['kind'] === 'post')
            @php($alt = $post ? \Illuminate\Support\Str::limit($screen['words'], 140) : $screen['trip']['title'].' photo')
            <section wire:key="{{ $screen['key'] }}" dusk="screen-{{ $screen['key'] }}" aria-label="{{ $screen['trip']['title'] }}, hosted by {{ $host['name'] }}"
                     @if(! $done && $loop->index === count($screens) - 3) x-intersect.once="$wire.loadMore()" @endif
                     class="relative h-full snap-start snap-always overflow-hidden bg-ink">

                {{-- the photos, swiped sideways when there are several; the pager stays put above the strip that scrolls. A mouse
                     cannot swipe, so a wide screen has buttons, and the strip takes the arrow keys once Tab has reached it. --}}
                @php($many = count($screen['photos']) > 1)
                <div x-data="{ at: 0, go(direction) { $refs.strip.scrollBy({ left: direction * $refs.strip.clientWidth, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); } }" class="absolute inset-0">
                    <div x-ref="strip" x-on:scroll.passive="at = Math.round($el.scrollLeft / $el.clientWidth)"
                         @if($many) tabindex="0" role="group" aria-label="Photos, {{ count($screen['photos']) }} in all" @endif
                         class="flex h-full snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-cream [&::-webkit-scrollbar]:hidden">
                        @foreach($screen['photos'] as $n => $url)
                            <img src="{{ $url }}" alt="{{ $alt }}" class="h-full w-full shrink-0 snap-center object-cover"
                                 @if($loop->parent->first && $n === 0) fetchpriority="high" @else loading="lazy" @endif>
                        @endforeach
                    </div>
                    @if($many)
                        @php($arrow = 'absolute top-[38%] hidden h-11 w-11 place-items-center rounded-full bg-ink/45 text-cream shadow-[inset_0_0_0_1px_rgba(247,244,236,.2)] backdrop-blur-sm transition-[background-color,transform] duration-150 hover:bg-ink/65 active:scale-95 md:grid')
                        <button type="button" dusk="photo-prev" aria-label="Previous photo" x-show="at > 0" x-cloak @click="go(-1)" class="{{ $arrow }} {{ $ring }} left-3"><x-icon.chevron class="h-5 w-5 rotate-180" /></button>
                        <button type="button" dusk="photo-next" aria-label="Next photo" x-show="at < {{ count($screen['photos']) - 1 }}" x-cloak @click="go(1)" class="{{ $arrow }} {{ $ring }} right-3"><x-icon.chevron class="h-5 w-5" /></button>
                        <div class="pointer-events-none absolute inset-x-0 top-[78px] flex justify-center md:top-4" aria-hidden="true">
                            <div class="flex items-center gap-1.5 rounded-full bg-ink/35 px-2 py-1.5">
                                @foreach($screen['photos'] as $n => $url)
                                    <i :class="at === {{ $n }} ? 'w-[18px] bg-cream' : 'w-1.5 bg-cream/55'" class="h-1.5 rounded-full transition-all duration-200"></i>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                {{-- dark at the top for the bar, which is a fixed height, and under the words, which follows them: the shade is
                     part of the block that holds the words, so it is as tall as they are on any phone and any caption. The contrast
                     audit skips text over a picture, so both are measured by hand. --}}
                <div class="pointer-events-none absolute inset-x-0 top-0 h-[210px] bg-[linear-gradient(to_bottom,rgba(31,28,21,.85)_0,rgba(31,28,21,.72)_64px,rgba(31,28,21,.4)_110px,rgba(31,28,21,.14)_160px,rgba(31,28,21,0)_210px)] md:h-24 md:bg-[linear-gradient(to_bottom,rgba(31,28,21,.5),rgba(31,28,21,0))]" aria-hidden="true"></div>

                {{-- the host, the words, the trip and booking; the foot sits 12px above the bar's edge so the Actions button, which rises
                     over that edge, never covers Book. The block lets a touch through to the photo, so a sideways swipe still works. --}}
                <div class="pointer-events-none absolute inset-x-0 bottom-0 flex flex-col gap-3 bg-[linear-gradient(to_top,rgba(31,28,21,.92),rgba(31,28,21,.78))] px-4 pb-[26px] pt-1 before:absolute before:inset-x-0 before:bottom-full before:h-24 before:bg-[linear-gradient(to_top,rgba(31,28,21,.78)_0,rgba(31,28,21,.66)_18%,rgba(31,28,21,.46)_42%,rgba(31,28,21,.22)_68%,rgba(31,28,21,.07)_88%,rgba(31,28,21,0)_100%)]">

                    {{-- the host's picture and name are one link; a host without a public page gets the same row as plain text --}}
                    <div class="flex items-center justify-between gap-3">
                        @if($host['url'])
                            <a href="{{ $host['url'] }}" wire:navigate dusk="screen-host" class="pointer-events-auto -ml-1 flex min-h-[44px] min-w-0 items-center gap-2.5 rounded-full pl-1 pr-3 transition-opacity duration-150 active:opacity-70 {{ $ring }}">
                                <span class="{{ $face }}">@if($host['avatar'])<img src="{{ $host['avatar'] }}" alt="" class="h-full w-full object-cover">@else{{ $host['initials'] }}@endif</span>
                                <span class="truncate text-[15px] font-semibold tracking-tight">{{ $host['name'] }}</span>
                            </a>
                        @else
                            <div class="-ml-1 flex min-h-[44px] min-w-0 items-center gap-2.5 pl-1 pr-3">
                                <span class="{{ $face }}" aria-hidden="true">@if($host['avatar'])<img src="{{ $host['avatar'] }}" alt="" class="h-full w-full object-cover">@else{{ $host['initials'] }}@endif</span>
                                <p class="truncate text-[15px] font-semibold tracking-tight">{{ $host['name'] }}</p>
                            </div>
                        @endif

                        {{-- the host's rating, which slides their reviews up; the pill is 32px, the tap area around it 44 --}}
                        <button type="button" dusk="screen-stars" aria-haspopup="dialog"
                                @click="reviews = true; Livewire.dispatch('open-reviews', { hostId: {{ $host['id'] }} })"
                                aria-label="{{ $screen['rating'] ? $host['name'].' is rated '.$screen['rating'].'. Read their reviews' : $host['name'].' has no reviews yet' }}"
                                class="group pointer-events-auto -mr-1 flex min-h-[44px] shrink-0 items-center rounded-full px-1 focus-visible:outline-none">
                            <span class="flex h-8 items-center gap-1.5 rounded-full bg-cream/12 px-3 text-[13px] font-semibold leading-none text-cream shadow-[inset_0_0_0_1px_rgba(247,244,236,.15)] transition-[background-color,transform] duration-150 group-hover:bg-cream/20 group-focus-visible:outline group-focus-visible:outline-2 group-focus-visible:outline-offset-2 group-focus-visible:outline-cream group-active:scale-[.96]">
                                @if($screen['rating'])
                                    <x-icon.star class="h-3.5 w-3.5 fill-current text-[#E6B24E]" />
                                    <span>{{ $screen['rating'] }}</span>@if($screen['reviews'])<span class="font-medium text-cream/90 max-[359px]:hidden">· {{ $screen['reviews'] }} {{ \Illuminate\Support\Str::plural('review', $screen['reviews']) }}</span>@endif
                                @else
                                    <x-icon.star class="h-3.5 w-3.5 text-cream/70" />
                                    <span class="font-medium text-cream/90">No reviews yet</span>
                                @endif
                            </span>
                        </button>
                    </div>

                    @if($post)
                        <p class="line-clamp-2 text-[15px] leading-[22px] text-cream/95">{{ $screen['words'] }}</p>
                    @else
                        <p class="line-clamp-2 text-xl font-semibold leading-[25px] tracking-tight">{{ $screen['words'] }}</p>
                    @endif

                    {{-- the trip and Book in one capsule: the left side opens the trip, the pill books it --}}
                    <div class="pointer-events-auto flex items-center gap-3 rounded-full bg-cream/10 p-2 pl-5 shadow-[inset_0_0_0_1px_rgba(247,244,236,.14)]">
                        <a href="{{ $screen['trip']['show'] }}" wire:navigate dusk="screen-trip"
                           class="flex min-h-[44px] min-w-0 flex-1 flex-col justify-center rounded-lg transition-opacity duration-150 active:opacity-70 {{ $ring }}">
                            <span class="block truncate text-sm font-semibold leading-[19px]">{{ $post ? $screen['trip']['title'] : ($screen['trip']['place'] ?? $screen['trip']['title']) }}</span>
                            <span class="block text-[12.5px] font-medium leading-4 text-cream/80">{{ $screen['trip']['date'] }} · {{ $screen['trip']['price'] }}</span>
                        </a>

                        <a href="{{ $viewerIsHost ? $screen['trip']['show'] : $screen['trip']['join'] }}" wire:navigate dusk="screen-book"
                           class="grid h-11 shrink-0 place-items-center rounded-full bg-terra px-6 text-[15px] font-semibold text-cream transition-[transform,filter] duration-100 active:scale-[.96] active:brightness-90 {{ $ring }}">{{ $viewerIsHost ? 'View trip' : 'Book' }}</a>
                    </div>
                </div>
            </section>
        @endforeach

        {{-- the end of the feed, or all there is when it is empty --}}
        @if($done)
            <section dusk="discover-end" class="grid h-full snap-start place-items-center bg-ink p-8 text-center">
                <div class="flex flex-col items-center">
                    <span class="grid h-14 w-14 place-items-center rounded-full bg-cream/10 text-cream shadow-[inset_0_0_0_1px_rgba(247,244,236,.14)]" aria-hidden="true">
                        @if($screens)<x-icon.check class="h-6 w-6" />@else<x-icon.mountain class="h-6 w-6" />@endif
                    </span>
                    <p class="mt-5 text-xl font-semibold tracking-tight">{{ $screens ? "You've seen them all" : 'Nothing to show yet' }}</p>
                    <a href="{{ route('trips.index') }}" wire:navigate class="mt-6 inline-flex min-h-[44px] items-center rounded-full bg-cream px-6 text-sm font-semibold text-ink transition-transform duration-100 active:scale-[.97] {{ $ring }}">Explore trips</a>
                </div>
            </section>
        @endif
    </div>

    {{-- The host's reviews slide up over the feed: a component of its own, so opening and closing them never redraws the feed. --}}
    <livewire:discover.reviews-panel />
</div>
