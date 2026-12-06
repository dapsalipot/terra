@props([
    // [['label' => …, 'value' => …, 'note' => …, 'href' => …, 'tone' => 'terra'|null], …]. `value` is shown as given.
    'items',
])

{{--
    A handful of numbers as one surface, not one box each.

    Three stat boxes side by side read as three separate things competing for the eye. As one panel with
    hairlines between, they read as a single line of facts, and the one that needs the host (tone terra)
    is the only thing in it with colour. The 1px gap over a tinted base is the divider, so it stays right
    whether the cells sit in one row or wrap to two on a phone.
--}}
@php($cols = ['2' => 'md:grid-cols-2', '3' => 'md:grid-cols-3', '4' => 'md:grid-cols-4'][(string) min(4, max(2, count($items)))])
<div {{ $attributes->class(['glass-card overflow-hidden grid grid-cols-2 gap-px bg-ink/10', $cols]) }}>
    @foreach($items as $i)
        @php($hot = ($i['tone'] ?? null) === 'terra')
        @php($odd = $loop->last && count($items) % 2 === 1)
        @php($tag = ($i['href'] ?? null) ? 'a' : 'div')
        <{{ $tag }} @if($tag === 'a') href="{{ $i['href'] }}" wire:navigate @endif
            @if(! empty($i['dusk'])) dusk="{{ $i['dusk'] }}" @endif
            class="group relative block px-5 py-4 bg-surface {{ $hot ? 'bg-gradient-to-b from-terra/[.09] to-terra/[.09]' : '' }} {{ $odd ? 'col-span-2 md:col-span-1' : '' }}
                   {{ $tag === 'a' ? 'transition-colors hover:bg-cream focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60' : '' }}">
            @if($tag === 'a')
                <svg viewBox="0 0 24 24" class="absolute right-4 top-4 w-4 h-4 text-ink/50 transition-transform group-hover:translate-x-0.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
            @endif
            <p class="text-sm font-semibold {{ $hot ? 'text-terra-deep' : 'text-ink/70' }}">{{ $i['label'] }}</p>
            <p class="mt-1 text-3xl font-semibold leading-none tracking-tight tabular-nums">{{ $i['value'] }}</p>
            @if(! empty($i['note']))<p class="mt-1.5 text-sm text-ink/65">{{ $i['note'] }}</p>@endif
        </{{ $tag }}>
    @endforeach
</div>
