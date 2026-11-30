{{-- Find your trip: search, two trips and a host to follow. All made up. --}}
<x-signup-tour.frame name="joiner-find">
    <div class="flex items-center gap-[0.5em] rounded-full border border-ink/15 bg-surface px-[0.8em] py-[0.45em] text-ink/65">
        <x-icon.search class="h-[1.1em] w-[1.1em] shrink-0" /> Search trips
    </div>
    @foreach([['Ridge Day Hike', 'Benguet · ₱1,500', 'from-moss to-pine', 'mountain'], ['Island Hop Weekend', 'Palawan · ₱3,900', 'from-amber to-terra', 'pin']] as [$trip, $about, $art, $icon])
        <div class="flex items-center gap-[0.65em] rounded-[0.8em] border border-ink/10 bg-surface p-[0.45em]">
            <span class="grid h-[2.7em] w-[2.7em] shrink-0 place-items-center rounded-[0.6em] bg-gradient-to-br text-cream {{ $art }}">
                <x-dynamic-component :component="'icon.'.$icon" class="h-[1.4em] w-[1.4em]" />
            </span>
            <span class="min-w-0">
                <span class="block truncate font-semibold">{{ $trip }}</span>
                <span class="block truncate text-[0.85em] text-ink/65">{{ $about }}</span>
            </span>
        </div>
    @endforeach
    <div class="flex items-center gap-[0.55em]">
        <span class="grid h-[2.1em] w-[2.1em] shrink-0 place-items-center rounded-full bg-pine text-cream"><span class="text-[0.75em] font-bold">TC</span></span>
        <span class="min-w-0 flex-1 truncate font-semibold">Trail Crew</span>
        <span class="shrink-0 rounded-full bg-pine px-[0.9em] py-[0.3em] font-semibold text-cream"><span class="block text-[0.85em]">Follow</span></span>
    </div>
</x-signup-tour.frame>
