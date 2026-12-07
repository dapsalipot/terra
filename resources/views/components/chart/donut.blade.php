@props([
    // [['label' => 'Received', 'value' => 1200, 'color' => '#2C3826', 'note' => 'PHP 1,200'], …]
    'parts',
    // What goes in the hole: a big figure and a line under it.
    'center' => null,
    'caption' => null,
    'label' => 'Breakdown',
])

{{-- A ring split into parts, with a legend that carries the figures, so no part is told by its colour alone. On a phone the ring is
     smaller and the legend sits beside it instead of under it. --}}
@php($total = collect($parts)->sum('value'))
@php($offset = 0)
<figure class="flex items-center gap-x-4 sm:flex-wrap sm:gap-x-8 sm:gap-y-4">
    <div class="relative h-28 w-28 shrink-0 sm:h-40 sm:w-40">
        <svg viewBox="0 0 36 36" class="h-full w-full -rotate-90" role="img" aria-label="{{ $label }}">
            <circle cx="18" cy="18" r="15.9155" fill="none" stroke="#2C3826" stroke-opacity=".08" stroke-width="3.6"/>
            @if($total > 0)
                @foreach($parts as $part)
                    @php($share = $part['value'] / $total * 100)
                    @if($share > 0)
                        <circle cx="18" cy="18" r="15.9155" fill="none" stroke="{{ $part['color'] }}" stroke-width="3.6"
                                stroke-dasharray="{{ max($share - .6, .1) }} {{ 100 - max($share - .6, .1) }}" stroke-dashoffset="{{ -$offset }}"><title>{{ $part['label'] }}: {{ $part['note'] ?? number_format($part['value']) }}</title></circle>
                    @endif
                    @php($offset += $share)
                @endforeach
            @endif
        </svg>
        @if($center)
            <div class="absolute inset-0 grid place-content-center text-center">
                <p class="text-lg font-semibold leading-none tracking-tight tabular-nums sm:text-2xl">{{ $center }}</p>
                @if($caption)<p class="mt-1 text-xs text-ink-soft">{{ $caption }}</p>@endif
            </div>
        @endif
    </div>
    <ul class="min-w-0 flex-1 space-y-2 text-sm sm:min-w-[11rem] sm:space-y-2.5">
        @foreach($parts as $part)
            <li class="flex items-baseline gap-2.5">
                <span class="relative top-0.5 h-3 w-3 shrink-0 rounded-[4px]" style="background: {{ $part['color'] }}" aria-hidden="true"></span>
                <span class="flex-1 text-ink/80">{{ $part['label'] }}</span>
                <span class="whitespace-nowrap font-semibold tabular-nums">{{ $part['note'] ?? number_format($part['value']) }}</span>
            </li>
        @endforeach
    </ul>
</figure>
