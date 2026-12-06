@props([
    'trip',     // the schedule this menu is for
    'when',     // how its date reads, so the button says which row it belongs to
])

{{--
    The things a host does to a schedule now and then: look at its public page and hand out its link. The two they do every
    time, the roster and Edit, are buttons on the row; these sit behind one more button so a row is not four equal ones.

    A taken-down trip's page and QR code are 404s, so there is nothing to offer and no menu.

    It opens like the share panel does: Escape, a click elsewhere or focus moving on closes it. The share panel inside it
    is its own panel, opening out of its row. The Escape that closes both is heard by this menu first, so focus lands on
    this menu's button rather than on a row that has just gone.
--}}
@unless($trip->isTakenDown())
    <div x-data="{ open: false }" @click.outside="open = false"
         @focusin.window="if (open && ! $el.contains($event.target)) open = false"
         @keydown.escape.window="if (open) { open = false; $refs.trigger.focus() }"
         class="relative">
        <button type="button" x-ref="trigger" @click="open = ! open" dusk="date-menu-{{ $trip->id }}"
                aria-haspopup="true" aria-expanded="false" :aria-expanded="open" aria-controls="date-menu-{{ $trip->id }}"
                aria-label="More for the schedule of {{ $when }}"
                class="grid h-11 w-11 place-items-center rounded-full border border-ink/15 bg-surface hover:border-moss transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor" aria-hidden="true"><circle cx="5.5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="18.5" cy="12" r="1.6"/></svg>
        </button>

        <div x-show="open" x-cloak id="date-menu-{{ $trip->id }}" role="group" aria-label="More for the schedule of {{ $when }}"
             class="absolute right-0 top-full z-30 mt-2 w-60 max-w-[calc(100vw-2.5rem)] rounded-2xl border border-ink/10 bg-surface p-1.5 shadow-[0_24px_60px_-20px_rgba(31,28,21,.45)]">
            <a href="{{ route('trips.show', $trip) }}" wire:navigate dusk="view-{{ $trip->id }}"
               class="flex w-full items-center gap-3 rounded-xl px-3 min-h-[44px] text-sm font-semibold hover:bg-ink/5 transition-colors">
                <svg viewBox="0 0 24 24" class="h-5 w-5 shrink-0 text-ink/65" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/></svg>
                View public page
            </a>
            <x-share-panel row :url="route('trips.show', $trip)" :title="$trip->title" :qr="route('host.trips.qr', $trip)" />
        </div>
    </div>
@endunless
