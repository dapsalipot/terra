{{--
    Pickup points and drop-off points: the places a host uses again, one card each, and the form to add or change one in a dialog.
    One page for each list (the tabs link the two); the component is the same and `$kind` says which.

    The form used to sit above the list, so a host who only wanted to read the list scrolled past it, and editing meant the
    list's own form changing under them. A card is a spot and nothing else; the dialog is the form and nothing else.
--}}
<div>
    <x-page-header title="Pickup & drop-off points" :sub="$words['sub']">
        <x-slot:actions>
            <button type="button" wire:click="create" dusk="add-spot" class="con-btn con-btn-primary">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Add a {{ $words['one'] }}
            </button>
        </x-slot:actions>
    </x-page-header>

    <div>
        {{-- The two lists. Links, not buttons: each is a page of its own, so the address, the back button and a shared link all work. --}}
        <nav aria-label="Saved points" class="mb-5 flex gap-1 border-b border-ink/10">
            @foreach(['pickup' => route('host.meetup-presets'), 'dropoff' => route('host.dropoff-points')] as $key => $url)
                @php($here = $key === $kind)
                <a href="{{ $url }}" dusk="points-tab-{{ $key }}" @if($here) aria-current="page" @endif
                   class="-mb-px inline-flex min-h-[44px] items-center gap-2 border-b-2 px-3 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60
                          {{ $here ? 'border-pine text-pine' : 'border-transparent text-ink/70 hover:text-ink' }}">
                    {{ \App\Livewire\Host\MeetupPresets::WORDS[$key]['tab'] }}
                    <span class="tabular-nums {{ $here ? 'text-ink/70' : 'text-ink/65' }}">{{ number_format($sizes[$key]) }}</span>
                </a>
            @endforeach
        </nav>

        {{-- Nothing to search or narrow until there is a point. --}}
        @if($counts['all'] > 0)
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <x-filter-chips :options="\App\Livewire\Host\MeetupPresets::FILTERS" :counts="$counts" :current="$filter" />
                <x-search-field placeholder="Search by name, town or note" dusk="search" />
            </div>
        @endif

        @if($counts['all'] === 0)
            <div class="rounded-2xl border border-dashed border-ink/15 px-6 py-14 text-center" dusk="preset-list">
                <span class="mx-auto grid h-11 w-11 place-items-center rounded-full bg-canvas text-ink/60"><x-icon.pin class="h-5 w-5" /></span>
                <p class="mt-4 text-lg font-semibold">No {{ $words['many'] }} yet.</p>
                <p class="mt-1 text-sm text-ink-soft">{{ $words['empty'] }}</p>
                <button type="button" wire:click="create" class="con-btn con-btn-primary mt-5">Add a {{ $words['one'] }}</button>
            </div>
        @elseif($presets->isEmpty())
            <div class="rounded-2xl border border-dashed border-ink/15 px-6 py-14 text-center" dusk="no-match">
                <span class="mx-auto grid h-11 w-11 place-items-center rounded-full bg-canvas text-ink/60"><x-icon.pin class="h-5 w-5" /></span>
                <p class="mt-4 text-lg font-semibold">
                    @if(trim($search) !== '')
                        No {{ $words['one'] }} matches “{{ trim($search) }}”
                    @else
                        {{ $filter === 'pinned' ? 'No '.$words['one'].' has a map pin yet' : 'Every '.$words['one'].' has a map pin' }}
                    @endif
                </p>
                <p class="mt-1 text-sm text-ink-soft">Try another word, or show every {{ $words['one'] }}.</p>
                <button type="button" wire:click="clear" dusk="clear-search" class="con-btn mt-5">Show every {{ $words['one'] }}</button>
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

                            {{-- Whether a new trip starts with this one already chosen. It takes effect at once; a trip can still take it off. --}}
                            <div class="mt-3 flex items-center gap-3 border-t border-ink/10 pt-2">
                                <span class="min-w-0 flex-1">
                                    <span id="always-{{ $preset->id }}" class="block text-sm font-semibold text-ink/85">Choose on every new trip</span>
                                    <span class="block text-[13px] leading-snug text-ink-soft">{{ $preset->always_include ? 'Already chosen when you start a trip.' : 'You pick it each time.' }}</span>
                                </span>
                                <button type="button" role="switch" aria-checked="{{ $preset->always_include ? 'true' : 'false' }}" aria-labelledby="always-{{ $preset->id }}"
                                        wire:click="toggleAlways({{ $preset->id }})" dusk="always-{{ $preset->id }}"
                                        class="group -mr-1 grid h-11 w-14 shrink-0 place-items-center rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                                    <span @class(['relative h-6 w-11 rounded-full transition-colors', 'bg-pine' => $preset->always_include, 'bg-ink/30' => ! $preset->always_include])>
                                        <span @class(['absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform', 'translate-x-[22px]' => $preset->always_include, 'translate-x-0.5' => ! $preset->always_include])></span>
                                    </span>
                                </button>
                            </div>

                            <div class="mt-1 flex items-center gap-2 border-t border-ink/10 pt-3">
                                <button type="button" wire:click="edit({{ $preset->id }})" wire:loading.attr="disabled" wire:target="edit({{ $preset->id }})"
                                        dusk="edit-preset-{{ $preset->id }}" class="con-btn flex-1">
                                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/></svg>
                                    Edit
                                </button>
                                <x-confirm-action
                                    action="delete({{ $preset->id }})"
                                    title="Delete this {{ $words['one'] }}?"
                                    body="{{ $preset->label }} is removed from your saved {{ $words['many'] }}. Trips already using it keep their own copy, so nothing published changes."
                                    confirm-label="Delete {{ $words['one'] }}"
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
            <x-form-dialog :title="$editing ? 'Edit '.$words['one'] : 'Add a '.$words['one']" :sub="$words['dialog']" dusk="spot-dialog">
                <form wire:submit="save" id="spot-form" x-data="spotPin" class="space-y-5">
                    <div>
                        <label for="spot-label" class="field-label">Name</label>
                        <input id="spot-label" wire:model="label" type="text" maxlength="80" autofocus placeholder="{{ $words['name'] }}" class="field" dusk="spot-label">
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
                        <input id="spot-note" wire:model="note" type="text" placeholder="{{ $words['note'] }}" class="field">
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
        @endif
    </div>
</div>
