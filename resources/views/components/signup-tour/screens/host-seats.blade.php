{{-- Fill your seats: the share panel and the note when the waitlist hears of a free seat. All made up. --}}
<x-signup-tour.frame name="host-seats">
    <div class="rounded-[0.8em] border border-ink/10 bg-surface p-[0.75em]">
        <p class="font-semibold">Share this trip</p>
        <div class="mt-[0.6em] flex flex-wrap gap-[0.4em]">
            @foreach(['Copy link', 'Facebook', 'QR code'] as $way)
                <span class="rounded-full border border-ink/15 px-[0.75em] py-[0.35em] font-semibold"><span class="block text-[0.85em]">{{ $way }}</span></span>
            @endforeach
        </div>
    </div>
    <div class="flex items-start gap-[0.55em] rounded-[0.8em] bg-moss/15 p-[0.75em] text-pine">
        <x-icon.check class="mt-[0.1em] h-[1.2em] w-[1.2em] shrink-0" />
        <span class="min-w-0">A seat opened. The waitlist got an email.</span>
    </div>
</x-signup-tour.frame>
