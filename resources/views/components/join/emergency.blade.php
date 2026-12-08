@props(['i', 'p', 'contacts', 'fieldId', 'hint' => 'Someone not on this trip we could call.'])
{{--
    Who to call if this goes wrong, for one seat.

    A signed-in joiner with saved contacts (account page) picks one from a list instead of typing; "Someone else" leaves
    the two boxes empty to type a person who is not saved. With none saved, or signed out, it is just the two boxes.
    Required, and asked at the moment of booking: a host who learns there is nobody to ring at the permit desk is too late.
--}}
@php
    $nameKey = "participants.$i.emergency_contact_name";
    $phoneKey = "participants.$i.emergency_contact_phone";
    $picked = $contacts->first(fn ($c) => filled($p['emergency_contact_name'] ?? '')
        && strcasecmp(trim($c->name), trim($p['emergency_contact_name'])) === 0
        && \App\Support\PhoneNumber::normalise($c->phone) === \App\Support\PhoneNumber::normalise($p['emergency_contact_phone'] ?? ''));
@endphp
<div class="mt-4 pt-4 border-t border-ink/8">
    <span class="field-label">Emergency contact</span>
    <p class="text-xs text-ink/70 -mt-1 mb-2">{{ $hint }}</p>

    @if($contacts->isNotEmpty())
        <label class="block">
            <span class="sr-only">Saved emergency contact</span>
            <select dusk="seat-{{ $i }}-ec-pick" class="field"
                    x-on:change="$event.target.value ? $wire.useEmergencyContact({{ $i }}, +$event.target.value) : $wire.typeEmergencyContact({{ $i }})">
                @foreach($contacts as $c)
                    <option value="{{ $c->id }}" @selected($picked?->id === $c->id)>{{ $c->name }} · {{ $c->phone }}</option>
                @endforeach
                <option value="" @selected(! $picked)>Someone else…</option>
            </select>
        </label>
    @endif

    {{-- Hidden, not removed, while a saved contact is picked: the boxes stay bound to the answer. --}}
    <div @class(['sm:flex sm:gap-3', 'mt-3' => $contacts->isNotEmpty(), 'hidden' => $picked])>
        <label class="block sm:flex-1 sm:min-w-0">
            <span class="sr-only">Emergency contact name</span>
            <input wire:model.blur="{{ $nameKey }}" dusk="seat-{{ $i }}-ec-name" placeholder="Full name" id="{{ $fieldId($nameKey) }}"
                   autocomplete="off" @error($nameKey) aria-invalid="true" @enderror
                   class="field @error($nameKey) !border-terra @enderror">
            @error($nameKey)<p class="text-terra text-xs mt-1">{{ $message }}</p>@enderror
        </label>
        <label class="block mt-3 sm:mt-0 sm:w-52 sm:shrink-0">
            <span class="sr-only">Emergency contact mobile</span>
            <input type="tel" inputmode="tel" wire:model.blur="{{ $phoneKey }}" dusk="seat-{{ $i }}-ec-phone"
                   placeholder="+63 917 123 4567" id="{{ $fieldId($phoneKey) }}" autocomplete="off"
                   @error($phoneKey) aria-invalid="true" @enderror
                   class="field @error($phoneKey) !border-terra @enderror">
            @error($phoneKey)<p class="text-terra text-xs mt-1">{{ $message }}</p>@enderror
        </label>
    </div>
</div>
