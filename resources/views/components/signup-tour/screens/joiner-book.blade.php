{{-- Book your seat: a booking for two with a pay-by date and the payment proof to add. All made up. --}}
<x-signup-tour.frame name="joiner-book">
    <div class="flex items-center gap-[0.65em]">
        <span class="grid h-[3em] w-[3em] shrink-0 place-items-center rounded-[0.7em] bg-gradient-to-br from-amber to-terra text-cream">
            <x-icon.pin class="h-[1.5em] w-[1.5em]" />
        </span>
        <span class="min-w-0">
            <span class="block truncate font-semibold">Island Hop Weekend</span>
            <span class="block text-[0.85em] text-ink/65">2 seats · ₱7,800</span>
        </span>
    </div>
    <span class="self-start rounded-full bg-amber/15 px-[0.8em] py-[0.3em] font-semibold text-amber-deep"><span class="block text-[0.85em]">Pay by Friday</span></span>
    <div class="flex flex-col items-center gap-[0.35em] rounded-[0.8em] border-[0.15em] border-dashed border-ink/25 bg-surface px-[0.8em] py-[1.2em] text-center text-ink/65">
        <svg viewBox="0 0 24 24" class="h-[1.7em] w-[1.7em]" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 16V5M7.5 9.5L12 5l4.5 4.5M5 19h14"/>
        </svg>
        <span class="font-semibold">Add your payment proof</span>
    </div>
</x-signup-tour.frame>
