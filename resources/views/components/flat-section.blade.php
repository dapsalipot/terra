@props([
    'title',
    'sub' => null,
    // Only the console's cards go white while a field has focus; a flat section has no surface to lift. Taken so a page can pass
    // the same attributes to either kind.
    'lift' => false,
])

{{--
    A part of a page on the public site, divided from the next by a line instead of a box.

    The console's parts are cards (x-card). The public site keeps its flat page: a heading, a muted line and the rows, with only a
    hairline between parts, because there the page itself is the off-white surface and a card would be a box on a box.
--}}
<section {{ $attributes->class('border-t border-ink/10 pt-6 mt-7 first:border-t-0 first:pt-0 first:mt-0') }}>
    <div class="mb-4">
        <h2 class="tracking-tight font-semibold text-xl">{{ $title }}</h2>
        @if($sub)<p class="mt-0.5 text-sm text-ink/65">{{ $sub }}</p>@endif
    </div>

    {{ $slot }}
</section>
