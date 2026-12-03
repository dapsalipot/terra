{{--
    Search only. The chosen destinations are rendered by the wizard itself, because each one owns its own nights and its
    own trail detail, content this component has no business knowing about.
--}}
<div class="relative" x-on:click.outside="$wire.q !== '' && ($wire.q = '')">
    <input wire:model.live.debounce.250ms="q" x-ref="search" x-on:keydown.escape="$wire.q = ''" type="text" dusk="destination-search"
           autocomplete="off" aria-label="Search a destination" placeholder="Search a destination — try &ldquo;pulag&rdquo;" class="field">

    {{-- Said aloud as the list changes; the list itself is below the box, which a screen reader does not move to. --}}
    <p class="sr-only" aria-live="polite">
        @if($searching)
            @if($results->isEmpty())
                No places found.
            @elseif($results->count() >= $shown)
                {{ $results->count() }} places shown. Type more to narrow them.
            @else
                {{ $results->count() }} {{ \Illuminate\Support\Str::plural('place', $results->count()) }} found.
            @endif
        @endif
    </p>

    @if($searching)
        <div class="absolute inset-x-0 z-20 mt-1 max-h-72 overflow-y-auto rounded-xl border border-ink/12 bg-surface shadow-lg">
            @if($results->isNotEmpty())
                <ul>
                    @foreach($results as $place)
                        <li wire:key="place-option-{{ $place->id }}">
                            {{-- Names are typed by hosts: they are only ever printed here, never put in an expression. --}}
                            <button type="button" wire:click="pick({{ $place->id }})" dusk="place-option-{{ $place->id }}"
                                    class="flex min-h-[44px] w-full items-center gap-3 px-4 py-3 text-left hover:bg-ink/[.03]">
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold">{{ $place->name }}</span>
                                    <span class="block text-sm text-ink/65">{{ $place->locationLabel() ?? $place->country }}</span>
                                </span>
                                <span class="shrink-0 text-[11px] font-bold uppercase tracking-wide text-ink/65">{{ \App\Support\PlaceCategories::label($place->category) }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="px-4 py-3.5 text-sm text-ink/65">No places found.</p>
            @endif

            {{-- Held at the foot of the list, so a long list of matches cannot hide the way to add a missing one. The name
                 is read from the box, not from $wire.q: the model trails what is typed by the debounce and a round trip. --}}
            @if(config('joinr.allow_unlisted_places'))
                <button type="button" dusk="add-place-open"
                        x-on:click="$dispatch('open-add-place', { name: $refs.search.value }); $wire.q = ''"
                        class="sticky bottom-0 flex min-h-[44px] w-full items-center gap-2.5 border-t border-ink/10 bg-surface px-4 py-3.5 text-left font-semibold text-pine hover:bg-cream">
                    <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    Not on the list? Add it
                </button>
            @else
                <p class="sticky bottom-0 border-t border-ink/10 bg-surface px-4 py-3.5 text-sm text-ink/70">
                    Not on the list? Email <a href="mailto:{{ config('mail.from.address') }}" class="font-semibold text-pine underline">{{ config('mail.from.address') }}</a> the spot's name and town.
                </p>
            @endif
        </div>
    @endif
</div>
