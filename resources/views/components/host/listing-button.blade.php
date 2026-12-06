@props([
    'groupKey',          // the offering's key on the page: its trip group, or `solo-{id}` for a trip with none
    'state',             // Index::listing(): label, kind, current, mixed
    'reach',             // what a choice reaches, in words: "all 2 schedules of Pulag Sunrise"
])

{{--
    Who can find the offering, said first and changed from the same place.

    It used to be a blank menu that went back to its prompt after Apply, so nothing on the card said how the trip was
    listed now. The button states it ("Everyone", "Link only", "Followers first until 5 Dec"); pressing it opens the
    choices, and Apply sends the one picked.

    A pick is held, never sent: on Windows and Linux every arrow key on a radio group changes the pick, and a control
    that saved on change would re-list a trip on a stray keystroke. Apply is off until there is a pick, sends it and
    clears it, closes the panel and puts focus back on the button, because the button that was just pressed has gone.

    Followers first comes in three lengths, so it is one choice with a window picked under it. The panel is in the page
    while closed, hidden, so it is not drawn again each time it opens. An offering with no schedule still up has none:
    nobody can see a taken-down trip, however it is listed.
--}}
@php
    $panel = 'listing-'.$groupKey;
    $choice = 'flex cursor-pointer items-start gap-3 rounded-xl border border-ink/12 px-3.5 py-3 has-[:checked]:border-moss has-[:checked]:bg-moss/[.07] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-moss/60 hover:border-ink/25';
@endphp

<div x-data="{ open: false, choice: '' }" wire:key="listing-{{ $groupKey }}"
     @click.outside="open = false"
     @focusin.window="if (open && ! $el.contains($event.target)) open = false"
     @keydown.escape.window="if (open) { open = false; choice = ''; $refs.trigger.focus() }"
     {{ $attributes->class('relative w-full sm:w-auto') }}>
    <button type="button" x-ref="trigger" dusk="visibility-state-{{ $groupKey }}"
            @click="open = ! open; if (open) $afterShow(() => $refs.panel.scrollIntoView({ block: 'nearest' }))"
            aria-haspopup="true" aria-expanded="false" :aria-expanded="open" aria-controls="{{ $panel }}"
            @class([
                'flex items-center gap-3 rounded-xl border px-3.5 py-2 min-h-[52px] text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60',
                'w-full sm:w-auto sm:min-w-[15rem]',
                'border-ink/15 bg-surface hover:border-moss' => $state['kind'] === 'public',
                'border-amber/40 bg-amber/10 hover:border-amber' => $state['kind'] !== 'public',
            ])>
        <svg viewBox="0 0 24 24" class="h-5 w-5 shrink-0 text-moss" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            @if($state['kind'] === \App\Support\Visibility::LINK)
                <path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>
            @elseif($state['kind'] === \App\Support\Visibility::FOLLOWERS)
                <path d="M12 6.5a3 3 0 1 1 0 6 3 3 0 0 1 0-6zM6.5 19c0-2.8 2.4-4.5 5.5-4.5s5.5 1.7 5.5 4.5"/>
            @else
                <circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.4 2.4 3.4 5.2 3.4 8.5S14.4 18.1 12 20.5C9.6 18.1 8.6 15.3 8.6 12S9.6 5.9 12 3.5z"/>
            @endif
        </svg>
        <span class="min-w-0 flex-1">
            <span class="block text-xs text-ink/65">Who can see it</span>
            <span class="block text-sm font-semibold leading-snug">{{ $state['label'] }}</span>
        </span>
        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/65 transition-transform" :class="open && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    </button>

    {{-- It opens under the button, which can be low on the screen: scrolled into view when it opens, clear of a phone's tab bar. --}}
    <div x-show="open" x-cloak x-ref="panel" id="{{ $panel }}" role="group" aria-label="Who can see {{ $reach }}"
         class="absolute right-0 top-full z-30 mt-2 w-full max-w-[calc(100vw-2.5rem)] scroll-mb-24 rounded-2xl border border-ink/10 bg-surface p-4 shadow-[0_24px_60px_-20px_rgba(31,28,21,.45)] sm:w-[24rem]">
        <fieldset dusk="visibility-{{ $groupKey }}" aria-label="Who can see it, for {{ $reach }}">
            <legend class="text-sm font-semibold">Who can see it</legend>
            <p class="mt-0.5 mb-3 text-sm text-ink/65">Applies to {{ $reach }}.</p>

            <div class="space-y-2">
                <label class="{{ $choice }}">
                    <input type="radio" name="listing-{{ $groupKey }}" value="{{ \App\Support\Visibility::PUBLIC }}" x-model="choice" class="mt-1 h-4 w-4 shrink-0 accent-moss focus:outline-none">
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold">{{ \App\Support\Visibility::CATALOG[\App\Support\Visibility::PUBLIC] }}@if($state['current'] === \App\Support\Visibility::PUBLIC) <span class="ml-1 font-normal text-ink/65">· now</span>@endif</span>
                        <span class="block text-sm text-ink/65">Shown in discovery to anyone.</span>
                    </span>
                </label>

                <div class="{{ $choice }} !cursor-default flex-col !gap-2 has-[:checked]:border-moss">
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold">{{ \App\Support\Visibility::CATALOG[\App\Support\Visibility::FOLLOWERS] }}@if($state['kind'] === \App\Support\Visibility::FOLLOWERS) <span class="ml-1 font-normal text-ink/65">· now</span>@endif</span>
                        <span class="block text-sm text-ink/65">Your followers see it first, then everyone. Pick how long.</span>
                    </span>
                    <span class="flex flex-wrap gap-2">
                        @foreach(\App\Support\Visibility::WINDOWS as $window => [, $windowLabel])
                            <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 rounded-full border border-ink/15 bg-surface px-3.5 text-sm font-semibold has-[:checked]:border-moss has-[:checked]:bg-moss/[.12] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-moss/60 hover:border-ink/30">
                                <input type="radio" name="listing-{{ $groupKey }}" value="{{ \App\Support\Visibility::FOLLOWERS }}:{{ $window }}" x-model="choice" class="h-4 w-4 shrink-0 accent-moss focus:outline-none">
                                {{ $windowLabel }}
                            </label>
                        @endforeach
                    </span>
                </div>

                <label class="{{ $choice }}">
                    <input type="radio" name="listing-{{ $groupKey }}" value="{{ \App\Support\Visibility::LINK }}" x-model="choice" class="mt-1 h-4 w-4 shrink-0 accent-moss focus:outline-none">
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold">{{ \App\Support\Visibility::CATALOG[\App\Support\Visibility::LINK] }}@if($state['current'] === \App\Support\Visibility::LINK) <span class="ml-1 font-normal text-ink/65">· now</span>@endif</span>
                        <span class="block text-sm text-ink/65">Left out of discovery. Anyone with the link can still open it.</span>
                    </span>
                </label>
            </div>
        </fieldset>

        <div class="mt-4 flex items-center justify-end gap-2">
            <button type="button" @click="open = false; choice = ''; $refs.trigger.focus()" class="con-btn">Cancel</button>
            <button type="button" dusk="visibility-apply-{{ $groupKey }}"
                    aria-label="Apply to {{ $reach }}"
                    :disabled="choice === ''"
                    @click="$wire.setVisibility('{{ $groupKey }}', choice); choice = ''; open = false; $refs.trigger.focus()"
                    class="con-btn con-btn-primary disabled:opacity-40 disabled:cursor-not-allowed">
                Apply
            </button>
        </div>
    </div>
</div>
