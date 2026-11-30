{{-- Trip day: a check-in pass and the group chat. All made up. --}}
<x-signup-tour.frame name="joiner-day">
    <div class="flex items-center gap-[0.9em] rounded-[0.8em] border border-ink/10 bg-surface p-[0.75em]">
        {{-- Squares laid out by hand, with none of a QR code's corner squares, so a phone camera finds nothing to scan. --}}
        <span class="grid h-[5.6em] w-[5.6em] shrink-0 grid-cols-7 grid-rows-7 gap-[0.12em]">
            @foreach(str_split(implode('', ['1101011', '0110101', '1011100', '0100111', '1110010', '0011101', '1001011'])) as $square)
                <span @class(['rounded-[0.08em]', 'bg-ink' => $square === '1'])></span>
            @endforeach
        </span>
        <span class="min-w-0 font-semibold">Your pass</span>
    </div>
    <div class="flex items-start gap-[0.5em]">
        <span class="grid h-[2.1em] w-[2.1em] shrink-0 place-items-center rounded-full bg-pine text-cream"><span class="text-[0.75em] font-bold">TC</span></span>
        <span class="min-w-0 rounded-[0.9em] rounded-tl-[0.2em] bg-sand px-[0.8em] py-[0.5em]">
            <span class="block font-semibold text-ink/65"><span class="block text-[0.8em]">Trail Crew</span></span>
            <span class="block">Meet at the terminal at 4 AM.</span>
        </span>
    </div>
</x-signup-tour.frame>
