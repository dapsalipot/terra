@props(['provincePath', 'municipalityPath', 'province' => '', 'municipality' => '', 'towns' => [], 'dusk'])

{{--
    A province, then a city or municipality of that province. The list of towns is the province's own, so it stays
    empty until a province is picked. The paths are Livewire property paths: `province`, or `meetups.0.province`.

    Changing the province empties the town here in the browser, in the same update, instead of in a server hook: when
    the server changes a key of a list the component holds, Livewire swaps the whole list in the browser and anything
    typed meanwhile goes with it (resources/js/join-form.js says more).
--}}
@php
    $province = (string) $province;
    // Alpine writes a numbered key of a list as `meetups[0].municipality_id`.
    $clear = preg_replace('/\.(\d+)/', '[$1]', $municipalityPath);
@endphp

<div {{ $attributes->class('grid gap-3.5 sm:grid-cols-2') }}>
    <div>
        <label for="{{ $dusk }}-province" class="field-label">Province</label>
        <select wire:model.live="{{ $provincePath }}" x-on:change="$wire.{{ $clear }} = ''" id="{{ $dusk }}-province" dusk="{{ $dusk }}-province" class="field">
            <option value="">Pick a province</option>
            @foreach(\App\Support\Provinces::CATALOG as $key => $label)
                <option value="{{ $key }}" @selected($province === $key)>{{ $label }}</option>
            @endforeach
        </select>
        @error($provincePath)<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="{{ $dusk }}-municipality" class="field-label">City or municipality</label>
        <select wire:model="{{ $municipalityPath }}" id="{{ $dusk }}-municipality" dusk="{{ $dusk }}-municipality" class="field" @disabled($province === '')>
            <option value="">{{ $province === '' ? 'Pick a province first' : 'Pick a city or municipality' }}</option>
            @foreach($towns as $town)
                <option value="{{ $town->id }}" @selected((string) $municipality === (string) $town->id)>{{ $town->name }}</option>
            @endforeach
        </select>
        @error($municipalityPath)<p class="mt-1.5 text-sm text-terra" role="alert">{{ $message }}</p>@enderror
    </div>
</div>
