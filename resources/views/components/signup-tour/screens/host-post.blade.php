{{-- Post your trips: the trip form's stops, date and price, drawn. All made up. --}}
<x-signup-tour.frame name="host-post">
    @foreach([['Stop 1', 'Summit trail', 'pin'], ['Stop 2', 'River camp', 'pin'], ['Date', 'Saturday', 'calendar'], ['Price', '₱1,800', null]] as [$field, $value, $icon])
        <div class="flex items-center gap-[0.6em] rounded-[0.7em] border border-ink/15 bg-surface px-[0.8em] py-[0.55em]">
            @if($icon)
                <x-dynamic-component :component="'icon.'.$icon" class="h-[1.15em] w-[1.15em] shrink-0 text-terra" />
            @else
                <span class="grid h-[1.15em] w-[1.15em] shrink-0 place-items-center font-bold text-terra">₱</span>
            @endif
            <span class="shrink-0 text-ink/65">{{ $field }}</span>
            <span class="ml-auto truncate font-semibold">{{ $value }}</span>
        </div>
    @endforeach
</x-signup-tour.frame>
