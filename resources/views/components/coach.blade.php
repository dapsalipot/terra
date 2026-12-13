{{--
    The site tour's ring and card. resources/js/coach.js is how it behaves, App\Support\Coach says what it walks through.

    Mounted once in each layout that has navigation to walk through, and it draws nothing for a guest or an admin. Nothing is on screen until
    the `coach-start` event: the Welcome card's button sends it, and so does Replay on the Help page.

    The page behind is not made inert. The card is a dialog that does not hold a screen reader in it (aria-modal is false), so the navigation it
    is talking about can still be read; the keyboard is held in the card by x-trap, and Escape or Skip ends the tour. The ring's shadow is the dim,
    and a clear sheet under the card takes the clicks, so the part pointed at is looked at and not used.
--}}
@php($stops = \App\Support\Coach::stops(auth()->user()))

@if($stops)
    <div x-data="coach(@js($stops))" dusk="coach-root"
         x-on:coach-start.window="start()"
         {{-- A link followed, or a redirect, takes the page away: the tour ends with it and gives the page its scroll back. --}}
         x-on:livewire:navigating.window="close()"
         x-on:resize.window.debounce.100ms="resized()">

        {{-- A click on it does nothing, and in particular does not take the focus off the card, which is where Escape and Enter are heard. --}}
        <div x-show="open" x-cloak x-on:mousedown.prevent class="fixed inset-0 z-[70]" aria-hidden="true" dusk="coach-ring">
            <div class="coach-ring" :style="{ top: ring.top + 'px', left: ring.left + 'px', width: ring.width + 'px', height: ring.height + 'px' }"></div>
        </div>

        {{-- tabindex keeps the focus in the card after a click on its words, so Escape still reaches it. Next has the focus to begin with,
             and keeps it from stop to stop, so Enter walks the tour. --}}
        <div x-ref="card" x-show="open" x-cloak tabindex="-1" role="dialog" aria-modal="false" aria-labelledby="coach-title" dusk="coach"
             x-trap="held"
             x-on:keydown.escape.stop="close()"
             x-bind:style="card"
             class="confirm-pop fixed z-[71] w-80 rounded-2xl bg-surface p-5 text-ink shadow-2xl ring-1 ring-ink/10 focus:outline-none max-md:w-auto">
            {{-- Said again to a screen reader at each stop, as the words change under a focus that has not moved. --}}
            <div aria-live="polite">
                <p class="text-xs font-semibold text-ink/70" x-text="`${at + 1} of ${list.length}`" dusk="coach-count"></p>
                <h2 id="coach-title" class="mt-1 text-base font-semibold leading-snug" x-text="step.title" dusk="coach-title"></h2>
                <p class="mt-1.5 text-sm leading-relaxed text-ink/75" x-text="step.text" dusk="coach-text"></p>
            </div>

            <div class="mt-4 flex items-center gap-2">
                <button type="button" x-show="! last" x-on:click="close()" dusk="coach-skip"
                        class="-ml-2 inline-flex min-h-[44px] items-center rounded-xl px-2 text-sm font-semibold text-ink/70 hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">Skip tour</button>
                <span class="flex-1"></span>
                <button type="button" x-show="at > 0" x-on:click="back()" dusk="coach-back" class="con-btn">Back</button>
                <button type="button" x-ref="next" x-on:click="next()" autofocus dusk="coach-next" class="con-btn con-btn-primary" x-text="last ? 'Done' : 'Next'">Next</button>
            </div>
        </div>
    </div>
@endif
