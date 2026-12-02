{{--
    A joiner's optional gender and emergency contact, for any Livewire form with `gender`, `emergency_contact_name` and
    `emergency_contact_phone` properties (rules and saving: App\Support\JoinerDetails). The sign-up page and the account
    page both show it, and a booking fills its own seat from what is saved.

    Gender is the booking form's four answers, as radios: no round trip for a tap, and a screen reader hears one group.
--}}
<div {{ $attributes->class('space-y-5') }}>
    <fieldset>
        <legend class="text-sm font-medium text-ink/70">Gender <span class="font-normal text-ink/65">(optional)</span></legend>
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

    <fieldset>
        <legend class="text-sm font-medium text-ink/70">Emergency contact <span class="font-normal text-ink/65">(optional)</span></legend>
        <p class="mt-0.5 text-xs text-ink/65">Someone who is not on your trips and you would want called.</p>

        <div class="mt-3 space-y-3">
            <div>
                <x-input-label for="emergency_contact_name" value="Name" />
                {{-- Off, because a browser would otherwise offer the joiner's own name and number here. --}}
                <x-text-input wire:model="emergency_contact_name" id="emergency_contact_name" name="emergency_contact_name" type="text"
                              class="mt-1 block min-h-[44px] w-full" autocomplete="off" dusk="detail-ec-name" />
                <x-input-error :messages="$errors->get('emergency_contact_name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="emergency_contact_phone" value="Mobile number" />
                <x-text-input wire:model="emergency_contact_phone" id="emergency_contact_phone" name="emergency_contact_phone" type="tel" inputmode="tel"
                              placeholder="09XX XXX XXXX" class="mt-1 block min-h-[44px] w-full" autocomplete="off" dusk="detail-ec-phone" />
                <x-input-error :messages="$errors->get('emergency_contact_phone')" class="mt-2" />
            </div>
        </div>
    </fieldset>
</div>
