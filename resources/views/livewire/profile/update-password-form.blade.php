<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Component;

new class extends Component
{
    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Update the password for the currently authenticated user, or set the first one: an account made by an email link or by
     * Google or Facebook has none, so there is no current password for it to prove.
     */
    public function updatePassword(): void
    {
        $user = Auth::user();
        $hadPassword = $user->hasPassword();

        try {
            $validated = $this->validate([
                'current_password' => $hadPassword ? ['required', 'string', 'current_password'] : ['nullable'],
                'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        $this->dispatch('notify', $hadPassword ? 'Password updated.' : 'Password set.');
    }
}; ?>

@php($hasPassword = auth()->user()->hasPassword())

{{-- Only the form: the page puts the heading above it. The eye is one switch for all three fields, so a typo can be seen. --}}
<form wire:submit="updatePassword" class="space-y-5" x-data="{ show: false }">
    @unless($hasPassword)
        <p class="text-sm text-ink/70">
            You sign in with an email link or a social account, so this account has no password yet. Set one if you want to sign in with it too.
        </p>
    @endunless

    @if($hasPassword)
        <label class="block">
            <span class="field-label">Current password</span>
            <input wire:model="current_password" type="password" x-bind:type="show ? 'text' : 'password'" autocomplete="current-password" class="field">
            @error('current_password')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
        </label>
    @endif

    <label class="block">
        <span class="field-label">{{ $hasPassword ? 'New password' : 'Password' }}</span>
        <input wire:model="password" type="password" x-bind:type="show ? 'text' : 'password'" autocomplete="new-password" class="field">
        @error('password')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
    </label>

    <label class="block">
        <span class="field-label">Confirm {{ $hasPassword ? 'new ' : '' }}password</span>
        <input wire:model="password_confirmation" type="password" x-bind:type="show ? 'text' : 'password'" autocomplete="new-password" class="field">
    </label>

    <label class="-ml-1 inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 pl-1 pr-3 text-sm font-semibold text-ink/70">
        <input type="checkbox" x-model="show" class="h-5 w-5 rounded border-ink/30 text-pine focus:ring-moss">
        Show password
    </label>

    <div>
        <button class="con-btn con-btn-primary" wire:loading.attr="disabled" wire:target="updatePassword">{{ $hasPassword ? 'Update password' : 'Set password' }}</button>
    </div>
</form>
