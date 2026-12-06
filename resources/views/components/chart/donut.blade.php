@props([
    // [['label' => 'Received', 'value' => 1200, 'color' => '#2C3826', 'note' => 'PHP 1,200'], …]
    'parts',
    // What goes in the hole: a big figure and a line under it.
    'center' => null,
    'caption' => null,
    'label' => 'Breakdown',
])

{{-- A ring split into parts, with a legend that carries the figures, so no part is told by its colour alone. --}}
@php($total = collect($parts)->sum('value'))
@php($offset = 0)
<figure class="flex flex-wrap items-center gap-x-8 gap-y-4">
    <div class="relative h-40 w-40 shrink-0">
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
                <p class="text-2xl font-semibold leading-none tracking-tight tabular-nums">{{ $center }}</p>
                @if($caption)<p class="mt-1 text-xs text-ink-soft">{{ $caption }}</p>@endif
            </div>
        @endif
    </div>
    <ul class="min-w-[11rem] flex-1 space-y-2.5 text-sm">
        @foreach($parts as $part)
            <li class="flex items-baseline gap-2.5">
                <span class="relative top-0.5 h-3 w-3 shrink-0 rounded-[4px]" style="background: {{ $part['color'] }}" aria-hidden="true"></span>
                <span class="flex-1 text-ink/80">{{ $part['label'] }}</span>
                <span class="whitespace-nowrap font-semibold tabular-nums">{{ $part['note'] ?? number_format($part['value']) }}</span>
            </li>
        @endforeach
    </ul>
</figure>
