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

        $this->dispatch('notify', 'Booking details saved.');
    }
}; ?>

{{-- Only the form: the page puts the heading above it. --}}
<form wire:submit="save" class="space-y-5">
    <x-booking-details-fields />

    <div>
        <button class="con-btn con-btn-primary" dusk="save-booking-details" wire:loading.attr="disabled" wire:target="save">Save booking details</button>
    </div>
</form>
