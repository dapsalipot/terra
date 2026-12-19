<div class="max-w-6xl mx-auto px-6 py-10">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="max-w-2xl">
            <h1 class="tracking-tight font-semibold text-4xl">Explore trips</h1>
            <p class="text-ink/70 mt-2">Group departures led by hosts who know the route. Filter to your pace and pick a date.</p>
        </div>
        <a href="{{ route('trips.map') }}" wire:navigate class="con-btn" dusk="explore-map">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5 4.5 7v12L9 17l6 2 4.5-2V5L15 7zM9 5v12M15 7v12"/></svg>
            Trip map
        </a>
    </div>

    {{-- Stays under the nav only on a screen at least 700px tall. On a shorter one, a phone held sideways included,
         it would leave too little room for the results, so it scrolls away with the page. --}}
    <div class="[@media(min-height:700px)]:sticky top-[68px] z-10 -mx-6 px-6 py-4 mt-6 bg-canvas/85 backdrop-blur border-b border-ink/5">
        <div class="flex flex-wrap gap-3 items-center">
            <div class="relative flex-1 min-w-[220px]">
                <svg viewBox="0 0 24 24" class="w-5 h-5 text-ink/45 absolute left-4 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="11" cy="11" r="6.6"/><path d="M15.8 15.8l4.7 4.7"/></svg>
                <input wire:model.live.debounce.300ms="search" placeholder="Search destinations"
                       class="w-full rounded-full border border-ink/12 bg-surface pl-11 pr-5 py-3 focus:border-moss focus:ring-moss">
            </div>
            {{-- On a phone the selects sit two to a row, so all four are on show, with less padding so each one's
                 "all" label still fits at 320px. Province leads, so arriving from the map shows which one is picked.
                 From sm up the grid dissolves and they wrap beside the search. --}}
            <div class="grid w-full grid-cols-2 gap-2 sm:contents">
                <select wire:model.live="province" aria-label="Filter by province" class="w-full sm:w-auto rounded-full border border-ink/12 bg-surface pl-3 pr-8 sm:pl-4 sm:pr-10 py-3 text-sm focus:border-moss focus:ring-moss">
                    <option value="">All provinces</option>
                    {{-- Keyed because this list changes: a picked province with no trips leaves it once another is picked,
                         and without keys the browser then showed the one after the choice as picked. --}}
                    @foreach($provinces as $key => $name)<option wire:key="province-{{ $key }}" value="{{ $key }}">{{ $name }}</option>@endforeach
                </select>
                <select wire:model.live="category" aria-label="Filter by trip type" class="w-full sm:w-auto rounded-full border border-ink/12 bg-surface pl-3 pr-8 sm:pl-4 sm:pr-10 py-3 text-sm capitalize focus:border-moss focus:ring-moss">
                    <option value="">All trip types</option>
                    @foreach($categories as $cat)<option value="{{ $cat }}" class="capitalize">{{ ucfirst($cat) }}</option>@endforeach
                </select>
                <select wire:model.live="country" aria-label="Filter by country" class="w-full sm:w-auto rounded-full border border-ink/12 bg-surface pl-3 pr-8 sm:pl-4 sm:pr-10 py-3 text-sm focus:border-moss focus:ring-moss">
                    <option value="">All countries</option>
                    @foreach($countries as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                </select>
                <select wire:model.live="difficulty" aria-label="Filter by difficulty" class="w-full sm:w-auto rounded-full border border-ink/12 bg-surface pl-3 pr-8 sm:pl-4 sm:pr-10 py-3 text-sm focus:border-moss focus:ring-moss">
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
            {{-- Little air above on a phone, so the message shows under the filter bar without scrolling, even on a
                 320x640 screen with a province name that takes two lines. --}}
            <div class="col-span-full text-center pt-2 pb-6 sm:py-16">
                @if($invite)
                    @php($inviteViewer = auth()->user())
                    <img src="{{ asset('apple-touch-icon.png') }}" alt="" width="56" height="56" class="mx-auto rounded-2xl">
                    @php($where = $provinceName ? ' in '.$provinceName : ' here')
                    <p class="mt-4 text-balance text-2xl font-semibold tracking-tight">{{ $hostedBefore ? 'Host the next trip'.$where : ($provinceName ? 'Be the first to host'.$where : 'Be the first to host a trip here') }}</p>
                    <p class="mx-auto mt-2 max-w-sm text-ink/65">New trips show up here as hosts post them. Listing {{ \App\Support\HostPlaceLimit::free() }} places is free.</p>
                    <div class="mt-6 flex flex-wrap justify-center gap-3">
                        @if(! $inviteViewer || $inviteViewer->role === 'host')
                            <a href="{{ $inviteViewer ? route('host.trips.create') : route('register', ['role' => 'host']) }}" class="inline-flex min-h-[48px] items-center rounded-full bg-terra px-6 font-semibold text-cream transition hover:bg-terra-deep">{{ $inviteViewer ? 'Post a trip' : 'Host a trip' }}</a>
                        @endif
                        @if(! $inviteViewer || $inviteViewer->role === 'joiner')
                            <a href="{{ $inviteViewer ? route('my.map') : route('register') }}" class="inline-flex min-h-[48px] items-center rounded-full border border-ink/20 px-6 font-semibold transition hover:border-ink/40">{{ $inviteViewer ? 'Open your map' : 'Create your free account' }}</a>
                        @endif
                    </div>
                    @unless($nothingListed)
                        <a href="{{ route('trips.index') }}" wire:navigate class="mt-4 inline-flex min-h-[44px] items-center text-sm font-semibold underline underline-offset-4">See all trips</a>
                    @endunless
                @else
                <p class="tracking-tight text-xl text-ink/70">No trips match{{ $provinceName ? ' in '.$provinceName : '' }} yet.</p>
                @if($provinceName)
                    <a href="{{ route('trips.index') }}" wire:navigate
                       class="mt-5 inline-flex items-center rounded-full bg-pine text-cream px-6 min-h-[48px] font-semibold hover:bg-pine/90 transition-colors shadow-sm">See all trips</a>
                @else
                    <p class="text-ink/65 mt-1">Try widening your filters.</p>
                @endif
                @endif
                @if($provinceName)
                    <div class="mt-4 flex justify-center"><livewire:save-wish :province="$province" label="Tell me about trips here" :key="'wish-province-'.$province" /></div>
                @elseif($wishPlace)
                    <div class="mt-4 flex justify-center"><livewire:save-wish :place-id="$wishPlace->id" :label="'Tell me about '.$wishPlace->name" :key="'wish-place-'.$wishPlace->id" /></div>
                @endif
            </div>
        @endforelse

        @if($trips->hasPages())
            <div class="mt-8">{{ $trips->links() }}</div>
        @endif
    </div>
</div>
