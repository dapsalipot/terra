@props([
    'title',
    'summary' => null,      // one-line state shown while collapsed — the whole point of the pattern
    'badge' => null,        // short count, e.g. "6 added"
    'open' => false,
    'optional' => false,
    'icon' => null,         // 24px path data
])

@php($id = 'card-'.\Illuminate\Support\Str::slug($title))

{{--
    Collapsible section. A long form is only usable if the parts you are not
    filling in right now collapse to a single readable line, so the summary is
    required reading, not decoration.

    Flat on purpose: the parent draws one hairline between these, so three of them read as three
    rows in a list, not three boxes. The icon is a plain glyph, no tile, and an open section needs
    no shadow because its own content is what changes.
--}}
<section x-data="{ open: @js($open) }">
    <h3>
        <button type="button" x-on:click="open = !open" :aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $id }}" dusk="{{ $id }}"
                class="w-full flex items-center gap-3.5 py-4 min-h-[64px] text-left rounded-lg hover:bg-ink/[.02] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
            @if($icon)
                <svg viewBox="0 0 24 24" class="w-5 h-5 shrink-0 transition-colors" :class="open ? 'text-moss' : 'text-ink/50'" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
            @endif

            <span class="flex-1 min-w-0">
                <span class="block font-semibold leading-tight">
                    {{ $title }}
                    @if($optional)<span class="font-normal text-ink/65 text-sm">— optional</span>@endif
                </span>
                @if($summary)
                    <span x-show="!open" class="block text-sm text-ink/65 truncate mt-0.5">{{ $summary }}</span>
                @endif
            </span>

            @if($badge)
                <span x-show="!open" class="shrink-0 rounded-full bg-moss/12 text-pine px-2.5 py-1 text-xs font-bold">{{ $badge }}</span>
            @endif

            <svg viewBox="0 0 24 24" class="w-4 h-4 shrink-0 text-ink/50 transition-transform duration-200" :class="open && 'rotate-180'"
                 fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
        </button>
    </h3>

    <div x-show="open" x-collapse id="{{ $id }}" x-cloak>
        <div class="pb-6 pt-1">{{ $slot }}</div>
    </div>
</section>
