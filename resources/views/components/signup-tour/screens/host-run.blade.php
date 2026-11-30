{{-- Run the trip: bookings to check off and the button that scans passes. All made up. --}}
<x-signup-tour.frame name="host-run">
    @foreach([['Ana S.', 'Paid', 'bg-moss/15 text-pine'], ['Ben R.', 'To check', 'bg-amber/15 text-amber-deep']] as [$joiner, $state, $tone])
        <div class="flex items-center gap-[0.6em] rounded-[0.8em] border border-ink/10 bg-surface px-[0.7em] py-[0.65em]">
            <span class="grid h-[2.2em] w-[2.2em] shrink-0 place-items-center rounded-full bg-sand text-ink/65"><x-icon.user class="h-[1.25em] w-[1.25em]" /></span>
            <span class="min-w-0 flex-1 truncate font-semibold">{{ $joiner }}</span>
            <span class="shrink-0 rounded-full px-[0.75em] py-[0.25em] font-semibold {{ $tone }}"><span class="block text-[0.82em]">{{ $state }}</span></span>
        </div>
    @endforeach
    <span class="mt-[0.2em] flex items-center justify-center gap-[0.5em] rounded-full bg-pine px-[1em] py-[0.7em] font-semibold text-cream">
        <svg viewBox="0 0 24 24" class="h-[1.25em] w-[1.25em]" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M4 8V5.5A1.5 1.5 0 0 1 5.5 4H8M16 4h2.5A1.5 1.5 0 0 1 20 5.5V8M20 16v2.5a1.5 1.5 0 0 1-1.5 1.5H16M8 20H5.5A1.5 1.5 0 0 1 4 18.5V16M4 12h16"/>
        </svg>
        Scan QR
    </span>
</x-signup-tour.frame>
