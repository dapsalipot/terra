@props([
    // A slug from App\Support\Glossary: the word this "?" explains. Its line is read from there, so the "?" and the Help page cannot disagree.
    'term',
])

{{--
    A small "?" beside a word a new host or joiner may not know. It opens that word's line from the Glossary right where it stands, pushing what
    is below it down, and a second tap closes it. Nothing floats: on a phone a floating panel would cover the very setting it explains.

    Phrasing content only (spans), so it can end a sentence inside a <p> as well as sit beside a heading. The wrapper is `contents`, so in a
    `flex flex-wrap` row the button and the panel are the row's own children: the panel is basis-full and order-last, which drops it onto a
    line of its own at the end of that row, whatever else the row holds.

    The "?" is 20px to look at and 44px to hit: the button's padding is the target, and its negative margin takes it back out of the layout.
    A term appears once on a page, so its id is the term's.
--}}
@php($entry = \App\Support\Glossary::get($term))
@php($id = 'hint-'.$term)

<span x-data="{ open: false }" class="contents"
      @keydown.escape="if (open) { $event.stopPropagation(); open = false; $refs.ask.focus() }">
    <button type="button" x-ref="ask" @click="open = ! open" aria-expanded="false" :aria-expanded="open" aria-controls="{{ $id }}"
            aria-label="About {{ $entry['term'] }}" dusk="{{ $id }}"
            class="group -m-3 inline-grid h-11 w-11 shrink-0 place-items-center rounded-full align-middle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
        <span :class="{ 'bg-ink/[.07]': open }"
              class="grid h-5 w-5 place-items-center rounded-full text-xs font-semibold leading-none text-ink/75 ring-1 ring-inset ring-ink/55 transition-colors group-hover:bg-ink/[.07]"
              aria-hidden="true">?</span>
    </button>
    {{-- A click anywhere else closes it; a click on the "?" itself is the button's own toggle, so it is left out here or it would close and reopen. --}}
    <span id="{{ $id }}" x-show="open" x-cloak x-transition.opacity.duration.150ms
          @click.outside="if (! $refs.ask.contains($event.target)) open = false"
          class="order-last my-2 block basis-full border-l-2 border-moss/40 pl-3 text-sm font-normal leading-relaxed text-ink/75" dusk="{{ $id }}-text">
        <b class="font-semibold text-ink">{{ $entry['term'] }}.</b> {{ $entry['text'] }}
    </span>
</span>
