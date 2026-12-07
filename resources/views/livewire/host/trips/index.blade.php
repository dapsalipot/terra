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
                <x-share-panel class="[&>button]:rounded-xl" scope="published" :url="route('trips.show', $publishedTrip)" :title="$publishedTrip->title" :qr="route('host.trips.qr', $publishedTrip)" :open="true" />
                <a href="{{ route('trips.show', $publishedTrip) }}" target="_blank" rel="noopener" class="con-btn">View trip page<span aria-hidden="true">↗</span><span class="sr-only"> (opens in a new tab)</span></a>
            </div>
        </div>
    @endif

    @if($onHold)
        <x-host.hold-banner :missing="$missingPayment" :published="$publishedCount" />
    @endif

    @if($placesInUse !== null)
        @php($free = \App\Support\HostPlaceLimit::FREE)
        {{-- About the account, not the trip: a phone showing one trip leaves it with the list, as it does the filters. --}}
        <div dusk="place-count" @class(['mb-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-2 rounded-2xl border border-ink/12 bg-surface px-4 py-3 sm:mb-6 sm:gap-y-3 sm:px-5 sm:py-4', 'max-lg:hidden' => $chosen])>
            <div>
                <p class="font-semibold">{{ $placesInUse > $free ? "{$placesInUse} places in use. Free includes {$free}." : "{$placesInUse} of {$free} places in use" }}</p>
                <p class="text-sm text-ink/65 max-sm:hidden">Premium lets you post trips to any number of places.</p>
            </div>
            <livewire:premium.go-button />
        </div>
    @endif

    {{-- They narrow the list of trips, so a phone showing one trip instead of the list has no use for them. --}}
    <div dusk="list-controls" @class(['mb-4 flex flex-wrap items-center justify-between gap-3 sm:mb-6', 'max-lg:hidden' => $chosen])>
        <x-filter-chips :options="['upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All']" :counts="$counts" :current="$filter" />
        <x-search-field placeholder="Search by trip, place or stop" dusk="search" />
    </div>

    @if($groups->isNotEmpty())
        {{--
            The trips down the left, the open one on the right. The list is one narrow column, so ten trips are as easy to scan as two,
            and a badge on a trip says where payments are waiting. The right side is one trip: who can see it, then each of its dates
            as a card of its own. On a phone it is two screens, the list and then the trip tapped, with a way back.
        --}}
        @php($group = $groups[$current])
        @php($first = $group->first())
        @php($state = $listing[$current])
        @php($source = $group->first(fn ($t) => ! $t->isTakenDown()))
        <div x-data="tripList" class="lg:grid lg:grid-cols-[18rem_minmax(0,1fr)] lg:items-start lg:gap-8 xl:grid-cols-[20rem_minmax(0,1fr)]">
            <nav aria-label="Your trips" @class(['max-lg:hidden' => $chosen, '-m-1 p-1 lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:overflow-y-auto'])>
                <ul class="space-y-1.5">
                    @foreach($groups as $key => $dates)
                        @php($lead = $dates->first())
                        @php($owed = $dates->sum(fn ($t) => $t->departure ? (int) ($toReview[$t->departure->id] ?? 0) : 0))
                        @php($next = $dates->map(fn ($t) => $t->departure?->starts_at)->filter(fn ($d) => $d?->isFuture())->sort()->first())
                        <li wire:key="rail-{{ $key }}">
                            {{-- A phone hides this list once a trip is open: resources/js/trip-list.js takes the focus along. --}}
                            <button type="button" id="rail-{{ $key }}" dusk="open-{{ $key }}" @if($key === $current) aria-current="true" @endif
                                    @click="pick('{{ $key }}', $el)"
                                    @class([
                                        'flex w-full items-center gap-3 rounded-2xl p-2.5 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60',
                                        'bg-canvas ring-1 ring-ink/15' => $key === $current,
                                        'hover:bg-ink/[.04]' => $key !== $current,
                                    ])>
                                <img src="{{ $lead->cover_url }}" alt="" loading="lazy" class="h-14 w-14 shrink-0 rounded-xl object-cover">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-semibold leading-snug">{{ $lead->title }}</span>
                                    <span class="block truncate text-sm text-ink/65">
                                        {{ $dates->count() }} {{ \Illuminate\Support\Str::plural('schedule', $dates->count()) }}@if($next) · next {{ $next->format('j M') }}@endif
                                    </span>
                                    @if($owed > 0)
                                        <x-badge tone="terra" dot class="mt-1">{{ $owed }} to review</x-badge>
                                    @endif
                                </span>
                                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/65 lg:hidden" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <section wire:key="offering-{{ $current }}" aria-labelledby="offering-title-{{ $current }}" @class(['min-w-0', 'max-lg:hidden' => ! $chosen])>
                <button type="button" dusk="all-trips" class="con-btn mb-3 lg:hidden" @click="leave('{{ $current }}')">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
                    All trips
                </button>

                <img src="{{ $first->cover_url }}" alt="" class="h-24 w-full rounded-2xl object-cover sm:h-36">

                <header class="mt-3 flex flex-wrap items-end gap-x-6 gap-y-3 border-b border-ink/10 pb-4 sm:mt-4 sm:gap-y-4 sm:pb-5">
                    <div class="min-w-0 flex-1 basis-56">
                        <h2 id="offering-title-{{ $current }}" tabindex="-1" class="text-2xl font-semibold leading-tight tracking-tight focus:outline-none">{{ $first->title }}</h2>
                        {{-- The place and the counts share a line on a phone, where a line each costs the height of the page. --}}
                        <div class="mt-1.5 max-sm:flex max-sm:items-center max-sm:gap-1.5">
                            <p class="flex min-w-0 items-center gap-1.5 text-sm text-ink/65">
                                <x-icon.pin class="h-4 w-4 shrink-0 text-moss" />
                                <span class="truncate">{{ $first->destinations->map(fn ($d) => $d->place?->name)->filter()->join(' · ') ?: $first->place?->name }}</span>
                            </p>
                            <span class="shrink-0 text-sm text-ink/65 sm:hidden" aria-hidden="true">·</span>
                            <p class="text-sm text-ink/65 max-sm:shrink-0 max-sm:whitespace-nowrap sm:mt-0.5">
                                {{ $group->count() }} {{ \Illuminate\Support\Str::plural('schedule', $group->count()) }}
                                @if($first->reviews_count) · {{ $first->reviews_count }} {{ \Illuminate\Support\Str::plural('review', $first->reviews_count) }} @endif
                            </p>
                        </div>
                    </div>
                    @if($reach[$current] && $state)
                        <x-host.listing-button :group-key="$current" :state="$state" :reach="$reach[$current]" />
                    @endif
                </header>

                <ul class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(min(19rem,100%),1fr))] gap-3 sm:mt-5 sm:gap-4">
                    @foreach($group as $trip)
                        <x-host.date-card wire:key="date-{{ $trip->id }}" :trip="$trip"
                                          :standing="$trip->departure ? ($standing[$trip->departure->id] ?? null) : null"
                                          :waiting="$trip->departure ? (int) ($toReview[$trip->departure->id] ?? 0) : 0"
                                          :currency="$currency" :mixed="$state['mixed'] ?? false" :on-hold="$onHold" />
                    @endforeach

                    {{-- Copied from a schedule that is still up. A taken-down one must not come back as a new trip. --}}
                    @if($source)
                        <li>
                            <a href="{{ route('host.trips.duplicate', $source) }}" wire:navigate dusk="add-schedule-{{ $current }}"
                               class="flex h-full min-h-[3.5rem] flex-row items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-ink/15 px-4 py-2 text-center sm:min-h-[10rem] sm:flex-col text-sm font-semibold text-moss transition-colors hover:border-moss/50 hover:bg-moss/[.04] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                                <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                Add another schedule
                            </a>
                        </li>
                    @endif
                </ul>
            </section>
        </div>
    @else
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
    @endif
</div>
