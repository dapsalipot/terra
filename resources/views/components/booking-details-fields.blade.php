{{--
    A joiner's optional mobile number, birthday and gender, for any Livewire form with `phone`, `birthday` and `gender`
    properties (rules and saving: App\Support\JoinerDetails). The sign-up page and the account page both show it, and a
    booking fills its own seat from what is saved. Emergency contacts are saved on the account page, one by one.

    Gender is the booking form's four answers, as radios: no round trip for a tap, and a screen reader hears one group.
--}}
<div {{ $attributes->class('space-y-5') }}>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="phone" class="field-label">Mobile number <span class="font-normal text-ink/65">(optional)</span></label>
            <input wire:model="phone" id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel"
                   placeholder="+63 917 123 4567" class="field @error('phone') !border-terra @enderror" dusk="detail-phone">
            <x-input-error :messages="$errors->get('phone')" class="mt-2" />
        </div>
        <div>
            <label for="birthday" class="field-label">Birthday <span class="font-normal text-ink/65">(optional)</span></label>
            <input wire:model="birthday" id="birthday" name="birthday" type="date" max="{{ now()->toDateString() }}" autocomplete="bday"
                   class="field !px-3 @error('birthday') !border-terra @enderror" dusk="detail-birthday">
            <x-input-error :messages="$errors->get('birthday')" class="mt-2" />
        </div>
    </div>

    <fieldset>
        <legend class="field-label">Gender <span class="font-normal text-ink/65">(optional)</span></legend>
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach(\App\Support\JoinerDetails::GENDERS as $value => $label)
                <label class="cursor-pointer">
                    <input type="radio" wire:model="gender" name="gender" value="{{ $value }}" class="peer sr-only">
                    <span class="inline-flex min-h-[44px] items-center rounded-xl border border-ink/15 bg-surface px-3.5 text-sm font-semibold transition-colors hover:border-moss/50 hover:bg-moss/5 peer-checked:border-moss peer-checked:bg-moss peer-checked:text-cream peer-focus-visible:ring-2 peer-focus-visible:ring-moss peer-focus-visible:ring-offset-2">{{ $label }}</span>
                </label>
            @endforeach
        </div>
        <x-input-error :messages="$errors->get('gender')" class="mt-2" />
    </fieldset>
</div>
