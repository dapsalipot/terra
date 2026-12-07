{{--
    Meetup points: the spots a host uses again, one card each, and the form to add or change one in a dialog.

    The form used to sit above the list, so a host who only wanted to read the list scrolled past it, and editing meant the
    list's own form changing under them. A card is a spot and nothing else; the dialog is the form and nothing else.
--}}
<div>
    <x-page-header title="Meetup points" icon="M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z" sub="Save the spots you use often, then pick them when you post a trip.">
        <x-slot:actions>
            <button type="button" wire:click="create" dusk="add-spot" class="con-btn con-btn-primary">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Add a spot
            </button>
        </x-slot:actions>
    </x-page-header>

    <div>
        {{-- Nothing to search or narrow until there is a spot. --}}
        @if($counts['all'] > 0)
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <x-filter-chips :options="\App\Livewire\Host\MeetupPresets::FILTERS" :counts="$counts" :current="$filter" />
                <x-search-field placeholder="Search by name, town or note" dusk="search" />
            </div>
        @endif

        @if($counts['all'] === 0)
            <div class="rounded-2xl border border-dashed border-ink/15 px-6 py-14 text-center" dusk="preset-list">
                <span class="mx-auto grid h-11 w-11 place-items-center rounded-full bg-canvas text-ink/60"><x-icon.pin class="h-5 w-5" /></span>
                <p class="mt-4 text-lg font-semibold">No saved spots yet.</p>
                <p class="mt-1 text-sm text-ink-soft">Add the terminal or trailhead you use most.</p>
                <button type="button" wire:click="create" class="con-btn con-btn-primary mt-5">Add a spot</button>
            </div>
        @elseif($presets->isEmpty())
            <div class="rounded-2xl border border-dashed border-ink/15 px-6 py-14 text-center" dusk="no-match">
                <span class="mx-auto grid h-11 w-11 place-items-center rounded-full bg-canvas text-ink/60"><x-icon.pin class="h-5 w-5" /></span>
                <p class="mt-4 text-lg font-semibold">
                    @if(trim($search) !== '')
                        No spot matches “{{ trim($search) }}”
                    @else
                        {{ $filter === 'pinned' ? 'No spot has a map pin yet' : 'Every spot has a map pin' }}
                    @endif
                </p>
                <p class="mt-1 text-sm text-ink-soft">Try another word, or show every spot.</p>
                <button type="button" wire:click="clear" dusk="clear-search" class="con-btn mt-5">Show every spot</button>
            </div>
        @else
            {{-- Columns, not a grid: a spot with a photo is taller than one without, and a grid row stretches the short card to match
                 it, leaving a blank hole inside. In columns each card keeps its own height. --}}
            <ul class="columns-1 gap-5 sm:columns-2 xl:columns-3 2xl:columns-4" dusk="preset-list">
                @foreach($presets as $preset)
                    @php($street = trim((string) $preset->address))
                    @php($town = collect([$preset->municipality?->name, $preset->municipality?->provinceLabel()])->filter()->implode(', '))
                    @php($where = $preset->fullAddress())
                    <li class="mb-5 break-inside-avoid" wire:key="preset-{{ $preset->id }}">
                        <article class="card card-lift overflow-hidden">
                            {{-- The photo is the place as joiners will see it, so it runs the full width of the card. A spot without one gets no
                                 empty frame: a pin tile beside the name instead, so there is never a big blank block. --}}
                            @if($preset->image_url)
                                <div class="border-b border-ink/10 bg-white">
                                    <img src="{{ $preset->image_url }}" alt="Photo of {{ $preset->label }}" loading="lazy" class="aspect-[16/10] w-full object-cover">
                                </div>
                            @endif

                            <div class="p-4">
                                <div class="flex items-start gap-3">
                                    @unless($preset->image_url)
                                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-white text-terra ring-1 ring-ink/10" aria-hidden="true"><x-icon.pin class="h-5 w-5" /></span>
                                    @endunless
                                    <div class="min-w-0 flex-1">
                                        <h2 class="break-words text-[17px] font-semibold leading-snug text-pine">{{ $preset->label }}</h2>
                                        @if($street !== '')<p class="mt-1 break-words text-sm leading-snug text-ink/80">{{ $street }}</p>@endif
                                        @if($town !== '')
                                            <p class="mt-1 flex items-center gap-1.5 text-sm text-ink-soft">
                                                @if($preset->image_url)<x-icon.pin class="h-3.5 w-3.5 shrink-0" />@endif
                                                {{ $town }}
                                            </p>
                                        @endif
                                    </div>
                                </div>

                            @if($preset->note)
                                <p class="mt-3 rounded-xl bg-white px-3 py-2 text-sm text-ink/80 ring-1 ring-ink/10">{{ $preset->note }}</p>
                            @endif

                            @if($preset->lat && $preset->lng)
                                {{-- Pinned, and a way to look at the pin: the place a joiner is sent to. --}}
                                <a href="https://www.google.com/maps/search/?api=1&amp;query={{ $preset->lat }}%2C{{ $preset->lng }}" target="_blank" rel="noopener noreferrer"
                                   class="-mb-1 mt-2 inline-flex min-h-[44px] items-center gap-1.5 text-sm font-semibold text-pine underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                                    <x-icon.pin class="h-4 w-4" />
                                    Pinned · {{ $preset->lat }}, {{ $preset->lng }}
                                    <span aria-hidden="true">↗</span><span class="sr-only">(opens Google Maps in a new tab)</span>
                                </a>
                            @endif

                            <div class="mt-3 flex items-center gap-2 border-t border-ink/10 pt-3">
                                <button type="button" wire:click="edit({{ $preset->id }})" wire:loading.attr="disabled" wire:target="edit({{ $preset->id }})"
                                        dusk="edit-preset-{{ $preset->id }}" class="con-btn flex-1">
                                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/></svg>
                                    Edit
                                </button>
                                <x-confirm-action
                                    action="delete({{ $preset->id }})"
                                    title="Delete this meetup point?"
                                    body="{{ $preset->label }} is removed from your saved spots. Trips already using it keep their own copy, so nothing published changes."
                                    confirm-label="Delete spot"
                                    cancel-label="Keep it"
                                    tone="terra" icon="trash"
                                    dusk="delete-preset-{{ $preset->id }}"
                                    class="con-btn con-btn-danger flex-1">
                                    Delete
                                    <x-slot:details>
                                        <p class="font-semibold">{{ $preset->label }}</p>
                                        @if($where)<p class="mt-0.5 text-sm text-ink/70">{{ $where }}</p>@endif
                                    </x-slot:details>
                                </x-confirm-action>
                            </div>
                            </div>
                        </article>
                    </li>
                @endforeach
            </ul>
        @endif

        @if($open)
            <x-form-dialog :title="$editing ? 'Edit spot' : 'Add a spot'" sub="Where joiners meet you. You pick it from this list when you post a trip." dusk="spot-dialog">
                <form wire:submit="save" id="spot-form" x-data="spotPin" class="space-y-5">
                    <div>
                        <label for="spot-label" class="field-label">Name</label>
                        <input id="spot-label" wire:model="label" type="text" maxlength="80" autofocus placeholder="Cubao terminal · 10:00 PM" class="field" dusk="spot-label">
                        @error('label')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
                    </div>

                    <x-location-picker province-path="province" municipality-path="municipality_id" :province="$province" :municipality="$municipality_id" :towns="$towns" dusk="preset" />

                    <div>
                        <label for="spot-address" class="field-label">Rest of the address <span class="font-normal text-ink-soft">· optional</span></label>
                        <input id="spot-address" wire:model="address" type="text" placeholder="Street, barangay, landmark" class="field">
                        @error('address')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="spot-note" class="field-label">Note <span class="font-normal text-ink-soft">· optional</span></label>
                        <input id="spot-note" wire:model="note" type="text" placeholder="Look for the blue van by Gate 2" class="field">
                        @error('note')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
                    </div>

                    {{-- The pin. Google Maps is where a host finds the spot and copies its coordinates, so the button to it sits here,
                         above the two boxes it fills. --}}
                    <fieldset>
                        <legend class="field-label">Map pin <span class="font-normal text-ink-soft">· optional</span></legend>
                        <p class="mb-3 text-sm text-ink-soft">Joiners get a map to this spot. Find it on Google Maps, click it, then click the coordinates to copy them and paste them below.</p>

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
                </form>

                <x-slot:footer>
                    <button type="button" x-on:click="quit()" class="con-btn" dusk="cancel-spot">Cancel</button>
                    <button type="submit" form="spot-form" wire:loading.attr="disabled" wire:target="save,image" dusk="save-spot" class="con-btn con-btn-primary">
                        {{ $editing ? 'Save changes' : 'Add spot' }}
                    </button>
                </x-slot:footer>
            </x-form-dialog>
        @endif
    </div>
</div>
