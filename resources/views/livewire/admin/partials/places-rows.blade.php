{{-- Places hosts added, for staff to rename, move, merge into another or delete. --}}
@forelse($places as $place)
    @php($used = $placeTrips[$place->id] ?? 0)
    <tr class="border-t border-ink/8 first:border-t-0" dusk="admin-place-{{ $place->id }}" wire:key="admin-place-{{ $place->id }}">
        <th scope="row" class="px-4 py-3.5 text-left align-top font-normal">
            <span class="font-semibold">{{ $place->name }}</span>
            <span class="mt-0.5 block text-xs text-ink/65">{{ $place->provinceLabel() }} · {{ \App\Support\PlaceCategories::label($place->category) }}</span>
            <span class="block text-xs text-ink/65">added by {{ $place->addedBy?->name ?? 'a deleted account' }} · {{ $place->added_at->timezone('Asia/Manila')->format('j M Y') }}</span>

            @if($editingPlaceId === $place->id)
                <form wire:submit="savePlace" class="mt-3 flex max-w-sm flex-col gap-2">
                    <input wire:model="placeName" type="text" aria-label="Name" dusk="place-name" class="field">
                    <select wire:model="placeProvince" aria-label="Province" class="field">
                        @foreach(\App\Support\Provinces::CATALOG as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <select wire:model="placeCategory" aria-label="Type" class="field">
                        @foreach(\App\Support\PlaceCategories::CATALOG as $key => [$label])
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @foreach(['name', 'province', 'category'] as $key)
                        @error($key)<p class="text-sm text-terra" role="alert">{{ $message }}</p>@enderror
                    @endforeach
                    <div class="flex gap-2">
                        <button type="submit" dusk="place-save" class="min-h-[40px] rounded-lg bg-pine px-4 text-[13px] font-semibold text-cream">Save</button>
                        <button type="button" wire:click="cancelPlaceEdit" class="min-h-[40px] rounded-lg border border-ink/15 px-4 text-[13px] font-semibold">Cancel</button>
                    </div>
                </form>
            @endif
        </th>
        <td class="whitespace-nowrap px-4 py-3.5 align-top">{{ $used }} {{ \Illuminate\Support\Str::plural('trip', $used) }}</td>
        <td class="px-4 py-3.5 align-top">
            <div class="flex flex-wrap items-center justify-end gap-2">
                <button type="button" wire:click="editPlace({{ $place->id }})" dusk="edit-place-{{ $place->id }}"
                        class="min-h-[36px] rounded-lg border border-ink/15 px-3 text-[13px] font-semibold transition-colors hover:border-moss">Edit</button>
                <select wire:model="mergeInto.{{ $place->id }}" aria-label="Merge {{ $place->name }} into" dusk="merge-into-{{ $place->id }}"
                        class="min-h-[36px] max-w-[12rem] rounded-lg border border-ink/15 bg-surface py-1 text-[13px]">
                    <option value="">Merge into…</option>
                    @foreach($mergeTargets as $target)
                        @continue($target->id === $place->id)
                        <option value="{{ $target->id }}">{{ $target->name }} · {{ $target->provinceLabel() }}</option>
                    @endforeach
                </select>
                <x-confirm-action
                    action="mergePlace({{ $place->id }})"
                    :title="'Merge '.$place->name.'?'"
                    body="Every trip moves to the place you picked, and this one is removed. This cannot be undone."
                    confirm-label="Yes, merge"
                    cancel-label="Not yet"
                    tone="terra" icon="warning"
                    dusk="merge-place-{{ $place->id }}"
                    class="inline-flex min-h-[36px] items-center rounded-lg border border-ink/15 px-3 text-[13px] font-semibold text-terra transition-colors hover:border-terra/30 hover:text-terra-deep">Merge</x-confirm-action>
                @if($used === 0)
                    <x-confirm-action
                        action="deletePlace({{ $place->id }})"
                        :title="'Delete '.$place->name.'?'"
                        body="No trip uses it. This cannot be undone."
                        confirm-label="Yes, delete"
                        cancel-label="Keep it"
                        tone="terra" icon="trash"
                        dusk="delete-place-{{ $place->id }}"
                        class="inline-flex min-h-[36px] items-center rounded-lg border border-ink/15 px-3 text-[13px] font-semibold text-terra transition-colors hover:border-terra/30 hover:text-terra-deep">Delete</x-confirm-action>
                @endif
            </div>
        </td>
    </tr>
@empty
    <tr><td class="px-4 py-10 text-center text-ink/65">No places added by hosts match that.</td></tr>
@endforelse
