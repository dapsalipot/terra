{{-- Finance: what hosts have booked and been paid, and what is still on its way. Joiners pay hosts directly, so none of this is money
     the platform holds: it is read from the bookings and the payments hosts record, in the one currency the platform adds up.
     A part of the page is a card with its own name, and a list in one is rows divided by lines. --}}
@php
    $fmt = fn ($n) => \App\Services\FinanceReport::CURRENCY.' '.number_format($n);
    $plural = fn (int $n, string $word) => $n.' '.\Illuminate\Support\Str::plural($word, $n);
    $to = fn (string $tab, ?string $filter = null, ?int $host = null) => route('admin.dashboard', array_filter(['tab' => $tab, 'filter' => $filter, 'host' => $host]));

    // Nothing booked, received or refunded: there is no statement to show yet.
    $quiet = $money['booked'] <= 0 && $money['refunds_owed'] <= 0 && $money['refunds_sent'] <= 0 && array_sum($months) <= 0;

    $refundNote = collect([
        $money['refunds_owed_count'] ? $plural($money['refunds_owed_count'], 'booking') : null,
        $money['refunds_sent'] > 0 ? $fmt($money['refunds_sent']).' already sent' : null,
    ])->filter()->implode(' · ') ?: null;

    // The newest month first, as a statement reads. A bar is its month's share of the best month, so a quiet year is not drawn as a busy one.
    $peak = max($months) ?: 1;
    $thisMonth = array_key_last($months);
    $monthRows = collect(array_reverse($months, true))->map(fn ($amount, $key) => [
        'label' => \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $key.'-01', \App\Services\FinanceReport::ZONE)->format('M Y'),
        'amount' => $amount,
        'share' => $amount > 0 ? max(2, (int) round($amount / $peak * 100)) : 0,
        'now' => $key === $thisMonth,
    ]);

    $listed = $byHost->take(25);
    $late = $overdue->take(5);
    $link = 'transition-colors hover:bg-cream focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60';
@endphp

<x-page-header title="Finance" icon="M4.8 6.5h14.4a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H4.8a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2zM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM6.2 9.8h.01M17.8 14.2h.01" :crumbs="[['Overview', route('admin.dashboard')]]" quiet>
    What hosts have booked and been paid, and what is still on its way. Joiners pay hosts directly, so this is read from the bookings
    and the payments hosts record. The platform holds no money.
</x-page-header>

