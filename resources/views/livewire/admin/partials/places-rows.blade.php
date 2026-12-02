{{-- Places hosts added, for staff to rename, move, merge into another or delete. --}}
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
        </div>
        <p class="mt-0.5 text-sm text-ink/65">{{ $place->provinceLabel() }} · {{ \App\Support\PlaceCategories::label($place->category) }}</p>
        <p class="text-sm text-ink/65">Added by {{ $place->addedBy?->name ?? 'a deleted account' }} · {{ $place->added_at->timezone('Asia/Manila')->format('j M Y') }}</p>

        <x-slot:actions>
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
            {{-- The merge picker: shown on request, so the row's own controls stay three, not four. --}}
            <div x-show="merge" x-cloak id="merge-{{ $place->id }}" class="flex flex-col gap-3 rounded-xl bg-ink/[.04] p-4 sm:flex-row sm:items-end">
                <label class="block flex-1 text-sm font-semibold text-ink/70">Merge {{ $place->name }} into
                    <select wire:model="mergeInto.{{ $place->id }}" dusk="merge-into-{{ $place->id }}" class="field mt-1.5 font-normal text-ink">
                        <option value="">Pick a place…</option>
                        @foreach($mergeTargets as $target)
                            @continue($target->id === $place->id)
                            <option value="{{ $target->id }}">{{ $target->name }} · {{ $target->provinceLabel() }}</option>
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
                    <label class="block text-sm font-semibold text-ink/70">Province
                        <select wire:model="placeProvince" class="field mt-1.5 font-normal text-ink">
                            @foreach(\App\Support\Provinces::CATALOG as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-semibold text-ink/70">Type
                        <select wire:model="placeCategory" class="field mt-1.5 font-normal text-ink">
                            @foreach(\App\Support\PlaceCategories::CATALOG as $key => [$label])
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @foreach(['name', 'province', 'category'] as $key)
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
