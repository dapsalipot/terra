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
         class="h-[calc(100svh-60px)] snap-y snap-mandatory overflow-y-auto overscroll-contain focus:outline-none [scrollbar-width:none] [&::-webkit-scrollbar]:hidden md:mx-auto md:h-[calc(100svh-96px)] md:max-w-[420px] md:overflow-x-hidden md:rounded-[20px]">

        @foreach($screens as $screen)
            @php($host = $screen['host'])
            @php($post = $screen['kind'] === 'post')
            @php($alt = $post ? \Illuminate\Support\Str::limit($screen['words'], 140) : $screen['trip']['title'].' photo')
            <section wire:key="{{ $screen['key'] }}" dusk="screen-{{ $screen['key'] }}" aria-label="{{ $screen['trip']['title'] }}, hosted by {{ $host['name'] }}"
                     @if(! $done && $loop->index === count($screens) - 3) x-intersect.once="$wire.loadMore()" @endif
                     class="relative h-full snap-start snap-always overflow-hidden bg-ink">

                {{-- the photos, swiped sideways when there are several; the dots stay put above the strip that scrolls. A mouse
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
                        @php($arrow = 'absolute top-[38%] hidden h-11 w-11 place-items-center rounded-full border-[1.5px] border-cream/60 bg-ink/65 text-2xl leading-none text-cream md:grid')
                        <button type="button" dusk="photo-prev" aria-label="Previous photo" x-show="at > 0" x-cloak @click="go(-1)" class="{{ $arrow }} left-3">‹</button>
                        <button type="button" dusk="photo-next" aria-label="Next photo" x-show="at < {{ count($screen['photos']) - 1 }}" x-cloak @click="go(1)" class="{{ $arrow }} right-3">›</button>
                        <div class="pointer-events-none absolute inset-x-0 top-[78px] flex justify-center gap-1.5" aria-hidden="true">
                            @foreach($screen['photos'] as $n => $url)
                                <i :class="at === {{ $n }} ? 'w-[18px] bg-cream' : 'w-1.5 bg-cream/55'" class="h-1.5 rounded-full transition-all"></i>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- dark at the top for the bar and at the foot for the words; the contrast audit skips text over a picture, so
                     this is measured by hand --}}
                <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(to_bottom,rgba(31,28,21,.85)_0,rgba(31,28,21,.65)_10%,rgba(31,28,21,0)_30%,rgba(31,28,21,0)_44%,rgba(31,28,21,.7)_64%,rgba(31,28,21,.95)_100%)]" aria-hidden="true"></div>

                {{-- the host's picture, and the button that slides their reviews up --}}
                <div class="absolute bottom-[208px] right-3 flex flex-col items-center gap-4 text-center">
                    @php($face = 'grid h-12 w-12 place-items-center overflow-hidden rounded-full border-2 border-cream bg-pine text-[15px] font-semibold text-cream')
                    @if($host['url'])
                        <a href="{{ $host['url'] }}" wire:navigate dusk="screen-host" class="{{ $face }}" aria-label="{{ $host['name'] }}'s page">
                            @if($host['avatar'])<img src="{{ $host['avatar'] }}" alt="" class="h-full w-full object-cover">@else{{ $host['initials'] }}@endif
                        </a>
                    @else
                        <span class="{{ $face }}" aria-hidden="true">
                            @if($host['avatar'])<img src="{{ $host['avatar'] }}" alt="" class="h-full w-full object-cover">@else{{ $host['initials'] }}@endif
                        </span>
                    @endif

                    <button type="button" dusk="screen-stars" aria-haspopup="dialog"
                            @click="reviews = true; Livewire.dispatch('open-reviews', { hostId: {{ $host['id'] }} })"
                            aria-label="{{ $screen['rating'] ? $host['name'].' is rated '.$screen['rating'].'. Read their reviews' : $host['name'].' has no reviews yet' }}"
                            class="flex min-h-[44px] flex-col items-center gap-1 text-xs font-semibold leading-[15px] [text-shadow:0_1px_8px_rgba(31,28,21,.9)]">
                        <span class="grid h-12 w-12 place-items-center rounded-full border-[1.5px] border-cream/60 bg-ink/65 text-2xl text-[#E6B24E] [text-shadow:none]" aria-hidden="true">★</span>
                        @if($screen['rating'])
                            <span>{{ $screen['rating'] }}@if($screen['reviews'])<br>{{ $screen['reviews'] }} {{ \Illuminate\Support\Str::plural('review', $screen['reviews']) }}@endif</span>
                        @else
                            <span>No reviews<br>yet</span>
                        @endif
                    </button>
                </div>

                {{-- the words, the trip and booking; the foot sits 12px above the bar's edge so the Actions button, which rises over that edge, never covers Book --}}
                <div class="absolute inset-x-4 bottom-[26px] flex flex-col gap-2">
                    @if($host['url'])
                        <a href="{{ $host['url'] }}" wire:navigate dusk="screen-host" class="inline-flex min-h-[44px] max-w-[calc(100%-4rem)] items-center self-start text-[15px] font-semibold"><span class="truncate">{{ $host['name'] }}</span></a>
                    @else
                        <p class="max-w-[calc(100%-4rem)] truncate text-[15px] font-semibold">{{ $host['name'] }}</p>
                    @endif

                    @if($post)
                        <p class="line-clamp-2 pr-16 text-sm leading-5">{{ $screen['words'] }}</p>
                    @else
                        <p class="line-clamp-2 pr-16 text-xl font-semibold leading-[25px]">{{ $screen['words'] }}</p>
                    @endif

                    <a href="{{ $screen['trip']['show'] }}" wire:navigate dusk="screen-trip"
                       class="flex min-h-[52px] items-center justify-between gap-2.5 rounded-2xl border border-cream/25 bg-ink/60 px-3.5 py-2 text-sm font-semibold leading-[19px]">
                        <span class="min-w-0">
                            <span class="block truncate">{{ $post ? $screen['trip']['title'] : ($screen['trip']['place'] ?? $screen['trip']['title']) }}</span>
                            <span class="block text-[12.5px] font-medium">{{ $screen['trip']['date'] }} · {{ $screen['trip']['price'] }}</span>
                        </span>
                        <span aria-hidden="true">›</span>
                    </a>

                    <a href="{{ $viewerIsHost ? $screen['trip']['show'] : $screen['trip']['join'] }}" wire:navigate dusk="screen-book"
                       class="grid h-[50px] place-items-center rounded-full bg-terra text-[15px] font-semibold text-cream">{{ $viewerIsHost ? 'View trip' : 'Book' }}</a>
                </div>
            </section>
        @endforeach

        {{-- the end of the feed, or all there is when it is empty --}}
        @if($done)
            <section dusk="discover-end" class="grid h-full snap-start place-items-center bg-ink p-8 text-center">
                <div>
                    <p class="text-xl font-semibold">{{ $screens ? "You've seen them all" : 'Nothing to show yet' }}</p>
                    <a href="{{ route('trips.index') }}" wire:navigate class="mt-4 inline-flex min-h-[44px] items-center rounded-full bg-cream px-6 text-sm font-semibold text-ink">Explore trips</a>
                </div>
            </section>
        @endif
    </div>

    {{-- The host's reviews slide up over the feed: a component of its own, so opening and closing them never redraws the feed. --}}
    <livewire:discover.reviews-panel />
</div>
