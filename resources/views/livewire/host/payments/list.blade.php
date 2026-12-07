{{-- Every proof of payment sent for this host's trips, newest first. A row opens the payment: its proof, the trip, the people on the booking, and the buttons to accept or refuse it. --}}
@php
    $badge = [
        'pending' => ['Needs review', 'bg-terra/10 text-terra-deep'],
        'confirmed' => ['Confirmed', 'bg-moss/15 text-pine'],
        'rejected' => ['Rejected', 'bg-ink/[.07] text-ink/80'],
        'replaced' => ['Replaced', 'bg-ink/[.07] text-ink/70'],
    ];
@endphp

<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <x-filter-chips :options="\App\Livewire\Host\Payments::FILTERS" :counts="$counts" :current="$filter" />
    <div class="flex w-full items-center gap-2 sm:w-auto sm:gap-3">
        <label class="block shrink-0">
            <span class="sr-only">Sent</span>
            <select wire:model.live="period" dusk="payments-period" class="min-h-[44px] w-full rounded-xl border border-ink/15 bg-surface pl-3 pr-8 text-[15px] sm:px-4 focus:border-moss focus:ring-2 focus:ring-moss/25">
                @foreach(\App\Livewire\Host\Payments::PERIODS as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <x-search-field label="Search by name, trip or reference" placeholder="Search payments" dusk="payments-search" />
    </div>
</div>

<x-card flush wire:loading.class="opacity-60" wire:target="search,filter,period,gotoPage,nextPage,previousPage">
    @if($rows->isEmpty())
        <div class="px-6 py-14 text-center" dusk="payments-none">
            <span class="mx-auto grid h-11 w-11 place-items-center rounded-full bg-white text-ink/60 ring-1 ring-ink/10" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">@if($narrowed)<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/>@else<path d="m5 12.5 4.5 4.5L19 7.5"/>@endif</svg>
            </span>
            @if($narrowed)
                <p class="mt-4 text-lg font-semibold">No payment matches that</p>
                <p class="mt-1 text-sm text-ink-soft">Try another word or period, or show everything.</p>
                <button type="button" wire:click="clear" dusk="clear-payments" class="con-btn mt-5">Show every payment</button>
            @elseif($filter === 'pending')
                <p class="mt-4 text-lg font-semibold">Nothing is waiting for you</p>
                <p class="mt-1 text-sm text-ink-soft">New proofs of payment appear here as joiners send them.</p>
                <button type="button" wire:click="$set('filter', 'all')" class="con-btn mt-5">See past payments</button>
            @else
                <p class="mt-4 text-lg font-semibold">No payments here yet</p>
                <p class="mt-1 text-sm text-ink-soft">A joiner's proof of payment is listed as soon as they send it.</p>
            @endif
        </div>
    @else
        <ul class="divide-y divide-ink/10" dusk="payments-list">
            @foreach($rows as $row)
                @php($r = $row->reservation)
                @php($state = $row->state(in_array($row->id, $latest, true)))
                <li wire:key="payment-{{ $row->id }}">
                    <button type="button" wire:click="review({{ $row->id }})" dusk="payment-{{ $row->id }}"
                            class="flex min-h-[64px] w-full items-center gap-3 px-5 py-3 text-left transition-colors hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60">
                        <span class="hidden h-10 w-10 shrink-0 place-items-center rounded-full bg-white text-sm font-semibold text-pine ring-1 ring-ink/10 sm:grid" aria-hidden="true">{{ strtoupper(mb_substr($r->displayName(), 0, 1)) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="font-semibold">{{ $r->displayName() }}</span>
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badge[$state][1] }}">{{ $badge[$state][0] }}</span>
                            </span>
                            <span class="block truncate text-sm text-ink-soft">{{ $r->departure->trip->title }} · {{ $r->departure->starts_at->format('j M Y') }} · {{ $r->seatsLabel() }}</span>
                        </span>
                        <span class="hidden min-w-0 shrink-0 text-right text-sm md:block md:w-44">
                            <span class="block truncate font-semibold">{{ $row->method ?: 'Method not stated' }}</span>
                            <span class="block truncate text-ink-soft">{{ $row->reference_no ? 'Ref '.$row->reference_no : ($row->proof_image ? 'Proof attached' : 'No reference') }}</span>
                        </span>
                        <span class="shrink-0 text-right text-sm">
                            <span class="block font-semibold tabular-nums">{{ $row->amount !== null ? $money((float) $row->amount) : '—' }}</span>
                            <span class="block text-ink-soft" title="{{ $row->submitted_at->timezone('Asia/Manila')->format('D j M Y, g:i A') }}">{{ $row->submitted_at->diffForHumans(short: true) }}</span>
                        </span>
                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/50" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif
</x-card>

@if($rows->hasPages())
    <div class="mt-6">{{ $rows->links() }}</div>
@endif
