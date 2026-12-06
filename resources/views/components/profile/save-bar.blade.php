@props(['dirty' => false])

{{--
    The one way to keep what was changed. It is only there while something has changed, so a page that is saved has no Save button
    to wonder about, and the long page it used to sit at the bottom of is not needed to find it: the bar rides the bottom of the
    screen (clear of a phone's tab bar) while there is something to save.
--}}
@if($dirty)
    {{--
        The bar covers the bottom of the screen, so a control that is scrolled to the bottom edge (by Tab, or by a script) has to stop short of
        it or it would sit under the bar, focused and out of sight. On a phone the bar also clears the tab bar, so it sits higher.
        The style goes with the bar and leaves with it.
    --}}
    <style>
        html { scroll-padding-bottom: 7rem; }
        @media (max-width: 767px) { html { scroll-padding-bottom: 11rem; } }
    </style>
    <div dusk="save-bar" role="region" aria-label="Unsaved changes"
         class="sticky bottom-24 z-20 mt-6 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-2xl border border-ink/15 bg-white px-4 py-3 shadow-[0_18px_40px_-22px_rgba(31,28,21,.45)] md:bottom-4">
        <p class="text-sm font-semibold">Unsaved changes <span class="font-normal text-ink-soft">· your page keeps what it had until you save</span></p>
        <div class="flex items-center gap-2">
            <button type="button" wire:click="discard" dusk="discard-profile" class="con-btn">Discard</button>
            <button type="submit" dusk="save-profile" wire:loading.attr="disabled" class="con-btn con-btn-primary">
                <span wire:loading.remove wire:target="save">Save changes</span>
                <span wire:loading wire:target="save">Saving…</span>
            </button>
        </div>
    </div>
@endif
