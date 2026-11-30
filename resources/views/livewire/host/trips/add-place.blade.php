<div>
    @if($adding)
        <section class="mt-3 rounded-2xl border border-ink/12 bg-surface p-5" aria-labelledby="add-place-title" dusk="add-place-form">
            <h2 id="add-place-title" class="font-semibold">Add a new place</h2>
            <p class="mt-0.5 text-sm text-ink/65">Name one spot, like a single mountain or beach. Other hosts can use it too.</p>

            <form wire:submit="save" class="mt-4 space-y-3.5">
                <div>
                    <label for="new-place-name" class="field-label">Name</label>
                    <input wire:model.live.debounce.300ms="name" id="new-place-name" type="text" maxlength="80" autocomplete="off"
                           dusk="new-place-name" class="field">
                    @error('name')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror

                    @if($twin)
                        <button type="button" wire:click="pick({{ $twin->id }})" dusk="use-existing-place"
                                class="mt-2 inline-flex min-h-[44px] items-center rounded-full bg-pine px-5 text-sm font-semibold text-cream hover:bg-pine/90">Use {{ $twin->name }}</button>
                    @endif

                    @if($similar->isNotEmpty())
                        <p class="mt-3 text-sm font-semibold text-ink/70">Already on joinr.ph? Pick it instead.</p>
                        <ul class="mt-1.5 flex flex-col gap-1.5">
                            @foreach($similar as $place)
                                <li wire:key="similar-{{ $place->id }}">
                                    <button type="button" wire:click="pick({{ $place->id }})" dusk="similar-place-{{ $place->id }}"
                                            class="min-h-[44px] w-full rounded-xl border border-ink/12 px-4 py-2 text-left text-sm font-semibold transition-colors hover:border-moss">{{ $place->name }} · {{ $place->provinceLabel() ?? $place->country }}</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div>
                    <label for="new-place-province" class="field-label">Province</label>
                    <select wire:model.live="province" id="new-place-province" dusk="new-place-province" class="field">
                        <option value="">Pick a province</option>
                        @foreach(\App\Support\Provinces::CATALOG as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('province')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="new-place-type" class="field-label">Type</label>
                    <select wire:model="category" id="new-place-type" dusk="new-place-type" class="field">
                        @foreach(\App\Support\PlaceCategories::CATALOG as $key => [$label])
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category')<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="flex flex-wrap gap-3 pt-1">
                    <button type="button" wire:click="cancel" class="min-h-[48px] rounded-full border border-ink/20 px-6 font-semibold transition-colors hover:bg-ink/5">Cancel</button>
                    <button type="submit" dusk="new-place-save" class="min-h-[48px] flex-1 rounded-full bg-pine px-6 font-semibold text-cream transition-colors hover:bg-pine/90">Add this place</button>
                </div>
            </form>
        </section>
    @endif
</div>
