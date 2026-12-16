@php($p = $user->hostProfile)
@php($accent = $p?->accent_hex ?? '#5E6B44')
@php($accentSoft = $p?->accent_soft ?? '#EDF0E6')
@php($accentText = $p?->accent_text ?? '#5E6B44')

<div style="--accent: {{ $accent }}; --accent-soft: {{ $accentSoft }}; --accent-text: {{ $accentText }}">
    <div class="backdrop backdrop-{{ \App\Support\Backdrops::key($p?->backdrop) }}">
    {{-- ══════════════════ POSTER ══════════════════
         Their card at full size: the face cut on a slant into their cover, the name on the cover side. The whole page runs edge to
         edge, padded like the site bar. The shade follows the words, and the poster grows with a name that wraps, so the cream stays
         readable over any photo and the cover stays clear above. It comes before the face, which keeps the face bright. --}}
    <div class="relative flex min-h-64 flex-col justify-end overflow-hidden bg-[var(--accent)] text-cream md:min-h-[22rem]">
            <x-host-cover :url="$p?->cover_url" eager />
            @unless($p?->cover_url)<div class="absolute inset-0 bg-ink/35" aria-hidden="true"></div>@endunless
            <div class="relative bg-gradient-to-t from-ink/85 via-ink/70 to-transparent pb-4 pl-[44%] pr-4 pt-20 md:pb-7 md:pl-[calc(min(34%,22rem)_+_0.5rem)] md:pr-10">
                <h1 class="break-words text-2xl font-bold leading-tight tracking-tight md:text-4xl">
                    {{ $user->name }}
                    @if($p?->isVerified())
                        <svg viewBox="0 0 24 24" class="inline-block h-6 w-6 align-[-0.15em] md:h-8 md:w-8" style="color: var(--accent-soft)" role="img" aria-label="Verified host"><circle cx="12" cy="12" r="10" fill="currentColor"/><path d="M7.5 12.5l3 3 6-6.5" fill="none" stroke="var(--accent-text)" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    @endif
                </h1>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-sm text-cream/90">
                    <span class="break-all font-semibold">&commat;{{ $user->handle }}</span>
                    @if($base = $p?->baseLabel())
                        <span class="inline-flex items-center gap-1"><x-icon.pin class="h-4 w-4" />{{ $base }}</span>
                    @endif
                </p>
            </div>
            <x-host-face :host="$user" eager class="absolute inset-y-0 left-0 w-[44%] text-5xl md:w-[34%] md:max-w-[22rem] md:text-7xl" />

            @unless($this->isOwner)
                {{-- Keyed, so Livewire swaps the button rather than patching it and the click goes with the word. --}}
                @if($this->isFollowing)
                    <button type="button" wire:key="unfollow" wire:click="unfollow" dusk="follow-toggle"
                            class="absolute right-3 top-3 inline-flex min-h-[44px] items-center gap-1.5 rounded-full border border-cream/60 bg-ink/70 px-5 text-sm font-bold text-cream transition hover:bg-ink/85 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cream md:right-10 md:top-6">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                        Following
                    </button>
                @else
                    <button type="button" wire:key="follow" wire:click="follow" dusk="follow-toggle"
                            class="absolute right-3 top-3 inline-flex min-h-[44px] items-center gap-1.5 rounded-full bg-cream px-5 text-sm font-bold text-ink transition hover:bg-white active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cream md:right-10 md:top-6">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5.5v13M5.5 12h13"/></svg>
                        Follow
                    </button>
                @endif
            @endunless
    </div>

    {{-- ══════════════════ DETAILS ══════════════════ --}}
    <div class="px-6 pt-4 md:px-10 md:pt-6 lg:grid lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-10">
        {{-- The proof and the owner's buttons: first on a phone, on the right from lg. --}}
        <div class="space-y-3 lg:order-2">
            @php($rating = $p?->rating)
            @php($reviewCount = $reviews->count())
            <dl class="grid grid-cols-4 divide-x divide-ink/10 rounded-2xl border border-ink/10 bg-surface py-3 text-center">
                @foreach([
                    [$rating ?? 'New', $reviewCount ? number_format($reviewCount).' '.Str::plural('review', $reviewCount) : ($rating ? 'rating' : 'host'), (bool) $rating],
                    [number_format($p?->trips_count ?? 0), 'trips led', false],
                    [number_format($p?->guests_count ?? 0), 'guests', false],
                    [number_format($p?->followers_count ?? 0), 'followers', false],
                ] as [$value, $label, $starred])
                    <div class="flex min-w-0 flex-col-reverse px-1">
                        <dt class="mt-1.5 truncate text-xs text-ink/65">{{ $label }}</dt>
                        <dd class="flex items-center justify-center gap-1 text-lg font-bold leading-none tabular-nums">
                            @if($starred)<x-icon.star class="h-4 w-4 fill-amber text-amber" />@endif{{ $value }}
                        </dd>
                    </div>
                @endforeach
            </dl>

            @if($this->isOwner)
                <div class="flex flex-wrap items-center gap-2.5">
                    <a href="{{ route('host.profile') }}"
                       class="inline-flex min-h-[44px] flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-full bg-pine px-5 text-sm font-semibold text-cream transition-colors hover:bg-pine/90">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.1 2.1 0 0 0-3-3L5 17z"/></svg>
                        Edit page
                    </a>
                    <a href="{{ route('host.trips.create') }}"
                       class="inline-flex min-h-[44px] flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-full border border-ink/20 bg-surface px-5 text-sm font-semibold transition-colors hover:bg-ink/5">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5.5v13M5.5 12h13"/></svg>
                        New trip
                    </a>
                    {{-- This page is addressed by the handle, so the host viewing it has one. Its button is the icon alone, so the three share a row. --}}
                    <x-share-panel class="[&_.share-label]:sr-only [&>button]:w-11 [&>button]:justify-center [&>button]:px-0" :url="route('hosts.handle', $user)" :title="$user->name" :qr="route('host.profile.qr')" />
                </div>
            @endif
        </div>

        <div class="mt-5 min-w-0 space-y-4 lg:order-1 lg:mt-0">
            @if($p?->tagline)
                <p class="text-xl font-semibold leading-snug tracking-tight md:text-2xl" style="color: var(--accent-text)">{{ $p->tagline }}</p>
            @endif
            @if($p?->vibeLabels())
                <div class="flex flex-wrap gap-2" aria-label="How {{ $user->name }}'s trips feel">
                    @foreach($p->vibeLabels() as $label)
                        <span class="rounded-full px-3.5 py-1.5 text-sm font-semibold" style="background: var(--accent-soft); color: var(--accent-text)">{{ $label }}</span>
                    @endforeach
                </div>
            @endif
            @if($p?->bio)
                {{-- A long one is cut to three lines on a phone, so the trips are not pushed off the screen. --}}
                @php($long = mb_strlen($p->bio) > 150)
                <div x-data="{ open: false }">
                    <p @class(['max-w-2xl leading-relaxed text-ink/75', 'max-md:line-clamp-3' => $long]) @if($long) :class="{ 'max-md:line-clamp-3': ! open }" @endif>{{ $p->bio }}</p>
                    @if($long)
                        <button type="button" x-on:click="open = ! open" :aria-expanded="open" x-text="open ? 'Show less' : 'Read more'"
                                class="min-h-[44px] text-sm font-semibold underline underline-offset-4 md:hidden">Read more</button>
                    @endif
                </div>
            @endif
            @if($p?->highlightLines())
                <ul class="max-w-2xl space-y-2" aria-label="Why join {{ $user->name }}" dusk="highlights">
                    @foreach($p->highlightLines() as $line)
                        <li class="flex items-start gap-2.5 text-ink/85">
                            <svg viewBox="0 0 24 24" class="mt-0.5 h-5 w-5 shrink-0" style="color: var(--accent-text)" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                            {{ $line }}
                        </li>
                    @endforeach
                </ul>
            @endif
            @if($p?->links && array_filter($p->links))
                <div class="flex flex-wrap gap-2">
                    @foreach(array_filter($p->links) as $kind => $value)
                        @php($href = \App\Support\SocialLinks::url($kind, $value))
                        @continue(! $href)
                        <a href="{{ $href }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex min-h-[44px] items-center gap-1.5 rounded-full px-4 text-xs font-semibold transition hover:brightness-95"
                           style="background: var(--accent-soft); color: var(--accent-text)">
                            {{ ucfirst($kind) }} · {{ \App\Support\SocialLinks::label($kind, $value) }}
                            <svg viewBox="0 0 24 24" class="h-3 w-3 opacity-70" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17L17 7M8 7h9v9"/></svg>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- ══════════════════ TABS ══════════════════ --}}
    {{-- They stay under the site bar as the page scrolls. Tighter padding on phones so all four fit; scroll is the fallback. --}}
    <div class="sticky top-[var(--nav-h)] z-20 mt-6 border-b border-ink/10 bg-canvas/95 backdrop-blur">
        <div class="flex gap-1 overflow-x-auto px-3 sm:px-1 md:px-5" role="tablist">
            @php($tabs = ['trips' => 'Trips', 'wall' => 'Wall', 'reviews' => 'Reviews', 'about' => 'About'])
            @foreach($tabs as $key => $label)
                <button wire:click="setTab('{{ $key }}')" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        dusk="tab-{{ $key }}"
                        class="relative min-h-[48px] whitespace-nowrap px-3 text-sm font-semibold transition-colors sm:px-5 {{ $tab === $key ? 'text-ink' : 'text-ink/65 hover:text-ink' }}">
                    {{ $label }}
                    @if($key === 'reviews' && $reviews->isNotEmpty())
                        <span class="ml-1 font-normal text-ink/65">{{ $reviews->count() }}</span>
                    @endif
                    @if($tab === $key)
                        <span class="absolute inset-x-3 bottom-0 h-[3px] rounded-full" style="background: var(--accent)"></span>
                    @endif
                </button>
            @endforeach
        </div>
    </div>

    {{-- ══════════════════ PANELS ══════════════════ --}}
    <div class="min-h-[40vh] px-6 py-8 md:px-10">

        {{-- ───── TRIPS ───── --}}
        @if($tab === 'trips')
            @if($upcoming->isNotEmpty())
                <section dusk="upcoming" aria-labelledby="next-departures" class="mb-10">
                    <div class="mb-4 flex items-center gap-3">
                        <x-icon-tile icon="calendar" />
                        <div>
                            <h2 id="next-departures" class="text-xl font-bold tracking-tight">Next departures</h2>
                            <p class="text-sm text-ink-soft">Upcoming dates, soonest first.</p>
                        </div>
                    </div>
                    <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        @foreach($upcoming as $dep)
                            @php($left = $dep->spotsLeft())
                            <li>
                                <a href="{{ route('trips.show', $dep->trip) }}"
                                   class="group flex h-full gap-3 rounded-2xl border border-ink/10 bg-surface p-2.5 transition hover:border-ink/25 hover:shadow-[0_14px_30px_-20px_rgba(31,28,21,.5)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss">
                                    {{-- The date sits on a solid tag, so it reads over any photo. --}}
                                    <span class="relative min-h-[7rem] w-28 shrink-0 overflow-hidden rounded-xl bg-[var(--accent-soft)] sm:w-36">
                                        <img src="{{ $dep->trip->cover_url }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105 motion-reduce:transition-none">
                                        <span class="absolute left-1.5 top-1.5 grid w-11 rounded-lg bg-surface py-1 text-center leading-none shadow-sm">
                                            <span class="text-[10px] font-bold uppercase tracking-wide text-[var(--accent-text)]">{{ $dep->starts_at->format('M') }}</span>
                                            <span class="mt-0.5 text-lg font-bold tabular-nums">{{ $dep->starts_at->format('j') }}</span>
                                        </span>
                                    </span>
                                    <span class="flex min-w-0 flex-1 flex-col py-1 pr-1">
                                        <span class="line-clamp-2 font-semibold leading-snug">{{ $dep->trip->title }}</span>
                                        <span class="truncate text-sm text-ink/65">{{ $dep->trip->place?->name }}@if($dep->trip->place?->country), {{ $dep->trip->place->country }}@endif</span>
                                        {{-- Said to the trip's host only, so most have none. --}}
                                        <x-visibility-chip :trip="$dep->trip" class="mt-2 self-start" />
                                        <span class="mt-auto flex flex-wrap items-end justify-between gap-x-2 pt-2 text-sm">
                                            <span class="font-bold tabular-nums">{{ $user->hostProfile?->currency ?? 'PHP' }} {{ number_format($dep->trip->current_price) }}</span>
                                            @if($left !== null)<span class="{{ $left <= 4 ? 'font-semibold text-terra-deep' : 'text-ink/65' }}">{{ $left === 0 ? 'Full' : $left.' left' }}</span>@endif
                                        </span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if($trips->isNotEmpty())
                <div class="mb-4 flex items-center gap-3">
                    <x-icon-tile icon="mountain" />
                    <h2 class="text-xl font-bold tracking-tight">{{ $upcoming->isNotEmpty() ? 'All trips' : 'Trips' }}</h2>
                </div>
                <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    @foreach($trips as $trip)<x-trip-card :$trip />@endforeach
                </div>
            @else
                <div class="text-center py-16">
                    <p class="tracking-tight text-xl text-ink/70">No published trips yet.</p>
                    @if($this->isOwner)
                        <a href="{{ route('host.trips.create') }}" class="inline-block mt-4 rounded-full bg-pine text-cream px-6 py-3 font-semibold text-sm">Post your first trip</a>
                    @else
                        <p class="text-ink/65 mt-1">Follow to hear when {{ $user->name }} posts one.</p>
                    @endif
                </div>
            @endif
        @endif

        {{-- ───── WALL ───── --}}
        @if($tab === 'wall')
            <div>
                @if($this->isOwner)
                    <div class="rounded-2xl border border-ink/10 bg-surface p-5 mb-6 shadow-sm">
                        <textarea wire:model="postBody" dusk="post-body" rows="2"
                                  class="w-full rounded-xl border-ink/15 focus:border-moss focus:ring-moss"
                                  placeholder="Share an update with your followers…"></textarea>

                        @if($postImages)
                            <div class="grid grid-cols-4 gap-2 mt-3">
                                @foreach($postImages as $i => $img)
                                    <div class="relative group" wire:key="staged-{{ $i }}">
                                        <img src="{{ $img->temporaryUrl() }}" alt="" class="aspect-square w-full object-cover rounded-lg">
                                        <button type="button" wire:click="removeStagedImage({{ $i }})" aria-label="Remove image"
                                                class="absolute right-1 top-1 grid h-8 w-8 place-items-center rounded-full bg-ink/70 text-cream transition-opacity md:opacity-0 md:focus-visible:opacity-100 md:group-hover:opacity-100">
                                            <svg viewBox="0 0 24 24" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        @error('postBody')<p class="text-terra text-xs mt-1">{{ $message }}</p>@enderror
                        @error('postImages.*')<p class="text-terra text-xs mt-1">{{ $message }}</p>@enderror

                        {{-- A post can be about one of the host's open trips. A photo post about one is shown in Discover unless the host
                             switches that off, or the trip is link-only, which Discover never shows. --}}
                        @if($this->taggableTrips->isNotEmpty())
                            <div class="mt-3">
                                <label for="post-trip" class="block text-sm font-semibold text-ink/70">Tag a trip</label>
                                <select id="post-trip" wire:model.live="postTripId" dusk="post-trip"
                                        class="mt-1 w-full rounded-xl border-ink/15 text-sm focus:border-moss focus:ring-moss">
                                    <option value="">No trip</option>
                                    @foreach($this->taggableTrips as $taggable)
                                        <option value="{{ $taggable->id }}">{{ $taggable->title }} · {{ $taggable->openDepartures->first()->starts_at->format('M j') }}</option>
                                    @endforeach
                                </select>
                                @error('postTripId')<p class="text-terra text-xs mt-1">{{ $message }}</p>@enderror

                                @if($postTripId && $postImages)
                                    @if($this->taggableTrips->firstWhere('id', $postTripId)?->visibility === \App\Support\Visibility::LINK)
                                        <p class="mt-2 text-sm text-ink/70">Link-only trips stay out of Discover.</p>
                                    @else
                                        <label class="mt-2 inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-sm font-semibold">
                                            <input type="checkbox" wire:model="postInDiscover" dusk="post-in-discover" class="rounded border-ink/25 text-moss focus:ring-moss">
                                            Show in Discover
                                        </label>
                                    @endif
                                @endif
                            </div>
                        @endif

                        <div class="flex items-center gap-3 mt-3">
                            <label class="inline-flex items-center gap-2 text-sm font-semibold text-ink/65 hover:text-ink cursor-pointer">
                                <svg viewBox="0 0 24 24" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2.5"/><circle cx="8.5" cy="10" r="1.6"/><path d="M21 16l-5-5-6.5 8"/></svg>
                                Photos
                                <input wire:model="postImages" type="file" accept="image/*" multiple class="hidden">
                            </label>
                            <span wire:loading wire:target="postImages" class="text-xs text-ink/65">Uploading…</span>
                            <button wire:click="publishPost" dusk="post-publish" class="ml-auto rounded-full bg-pine text-cream px-6 py-2.5 font-semibold text-sm hover:bg-pine/90 transition-colors">Post</button>
                        </div>
                    </div>
                @endif

                <div class="grid gap-5 lg:grid-cols-2 lg:items-start 2xl:grid-cols-3" dusk="wall">
                    @forelse($posts as $post)
                        <article class="rounded-2xl border border-ink/8 bg-surface overflow-hidden shadow-sm">
                            <div class="flex items-center gap-3 p-5 pb-3">
                                <span class="relative grid place-items-center w-10 h-10 rounded-full overflow-hidden bg-pine text-cream font-semibold text-sm shrink-0">
                                    @if($user->avatar_url)
                                        <img src="{{ $user->avatar_url }}" alt="" class="absolute inset-0 w-full h-full object-cover">
                                    @else{{ $user->initials }}@endif
                                </span>
                                <div class="min-w-0">
                                    <div class="font-semibold text-sm leading-tight">{{ $user->name }}</div>
                                    <div class="text-xs text-ink/65">{{ $post->created_at->diffForHumans() }}</div>
                                </div>
                                @if($post->isRecap())
                                    <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold" style="background: var(--accent-soft); color: var(--accent-text)">Recap</span>
                                @endif
                                @if($this->isOwner)
                                    <x-confirm-action
                                        action="deletePost({{ $post->id }})"
                                        title="Delete this post?"
                                        body="It disappears from your wall for everyone who follows you. This cannot be undone."
                                        confirm-label="Yes, delete it"
                                        cancel-label="Keep it"
                                        tone="terra" icon="trash"
                                        dusk="delete-post-{{ $post->id }}"
                                        aria-label="Delete post" class="-mr-2 ml-auto grid h-11 w-11 shrink-0 place-items-center rounded-full text-ink/65 hover:bg-ink/5 hover:text-terra">
                                        <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                                    </x-confirm-action>
                                @endif
                            </div>

                            <p class="px-5 pb-4 text-ink/85 leading-relaxed">{{ $post->body }}</p>

                            @if($post->images->isNotEmpty())
                                <x-carousel :images="$post->images->map(fn($i) => ['url' => $i->url, 'alt' => ''])" ratio="aspect-[4/3]" />
                            @endif

                            @if($post->trip && in_array($post->trip_id, $visibleTripIds))
                                <a href="{{ route('trips.show', $post->trip) }}"
                                   class="flex items-center gap-2 px-5 py-3.5 text-sm font-semibold border-t border-ink/6 hover:bg-ink/[.02] transition-colors"
                                   style="color: var(--accent-text)">
                                    {{ $post->trip->title }} →
                                </a>
                            @endif
                        </article>
                    @empty
                        <div class="col-span-full text-center py-16">
                            <p class="tracking-tight text-xl text-ink/70">Nothing posted yet.</p>
                            <p class="text-ink/65 mt-1">{{ $this->isOwner ? 'Share a photo or an update to start your wall.' : 'Check back after their next trip.' }}</p>
                        </div>
                    @endforelse
                </div>
            </div>
        @endif

        {{-- ───── REVIEWS ───── --}}
        @if($tab === 'reviews')
            <div>
                @if($reviews->isNotEmpty())
                    <div class="flex items-baseline gap-3 mb-6">
                        <span class="tracking-tight font-semibold text-4xl">{{ $p?->rating ?? '—' }}</span>
                        <span class="text-amber text-lg tracking-widest">{{ str_repeat('★', (int) round($p?->rating ?? 0)) }}</span>
                        <span class="text-ink/65 text-sm">{{ $reviews->count() }} {{ Str::plural('review', $reviews->count()) }}</span>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        @foreach($reviews as $review)
                            <article class="rounded-2xl border border-ink/8 bg-surface p-5">
                                <div class="flex items-center gap-3">
                                    <span class="grid place-items-center w-9 h-9 rounded-full bg-moss/15 text-pine font-semibold text-sm shrink-0">
                                        {{ $review->joiner->initials }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-sm">{{ $review->joiner->name }}</div>
                                        <div class="text-xs text-ink/65">{{ $review->created_at->diffForHumans() }}</div>
                                    </div>
                                    <span class="ml-auto text-amber text-sm tracking-widest">{{ str_repeat('★', $review->rating) }}</span>
                                </div>
                                <p class="mt-3 text-ink/80 leading-relaxed">{{ $review->body }}</p>
                                @if($review->reviewable instanceof \App\Models\Trip && in_array($review->reviewable_id, $visibleTripIds))
                                    <a href="{{ route('trips.show', $review->reviewable) }}" class="inline-block mt-3 text-xs font-semibold" style="color: var(--accent-text)">
                                        on {{ $review->reviewable->title }} →
                                    </a>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-16">
                        <p class="tracking-tight text-xl text-ink/70">No reviews yet.</p>
                        <p class="text-ink/65 mt-1">Reviews appear here once joiners finish a trip.</p>
                    </div>
                @endif
            </div>
        @endif

        {{-- ───── ABOUT ───── --}}
        @if($tab === 'about')
            <div class="grid gap-5 lg:grid-cols-2 lg:items-start">
                <x-card icon="info" :title="'About '.$user->name" class="bg-surface">
                    <p class="text-ink/75 leading-relaxed">{{ $p?->bio ?: 'This host hasn’t written a bio yet.' }}</p>
                    @if($base = $p?->baseLabel())
                        <p class="text-sm text-ink/65 mt-4">Based in <b class="text-ink/80">{{ $base }}</b></p>
                    @endif
                </x-card>

                @php($payTypes = collect($p?->activePaymentMethods())->pluck('label')->filter()->unique())
                @if($payTypes->isNotEmpty())
                    <x-card icon="wallet" title="How you pay" :sub="'You pay '.$user->name.' directly. joinr.ph never holds your money.'" class="bg-surface">
                        {{-- The kind only: the account number, its name and the QR code are for a joiner, on their booking. --}}
                        <ul class="flex flex-wrap gap-2">
                            @foreach($payTypes as $type)
                                <li class="flex items-center gap-2.5 rounded-2xl border border-ink/12 py-2 pl-2 pr-4 text-sm font-semibold"><x-pay-tile :label="$type" />{{ $type }}</li>
                            @endforeach
                        </ul>
                        <x-host-check-note :profile="$p" :short="true" class="mt-3" />
                    </x-card>
                @endif
            </div>
        @endif
    </div>
    </div>
</div>
