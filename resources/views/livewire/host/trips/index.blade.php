<div>
    {{-- Spoken, never shown. The chips change and the menu goes back to its prompt without a word otherwise, and
         the region has to be on the page already, empty, for a screen reader to speak into it. --}}
    <p class="sr-only" role="status" aria-live="polite" dusk="visibility-status">{{ $announcement }}</p>

    <x-page-header title="My trips" icon="M4 6h16M4 12h16M4 18h10" sub="Each date is its own schedule, so you can price and run them differently.">
        <x-slot:actions>
            {{-- On a phone the tab bar's raised "New trip" disc is this same action. --}}
            <a href="{{ route('host.trips.create') }}" wire:navigate
               class="max-md:hidden con-btn con-btn-primary">
                <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                New trip
            </a>
        </x-slot:actions>
    </x-page-header>

    {{-- Straight after publishing: a line to say it went through, and that trip's link open and ready to hand out. A host whose
         trips are held gets the hold notice below instead. --}}
    @if($publishedTrip)
        <div dusk="just-published" role="status" class="mb-6 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 rounded-2xl bg-moss/10 px-5 py-4">
            <p class="min-w-0"><span class="font-semibold">{{ $publishedTrip->title }}</span> is published. Share the link so your group can join.</p>
            <div class="flex flex-wrap items-center gap-2">
                <x-share-panel scope="published" :url="route('trips.show', $publishedTrip)" :title="$publishedTrip->title" :qr="route('host.trips.qr', $publishedTrip)" :open="true" />
                <a href="{{ route('trips.show', $publishedTrip) }}" target="_blank" rel="noopener" class="con-btn">View trip page<span aria-hidden="true">↗</span><span class="sr-only"> (opens in a new tab)</span></a>
            </div>
        </div>
    @endif

    @if($onHold)
        <x-host.hold-banner :missing="$missingPayment" :published="$publishedCount" />
    @endif

    @if($placesInUse !== null)
        @php($free = \App\Support\HostPlaceLimit::FREE)
        <div dusk="place-count" class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-ink/12 bg-surface px-5 py-4">
            <div>
                <p class="font-semibold">{{ $placesInUse > $free ? "{$placesInUse} places in use. Free includes {$free}." : "{$placesInUse} of {$free} places in use" }}</p>
                <p class="text-sm text-ink/65">Premium lets you post trips to any number of places.</p>
            </div>
            <livewire:premium.go-button />
        </div>
    @endif

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <x-filter-chips :options="['upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All']" :counts="$counts" :current="$filter" />
        <x-search-field placeholder="Search by trip, place or stop" dusk="search" />
    </div>

    @forelse($groups as $groupKey => $group)
        @php($first = $group->first())
        {{-- A schedule's share panel opens out of this card, so while one is open the card stops clipping and rises above
             the cards after it (each is its own stacking context, and a later one would paint over the panel). The
             header and footer round their own corners so the card looks the same either way. --}}
        <section wire:key="offering-{{ $groupKey }}"
                 class="card relative overflow-hidden has-[[aria-expanded=true]]:overflow-visible has-[[aria-expanded=true]]:z-20 mb-4">
            {{-- The photo carries the identity of the offering, so it gets a real size rather
                 than a 64px chip. A 16/10 tile at the header height reads as the trip; a square
                 thumbnail that small read as an icon. --}}
            <header class="flex flex-wrap items-center gap-x-4 gap-y-3 sm:gap-x-5 px-5 py-4 border-b border-ink/8 bg-cream/50 rounded-t-2xl">
                <img src="{{ $first->cover_url }}" alt="" loading="lazy"
                     class="w-24 h-[3.75rem] sm:w-40 sm:h-24 rounded-2xl object-cover shrink-0 shadow-sm">
                <div class="flex-1 min-w-[7rem] sm:min-w-[12rem]">
                    <h2 class="tracking-tight font-semibold text-xl sm:text-2xl leading-tight truncate">{{ $first->title }}</h2>
                    <p class="flex items-center gap-1.5 text-sm text-ink/65 mt-1 min-w-0">
                        <x-icon.pin class="w-4 h-4 shrink-0 text-moss" />
                        <span class="truncate">{{ $first->destinations->map(fn ($d) => $d->place?->name)->filter()->join(' · ') ?: $first->place?->name }}</span>
                    </p>
                    {{-- Reviews only. The schedule count is already the chip on the right of this
                         same header, and printing it twice made the card look like it was padding. --}}
                    @if($first->reviews_count)
                        <p class="text-sm text-ink/65 mt-1">
                            {{ $first->reviews_count }} {{ \Illuminate\Support\Str::plural('review', $first->reviews_count) }}
                        </p>
                    @endif
                </div>
                {{-- The count and the menu travel together: beside the title where there is room, on a line of
                     their own under it where there is not. On a phone that is two lines, the count and then the
                     menu with its button. --}}
                <div class="flex w-full flex-wrap items-center gap-x-3 gap-y-2 sm:ml-auto sm:w-auto">
                    <span class="shrink-0 rounded-full bg-ink/[.06] px-3 py-1.5 text-xs font-bold">
                        {{ $group->count() }} {{ \Illuminate\Support\Str::plural('schedule', $group->count()) }}
                    </span>

                    {{--
                        A menu of choices that the button beside it applies, and the select never does.

                        On Windows and Linux every arrow key or typed letter on a closed select fires `change`, so
                        a select that saved on change would re-list a trip on a stray keystroke (a private link-only
                        trip turning into Everyone) and a keyboard user could never arrive at "Link only". Here the
                        select only holds the pick, in `choice`, and Apply is off until there is one. Apply sends
                        it, clears it, so the menu is back on its prompt and never claims to be the offering's state
                        (the chips say that), and puts focus back on the menu, because a button that has just turned
                        itself off cannot keep it.

                        On a phone the select takes the whole row and Apply wraps under it. The closed select is the
                        only place the host can read which window they are about to apply, and "Followers first for
                        1 week" needs about 168px of text room, which Apply beside it leaves only to a 390px screen.

                        An offering with no schedule still up has no menu: nobody can see a taken-down trip, however
                        it is listed.
                    --}}
                    @if($reach[$groupKey])
                        <div x-data="{ choice: '' }" class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                            <div class="relative min-w-0 w-full sm:w-auto sm:flex-none">
                                <select x-model="choice" x-ref="menu"
                                        dusk="visibility-{{ $groupKey }}"
                                        aria-label="Who can see it, for {{ $reach[$groupKey] }}"
                                        class="appearance-none w-full rounded-full border border-ink/15 bg-surface pl-4 pr-10 min-h-[44px] text-sm font-semibold
                                               focus:border-moss focus:ring-2 focus:ring-moss/25 transition-colors cursor-pointer">
                                    <option value="" selected disabled>Who can see it</option>
                                    <option value="{{ \App\Support\Visibility::PUBLIC }}">{{ \App\Support\Visibility::CATALOG[\App\Support\Visibility::PUBLIC] }}</option>
                                    @foreach(\App\Support\Visibility::WINDOWS as $window => [, $windowLabel])
                                        <option value="{{ \App\Support\Visibility::FOLLOWERS }}:{{ $window }}">{{ \App\Support\Visibility::CATALOG[\App\Support\Visibility::FOLLOWERS] }} for {{ $windowLabel }}</option>
                                    @endforeach
                                    <option value="{{ \App\Support\Visibility::LINK }}">{{ \App\Support\Visibility::CATALOG[\App\Support\Visibility::LINK] }}</option>
                                </select>
                                <svg viewBox="0 0 24 24" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-ink/65 pointer-events-none"
                                     fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M6 9l6 6 6-6"/>
                                </svg>
                            </div>
                            <button type="button" dusk="visibility-apply-{{ $groupKey }}"
                                    aria-label="Apply to {{ $reach[$groupKey] }}"
                                    :disabled="choice === ''"
                                    @click="$wire.setVisibility('{{ $groupKey }}', choice); choice = ''; $refs.menu.focus()"
                                    class="shrink-0 rounded-full bg-pine text-cream px-4 min-h-[44px] text-sm font-semibold
                                           hover:bg-pine/90 disabled:opacity-40 disabled:hover:bg-pine disabled:cursor-not-allowed transition-colors">
                                Apply
                            </button>
                        </div>
                    @endif
                </div>
            </header>

            <ul class="divide-y divide-ink/8 lg:grid lg:grid-cols-[minmax(11rem,1.3fr)_minmax(7rem,.8fr)_minmax(9rem,1fr)_auto] lg:gap-x-5">
                @foreach($group as $trip)
                    @php($dep = $trip->departure)
                    @php($held = (int) ($dep->seats_held ?? 0))
                    @php($capacity = (int) ($dep->capacity ?? 0))
                    {{--
                        A labelled grid, not a row with a shoved-right button cluster.

                        The old row was a date, a chip, then `ml-auto` — on a wide screen that put
                        about 700px of nothing in the middle of every schedule. The same space now
                        answers the two questions a host opens this page with: what does it cost,
                        and how full is it.

                        The four columns want about 950px of screen beside the console's sidebar
                        (176 + 112 + 144 of columns, the buttons, the gaps, and 368px of sidebar and
                        margins), so they start at `lg`. Started lower they overflow the card, which clips
                        the actions column and every action in it. Below `lg` a row stacks as it does on a phone.

                        The list owns the columns and each row borrows them (subgrid). Rows do not all offer the same
                        actions, and a row sizing its own columns would push its price and seats out of line.
                    --}}
                    <li class="grid gap-x-5 gap-y-3 px-5 py-4 lg:col-span-4 lg:grid-cols-subgrid lg:items-center">
                        <div class="min-w-0">
                            <p class="text-[11px] uppercase tracking-wide text-ink/65 font-semibold mb-0.5">When</p>
                            <p class="font-semibold">
                                {{ $dep?->starts_at?->format('D j M Y') ?? 'No date' }}
                                @if($dep?->ends_at) <span class="font-normal text-ink/65">→ {{ $dep->ends_at->format('j M') }}</span>@endif
                            </p>
                            {{-- A called-off date neither ran nor is coming, so it says that instead of counting down. --}}
                            @if($dep?->isCancelled())
                                <x-badge tone="terra" class="mt-1">Cancelled</x-badge>
                            @elseif($dep)
                                <p class="text-sm mt-0.5 {{ $dep->starts_at->isPast() ? 'text-ink/65' : 'text-pine font-semibold' }}">
                                    {{ $dep->starts_at->isPast() ? 'Ran' : $dep->starts_at->diffForHumans() }}
                                </p>
                            @endif
                            <x-visibility-chip :trip="$trip" dusk="chip-{{ $trip->id }}" class="mt-1.5" />
                            {{-- Published but not shown: the host's payment details are missing. The banner above says what to add. --}}
                            @if($onHold && $trip->status === 'published')
                                <x-badge tone="terra" dot class="mt-1.5" dusk="hold-chip-{{ $trip->id }}">Not live yet</x-badge>
                            @endif
                        </div>

                        <div class="min-w-0">
                            <p class="text-[11px] uppercase tracking-wide text-ink/65 font-semibold mb-0.5">Price</p>
                            <p class="font-semibold text-lg tabular-nums">
                                {{ $trip->host->hostProfile?->currency ?? 'PHP' }} {{ number_format((float) $trip->price) }}
                            </p>
                            <p class="text-sm text-ink/65">per person</p>
                        </div>

                        @if($dep)
                            <div class="min-w-0">
                                <p class="text-[11px] uppercase tracking-wide text-ink/65 font-semibold mb-0.5">Booked</p>
                                <p class="font-semibold tabular-nums">
                                    {{ $held }} <span class="text-ink/65 font-normal">of {{ $capacity }}</span>
                                    @if($capacity > 0 && $held >= $capacity)
                                        <span class="ml-1 rounded-full bg-terra/12 text-terra-deep px-2 py-0.5 text-[11px] font-bold align-middle">Full</span>
                                    @endif
                                </p>
                                {{-- A bar, because "8 of 12" and "2 of 12" read the same at a glance
                                     in a column of numbers but are completely different situations. --}}
                                <div class="h-1.5 rounded-full bg-ink/[.08] mt-1.5 overflow-hidden" role="presentation">
                                    <div class="h-full rounded-full {{ $capacity > 0 && $held >= $capacity ? 'bg-terra' : 'bg-moss' }}"
                                         style="width: {{ $capacity > 0 ? min(100, round($held / $capacity * 100)) : 0 }}%"></div>
                                </div>
                            </div>
                        @else
                            <div></div>
                        @endif

                        <div class="flex flex-wrap items-center gap-2 lg:justify-end">
                            {{-- A taken-down trip's page and QR code are 404s, so neither View nor Share is offered. --}}
                            @unless($trip->isTakenDown())
                                <a href="{{ route('trips.show', $trip) }}" wire:navigate
                                   class="rounded-full border border-ink/15 px-4 min-h-[44px] inline-flex items-center text-sm font-semibold hover:border-ink/30 transition-colors">View</a>
                            @endunless
                            <a href="{{ route('host.trips.edit', $trip) }}" wire:navigate dusk="edit-{{ $trip->id }}"
                               class="rounded-full border border-ink/15 px-4 min-h-[44px] inline-flex items-center gap-1.5 text-sm font-semibold hover:border-moss transition-colors">
                                <svg viewBox="0 0 24 24" class="w-3.5 h-3.5 text-moss" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/></svg>
                                Edit
                            </a>
                            @unless($trip->isTakenDown())
                                <x-share-panel :url="route('trips.show', $trip)" :title="$trip->title" :qr="route('host.trips.qr', $trip)" />
                            @endunless
                            @if($dep)
                                <a href="{{ route('host.roster', $dep) }}" wire:navigate
                                   class="rounded-full bg-pine text-cream px-4 min-h-[44px] inline-flex items-center text-sm font-semibold hover:bg-pine/90 transition-colors">Roster</a>
                            @endif
                        </div>

                        @if($trip->isTakenDown())
                            <x-taken-down-notice class="col-span-full" />
                        @endif
                    </li>
                @endforeach
            </ul>

            {{-- Copied from a schedule that is still up. A taken-down one must not come back as a new trip. --}}
            @php($source = $group->first(fn ($t) => ! $t->isTakenDown()))
            @if($source)
                <div class="px-5 py-3 border-t border-ink/8 bg-cream/30 rounded-b-2xl">
                    <a href="{{ route('host.trips.duplicate', $source) }}" wire:navigate
                       class="text-sm font-semibold text-moss hover:underline">＋ Add another schedule</a>
                </div>
            @endif
        </section>
    @empty
        @if(trim($search) !== '')
            {{-- Something was typed and nothing on this tab has it: said so, with the way back. --}}
            <div class="rounded-2xl border-2 border-dashed border-ink/15 px-6 py-12 text-center" dusk="no-match">
                <p class="font-semibold mb-1">No trip matches “{{ trim($search) }}”</p>
                <p class="text-ink/65 text-sm mb-5">{{ $filter === 'all' ? 'Search finds a trip by its title, the place it goes to or a stop on the way.' : 'Only the '.$filter.' trips were searched. Try All, or a different word.' }}</p>
                <button type="button" wire:click="clearSearch" dusk="clear-search" class="con-btn">Clear the search</button>
            </div>
        @else
            <div class="rounded-2xl border-2 border-dashed border-ink/15 px-6 py-12 text-center">
                <p class="font-semibold mb-1">Nothing {{ $filter === 'all' ? 'here' : $filter }} yet</p>
                <p class="text-ink/65 text-sm mb-5">Publish a trip and every date you add becomes its own schedule.</p>
                <a href="{{ route('host.trips.create') }}" wire:navigate
                   class="inline-flex items-center rounded-full bg-pine text-cream px-6 min-h-[48px] font-semibold hover:bg-pine/90 transition-colors">New trip</a>
            </div>
        @endif
    @endforelse
</div>
