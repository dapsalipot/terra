{{-- The top of the console: how big the platform is, what is waiting on staff, and what just happened. Every number opens
     the list it counts. A part of the page is a card with its own name, and a list in one is rows divided by lines. --}}
@php
    $to = fn (string $tab, ?string $filter = null) => route('admin.dashboard', array_filter(['tab' => $tab, 'filter' => $filter]));
    $week = fn (int $n) => $n > 0 ? '+'.number_format($n).' this week' : 'None new this week';
    $fmt = fn ($n) => \App\Services\FinanceReport::CURRENCY.' '.number_format($n);

    // [what it is, how many, where it opens, what the dot says]: only what there is something of.
    $items = array_filter([
        ['Premium requests waiting', $desk['premium'], $to('premium', 'waiting'), 'bg-amber'],
        ['Hosts suspended', $desk['suspended'], $to('hosts', 'suspended'), 'bg-terra'],
        ['Trips taken out of discovery', $desk['down'], $to('trips', 'down'), 'bg-terra'],
        ['Reviews hidden', $desk['hidden'], $to('reviews', 'hidden'), 'bg-amber'],
        ['Places added by hosts', $desk['places'], $to('places'), 'bg-moss'],
    ], fn ($item) => $item[1] > 0);

    $row = 'group flex min-h-[56px] items-center gap-3 px-5 py-3 transition-colors hover:bg-cream focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60';
@endphp

<x-page-header title="Overview" quiet>How joinr.ph is doing, and what is waiting on you.</x-page-header>

<div>

    <div class="space-y-4">
        <x-card title="The platform" sub="What is live now and who is on it. Each number opens its list." flush>
            <x-stat-row flush cell="bg-canvas" at="lg" :items="[
                ['label' => 'Trips live', 'value' => number_format($counts['trips']), 'note' => $week($counts['tripsNew']), 'href' => $to('trips', 'live')],
                ['label' => 'Hosts', 'value' => number_format($counts['hosts']), 'note' => $week($counts['hostsNew']), 'href' => $to('hosts')],
                ['label' => 'Joiners', 'value' => number_format($counts['joiners']), 'note' => $week($counts['joinersNew'])],
                ['label' => 'Bookings', 'value' => number_format($counts['bookings']), 'note' => $week($counts['bookingsNew'])],
            ]" />
        </x-card>

        <x-card title="Visitors" sub="People who opened joinr.ph, counted once for each day they came. No cookies and no IP addresses are kept: a visitor is an anonymous code that changes every day. Staff, crawlers and link previews are left out." flush>
            <x-stat-row flush cell="bg-canvas" at="lg" :items="[
                ['label' => 'Today', 'value' => number_format($visits['today']['visitors']), 'note' => number_format($visits['today']['views']).' '.\Illuminate\Support\Str::plural('page', $visits['today']['views']).' opened'],
                ['label' => 'Last 7 days', 'value' => number_format($visits['week']['visitors']), 'note' => number_format($visits['week']['views']).' '.\Illuminate\Support\Str::plural('page', $visits['week']['views']).' opened'],
                ['label' => 'Last 30 days', 'value' => number_format($visits['month']['visitors']), 'note' => number_format($visits['month']['views']).' '.\Illuminate\Support\Str::plural('page', $visits['month']['views']).' opened'],
                ['label' => 'Signed-in accounts, 7 days', 'value' => number_format($visits['accountsWeek']), 'note' => number_format($visits['accountsMonth']).' in 30 days'],
            ]" />
        </x-card>

        <x-card title="Host money" sub="What hosts were paid this month and what is still to arrive. Joiners pay hosts directly. Each number opens Finance." flush>
            <x-stat-row flush cell="bg-canvas" figures :items="[
                ['label' => 'Received this month', 'value' => $fmt($money['collected_month']), 'href' => $to('finance')],
                ['label' => 'Still to arrive', 'value' => $fmt($money['owed']), 'note' => $money['overdue'] ? $money['overdue'].' overdue' : null, 'href' => $to('finance')],
            ]" />
        </x-card>

        <x-card title="On your desk" sub="What is waiting for a decision, and what is set aside. Merging or deleting a place cannot be undone; everything else can." flush>
            @if($items)
                <ul class="divide-y divide-ink/10">
                    @foreach($items as [$what, $n, $link, $dot])
                        <li>
                            <a href="{{ $link }}" wire:navigate class="{{ $row }}">
                                <span class="h-2 w-2 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
                                <span class="flex-1 font-semibold">{{ $what }}</span>
                                <span class="text-lg font-semibold tabular-nums">{{ number_format($n) }}</span>
                                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink-soft transition-transform group-hover:translate-x-0.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <x-admin.empty title="All clear" icon="m5 12.5 4.5 4.5L19 7.5">Nothing is waiting, and nothing is set aside.</x-admin.empty>
            @endif
        </x-card>

        <div class="grid gap-4 lg:grid-cols-3">
            <x-card title="Newest trips" sub="The last five a host wrote." :more="['See all', $to('trips')]" flush>
                <ul class="divide-y divide-ink/10">
                    @forelse($latestTrips as $t)
                        <li>
                            <a href="{{ route('trips.show', $t) }}" class="block px-5 py-3 transition-colors hover:bg-cream focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60">
                                <span class="block truncate font-semibold">{{ $t->title }}</span>
                                <span class="block truncate text-sm text-ink/65">{{ $t->host?->name }} · {{ $t->created_at->timezone('Asia/Manila')->format('j M') }}</span>
                            </a>
                        </li>
                    @empty
                        <li class="px-5 py-8 text-center text-sm text-ink/65">No trips yet.</li>
                    @endforelse
                </ul>
            </x-card>

            <x-card title="Newest hosts" sub="The last five to sign up to host." :more="['See all', $to('hosts')]" flush>
                <ul class="divide-y divide-ink/10">
                    @forelse($latestHosts as $h)
                        <li>
                            <a href="{{ route('admin.dashboard', ['tab' => 'hosts', 'q' => $h->email]) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 transition-colors hover:bg-cream focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60">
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
            </x-card>

            <x-card title="Latest reviews" sub="The last five joiners wrote." :more="['See all', $to('reviews')]" flush>
                <ul class="divide-y divide-ink/10">
                    @forelse($latestReviews as $rev)
                        <li>
                            <a href="{{ $to('reviews') }}" wire:navigate class="block px-5 py-3 transition-colors hover:bg-cream focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60">
                                <span class="block truncate font-semibold">{{ $rev->rating }}★ {{ \Illuminate\Support\Str::limit($rev->body ?: 'Rating only', 60) }}</span>
                                <span class="block truncate text-sm text-ink/65">{{ $rev->joiner?->name ?? 'Unknown' }} · {{ $rev->created_at?->timezone('Asia/Manila')->format('j M') }}</span>
                            </a>
                        </li>
                    @empty
                        <li class="px-5 py-8 text-center text-sm text-ink/65">No reviews yet.</li>
                    @endforelse
                </ul>
            </x-card>
        </div>
    </div>
</div>
