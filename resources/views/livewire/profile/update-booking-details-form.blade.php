<?php

use App\Support\JoinerDetails;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    public string $gender = '';
    public string $emergency_contact_name = '';
    public string $emergency_contact_phone = '';

    public function mount(): void
    {
        $user = Auth::user();

        $this->gender = (string) $user->gender;
        $this->emergency_contact_name = (string) $user->emergency_contact_name;
        $this->emergency_contact_phone = (string) $user->emergency_contact_phone;
    }

    /** Everything here is optional: emptying a field takes it back off the account. */
    public function save(): void
    {
        $saved = JoinerDetails::clean($this->validate(JoinerDetails::rules(), JoinerDetails::messages()));

        Auth::user()->update($saved);

        // Show what was kept, such as a number written the way a booking writes it.
        $this->fill(array_map(fn ($value) => (string) $value, $saved));

        $this->dispatch('booking-details-updated');
    }
}; ?>

<section>
    <header>
        <h2 class="text-lg font-medium text-ink">Booking details</h2>

        <p class="mt-1 text-sm text-ink/65">
            Optional. A booking fills these in for you, so you only type them once. A host sees them only for a trip you book.
        </p>
    </header>

    <form wire:submit="save" class="mt-6 space-y-6">
        <x-booking-details-fields />

        <div class="flex items-center gap-4">
            <x-primary-button dusk="save-booking-details">{{ __('Save') }}</x-primary-button>

            <x-action-message class="me-3" on="booking-details-updated">
                {{ __('Saved.') }}
            </x-action-message>
        </div>
    </form>
</section>
