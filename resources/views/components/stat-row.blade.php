@props([
    // [['label' => …, 'value' => …, 'note' => …, 'href' => …, 'tone' => 'terra'|null], …]. `value` is shown as given.
    'items',
    // Inside a card that is already the surface (the admin's): the cells and their hairlines only, with no panel of their own, on the
    // colour of what holds them.
    'flush' => false,
    'cell' => 'bg-surface',
    // Where the cells go from two a row to one row: md beside the host console's full-width page, lg beside the admin's sidebar.
    'at' => 'md',
    // Cells that carry money. A figure like PHP 2,188,743 needs more room than a count, so its figure is a size smaller on a phone,
    // where the cells are two to a row (and an odd last one takes the row), then two a row and four on a wide screen. `at` does not apply.
    'figures' => false,
    // A phone gets one row of cells, each a short label over its figure with the note left out, where it would otherwise get two rows
    // of cells with a note under each. From sm up it is as it always was.
    'compact' => false,
])

{{--
    A handful of numbers as one surface, not one box each.

    Three stat boxes side by side read as three separate things competing for the eye. As one panel with
    hairlines between, they read as a single line of facts, and the one that needs the host (tone terra)
    is the only thing in it with colour. The 1px gap over a tinted base is the divider, so it stays right
    whether the cells sit in one row or wrap to two on a phone.
--}}
@php($cols = $figures
    ? (count($items) > 2 ? 'sm:grid-cols-2 xl:grid-cols-4' : 'sm:grid-cols-2')
    : [
        'md' => ['2' => 'md:grid-cols-2', '3' => 'md:grid-cols-3', '4' => 'md:grid-cols-4'],
        'lg' => ['2' => 'lg:grid-cols-2', '3' => 'lg:grid-cols-3', '4' => 'lg:grid-cols-4'],
    ][$at][(string) min(4, max(2, count($items)))])
@php($lastCell = ['md' => 'md:col-span-1', 'lg' => 'lg:col-span-1'][$at])
<div {{ $attributes->class(['grid gap-px bg-ink/10', 'grid-cols-2' => ! $compact, 'grid-cols-3' => $compact, 'card overflow-hidden' => ! $flush, $cols]) }}>
    @foreach($items as $i)
        @php($hot = ($i['tone'] ?? null) === 'terra')
        @php($odd = ! $compact && $loop->last && count($items) % 2 === 1)
        @php($tag = ($i['href'] ?? null) ? 'a' : 'div')
        <{{ $tag }} @if($tag === 'a') href="{{ $i['href'] }}" wire:navigate @endif
            @if(! empty($i['dusk'])) dusk="{{ $i['dusk'] }}" @endif
            class="group relative block {{ $figures ? 'px-4 py-3 sm:px-5 sm:py-4' : ($compact ? 'px-3 py-3 sm:px-5 sm:py-4' : 'px-5 py-4') }} {{ $cell }} {{ $hot ? 'bg-gradient-to-b from-terra/[.09] to-terra/[.09]' : '' }} {{ $odd ? 'col-span-2 '.($figures ? 'sm:col-span-1' : $lastCell) : '' }}
                   {{ $tag === 'a' ? 'transition-colors hover:bg-cream focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60' : '' }}">
            @if($tag === 'a')
                <svg viewBox="0 0 24 24" class="absolute right-4 top-4 w-4 h-4 {{ $compact ? 'max-sm:hidden' : '' }} text-ink/50 transition-transform group-hover:translate-x-0.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
            @endif
            <p class="{{ $compact ? 'text-xs leading-tight sm:text-sm' : 'text-sm' }} font-semibold {{ $hot ? 'text-terra-deep' : 'text-ink/70' }}">{{ $i['label'] }}</p>
            <p class="mt-1 {{ $figures ? 'text-lg sm:text-2xl' : ($compact ? 'text-2xl sm:text-3xl' : 'text-3xl') }} font-semibold leading-none tracking-tight tabular-nums">{{ $i['value'] }}</p>
            @if(! empty($i['note']))<p class="{{ $compact ? 'max-sm:hidden' : '' }} mt-1 text-[13px] leading-snug text-ink/65 sm:mt-1.5 sm:text-sm">{{ $i['note'] }}</p>@endif
        </{{ $tag }}>
    @endforeach
</div>
