{{--
    The offer of the tour, on a new host's or joiner's dashboard until they have answered it. Only the answer is kept (see
    User::markWelcomed): a card left alone is there next time, and is gone for good after either button.

    Both buttons put the keyboard on this component's own box first, which stays when the card goes. A keyboard user left on a button that is no
    longer there has lost their place; the tour, which takes the keyboard into its own card and gives it back when it ends, gives it back here.
    The box, not the page's <main>: a focusable <main> would be what every pop-up inside it loses the focus to (see PopupKeyboardTest).
--}}
<div x-data tabindex="-1" class="focus:outline-none" dusk="welcome-root">
    @if($offer)
        {{-- A host's console is a white page of off-white cards, so the card is one of them; a joiner's page is off-white, so the card is white. --}}
        <section aria-labelledby="welcome-title" dusk="welcome"
                 class="mb-6 rounded-2xl border border-ink/10 p-5 sm:flex sm:items-center sm:justify-between sm:gap-6 {{ $offer === 'host' ? 'bg-canvas' : 'bg-white' }}">
            <div class="min-w-0">
                <h2 id="welcome-title" class="text-base font-semibold leading-6 tracking-tight">Welcome to joinr.ph</h2>
                <p class="mt-0.5 max-w-xl text-sm leading-relaxed text-ink/70">
                    {{ $offer === 'host' ? 'Want a one-minute tour of where things are in your console?' : 'Want a one-minute tour of where things are?' }}
                    You can take it again from Help whenever you like.
                </p>
            </div>

            <div class="mt-4 flex shrink-0 items-center gap-2 sm:mt-0">
                <button type="button" dusk="welcome-tour" class="con-btn con-btn-primary"
                        x-on:click="$root.focus({ preventScroll: true }); $dispatch('coach-start'); $wire.answered()">Take the 1-minute tour</button>
                <button type="button" dusk="welcome-skip" class="con-btn"
                        x-on:click="$root.focus({ preventScroll: true }); $wire.answered()">Skip</button>
            </div>
        </section>
    @endif
</div>
