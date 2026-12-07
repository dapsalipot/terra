@props([
    'trip',               // the schedule: a Trip with its departure loaded and seats_held summed on it
    'standing' => null,   // what the date has brought in (FinanceReport::standing): booked and collected, null with no date
    'waiting' => 0,       // proofs of payment waiting on it
    'currency' => 'PHP',
    'mixed' => false,     // its offering is listed differently by schedule, so this one says how it is listed
    'onHold' => false,    // the host has no payment details yet, so published schedules are not shown to anyone
])

{{--
    One date of a trip, read top to bottom: when it is, how full it is and what it has brought in, whose turn it is to act, and the
    two things a host does to it every time. It is a column on purpose. A date used to be a long strip, and a strip across a wide
    screen puts its numbers a screen's width from its buttons; a column stays the width of a hand however many sit beside it.

    The values say what they are ("1 of 10 booked", "PHP 1,500 of 4,000 collected"), so there are no headings to look up. The
    roster and Edit are always here; the public page and the link are behind the menu at the top, and a taken-down date has no
    menu because its page is off.
--}}
@php
    $dep = $trip->departure;
    $held = (int) ($dep->seats_held ?? 0);
    $capacity = (int) ($dep->capacity ?? 0);
    $full = $capacity > 0 && $held >= $capacity;
    $past = $dep?->starts_at?->isPast();
    $over = $past || $dep?->isCancelled();
@endphp

<li {{ $attributes->class('card flex flex-col p-4') }}>
    <div class="flex items-start gap-3.5">
        <span @class(['grid h-14 w-14 shrink-0 place-content-center rounded-xl bg-surface text-center leading-none ring-1 ring-ink/10', 'opacity-70' => $over]) aria-hidden="true">
            @if($dep?->starts_at)
                <span class="text-[11px] font-semibold uppercase tracking-wide {{ $over ? 'text-ink/65' : 'text-terra-deep' }}">{{ $dep->starts_at->format('M') }}</span>
                <span class="mt-1 text-xl font-semibold tabular-nums">{{ $dep->starts_at->format('j') }}</span>
            @else
                <span class="text-xl font-semibold text-ink/65">–</span>
            @endif
        </span>

        <div class="min-w-0 flex-1">
            <p class="font-semibold leading-snug">
                {{ $dep?->starts_at?->format('D j M Y') ?? 'No date' }}
                @if($dep?->ends_at) <span class="whitespace-nowrap font-normal text-ink/65">→ {{ $dep->ends_at->format('j M') }}</span>@endif
            </p>
            {{-- A called-off date neither ran nor is coming, so it says that instead of counting down. --}}
            @if($dep?->isCancelled())
                <x-badge tone="terra" class="mt-1">Cancelled</x-badge>
            @elseif($dep)
                <p class="mt-0.5 text-sm {{ $past ? 'text-ink/65' : 'font-semibold text-pine' }}">{{ $past ? 'Ran' : $dep->starts_at->diffForHumans() }}</p>
            @endif
            {{-- Only a date listed differently from the rest says so itself; the offering's button says it for all the others. --}}
            @if($mixed)
                <x-visibility-chip :trip="$trip" dusk="chip-{{ $trip->id }}" class="mt-1.5" />
            @endif
            {{-- Published but not shown: the host's payment details are missing, and the notice above the list says what to add. --}}
            @if($onHold && $trip->status === 'published')
                <x-badge tone="terra" dot class="mt-1.5" dusk="hold-chip-{{ $trip->id }}">Not live yet</x-badge>
            @endif
        </div>

        <x-host.date-menu :trip="$trip" :when="$dep?->starts_at?->format('j M Y') ?? 'no date'" />
    </div>

    @if($dep)
        <div class="mt-3 grid grid-cols-[minmax(0,1fr)_auto] gap-x-5 border-t border-ink/8 pt-3 tabular-nums sm:mt-4 sm:pt-4">
            <div class="min-w-0">
                <p class="text-lg font-semibold leading-tight">{{ $held }} <span class="text-sm font-normal text-ink/65">of {{ $capacity }}</span></p>
                <p class="mt-0.5 text-sm text-ink/65">booked @if($full)<x-badge tone="terra" class="ml-1 -my-1 align-middle">Full</x-badge>@endif</p>
                {{-- A bar, because "8 of 12" and "2 of 12" read the same in a column of numbers but are different situations. --}}
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-ink/[.08]" role="presentation">
                    <div class="h-full rounded-full {{ $full ? 'bg-terra' : 'bg-moss' }}" style="width: {{ $capacity > 0 ? min(100, round($held / $capacity * 100)) : 0 }}%"></div>
                </div>
            </div>
            <div class="min-w-0">
                @if($standing && $standing['booked'] > 0)
                    <p class="text-lg font-semibold leading-tight">{{ $currency }} {{ number_format($standing['collected']) }}</p>
                    <p class="mt-0.5 text-sm text-ink/65">of {{ number_format($standing['booked']) }} collected</p>
                @else
                    <p class="text-lg font-semibold leading-tight text-ink/65" aria-hidden="true">–</p>
                    <p class="mt-0.5 text-sm text-ink/65">Nothing to collect yet</p>
                @endif
                <p class="mt-2 text-sm text-ink/65">{{ $currency }} {{ number_format((float) $trip->price) }} per person</p>
            </div>
        </div>
    @endif

    {{-- Straight to this date's proofs that are waiting: the one thing here that is somebody's turn to act. --}}
    @if($waiting > 0)
        <a href="{{ route('host.payments', ['tab' => 'payments', 'show' => 'pending', 'q' => $trip->title]) }}" wire:navigate dusk="review-{{ $trip->id }}"
           class="mt-3 flex min-h-[44px] items-center gap-2.5 rounded-xl bg-terra/[.08] sm:mt-4 px-3.5 text-sm font-semibold text-terra-deep transition-colors hover:bg-terra/[.14] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
            <span class="h-2 w-2 shrink-0 rounded-full bg-terra" aria-hidden="true"></span>
            <span class="min-w-0 flex-1">{{ $waiting }} {{ \Illuminate\Support\Str::plural('payment', $waiting) }} to review</span>
            <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
        </a>
    @endif

    @if($trip->isTakenDown())
        <x-taken-down-notice class="mt-4" />
    @endif

    <div class="mt-auto grid grid-cols-2 gap-2 pt-3 sm:pt-4">
        @if($dep)
            <a href="{{ route('host.roster', $dep) }}" wire:navigate dusk="roster-{{ $trip->id }}" class="con-btn con-btn-primary">Roster</a>
        @endif
        <a href="{{ route('host.trips.edit', $trip) }}" wire:navigate dusk="edit-{{ $trip->id }}" @class(['con-btn', 'col-span-2' => ! $dep])>
            <svg viewBox="0 0 24 24" class="h-3.5 w-3.5 text-moss" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/></svg>
            Edit
        </a>
    </div>
</li>
