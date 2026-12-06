{{-- Places hosts added, for staff to confirm, rename, move, merge into another or delete. Until one is confirmed it says so. --}}
@foreach($rows as $place)
    @php($used = $placeTrips[$place->id] ?? 0)
    {{-- `merge` is only whether this row's merge picker is showing; Alpine keeps it across Livewire's updates because the row has a key. --}}
    <x-admin.row wire:key="admin-place-{{ $place->id }}" dusk="admin-place-{{ $place->id }}" x-data="{ merge: false }">
        <x-slot:lead>
            <span class="grid h-12 w-12 place-items-center rounded-xl bg-moss/10 text-moss">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.4"/></svg>
            </span>
        </x-slot:lead>

        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
            <span class="font-semibold">{{ $place->name }}</span>
            <x-badge :tone="$used ? 'moss' : 'ink'">{{ $used }} {{ \Illuminate\Support\Str::plural('trip', $used) }}</x-badge>
            @unless($place->isChecked())
                <x-badge tone="amber" :dot="true">Unchecked</x-badge>
            @endunless
        </div>
        <p class="mt-0.5 text-sm text-ink/65">{{ collect([$place->locationLabel(), \App\Support\PlaceCategories::label($place->category)])->filter()->implode(' · ') }}</p>
        <p class="text-sm text-ink/65">Added by {{ $place->addedBy?->name ?? 'a deleted account' }} · {{ $place->added_at->timezone('Asia/Manila')->format('j M Y') }}</p>

        <x-slot:actions>
            @unless($place->isChecked())
                <button type="button" wire:click="confirmPlace({{ $place->id }})" dusk="confirm-place-{{ $place->id }}" class="con-btn con-btn-primary">Confirm</button>
            @endunless
            <button type="button" wire:click="editPlace({{ $place->id }})" dusk="edit-place-{{ $place->id }}" class="con-btn">Edit</button>
            <button type="button" x-on:click="merge = ! merge" x-bind:aria-expanded="merge" aria-controls="merge-{{ $place->id }}" class="con-btn">Merge…</button>
            @if($used === 0)
                <x-confirm-action
                    action="deletePlace({{ $place->id }})"
                    :title="'Delete '.$place->name.'?'"
                    body="No trip uses it. This cannot be undone."
                    confirm-label="Yes, delete"
                    cancel-label="Keep it"
                    tone="terra" icon="trash"
                    dusk="delete-place-{{ $place->id }}"
                    class="con-btn con-btn-danger">Delete</x-confirm-action>
            @endif
        </x-slot:actions>

        <x-slot:below>
            {{-- The merge picker: shown on request, so the row's own controls stay few. A duplicate is in the same province, so
                 the menu lists that province's places that match what is typed, not every place there is. --}}
            @php($targets = $mergeTargets[$place->id] ?? collect())
            <div x-show="merge" x-cloak id="merge-{{ $place->id }}" class="flex flex-col gap-3 rounded-xl bg-ink/[.04] p-4 sm:flex-row sm:items-end">
                <label class="block flex-1 text-sm font-semibold text-ink/70">Merge {{ $place->name }} into
                    <input wire:model.live.debounce.300ms="mergeSearch.{{ $place->id }}" type="search" autocomplete="off" dusk="merge-search-{{ $place->id }}"
                           placeholder="Type two letters of its name" class="field mt-1.5 font-normal text-ink">
                </label>
                <label class="block flex-1 text-sm font-semibold text-ink/70"><span class="sr-only">Place to merge {{ $place->name }} into</span>
                    <select wire:model="mergeInto.{{ $place->id }}" dusk="merge-into-{{ $place->id }}" class="field font-normal text-ink">
                        <option value="">{{ $targets->isEmpty() ? 'Type two letters to find it in '.($place->provinceLabel() ?? 'its province') : 'Pick a place…' }}</option>
                        @foreach($targets as $target)
                            <option value="{{ $target->id }}">{{ $target->name }} · {{ $target->locationLabel() }}</option>
                        @endforeach
                    </select>
                </label>
                <x-confirm-action
                    action="mergePlace({{ $place->id }})"
                    :title="'Merge '.$place->name.'?'"
                    body="Every trip moves to the place you picked, and this one is removed. This cannot be undone."
                    confirm-label="Yes, merge"
                    cancel-label="Not yet"
                    tone="terra" icon="warning"
                    dusk="merge-place-{{ $place->id }}"
                    class="con-btn con-btn-danger">Merge</x-confirm-action>
            </div>

            @if($editingPlaceId === $place->id)
                <form wire:submit="savePlace" class="grid gap-3 rounded-xl bg-ink/[.04] p-4 md:grid-cols-3">
                    <label class="block text-sm font-semibold text-ink/70">Name
                        <input wire:model="placeName" type="text" dusk="place-name" class="field mt-1.5 font-normal text-ink">
                    </label>
                    <label class="block text-sm font-semibold text-ink/70">Type
                        <select wire:model="placeCategory" class="field mt-1.5 font-normal text-ink">
                            @foreach(\App\Support\PlaceCategories::CATALOG as $key => [$label])
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-location-picker class="md:col-span-3" province-path="placeProvince" municipality-path="placeMunicipalityId"
                                       :province="$placeProvince" :municipality="$placeMunicipalityId"
                                       :towns="\App\Models\Municipality::townsOf($placeProvince)" dusk="place" />
                    @foreach(['name', 'municipality_id', 'category'] as $key)
                        @error($key)<p class="text-sm text-terra-deep md:col-span-3" role="alert">{{ $message }}</p>@enderror
                    @endforeach
                    <div class="flex gap-2 md:col-span-3">
                        <button type="submit" dusk="place-save" class="con-btn con-btn-primary">Save</button>
                        <button type="button" wire:click="cancelPlaceEdit" class="con-btn">Cancel</button>
                    </div>
                </form>
            @endif
        </x-slot:below>
    </x-admin.row>
@endforeach
