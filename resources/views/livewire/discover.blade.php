{{-- Discover: one full screen per swipe, hosts you follow first, then places new to you. On a phone each screen fills the space
     above the bottom bar with the top bar clear over the photo; on a wide screen the feed is a phone-width column on a dark
     page, stepped with the arrow keys. The host's reviews slide up as a panel over the feed. --}}
<div data-discover dusk="discover"
     class="bg-ink text-cream md:min-h-svh md:pb-3.5 md:pt-[82px]"
     x-data="{
        reviews: false, onScreen: false,
        close() { this.reviews = false; $wire.closeReviews(); },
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

                {{-- the photos, swiped sideways when there are several --}}
                <div x-data="{ at: 0 }" x-on:scroll.passive="at = Math.round($el.scrollLeft / $el.clientWidth)"
                     class="absolute inset-0 flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    @foreach($screen['photos'] as $n => $url)
                        <img src="{{ $url }}" alt="{{ $alt }}" class="h-full w-full shrink-0 snap-center object-cover"
                             @if($loop->parent->first && $n === 0) fetchpriority="high" @else loading="lazy" @endif>
                    @endforeach
                    @if(count($screen['photos']) > 1)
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
                <div class="absolute bottom-[196px] right-3 flex flex-col items-center gap-4 text-center">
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
                            @click="reviews = true; $wire.openReviews({{ $host['id'] }})"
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

                {{-- the words, the trip and booking --}}
                <div class="absolute inset-x-4 bottom-3.5 flex flex-col gap-2">
                    @if($host['url'])
                        <a href="{{ $host['url'] }}" wire:navigate dusk="screen-host" class="inline-flex min-h-[44px] max-w-[calc(100%-4rem)] items-center self-start text-[15px] font-semibold"><span class="truncate">{{ $host['name'] }}</span></a>
                    @else
                        <p class="max-w-[calc(100%-4rem)] truncate text-[15px] font-semibold">{{ $host['name'] }}</p>
                    @endif

                    @if($post)
                        <p class="line-clamp-2 pr-16 text-sm leading-5">{{ $screen['words'] }}</p>
                    @else
                        <p class="pr-16 text-xl font-semibold leading-[25px]">{{ $screen['words'] }}</p>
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

    {{-- ══ The host's reviews, over the feed ══ --}}
    <div x-show="reviews" x-cloak class="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="Reviews" dusk="reviews-panel">
        <div x-show="reviews" x-transition.opacity.duration.200ms @click="close()" class="absolute inset-0 bg-ink/50"></div>

        {{-- x-trap keeps the keyboard inside, hides the feed from screen readers and gives the focus back to the star on closing.
             It starts once the panel is on screen ($afterShow), so the focus can move into it. --}}
        <div x-show="reviews"
             x-effect="if (reviews) $afterShow(() => onScreen = reviews); else onScreen = false"
             x-trap.inert="onScreen"
             x-transition:enter="transition ease-out duration-300" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
             x-transition:leave="transition ease-in duration-200" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
             class="absolute inset-x-0 bottom-0 flex max-h-[76%] flex-col rounded-t-[22px] bg-canvas text-ink shadow-[0_-20px_60px_-20px_rgba(31,28,21,.5)] md:mx-auto md:mb-3.5 md:max-w-[420px] md:rounded-b-[20px]">
            <header class="flex items-center justify-between gap-2 border-b border-ink/10 py-2 pl-5 pr-2">
                <div class="min-w-0">
                    <h2 class="truncate text-[17px] font-semibold">{{ $reviewsHost['name'] ?? 'Reviews' }}</h2>
                    @if($reviews)
                        <p class="text-sm text-ink/70">
                            @if($reviews['rating'])<b class="font-semibold text-amber-deep">★ {{ $reviews['rating'] }}</b> · @endif{{ $reviews['count'] }} written {{ \Illuminate\Support\Str::plural('review', $reviews['count']) }}
                        </p>
                    @endif
                </div>
                <button type="button" dusk="reviews-close" @click="close()" aria-label="Close reviews" class="grid h-11 w-11 shrink-0 place-items-center rounded-full text-xl hover:bg-ink/5">✕</button>
            </header>

            <div class="min-h-0 flex-1 overflow-y-auto px-5">
                <p wire:loading wire:target="openReviews" class="py-6 text-sm text-ink/70">Loading reviews…</p>

                @if($reviews)
                    @forelse($reviews['shown'] as $review)
                        <article class="border-b border-ink/10 py-3">
                            <div class="flex items-center gap-2.5">
                                <span class="grid h-[34px] w-[34px] shrink-0 place-items-center rounded-full bg-sand text-xs font-semibold" aria-hidden="true">{{ $review['initials'] }}</span>
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold leading-[17px]">{{ $review['name'] }}</p>
                                    @if($review['trip'])<p class="truncate text-xs leading-4 text-ink/70">{{ $review['trip'] }}</p>@endif
                                </div>
                                <span class="ml-auto text-sm tracking-widest text-amber" role="img" aria-label="{{ $review['stars'] }} out of 5">{{ str_repeat('★', $review['stars']) }}</span>
                            </div>
                            <p class="mt-2 text-sm leading-5">{{ $review['body'] }}</p>
                            @if($review['reply'])
                                <div class="ml-4 mt-3 border-l-2 border-moss/30 pl-4">
                                    <p class="text-xs font-semibold text-moss">{{ $reviewsHost['name'] ?? 'The host' }} replied <span class="font-normal text-ink/65">· {{ $review['replied_on'] }}</span></p>
                                    <p class="mt-1 text-sm text-ink/70">{{ $review['reply'] }}</p>
                                </div>
                            @endif
                        </article>
                    @empty
                        <p class="py-6 text-sm text-ink/70">No reviews have been written yet.</p>
                    @endforelse
                @endif
            </div>

            @if($reviews && $reviews['host_url'])
                <a href="{{ $reviews['host_url'] }}?tab=reviews" wire:navigate
                   class="mx-5 mb-3 mt-2 grid min-h-[46px] place-items-center rounded-full border border-ink/20 text-sm font-semibold">All reviews on {{ $reviewsHost['name'] ?? 'their' }}'s page →</a>
            @endif
        </div>
    </div>
</div>
