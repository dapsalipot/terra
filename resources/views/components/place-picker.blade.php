@props(['places', 'destinations'])
@php($chosen = collect($destinations)->pluck('place_id')->filter()->all())

{{--
    Search only. The chosen destinations are rendered by the wizard itself, because each
    one now owns its own nights and its own trail detail — content this component has no
    business knowing about.
--}}
<div x-data="{ q: '', open: false }" class="relative">
    <input x-model="q" @focus="open = true" @click.outside="open = false" type="text" dusk="destination-search"
           placeholder="Search a destination — try &ldquo;pulag&rdquo;" class="field">

    <div x-show="open && q.length > 0" x-transition.opacity x-cloak
         class="absolute z-20 inset-x-0 mt-1 max-h-72 overflow-y-auto rounded-xl border border-ink/12 bg-surface shadow-lg">
        @foreach($places as $place)
            @continue(in_array($place->id, $chosen, true))
            {{-- The name is read from a data attribute, never written into the script: hosts type place names. --}}
            <button type="button" wire:click="addDestination({{ $place->id }})" @click="q = ''; open = false"
                    dusk="place-option-{{ $place->id }}"
                    data-search="{{ Str::lower($place->name.' '.$place->country) }}"
                    x-show="$el.dataset.search.includes(q.toLowerCase())"
                    class="flex w-full items-center gap-3 px-4 py-3.5 text-left hover:bg-ink/[.03]">
                <span class="font-semibold">{{ $place->name }}</span>
                <span class="text-sm text-ink/65">{{ $place->country }}</span>
                <span class="ml-auto text-[11px] font-bold uppercase tracking-wide text-ink/65">{{ $place->category }}</span>
            </button>
        @endforeach

        {{-- Held at the foot of the list, so a long list of matches cannot hide the way to add a missing one. --}}
        <button type="button" dusk="add-place-open"
                x-on:click="$dispatch('open-add-place', { name: q }); q = ''; open = false"
                class="sticky bottom-0 flex w-full items-center gap-2.5 border-t border-ink/10 bg-surface px-4 py-3.5 text-left font-semibold text-pine hover:bg-cream">
            <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Add a new place
        </button>
    </div>
</div>
