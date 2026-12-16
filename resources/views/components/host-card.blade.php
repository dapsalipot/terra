@props([
    'host',
    'extras' => [],     // from App\Support\HostCards::extras(): next departure, review count, following
    'kinds' => [],      // kinds of trip they run, shown only while they have picked no vibes of their own
    'preview' => false, // the profile editor draws the card unsaved: no links, no follow
    'compact' => false, // a phone gets the cover, the rating and the next date only
])

@php
    $p = $host->hostProfile;
    $next = $extras['next'][$host->id] ?? null;
    $reviews = (int) ($extras['reviews'][$host->id] ?? 0);
    $following = isset($extras['following'][$host->id]);
    $vibes = array_slice($p?->vibeLabels() ?? [], 0, 3, true);
    $trips = $host->published_trips ?? $p?->trips_count ?? 0;
    $mine = auth()->id() === $host->id;
    $seats = $next?->spotsLeft();
@endphp

{{--
    The storefront card: a host as someone to choose, not a row in a list.

    When several hosts run the same hike, what a joiner is choosing between is who leads it. So the card
    leads with the host's own words and colours (cover, one-line promise, vibe tags), puts the proof beside
    them (rating, reviews, trips) and ends on the next date, which is what turns looking into booking.
    It is a container with a stretched link rather than one big anchor, so the follow button and the next
    departure can be links of their own without nesting anchors.
--}}
<article class="group relative flex h-full flex-col overflow-hidden rounded-3xl border border-ink/10 bg-surface transition-shadow duration-300 hover:shadow-[0_18px_40px_-22px_rgba(31,28,21,.45)] focus-within:ring-2 focus-within:ring-moss focus-within:ring-offset-2"
         style="--accent: {{ $p?->accent_hex ?? '#5E6B44' }}; --accent-soft: {{ $p?->accent_soft ?? '#EDF0E6' }}; --accent-text: {{ $p?->accent_text ?? '#5E6B44' }}"
         @unless($preview) dusk="host-card-{{ $host->id }}" @endunless>

    {{-- Above the pictures and words, below the two controls: a tap anywhere else opens their page. --}}
    @if(! $preview && filled($host->handle))
        <a href="{{ route('hosts.show', $host) }}" wire:navigate class="absolute inset-0 z-10 focus:outline-none">
            <span class="sr-only">View {{ $host->name }}</span>
        </a>
    @endif

    {{-- The same poster as their card on a trip page: their face cut on a slant into their cover, their name on the ink at its
         foot. The shade there is deep enough for the cream to read over any photo. --}}
    <div @class(['relative h-48 shrink-0 overflow-hidden bg-[var(--accent)] text-cream', 'max-md:h-28' => $compact])>
        <x-host-cover :url="$p?->cover_url" class="transition-transform duration-700 ease-[cubic-bezier(.2,.7,.2,1)] group-hover:scale-105" />
        {{-- With no photo the cover is the same accent as the face, so it steps back to let the face stand out. --}}
        @unless($p?->cover_url)<div class="absolute inset-0 bg-ink/35" aria-hidden="true"></div>@endunless
        <x-host-face :host="$host" class="absolute inset-y-0 left-0 w-[46%] max-w-[11rem] text-4xl" />
        <div class="absolute inset-x-0 bottom-0 h-24 bg-gradient-to-t from-ink/85 via-ink/65 to-transparent" aria-hidden="true"></div>

        <h3 class="absolute inset-x-5 bottom-3 flex items-center gap-1.5 text-xl font-bold leading-tight tracking-tight">
            <span class="truncate">{{ $host->name }}</span>
            @if($p?->isVerified())
                <svg viewBox="0 0 24 24" class="h-5 w-5 shrink-0" style="color: var(--accent-soft)" role="img" aria-label="Verified host"><circle cx="12" cy="12" r="10" fill="currentColor"/><path d="M7.5 12.5l3 3 6-6.5" fill="none" stroke="var(--accent-text)" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
            @endif
        </h3>

        @if(! $preview && ! $mine)
            <button type="button" wire:click="toggleFollow({{ $host->id }})" aria-pressed="{{ $following ? 'true' : 'false' }}" dusk="card-follow-{{ $host->id }}"
                    class="absolute right-3 top-3 z-20 inline-flex min-h-[44px] items-center gap-1.5 rounded-full px-4 text-sm font-bold transition active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cream {{ $following ? 'border border-cream/60 bg-ink/70 text-cream hover:bg-ink/85' : 'bg-cream text-ink hover:bg-white' }}">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $following ? 'M5 12.5l4.5 4.5L19 7.5' : 'M12 5.5v13M5.5 12h13' }}"/></svg>
                {{ $following ? 'Following' : 'Follow' }}
            </button>
        @endif
    </div>

    <div @class(['flex flex-1 flex-col px-5 pb-5 pt-3.5', 'max-md:pt-0' => $compact])>
        <p @class(['truncate text-sm text-ink/65', 'max-md:hidden' => $compact])>&commat;{{ $host->handle ?: 'handle' }}@if($base = $p?->baseLabel()), {{ $base }}@endif</p>

        @if($p?->tagline)
            <p @class(['mt-2 line-clamp-2 text-sm font-medium', 'max-md:hidden' => $compact]) style="color: var(--accent-text)">{{ $p->tagline }}</p>
        @elseif($p?->bio)
            <p @class(['mt-2 line-clamp-2 text-sm text-ink/70', 'max-md:hidden' => $compact])>{{ $p->bio }}</p>
        @endif

        @if($vibes)
            <div @class(['mt-3 flex flex-wrap gap-1.5', 'max-md:hidden' => $compact])>
                @foreach($vibes as $label)
                    <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold" style="background: var(--accent-soft); color: var(--accent-text)">{{ $label }}</span>
                @endforeach
            </div>
        @elseif($kinds)
            <div @class(['mt-3 flex flex-wrap gap-1.5', 'max-md:hidden' => $compact])>
                @foreach($kinds as $kind)
                    <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-semibold" style="background: var(--accent-soft); color: var(--accent-text)">
                        <svg viewBox="0 0 24 24" class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $kind['icon'] }}"/></svg>
                        {{ $kind['label'] }}
                    </span>
                @endforeach
            </div>
        @endif

        <p @class(['mt-3 flex flex-wrap items-center gap-x-1.5 text-sm', 'max-md:mt-2' => $compact])>
            @if($p?->rating)
                <x-icon.star class="h-3.5 w-3.5 fill-amber text-amber" />
                <span class="font-semibold">{{ $p->rating }}</span>
                @if($reviews)<span class="text-ink/65">{{ number_format($reviews) }} {{ Str::plural('review', $reviews) }}</span>@endif
                <span class="text-ink/65" aria-hidden="true">·</span>
            @else
                <span class="font-semibold">New host</span>
                <span class="text-ink/65" aria-hidden="true">·</span>
            @endif
            <span class="text-ink/65">{{ number_format($trips) }} {{ Str::plural('trip', $trips) }}</span>
        </p>

        @if($next)
            {{-- A stub along the foot of the card: a link of its own to the trip. --}}
            <div @class(['mt-auto pt-4', 'max-md:pt-2' => $compact])>
                <a href="{{ route('trips.show', $next->trip) }}" wire:navigate dusk="card-next-{{ $host->id }}"
                   class="relative z-20 -mx-5 -mb-5 flex min-h-[44px] items-center gap-2.5 border-t border-ink/10 bg-canvas px-5 py-2 md:min-h-[52px] md:py-3 text-xs text-ink/65 hover:text-ink">
                    <x-icon.calendar class="h-4 w-4 shrink-0" />
                    <span class="min-w-0 flex-1 truncate">Next: <span class="font-semibold text-ink">{{ $next->trip->place?->name ?: $next->trip->title }}, {{ $next->starts_at->format('M j') }}</span></span>
                    @if($seats !== null)
                        <span class="shrink-0 font-semibold {{ $seats <= 4 ? 'text-terra-deep' : '' }}">{{ $seats === 0 ? 'Full' : $seats.' left' }}</span>
                    @endif
                </a>
            </div>
        @endif
    </div>
</article>