<div>

    <div class="space-y-4">
        <x-card title="Host money" :sub="'Everything hosts have booked, in '.\App\Services\FinanceReport::CURRENCY.'. A cancelled booking is not counted as booked.'" flush>
            @if($quiet)
                <x-admin.empty title="No money has moved yet" icon="M4.8 6.5h14.4a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H4.8a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2zM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z">
                    Figures appear here once a host confirms a booking and records what a joiner paid.
                </x-admin.empty>
            @else
                <x-stat-row flush cell="bg-canvas" figures :items="[
                    ['label' => 'Booked', 'value' => $fmt($money['booked']), 'note' => $plural($money['bookings'], 'confirmed booking')],
                    ['label' => 'Received', 'value' => $fmt($money['collected']), 'note' => $fmt($money['collected_month']).' this month'],
                    ['label' => 'Still to arrive', 'value' => $fmt($money['owed']), 'note' => $money['overdue'] ? $money['overdue'].' overdue · '.$fmt($money['overdue_amount']) : null],
                    ['label' => 'Refunds to send', 'value' => $fmt($money['refunds_owed']), 'note' => $refundNote, 'tone' => $money['refunds_owed_count'] ? 'terra' : null],
                ]" />
            @endif
        </x-card>

        @unless($quiet)
            <div class="grid gap-4 lg:grid-cols-2">
                <x-card title="Received by month" sub="Every payment a host confirmed in each of the last 12 months, by the Philippine calendar, including on bookings cancelled since.">
                    <table class="w-full text-sm">
                        <caption class="sr-only">Money hosts recorded as received, month by month</caption>
                        <tbody>
                            @foreach($monthRows as $m)
                                <tr>
                                    <th scope="row" class="whitespace-nowrap py-2 pr-3 text-left font-medium text-ink/80">{{ $m['label'] }}</th>
                                    <td class="w-full py-2">
                                        @if($m['share'])<div class="h-2 rounded-full {{ $m['now'] ? 'bg-pine' : 'bg-moss/60' }}" style="width: {{ $m['share'] }}%" aria-hidden="true"></div>@endif
                                    </td>
                                    <td class="whitespace-nowrap py-2 pl-3 text-right tabular-nums {{ $m['amount'] > 0 ? 'font-semibold' : 'text-ink-soft' }}">{{ $fmt($m['amount']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-card>

                <x-card title="Overdue payments" sub="Confirmed bookings past a payment deadline with money still owing, the longest waiting first." flush>
                    @if($late->isEmpty())
                        <x-admin.empty title="Nothing is overdue" icon="m5 12.5 4.5 4.5L19 7.5">Every confirmed booking is paid up or inside its deadline.</x-admin.empty>
                    @else
                        <ul class="divide-y divide-ink/10">
                            @foreach($late as $r)
                                <li class="flex items-start justify-between gap-4 px-5 py-3.5">
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold">{{ $r->displayName() }}</p>
                                        <p class="truncate text-sm text-ink/70">
                                            <a href="{{ route('trips.show', $r->departure->trip) }}" class="underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">{{ $r->departure->trip->title }}</a>
                                            · {{ $r->departure->trip->host->name }}
                                        </p>
                                        <p class="text-sm font-semibold text-terra-deep">{{ $r->overdueLabel() }} since {{ $r->nextPaymentDue()->copy()->timezone(\App\Services\FinanceReport::ZONE)->format('j M') }}</p>
                                    </div>
                                    <p class="shrink-0 font-semibold tabular-nums">{{ $fmt($r->money()['due']) }}</p>
                                </li>
                            @endforeach
                        </ul>
                        @if($overdue->count() > $late->count())
                            <p class="border-t border-ink/10 px-5 py-3 text-sm text-ink-soft">And {{ $overdue->count() - $late->count() }} more. Each host's count is under Hosts, below.</p>
                        @endif
                    @endif
                </x-card>
            </div>

            <x-card title="Hosts" sub="Where the money sits, host by host, the most still to arrive first. A name opens that host's trips." flush>
                {{-- Below xl the card is too narrow for five columns of money, so each host is a few lines of words instead. --}}
                <ul class="divide-y divide-ink/10 xl:hidden">
                    @foreach($listed as $id => $row)
                        <li>
                            <a href="{{ $to('trips', null, (int) $id) }}" wire:navigate class="flex min-h-[44px] items-start gap-3 px-5 py-3 {{ $link }}">
                                <x-admin.avatar :user="$row['host']" size="sm" />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-semibold">{{ $row['host']->name }}</span>
                                    <span class="block text-sm font-semibold tabular-nums">{{ $fmt($row['owed']) }} still to arrive</span>
                                    <span class="block text-sm text-ink-soft">{{ $fmt($row['collected']) }} received of {{ $fmt($row['booked']) }}</span>
                                    @if($row['overdue'])
                                        <span class="block text-sm font-semibold text-terra-deep">{{ $row['overdue'] }} overdue · {{ $fmt($row['overdue_amount']) }}</span>
                                    @endif
                                    @if($row['refunds_owed'] > 0)
                                        <span class="block text-sm font-semibold text-terra-deep">{{ $fmt($row['refunds_owed']) }} to refund</span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <div class="hidden overflow-x-auto xl:block">
                <table class="w-full text-sm">
                    <thead class="border-b border-ink/10 text-xs text-ink-soft">
                        <tr>
                            <th scope="col" class="px-5 py-2.5 text-left font-semibold">Host</th>
                            <th scope="col" class="px-3 py-2.5 text-right font-semibold">Booked</th>
                            <th scope="col" class="px-3 py-2.5 text-right font-semibold">Received</th>
                            <th scope="col" class="px-3 py-2.5 text-right font-semibold">Still to arrive</th>
                            <th scope="col" class="px-5 py-2.5 text-right font-semibold">Refunds to send</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink/10">
                        @foreach($listed as $id => $row)
                            <tr class="hover:bg-cream">
                                <th scope="row" class="px-5 py-1.5 text-left font-normal">
                                    <a href="{{ $to('trips', null, (int) $id) }}" wire:navigate class="flex min-h-[44px] items-center gap-3 rounded-lg {{ $link }}">
                                        <x-admin.avatar :user="$row['host']" size="sm" />
                                        <span class="min-w-0">
                                            <span class="block truncate font-semibold">{{ $row['host']->name }}</span>
                                            @if($row['overdue'])
                                                <span class="block text-sm font-semibold text-terra-deep">{{ $row['overdue'] }} overdue · {{ $fmt($row['overdue_amount']) }}</span>
                                            @endif
                                        </span>
                                    </a>
                                </th>
                                <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums">{{ $fmt($row['booked']) }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums">{{ $fmt($row['collected']) }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-right font-semibold tabular-nums">{{ $fmt($row['owed']) }}</td>
                                <td class="whitespace-nowrap px-5 py-1.5 text-right tabular-nums {{ $row['refunds_owed'] > 0 ? 'font-semibold text-terra-deep' : 'text-ink-soft' }}">{{ $fmt($row['refunds_owed']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
                @if($byHost->count() > $listed->count())
                    <p class="border-t border-ink/10 px-5 py-3 text-sm text-ink-soft">Showing the {{ $listed->count() }} with the most still to arrive, of {{ $byHost->count() }} hosts with bookings.</p>
                @endif
            </x-card>
        @endunless

        <x-card title="Premium" sub="Premium is arranged by email, so this only counts accounts. No money for it passes through here." flush>
            <x-stat-row flush cell="bg-canvas" at="md" :items="[
                ['label' => 'Premium now', 'value' => number_format($premium['on']), 'href' => $to('premium', 'on')],
                ['label' => 'Waiting for an answer', 'value' => number_format($premium['waiting']), 'href' => $to('premium', 'waiting')],
            ]" />
        </x-card>

        @if($otherHosts)
            <p class="px-1 text-sm text-ink-soft">{{ $otherHosts }} {{ \Illuminate\Support\Str::plural('host', $otherHosts) }} {{ $otherHosts === 1 ? 'prices' : 'price' }} in another currency and {{ $otherHosts === 1 ? 'is' : 'are' }} left out of these figures.</p>
        @endif
    </div>
</div>
