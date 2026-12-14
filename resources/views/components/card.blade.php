@props([
    // What this part of the page is. Left off, the card is only a surface for a list the page's own header already names.
    'title' => null,
    // One quiet line under the title, saying what the part is for.
    'sub' => null,
    // Classes for that line, e.g. `max-sm:hidden` where a phone has no room for it.
    'subClass' => '',
    // A link at the far end of the header to the full list behind this part: [label, href].
    'more' => null,
    // Rows or a table running to the card's edges, divided from the header by a line, instead of padded content.
    'flush' => false,
    // Goes white, raised a little, while a field or button inside has focus: the part you are working in. For forms; a card that
    // only lists things stays off-white.
    'lift' => false,
    // The name of an x-icon.*. It makes the joiner-facing header: a bigger title beside its icon, ruled off from what the card
    // holds, so a name is never mistaken for content. The consoles leave it off and keep their quieter header.
    'icon' => null,
])

{{--
    A part of a console page, the admin's or the host's: the title, a muted line about it, and what it holds, on one surface.

    The console used to put a title above a card and a number inside it, so a page read as a heap of boxes with no names.
    Here the name is inside the box it belongs to. The line under it is the quietest grey that still reads (ink-soft), small
    and plain, so a page of cards explains itself without every card shouting. Nothing is boxed inside a card: a
    list is rows divided by lines, and a figure is a cell, never another card.
--}}
@php($label = $title ? 'card-'.\Illuminate\Support\Str::slug($title) : null)
<section {{ $attributes->class(['card', 'card-lift' => $lift, 'overflow-hidden' => $flush]) }} @if($label) aria-labelledby="{{ $label }}" @endif>
    @if($title)
        <header @class(['flex items-start justify-between gap-4 px-5 pt-5', 'border-b border-ink/10 pb-4' => $flush || $icon, 'pb-3' => ! $flush && ! $icon])>
            <div class="flex min-w-0 gap-3 {{ $sub ? 'items-start' : 'items-center' }}">
                @if($icon)<x-icon-tile :icon="$icon" />@endif
                <div class="min-w-0">
                    <h2 id="{{ $label }}" @class(['leading-6 tracking-tight', 'text-xl font-bold' => $icon, 'text-base font-semibold' => ! $icon])>{{ $title }}</h2>
                    @if($sub)<p class="mt-0.5 max-w-2xl leading-5 text-ink-soft {{ $icon ? 'text-sm' : 'text-[13px]' }} {{ $subClass }}">{{ $sub }}</p>@endif
                </div>
            </div>
            @if($more)
                {{-- Padding with an equal negative margin: a 44px target that takes no more room than the words. --}}
                <a href="{{ $more[1] }}" wire:navigate
                   class="-my-3 inline-flex shrink-0 items-center gap-1 py-3 text-sm font-semibold text-pine underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                    {{ $more[0] }}
                    <svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 6l6 6-6 6"/></svg>
                </a>
            @endif
        </header>
    @endif

    @if($flush)
        {{ $slot }}
    @else
        <div @class(['px-5 pb-5', 'pt-5' => ! $title, 'pt-4' => $title && $icon])>{{ $slot }}</div>
    @endif
</section>
