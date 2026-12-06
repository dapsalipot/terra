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
        @php($state = $listing[$groupKey])
        {{-- A menu or panel opens out of this card (a schedule's, or the offering's who-can-see-it), so while one is open the card stops
             clipping and rises above the cards after it (each is its own stacking context, and a later one would paint over the
             panel). The header and footer round their own corners so the card looks the same either way. --}}
        <section wire:key="offering-{{ $groupKey }}"
                 class="card relative overflow-hidden has-[[aria-expanded=true]]:overflow-visible has-[[aria-expanded=true]]:z-20 mb-4">
            {{--
                The offering, and only what is true of all its dates: which trip it is, where it goes, how many dates it has and who
                can find it. Everything about one date (when, how full, what it has brought in, what to do about it) is in its own row
                below, so a host reads the card top to bottom as "this trip, then each of its dates".
            --}}
            <header class="flex flex-wrap items-start gap-x-4 gap-y-3 px-5 py-4 border-b border-ink/8 bg-cream/50 rounded-t-2xl">
                <img src="{{ $first->cover_url }}" alt="" loading="lazy"
                     class="w-20 h-14 sm:w-32 sm:h-20 rounded-xl object-cover shrink-0 shadow-sm">
                <div class="min-w-0 flex-1 basis-40">
                    <h2 class="tracking-tight font-semibold text-xl sm:text-2xl leading-tight">{{ $first->title }}</h2>
                    <p class="flex items-center gap-1.5 text-sm text-ink/65 mt-1 min-w-0">
                        <x-icon.pin class="w-4 h-4 shrink-0 text-moss" />
                        <span class="truncate">{{ $first->destinations->map(fn ($d) => $d->place?->name)->filter()->join(' · ') ?: $first->place?->name }}</span>
                    </p>
                    <p class="text-sm text-ink/65 mt-0.5">
                        {{ $group->count() }} {{ \Illuminate\Support\Str::plural('schedule', $group->count()) }}
                        @if($first->reviews_count) · {{ $first->reviews_count }} {{ \Illuminate\Support\Str::plural('review', $first->reviews_count) }} @endif
                    </p>
                </div>

                {{--
                    Who can find the offering, said first and changed from the same place.

                    It used to be a blank menu that went back to its prompt after Apply, so nothing on the card said how the trip was
                    listed now. The button states it ("Everyone", "Link only", "Followers first until 5 Dec"); pressing it opens the
                    choices, and Apply sends the one picked.

                    A pick is held, never sent: on Windows and Linux every arrow key on a radio group changes the pick, and a control
                    that saved on change would re-list a trip on a stray keystroke. Apply is off until there is a pick, sends it and
                    clears it, closes the panel and puts focus back on the button, because the button that was just pressed has gone.

                    Followers first comes in three lengths, so it is one choice with a window picked under it. The panel is in the page
                    while closed, hidden, so it is not drawn again each time it opens. An offering with no schedule still up has none:
                    nobody can see a taken-down trip, however it is listed.
                --}}
                @if($reach[$groupKey] && $state)
                    @php($panel = 'listing-'.$groupKey)
                    <div x-data="{ open: false, choice: '' }" wire:key="listing-{{ $groupKey }}"
                         @click.outside="open = false"
                         @focusin.window="if (open && ! $el.contains($event.target)) open = false"
                         @keydown.escape.window="if (open) { open = false; choice = ''; $refs.trigger.focus() }"
                         class="relative w-full sm:w-auto">
                        <button type="button" x-ref="trigger" @click="open = ! open" dusk="visibility-state-{{ $groupKey }}"
                                aria-haspopup="true" aria-expanded="false" :aria-expanded="open" aria-controls="{{ $panel }}"
                                @class([
                                    'flex w-full sm:w-auto items-center gap-2.5 rounded-full border px-4 min-h-[44px] text-sm text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60',
                                    'border-ink/15 bg-surface hover:border-moss' => $state['kind'] === 'public',
                                    'border-amber/40 bg-amber/10 hover:border-amber' => $state['kind'] !== 'public',
                                ])>
                            <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-moss" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                @if($state['kind'] === \App\Support\Visibility::LINK)
                                    <path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>
                                @elseif($state['kind'] === \App\Support\Visibility::FOLLOWERS)
                                    <path d="M12 6.5a3 3 0 1 1 0 6 3 3 0 0 1 0-6zM6.5 19c0-2.8 2.4-4.5 5.5-4.5s5.5 1.7 5.5 4.5"/>
                                @else
                                    <circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.4 2.4 3.4 5.2 3.4 8.5S14.4 18.1 12 20.5C9.6 18.1 8.6 15.3 8.6 12S9.6 5.9 12 3.5z"/>
                                @endif
                            </svg>
                            <span class="min-w-0 flex-1">
                                <span class="text-ink/65">Who can see it</span>
                                <span class="ml-1 font-semibold">{{ $state['label'] }}</span>
                            </span>
                            <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/65 transition-transform" :class="open && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                        </button>

                        <div x-show="open" x-cloak id="{{ $panel }}" role="group" aria-label="Who can see {{ $reach[$groupKey] }}"
                             class="absolute right-0 top-full z-30 mt-2 w-full sm:w-[24rem] max-w-[calc(100vw-2.5rem)] rounded-2xl border border-ink/10 bg-surface p-4 shadow-[0_24px_60px_-20px_rgba(31,28,21,.45)]">
                            <fieldset dusk="visibility-{{ $groupKey }}" aria-label="Who can see it, for {{ $reach[$groupKey] }}">
                                <legend class="text-sm font-semibold">Who can see it</legend>
                                <p class="mt-0.5 mb-3 text-sm text-ink/65">Applies to {{ $reach[$groupKey] }}.</p>

                                @php($row = 'flex cursor-pointer items-start gap-3 rounded-xl border border-ink/12 px-3.5 py-3 has-[:checked]:border-moss has-[:checked]:bg-moss/[.07] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-moss/60 hover:border-ink/25')
                                <div class="space-y-2">
                                    <label class="{{ $row }}">
                                        <input type="radio" name="listing-{{ $groupKey }}" value="{{ \App\Support\Visibility::PUBLIC }}" x-model="choice" class="mt-1 h-4 w-4 shrink-0 accent-moss focus:outline-none">
                                        <span class="min-w-0">
                                            <span class="block text-sm font-semibold">{{ \App\Support\Visibility::CATALOG[\App\Support\Visibility::PUBLIC] }}@if($state['current'] === \App\Support\Visibility::PUBLIC) <span class="ml-1 font-normal text-ink/65">· now</span>@endif</span>
                                            <span class="block text-sm text-ink/65">Shown in discovery to anyone.</span>
                                        </span>
                                    </label>

                                    <div class="{{ $row }} !cursor-default flex-col !gap-2 has-[:checked]:border-moss">
                                        <span class="min-w-0">
                                            <span class="block text-sm font-semibold">{{ \App\Support\Visibility::CATALOG[\App\Support\Visibility::FOLLOWERS] }}@if($state['kind'] === \App\Support\Visibility::FOLLOWERS) <span class="ml-1 font-normal text-ink/65">· now</span>@endif</span>
                                            <span class="block text-sm text-ink/65">Your followers see it first, then everyone. Pick how long.</span>
                                        </span>
                                        <span class="flex flex-wrap gap-2">
                                            @foreach(\App\Support\Visibility::WINDOWS as $window => [, $windowLabel])
                                                <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 rounded-full border border-ink/15 bg-surface px-3.5 text-sm font-semibold has-[:checked]:border-moss has-[:checked]:bg-moss/[.12] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-moss/60 hover:border-ink/30">
                                                    <input type="radio" name="listing-{{ $groupKey }}" value="{{ \App\Support\Visibility::FOLLOWERS }}:{{ $window }}" x-model="choice" class="h-4 w-4 shrink-0 accent-moss focus:outline-none">
                                                    {{ $windowLabel }}
                                                </label>
                                            @endforeach
                                        </span>
                                    </div>

                                    <label class="{{ $row }}">
                                        <input type="radio" name="listing-{{ $groupKey }}" value="{{ \App\Support\Visibility::LINK }}" x-model="choice" class="mt-1 h-4 w-4 shrink-0 accent-moss focus:outline-none">
                                        <span class="min-w-0">
                                            <span class="block text-sm font-semibold">{{ \App\Support\Visibility::CATALOG[\App\Support\Visibility::LINK] }}@if($state['current'] === \App\Support\Visibility::LINK) <span class="ml-1 font-normal text-ink/65">· now</span>@endif</span>
                                            <span class="block text-sm text-ink/65">Left out of discovery. Anyone with the link can still open it.</span>
                                        </span>
                                    </label>
                                </div>
                            </fieldset>

                            <div class="mt-4 flex items-center justify-end gap-2">
                                <button type="button" @click="open = false; choice = ''; $refs.trigger.focus()" class="con-btn">Cancel</button>
                                <button type="button" dusk="visibility-apply-{{ $groupKey }}"
                                        aria-label="Apply to {{ $reach[$groupKey] }}"
                                        :disabled="choice === ''"
                                        @click="$wire.setVisibility('{{ $groupKey }}', choice); choice = ''; open = false; $refs.trigger.focus()"
                                        class="con-btn con-btn-primary disabled:opacity-40 disabled:cursor-not-allowed">
                                    Apply
                                </button>
                            </div>
                        </div>
                    </div>
                @endif
            </header>

            <ul class="divide-y divide-ink/8 xl:grid xl:grid-cols-[minmax(15rem,1.5fr)_minmax(8rem,.8fr)_minmax(12rem,1.1fr)_auto] xl:gap-x-6">
                @foreach($group as $trip)
                    @php($dep = $trip->departure)
                    @php($held = (int) ($dep->seats_held ?? 0))
                    @php($capacity = (int) ($dep->capacity ?? 0))
                    @php($full = $capacity > 0 && $held >= $capacity)
                    @php($money = $dep ? ($standing[$dep->id] ?? null) : null)
                    @php($waiting = $dep ? (int) ($toReview[$dep->id] ?? 0) : 0)
                    @php($past = $dep?->starts_at?->isPast())
                    {{--
                        One date, read left to right: when it is, how full, what it has brought in, what to do about it. The values say
                        what they are ("1 of 10 booked", "PHP 0 of 4,500 collected"), so there are no column headings to look up.

                        The list owns the columns at xl and each row borrows them (subgrid), because rows do not all offer the same
                        actions, and a row sizing its own columns would push its numbers out of line. The four want about 900px beside
                        the console's sidebar, so they start at xl. From lg a row is a line of three facts over its buttons; below that
                        the facts stack, which is how a phone reads it.
                    --}}
                    <li class="grid gap-x-6 gap-y-4 px-5 py-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1.2fr)] lg:items-start xl:col-span-4 xl:grid-cols-subgrid xl:items-center">
                        <div class="flex min-w-0 items-center gap-3.5">
                            <span @class(['grid h-14 w-14 shrink-0 place-content-center rounded-xl bg-surface text-center leading-none ring-1 ring-ink/10', 'opacity-70' => $past || $dep?->isCancelled()]) aria-hidden="true">
                                @if($dep?->starts_at)
                                    <span class="text-[11px] font-semibold uppercase tracking-wide {{ $past || $dep->isCancelled() ? 'text-ink/65' : 'text-terra-deep' }}">{{ $dep->starts_at->format('M') }}</span>
                                    <span class="mt-1 text-xl font-semibold tabular-nums">{{ $dep->starts_at->format('j') }}</span>
                                @else
                                    <span class="text-xl font-semibold text-ink/65">–</span>
                                @endif
                            </span>
                            <div class="min-w-0">
                                <p class="font-semibold">
                                    {{ $dep?->starts_at?->format('D j M Y') ?? 'No date' }}
                                    @if($dep?->ends_at) <span class="whitespace-nowrap font-normal text-ink/65">→ {{ $dep->ends_at->format('j M') }}</span>@endif
                                </p>
                                {{-- A called-off date neither ran nor is coming, so it says that instead of counting down. --}}
                                @if($dep?->isCancelled())
                                    <x-badge tone="terra" class="mt-1">Cancelled</x-badge>
                                @elseif($dep)
                                    <p class="text-sm mt-0.5 {{ $past ? 'text-ink/65' : 'text-pine font-semibold' }}">
                                        {{ $past ? 'Ran' : $dep->starts_at->diffForHumans() }}
                                    </p>
                                @endif
                                {{-- Only a date listed differently from the rest says so itself; the offering's button says it for all the others. --}}
                                @if($state['mixed'] ?? false)
                                    <x-visibility-chip :trip="$trip" dusk="chip-{{ $trip->id }}" class="mt-1.5" />
                                @endif
                                {{-- Published but not shown: the host's payment details are missing. The banner above says what to add. --}}
                                @if($onHold && $trip->status === 'published')
                                    <x-badge tone="terra" dot class="mt-1.5" dusk="hold-chip-{{ $trip->id }}">Not live yet</x-badge>
                                @endif
                            </div>
                        </div>

                        @if($dep)
                            <div class="min-w-0">
                                <p class="tabular-nums">
                                    <span class="font-semibold">{{ $held }}</span> <span class="text-ink/65">of {{ $capacity }} booked</span>
                                    @if($full)
                                        <span class="ml-1 rounded-full bg-terra/12 text-terra-deep px-2 py-0.5 text-[11px] font-bold align-middle">Full</span>
                                    @endif
                                </p>
                                {{-- A bar, because "8 of 12" and "2 of 12" read the same at a glance in a column of numbers but are completely different situations. --}}
                                <div class="h-1.5 rounded-full bg-ink/[.08] mt-1.5 overflow-hidden" role="presentation">
                                    <div class="h-full rounded-full {{ $full ? 'bg-terra' : 'bg-moss' }}"
                                         style="width: {{ $capacity > 0 ? min(100, round($held / $capacity * 100)) : 0 }}%"></div>
                                </div>
                            </div>
                        @else
                            <div></div>
                        @endif

                        <div class="min-w-0 text-sm tabular-nums">
                            @if($money && $money['booked'] > 0)
                                <p><span class="font-semibold">{{ $currency }} {{ number_format($money['collected']) }}</span> <span class="text-ink/65">of {{ number_format($money['booked']) }} collected</span></p>
                            @else
                                <p class="text-ink/65">Nothing to collect yet</p>
                            @endif
                            <p class="text-ink/65">{{ $currency }} {{ number_format((float) $trip->price) }} per person</p>
                            {{-- Straight to this trip's proofs that are waiting: the one thing on this row that is somebody's turn to act. --}}
                            @if($waiting > 0)
                                <a href="{{ route('host.payments', ['tab' => 'payments', 'show' => 'pending', 'q' => $trip->title]) }}" wire:navigate dusk="review-{{ $trip->id }}"
                                   class="-mb-2 mt-0.5 inline-flex min-h-[44px] items-center gap-2 font-semibold text-terra-deep underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60 rounded-md">
                                    <span class="h-2 w-2 rounded-full bg-terra" aria-hidden="true"></span>
                                    {{ $waiting }} {{ \Illuminate\Support\Str::plural('payment', $waiting) }} to review
                                </a>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2 lg:col-span-3 xl:col-span-1 xl:justify-end">
                            @if($dep)
                                <a href="{{ route('host.roster', $dep) }}" wire:navigate dusk="roster-{{ $trip->id }}"
                                   class="con-btn con-btn-primary">Roster</a>
                            @endif
                            <a href="{{ route('host.trips.edit', $trip) }}" wire:navigate dusk="edit-{{ $trip->id }}" class="con-btn">
                                <svg viewBox="0 0 24 24" class="w-3.5 h-3.5 text-moss" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/></svg>
                                Edit
                            </a>
                            <x-host.date-menu :trip="$trip" :when="$dep?->starts_at?->format('j M Y') ?? 'no date'" />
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
                <div class="px-5 py-1 border-t border-ink/8 bg-cream/30 rounded-b-2xl">
                    <a href="{{ route('host.trips.duplicate', $source) }}" wire:navigate dusk="add-schedule-{{ $groupKey }}"
                       class="inline-flex min-h-[44px] items-center gap-2 text-sm font-semibold text-moss hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60 rounded-md">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        Add another schedule
                    </a>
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
