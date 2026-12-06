@props([
    'title',
    // A link in the corner for the full list behind this section: [label, href].
    'more' => null,
    'sub' => null,
    // Wrap the content in one surface. Off by default: most sections are just a heading and rows, and a
    // section that is also a card is how a page ends up as boxes inside boxes.
    'card' => false,
])

{{--
    A part of a page, divided from the next by a line instead of a box.

    The console had a card for every thing, and cards inside the cards: a stat box, a calendar box, a box
    for each trip in it. Everything weighed the same, so nothing was the point of the page. A section is
    only a heading and its rows; the hairline above is the only furniture it brings. Where a surface does
    help (a form, a calendar), say `card`, once, at the outermost level.
--}}
<section {{ $attributes->class('border-t border-ink/10 pt-6 mt-7 first:border-t-0 first:pt-0 first:mt-0') }}>
    <div class="flex items-end justify-between gap-4 mb-4">
        <div class="min-w-0">
            <h2 class="tracking-tight font-semibold text-xl">{{ $title }}</h2>
            @if($sub)<p class="mt-0.5 text-sm text-ink/65">{{ $sub }}</p>@endif
        </div>
        @if($more)
            <a href="{{ $more[1] }}" wire:navigate
               class="shrink-0 -my-3 inline-flex items-center gap-1 py-3 text-sm font-semibold text-pine underline-offset-4 hover:underline">
                {{ $more[0] }}
                <svg viewBox="0 0 24 24" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 6l6 6-6 6"/></svg>
            </a>
        @endif
    </div>

    @if($card)
        <div class="glass-card overflow-hidden">{{ $slot }}</div>
    @else
        {{ $slot }}
    @endif
</section>
