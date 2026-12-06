{{-- The one thing that holds everything else back, first: where the money goes has its own page. --}}
<a href="{{ route('host.payments', ['tab' => 'accounts']) }}" wire:navigate dusk="payout-status"
   class="-mx-1 flex min-h-[56px] items-center gap-3 rounded-xl px-3 py-3 transition-colors hover:bg-ink/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full {{ $paymentsReady ? 'bg-moss/12 text-pine' : 'bg-terra/10 text-terra-deep' }}" aria-hidden="true">
        @if($paymentsReady)
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
        @else
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 7v6M12 16.4v.1"/></svg>
        @endif
    </span>
    <span class="min-w-0 flex-1">
        <span class="block text-sm font-semibold">Payment details</span>
        <span class="block text-sm {{ $paymentsReady ? 'text-ink/65' : 'font-semibold text-terra-deep' }}">{{ $paymentsReady ? 'Ready. Your trips can show.' : 'Required before your trips show' }}</span>
    </span>
    <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/50" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
</a>
