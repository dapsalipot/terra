<div class="max-w-6xl mx-auto px-6 py-10">
    <div class="max-w-2xl">
        <h1 class="tracking-tight font-semibold text-4xl">Explore trips</h1>
        <p class="text-ink/70 mt-2">Group departures led by hosts who know the route. Filter to your pace and pick a date.</p>
    </div>

    <div class="sticky top-[68px] z-10 -mx-6 px-6 py-4 mt-6 bg-canvas/85 backdrop-blur border-b border-ink/5">
        <div class="flex flex-wrap gap-3 items-center">
            <div class="relative flex-1 min-w-[220px]">
                <svg viewBox="0 0 24 24" class="w-5 h-5 text-ink/45 absolute left-4 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="11" cy="11" r="6.6"/><path d="M15.8 15.8l4.7 4.7"/></svg>
                <input wire:model.live.debounce.300ms="search" placeholder="Search destinations"
                       class="w-full rounded-full border border-ink/12 bg-surface pl-11 pr-5 py-3 focus:border-moss focus:ring-moss">
            </div>
            {{-- On a phone the selects share one row that scrolls sideways, so another filter never makes this sticky bar
                 taller. Province leads, so arriving from the map shows which one is picked. A focused select is brought
                 wholly into view, as the browser leaves a part-visible one where it is. From sm up the row dissolves
                 and the selects wrap beside the search. --}}
            <div x-data x-on:focusin="$event.target.scrollIntoView({ block: 'nearest', inline: 'nearest' })"
                 class="no-scrollbar -mx-6 -my-1 flex grow basis-full gap-3 overflow-x-auto scroll-px-6 px-6 py-1 sm:contents">
                <select wire:model.live="province" aria-label="Filter by province" class="shrink-0 rounded-full border border-ink/12 bg-surface pl-4 pr-10 py-3 text-sm focus:border-moss focus:ring-moss">
                    <option value="">All provinces</option>
                    {{-- Keyed because this list changes: a picked province with no trips leaves it once another is picked,
                         and without keys the browser then showed the one after the choice as picked. --}}
                    @foreach($provinces as $key => $name)<option wire:key="province-{{ $key }}" value="{{ $key }}">{{ $name }}</option>@endforeach
                </select>
                <select wire:model.live="category" aria-label="Filter by trip type" class="shrink-0 rounded-full border border-ink/12 bg-surface pl-4 pr-10 py-3 text-sm capitalize focus:border-moss focus:ring-moss">
                    <option value="">All trip types</option>
                    @foreach($categories as $cat)<option value="{{ $cat }}" class="capitalize">{{ ucfirst($cat) }}</option>@endforeach
                </select>
                <select wire:model.live="country" aria-label="Filter by country" class="shrink-0 rounded-full border border-ink/12 bg-surface pl-4 pr-10 py-3 text-sm focus:border-moss focus:ring-moss">
                    <option value="">All countries</option>
                    @foreach($countries as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                </select>
                <select wire:model.live="difficulty" aria-label="Filter by difficulty" class="shrink-0 rounded-full border border-ink/12 bg-surface pl-4 pr-10 py-3 text-sm focus:border-moss focus:ring-moss">
                    <option value="">Any difficulty</option>
                    <option value="easy">Easy</option>
                    <option value="challenging">Challenging</option>
                    <option value="hard">Hard</option>
                </select>
            </div>
        </div>
    </div>

    <p class="text-sm text-ink/65 mt-6 mb-4">
        <span wire:loading.remove wire:target="search,category,country,province,difficulty">{{ $trips->total() }} {{ Str::plural('trip', $trips->total()) }}</span>
        <span wire:loading wire:target="search,category,country,province,difficulty" class="inline-flex items-center gap-2 text-ink/65">
            <svg viewBox="0 0 24 24" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9" stroke-linecap="round"/></svg>
            Updating results…
        </span>
    </p>

    <div class="grid sm:grid-cols-2 gap-8 transition-opacity" wire:loading.class="opacity-40" wire:target="search,category,country,province,difficulty">
        @forelse($trips as $trip)
            {{-- Each card lifts in a beat after the one before, so a new result set arrives rather than snaps in. --}}
            <div class="stagger-in" style="--i:{{ min($loop->index, 8) }}"><x-trip-card :$trip /></div>
        @empty
            {{-- Less air on a phone, so the message and the way back show under the filter bar without scrolling. --}}
            <div class="col-span-full text-center py-6 sm:py-16">
                <p class="tracking-tight text-xl text-ink/70">No trips match{{ $provinceName ? ' in '.$provinceName : '' }} yet.</p>
                @if($provinceName)
                    <a href="{{ route('trips.index') }}" wire:navigate
                       class="mt-5 inline-flex items-center rounded-full bg-pine text-cream px-6 min-h-[48px] font-semibold hover:bg-pine/90 transition-colors shadow-sm">See all trips</a>
                @else
                    <p class="text-ink/65 mt-1">Try widening your filters.</p>
                @endif
            </div>
        @endforelse

        @if($trips->hasPages())
            <div class="mt-8">{{ $trips->links() }}</div>
        @endif
    </div>
</div>
