{{-- The reviews that slide up over Discover. The page's own state decides whether it is open; this loads whose reviews it shows. --}}
<div x-show="reviews" x-cloak class="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="reviews-title" dusk="reviews-panel">
    <div x-show="reviews" x-transition.opacity.duration.200ms @click="close()" class="absolute inset-0 bg-ink/50"></div>

    {{-- x-trap keeps the keyboard inside, hides the feed from screen readers and gives the focus back to the star on closing.
         It starts once the panel is on screen ($afterShow), so the focus can move into it. --}}
    <div x-show="reviews"
         x-effect="if (reviews) $afterShow(() => onScreen = reviews); else onScreen = false"
         x-trap.inert="onScreen"
         x-transition:enter="transition ease-out duration-300" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
         x-transition:leave="transition ease-in duration-200" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
         class="absolute inset-x-0 bottom-0 flex max-h-[76%] flex-col rounded-t-[28px] bg-canvas text-ink shadow-[0_-20px_60px_-20px_rgba(31,28,21,.5)] md:mx-auto md:mb-3.5 md:max-w-[420px] md:rounded-b-[24px]">
        <span class="mx-auto mt-2.5 h-1 w-9 shrink-0 rounded-full bg-ink/15" aria-hidden="true"></span>

        <header class="flex items-center justify-between gap-2 border-b border-ink/10 pb-2 pl-5 pr-2 pt-1">
            <div class="min-w-0">
                <h2 id="reviews-title" class="truncate text-lg font-semibold tracking-tight">{{ $host?->name ?? 'Reviews' }}</h2>
                @if($reviews)
                    <p class="mt-0.5 flex items-center gap-1.5 text-sm text-ink/70">
                        @if($reviews['rating'])<span class="inline-flex items-center gap-1 font-semibold text-ink"><x-icon.star class="h-4 w-4 fill-current text-amber" />{{ $reviews['rating'] }}</span><span aria-hidden="true">·</span>@endif
                        <span>{{ $reviews['count'] }} written {{ \Illuminate\Support\Str::plural('review', $reviews['count']) }}</span>
                    </p>
                @endif
            </div>
            <button type="button" dusk="reviews-close" @click="close()" aria-label="Close reviews" class="grid h-11 w-11 shrink-0 place-items-center rounded-full text-ink/70 transition-colors duration-150 hover:bg-ink/5 hover:text-ink active:bg-ink/10"><x-icon.close class="h-5 w-5" /></button>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto px-5">
            <p wire:loading class="py-6 text-sm text-ink/70">Loading reviews…</p>

            @if($reviews)
                @forelse($reviews['shown'] as $review)
                    <article class="border-b border-ink/10 py-4 last:border-b-0">
                        <div class="flex items-center gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-sand text-xs font-semibold" aria-hidden="true">{{ $review['initials'] }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold leading-[17px]">{{ $review['name'] }}</p>
                                @if($review['trip'])<p class="truncate text-xs leading-4 text-ink/70">{{ $review['trip'] }}</p>@endif
                            </div>
                            <span class="flex shrink-0 gap-0.5" role="img" aria-label="{{ $review['stars'] }} out of 5">
                                @foreach(range(1, 5) as $n)<x-icon.star class="{{ $n <= $review['stars'] ? 'text-amber' : 'text-ink/20' }} h-3.5 w-3.5 fill-current" />@endforeach
                            </span>
                        </div>
                        <p class="mt-2.5 text-sm leading-[22px]">{{ $review['body'] }}</p>
                        @if($review['reply'])
                            <div class="ml-4 mt-3 border-l-2 border-moss/30 pl-4">
                                <p class="text-xs font-semibold text-moss">{{ $host?->name ?? 'The host' }} replied <span class="font-normal text-ink/65">· {{ $review['replied_on'] }}</span></p>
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
               class="mx-5 mb-3 mt-2 flex min-h-[46px] items-center justify-center gap-1 rounded-full border border-ink/15 text-sm font-semibold transition-colors duration-150 hover:bg-ink/5 active:bg-ink/10">All reviews on {{ $host?->name ?? 'their' }}'s page <x-icon.chevron class="h-4 w-4" /></a>
        @endif
    </div>
</div>
