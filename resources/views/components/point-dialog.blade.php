@props([
    // One entry of MeetupPresets::WORDS: what this kind of point is called, and its example words.
    'words',
    // The saved point being changed, or null for a new one.
    'editing' => null,
    'province' => '',
    'municipality' => '',
    'towns' => [],
    'always' => false,
    'image' => null,
    // A trip with no Philippine stop has no towns to pick from, so its form asks for the address only.
    'askTown' => true,
])

{{--
    The form that makes or changes one saved point, in a dialog over the page. The points page and the trip form's own "add a point"
    both draw it, and each component behind it saves with the same EditsPoint trait, so a point is made the same way wherever the
    host is. It runs `save` and `cancel` on whichever Livewire component it sits in.
--}}
<x-form-dialog :title="$editing ? 'Edit '.$words['one'] : 'Add a '.$words['one']" :sub="$words['dialog']" dusk="spot-dialog">
    <form wire:submit="save" id="spot-form" x-data="spotPin" class="space-y-5">
        <div>
            <label for="spot-label" class="field-label">Name</label>
            {{-- A name typed into the trip form's search arrives here already filled in. Focus from the keyboard selects all of it, and the next key
                 would replace it, so the caret goes to the end the first time the box is focused. --}}
            <input id="spot-label" wire:model="label" type="text" maxlength="80" autofocus placeholder="{{ $words['name'] }}" class="field" dusk="spot-label"
                   x-on:focus.once="setTimeout(() => $el.setSelectionRange($el.value.length, $el.value.length))">
            @error('label')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
        </div>

        @if($askTown)
            <x-location-picker province-path="province" municipality-path="municipality_id" :province="$province" :municipality="$municipality" :towns="$towns" dusk="preset" />
        @endif

        <div>
            <label for="spot-address" class="field-label">{{ $askTown ? 'Rest of the address' : 'Address' }} <span class="font-normal text-ink-soft">· optional</span></label>
            <input id="spot-address" wire:model="address" type="text" placeholder="{{ $askTown ? 'Street, barangay, landmark' : 'Street, city, landmark' }}" class="field">
            @error('address')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="spot-note" class="field-label">Note <span class="font-normal text-ink-soft">· optional</span></label>
            <input id="spot-note" wire:model="note" type="text" placeholder="{{ $words['note'] }}" class="field">
            @error('note')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
        </div>

        {{-- The pin. Google Maps is where a host finds the spot and copies its coordinates, so the button to it sits here,
             above the two boxes it fills. --}}
        @php($mapsKey = \App\Support\GoogleMaps::key())
        <fieldset>
            <legend class="field-label">Map pin <span class="font-normal text-ink-soft">· optional</span></legend>

            @if($mapsKey)
                {{-- With a Maps key the host finds the spot by name or taps it on a map. The search and the map are built by the browser
                     (resources/js/pin-picker.js), so Livewire is told to leave this box alone. --}}
                <p class="mb-3 text-sm text-ink-soft">Joiners get a map to this spot. Search for it, or tap the map where it is. Drag the pin to adjust.</p>

                <div x-data="pinPicker({{ \Illuminate\Support\Js::from($mapsKey) }})" x-init="start()" x-on:maps-failed.document="fail()" wire:ignore dusk="pin-picker">
                    <p class="field-label">Search for the spot</p>
                    {{-- Google draws the search box itself and it has no outline of its own until it is clicked, so this gives it one. --}}
                    <div x-ref="search" class="mb-3 overflow-hidden rounded-xl border border-ink/20 bg-white focus-within:border-ink/50"></div>
                    <div x-ref="map" class="h-60 w-full overflow-hidden rounded-xl bg-ink/5" aria-label="Map: tap where the spot is"></div>
                    <p x-show="failed" x-cloak class="mt-2 text-sm text-terra" role="alert">The map did not load. Enter the coordinates below instead.</p>
                </div>

                <details id="spot-coords" wire:ignore.self class="mt-3" @if($errors->has('lat') || $errors->has('lng')) open @endif>
                    <summary class="cursor-pointer text-sm font-medium text-ink/75">Enter coordinates yourself</summary>
                    <div class="mt-3">
            @else
                <p class="mb-3 text-sm text-ink-soft">Joiners get a map to this spot. Find it on Google Maps, click it, then click the coordinates to copy them and paste them below.</p>
            @endif

            <a href="https://www.google.com/maps" target="_blank" rel="noopener noreferrer" dusk="open-maps" class="con-btn"
               x-on:click="$el.href = mapsUrl()" x-on:auxclick="$el.href = mapsUrl()">
                <x-icon.pin class="h-4 w-4" />
                <span x-text="pin() ? 'Check the pin on Google Maps' : 'Open Google Maps'">Open Google Maps</span>
                <span aria-hidden="true">↗</span><span class="sr-only">(opens in a new tab)</span>
            </a>

            <div class="mt-3.5 grid grid-cols-2 gap-3.5">
                <div>
                    <label for="spot-lat" class="field-label">Latitude</label>
                    <input id="spot-lat" wire:model="lat" x-on:input="splitPin()" type="text" inputmode="decimal" placeholder="14.6220" class="field" dusk="spot-lat">
                    @error('lat')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="spot-lng" class="field-label">Longitude</label>
                    <input id="spot-lng" wire:model="lng" x-on:input="splitPin()" type="text" inputmode="decimal" placeholder="121.0530" class="field" dusk="spot-lng">
                    @error('lng')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
                </div>
            </div>
            <p class="mt-2 text-sm text-ink-soft">Google Maps copies both numbers together, like 14.6220, 121.0530. Paste them into either box and they split.</p>
            @if($mapsKey)
                    </div>
                </details>
            @endif
        </fieldset>

        <div>
            @if($editing?->image_url && ! $image)
                <div class="mb-3 flex items-center gap-3">
                    <img src="{{ $editing->image_url }}" alt="" class="h-16 w-24 shrink-0 rounded-lg object-cover">
                    <p class="text-sm text-ink-soft">This is the photo now. Add another below to replace it.</p>
                </div>
            @endif
            <x-upload wire:model="image" label="Photo of the spot" :multiple="false" :max="1" />
            @error('image')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
        </div>

        <div class="flex items-center gap-3 rounded-xl bg-canvas px-4 py-2">
            <span class="min-w-0 flex-1">
                <span id="spot-always-label" class="block text-sm font-semibold">Choose on every new trip</span>
                <span class="block text-[13px] leading-snug text-ink-soft">A new trip starts with this {{ $words['one'] }} already chosen.</span>
            </span>
            <button type="button" role="switch" aria-checked="{{ $always ? 'true' : 'false' }}" aria-labelledby="spot-always-label" wire:click="$toggle('always')" dusk="spot-always"
                    class="group -mr-1 grid h-11 w-14 shrink-0 place-items-center rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                <span @class(['relative h-6 w-11 rounded-full transition-colors', 'bg-pine' => $always, 'bg-ink/30' => ! $always])>
                    <span @class(['absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform', 'translate-x-[22px]' => $always, 'translate-x-0.5' => ! $always])></span>
                </span>
            </button>
        </div>
    </form>

    <x-slot:footer>
        <button type="button" x-on:click="quit()" class="con-btn" dusk="cancel-spot">Cancel</button>
        <button type="submit" form="spot-form" wire:loading.attr="disabled" wire:target="save,image" dusk="save-spot" class="con-btn con-btn-primary">
            {{ $editing ? 'Save changes' : 'Add '.$words['one'] }}
        </button>
    </x-slot:footer>
</x-form-dialog>
