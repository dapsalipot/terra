{{-- The dashboard: figures first, then the charts that explain them. Everything is drawn from the host's own bookings and the payments they confirmed. --}}
@php
    $t = $report['totals'];
    $months = $report['months'];
    $keys = array_keys($months);
    $thisMonth = $months[$keys[count($keys) - 1]] ?? 0;
    $lastMonth = $months[$keys[count($keys) - 2]] ?? 0;
    $delta = match (true) {
        $lastMonth > 0 => ($thisMonth >= $lastMonth ? '+' : '−').round(abs($thisMonth - $lastMonth) / $lastMonth * 100).'% on last month',
        $thisMonth > 0 => 'Nothing came in last month',
        default => 'Nothing yet this month',
    };
    $review = $report['review'];
    $empty = $t['booked'] <= 0 && array_sum($months) <= 0 && $review['pending'] + $review['confirmed'] + $review['rejected'] === 0;
    $paidShare = $t['booked'] > 0 ? round($t['collected'] / $t['booked'] * 100) : 0;
    $split = $report['split'];
@endphp

@if($empty)
    <x-card>
        <div class="px-6 py-14 text-center" dusk="payments-empty">
            <span class="mx-auto grid h-11 w-11 place-items-center rounded-full bg-white text-ink/60 ring-1 ring-ink/10" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 19V9M12 19V5M19 19v-7"/></svg>
            </span>
            <p class="mt-4 text-lg font-semibold">No payments yet</p>
            <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">Once joiners book and send proof of payment, what has arrived and what is still to come is charted here.</p>
        </div>
    </x-card>
@else
    <div class="space-y-4">
        <div class="space-y-px overflow-hidden rounded-2xl bg-ink/10 ring-1 ring-ink/10">
            <x-stat-row figures flush cell="bg-canvas" :items="[
                ['label' => 'Received this month', 'value' => $money($thisMonth), 'note' => $delta, 'dusk' => 'kpi-month'],
                ['label' => 'Received in total', 'value' => $money($t['collected']), 'note' => $paidShare.'% of what is booked'],
                ['label' => 'Waiting for review', 'value' => $review['pending'], 'note' => $review['oldest'] ? 'Oldest sent '.$review['oldest']->diffForHumans() : 'Nothing waiting', 'tone' => $review['pending'] > 0 ? 'terra' : null, 'href' => $review['pending'] > 0 ? route('host.payments', ['tab' => 'payments', 'show' => 'pending']) : null, 'dusk' => 'kpi-pending'],
                ['label' => 'Still to arrive', 'value' => $money($t['owed']), 'note' => $t['overdue'] > 0 ? $t['overdue'].' late, '.$money($t['overdue_amount']) : 'Nothing is late'],
            ]" />
            <x-stat-row figures flush cell="bg-canvas" :items="[
                ['label' => 'Booked in total', 'value' => $money($t['booked']), 'note' => $t['bookings'].' '.\Illuminate\Support\Str::plural('booking', $t['bookings']).' confirmed'],
                ['label' => 'Confirmed payments', 'value' => $review['confirmed'], 'note' => $review['rejected'].' rejected'],
                ['label' => 'Average time to confirm', 'value' => $review['hours'] === null ? '—' : ($review['hours'] < 1 ? 'Under an hour' : $review['hours'].' h'), 'note' => 'Over the last 90 days'],
                ['label' => 'Refunds to send', 'value' => $money($t['refunds_owed']), 'note' => $t['refunds_owed_count'] > 0 ? $t['refunds_owed_count'].' cancelled '.\Illuminate\Support\Str::plural('booking', $t['refunds_owed_count']) : ($t['refunds_sent'] > 0 ? $money($t['refunds_sent']).' sent back' : 'None owed'), 'tone' => $t['refunds_owed'] > 0 ? 'terra' : null],
            ]" />
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-card title="Received by month" sub="What you confirmed in each of the last 12 months, by the Philippine calendar." class="min-w-0 xl:col-span-2" dusk="chart-months">
                <div class="px-5 pb-5"><x-chart.columns :data="$months" :currency="$currency" /></div>
            </x-card>

            <x-card title="Paid and still to pay" sub="Every confirmed booking, by how much of it has arrived." dusk="chart-split">
                <div class="px-5 pb-5">
                    <x-chart.donut label="Share of booked money by state" :center="$paidShare.'%'" caption="paid" :parts="[
                        ['label' => 'Received', 'value' => $split['collected'], 'color' => '#2C3826', 'note' => $money($split['collected'])],
                        ['label' => 'Still to arrive', 'value' => $split['upcoming'], 'color' => '#B5BFA0', 'note' => $money($split['upcoming'])],
                        ['label' => 'Late', 'value' => $split['overdue'], 'color' => '#BC4B26', 'note' => $money($split['overdue'])],
                    ]" />
                </div>
            </x-card>
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-card title="By trip" sub="The dark part of each bar has arrived; the pale part is still to come." class="xl:col-span-2" dusk="chart-trips">
                <div class="px-5 pb-5">
                    @if($report['trips']->isEmpty())
                        <p class="text-sm text-ink-soft">Trips show here once they have a confirmed booking.</p>
                    @else
                        <x-chart.bars :rows="$report['trips']->map(fn ($tr) => [
                            'label' => $tr['title'], 'value' => $tr['collected'], 'of' => $tr['booked'],
                            'note' => $money($tr['collected']).' of '.$money($tr['booked']),
                        ])->all()" />
                    @endif
                </div>
            </x-card>

            <x-card title="By method" sub="Confirmed payments, by how they were sent." dusk="chart-methods">
                <div class="px-5 pb-5">
                    @if($report['methods']->isEmpty())
                        <p class="text-sm text-ink-soft">Confirm a payment and its method is counted here.</p>
                    @else
                        <x-chart.bars :rows="$report['methods']->map(fn ($m) => [
                            'label' => $m['label'], 'value' => $m['amount'], 'note' => $money($m['amount']),
                            'sub' => $m['count'].' '.\Illuminate\Support\Str::plural('payment', $m['count']),
                        ])->all()" />
                    @endif
                </div>
            </x-card>
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-card title="Proofs" sub="Every proof of payment sent to you, by what you decided." dusk="chart-review">
                <div class="px-5 pb-5">
                    <x-chart.donut label="Proofs by decision" :center="$review['pending'] + $review['confirmed'] + $review['rejected']" caption="proofs" :parts="[
                        ['label' => 'Waiting for review', 'value' => $review['pending'], 'color' => '#BC4B26'],
                        ['label' => 'Confirmed', 'value' => $review['confirmed'], 'color' => '#2C3826'],
                        ['label' => 'Rejected', 'value' => $review['rejected'], 'color' => '#B5BFA0'],
                    ]" />
                </div>
            </x-card>

            <x-card title="Late payments" sub="Confirmed bookings past a payment deadline with money still owing." flush class="xl:col-span-2" dusk="late-list">
                @if($report['overdue']->isEmpty())
                    <p class="px-5 py-8 text-center text-sm text-ink-soft">Nobody is late. Every deadline so far has been met.</p>
                @else
                    <ul class="divide-y divide-ink/10">
                        @foreach($report['overdue']->take(6) as $late)
                            <li>
                                <a href="{{ route('host.roster', $late->departure) }}" wire:navigate
                                   class="flex min-h-[56px] items-center gap-3 px-5 py-3 transition-colors hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60">
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-semibold">{{ $late->displayName() }}</span>
                                        <span class="block truncate text-sm text-ink-soft">{{ $late->departure->trip->title }} · {{ $late->overdueLabel() }}</span>
                                    </span>
                                    <span class="shrink-0 font-semibold tabular-nums text-terra-deep">{{ $money($late->money()['due']) }}</span>
                                    <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/50" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>
    </div>
@endif
