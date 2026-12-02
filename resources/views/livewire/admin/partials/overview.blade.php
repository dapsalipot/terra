{{-- The top of the console: how big the platform is, what is waiting on staff, and what just happened. Every number opens
     the list it counts. --}}
@php
    $to = fn (string $tab, ?string $filter = null) => route('admin.dashboard', array_filter(['tab' => $tab, 'filter' => $filter]));
    $week = fn (int $n) => $n > 0 ? '+'.number_format($n).' this week' : 'None new this week';

    // [what it is, how many, where it opens, what the dot says]: only what there is something of.
    $items = array_filter([
        ['Premium requests waiting', $desk['premium'], $to('premium', 'waiting'), 'bg-amber'],
        ['Hosts suspended', $desk['suspended'], $to('hosts', 'suspended'), 'bg-terra'],
        ['Trips taken out of discovery', $desk['down'], $to('trips', 'down'), 'bg-terra'],
        ['Reviews hidden', $desk['hidden'], $to('reviews', 'hidden'), 'bg-amber'],
        ['Places added by hosts', $desk['places'], $to('places'), 'bg-moss'],
    ], fn ($item) => $item[1] > 0);
@endphp

<x-admin.head title="Overview" home>How joinr.ph is doing, and what is waiting on you.</x-admin.head>

<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <x-admin.stat label="Trips live" :value="$counts['trips']" :note="$week($counts['tripsNew'])" :href="$to('trips', 'live')" />
    <x-admin.stat label="Hosts" :value="$counts['hosts']" :note="$week($counts['hostsNew'])" :href="$to('hosts')" />
    <x-admin.stat label="Joiners" :value="$counts['joiners']" :note="$week($counts['joinersNew'])" />
    <x-admin.stat label="Bookings" :value="$counts['bookings']" :note="$week($counts['bookingsNew'])" />
</div>

<section class="glass-card mt-6 overflow-hidden" aria-labelledby="desk-title">
    <header class="border-b border-ink/8 px-5 py-4">
        <h2 id="desk-title" class="text-base font-semibold">On your desk</h2>
        <p class="mt-0.5 text-sm text-ink/65">What is waiting for a decision, and what is set aside. Merging or deleting a place cannot be undone; everything else can.</p>
    </header>

    @if($items)
        <ul class="divide-y divide-ink/8">
            @foreach($items as [$what, $n, $link, $dot])
                <li>
                    <a href="{{ $link }}" wire:navigate class="group flex min-h-[56px] items-center gap-3 px-5 py-3 transition-colors hover:bg-ink/[.03] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60">
                        <span class="h-2 w-2 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
                        <span class="flex-1 font-semibold">{{ $what }}</span>
                        <span class="text-lg font-semibold tabular-nums">{{ number_format($n) }}</span>
                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/65 transition-transform group-hover:translate-x-0.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                    </a>
                </li>
            @endforeach
        </ul>
    @else
        <x-admin.empty title="All clear" icon="m5 12.5 4.5 4.5L19 7.5">Nothing is waiting, and nothing is set aside.</x-admin.empty>
    @endif
</section>

<div class="mt-6 grid gap-4 lg:grid-cols-3">
    <section class="glass-card overflow-hidden" aria-labelledby="latest-trips">
        <header class="flex items-center justify-between gap-3 border-b border-ink/8 px-5 py-3">
            <h2 id="latest-trips" class="text-base font-semibold">Newest trips</h2>
            <a href="{{ $to('trips') }}" wire:navigate class="inline-flex min-h-[44px] items-center text-sm font-semibold text-pine underline-offset-4 hover:underline">See all</a>
        </header>
        <ul class="divide-y divide-ink/8">
            @forelse($latestTrips as $t)
                <li>
                    <a href="{{ route('trips.show', $t) }}" class="block px-5 py-3 transition-colors hover:bg-ink/[.03] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60">
                        <span class="block truncate font-semibold">{{ $t->title }}</span>
                        <span class="block truncate text-sm text-ink/65">{{ $t->host?->name }} · {{ $t->created_at->timezone('Asia/Manila')->format('j M') }}</span>
                    </a>
                </li>
            @empty
                <li class="px-5 py-8 text-center text-sm text-ink/65">No trips yet.</li>
            @endforelse
        </ul>
    </section>

    <section class="glass-card overflow-hidden" aria-labelledby="latest-hosts">
        <header class="flex items-center justify-between gap-3 border-b border-ink/8 px-5 py-3">
            <h2 id="latest-hosts" class="text-base font-semibold">Newest hosts</h2>
            <a href="{{ $to('hosts') }}" wire:navigate class="inline-flex min-h-[44px] items-center text-sm font-semibold text-pine underline-offset-4 hover:underline">See all</a>
        </header>
        <ul class="divide-y divide-ink/8">
            @forelse($latestHosts as $h)
                <li>
                    <a href="{{ route('admin.dashboard', ['tab' => 'hosts', 'q' => $h->email]) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 transition-colors hover:bg-ink/[.03] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60">
                        <x-admin.avatar :user="$h" size="sm" />
                        <span class="min-w-0">
                            <span class="block truncate font-semibold">{{ $h->name }}</span>
                            <span class="block truncate text-sm text-ink/65">Joined {{ $h->created_at->timezone('Asia/Manila')->format('j M') }}</span>
                        </span>
                    </a>
                </li>
            @empty
                <li class="px-5 py-8 text-center text-sm text-ink/65">No hosts yet.</li>
            @endforelse
        </ul>
    </section>

    <section class="glass-card overflow-hidden" aria-labelledby="latest-reviews">
        <header class="flex items-center justify-between gap-3 border-b border-ink/8 px-5 py-3">
            <h2 id="latest-reviews" class="text-base font-semibold">Latest reviews</h2>
            <a href="{{ $to('reviews') }}" wire:navigate class="inline-flex min-h-[44px] items-center text-sm font-semibold text-pine underline-offset-4 hover:underline">See all</a>
        </header>
        <ul class="divide-y divide-ink/8">
            @forelse($latestReviews as $rev)
                <li>
                    <a href="{{ $to('reviews') }}" wire:navigate class="block px-5 py-3 transition-colors hover:bg-ink/[.03] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60">
                        <span class="block truncate font-semibold">{{ $rev->rating }}★ {{ \Illuminate\Support\Str::limit($rev->body ?: 'Rating only', 60) }}</span>
                        <span class="block truncate text-sm text-ink/65">{{ $rev->joiner?->name ?? 'Unknown' }} · {{ $rev->created_at?->timezone('Asia/Manila')->format('j M') }}</span>
                    </a>
                </li>
            @empty
                <li class="px-5 py-8 text-center text-sm text-ink/65">No reviews yet.</li>
            @endforelse
        </ul>
    </section>
</div>
