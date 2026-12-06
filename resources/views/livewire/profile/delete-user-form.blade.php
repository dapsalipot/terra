<?php

use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    public string $password = '';

    /** What an account with no password types instead: its own email. */
    public string $confirmation = '';

    /**
     * Delete the currently authenticated user, once they have proved it is them at the keyboard: with the password, or, for
     * an account that has none, by typing its own email.
     */
    public function deleteUser(Logout $logout): void
    {
        $user = Auth::user();

        if ($user->hasPassword()) {
            $this->validate([
                'password' => ['required', 'string', 'current_password'],
            ]);
        } elseif (mb_strtolower(trim($this->confirmation)) !== mb_strtolower($user->email)) {
            $this->addError('confirmation', 'That is not the email on this account.');

            return;
        }

        tap($user, $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}; ?>

@php($hasPassword = auth()->user()->hasPassword())

{{-- The heading and what it does are on the page above. A root element for Livewire to own, holding the button and its dialog. --}}
<div>
    <button type="button" dusk="delete-account" class="con-btn con-btn-danger" x-data x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')">Delete my account</button>

    <x-modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable max-width="md">
        <form wire:submit="deleteUser" class="p-6 sm:p-7">
            <h2 class="tracking-tight font-semibold text-xl">Delete your account?</h2>
            <p class="mt-1.5 text-sm text-ink/70">
                This permanently removes your account and what is attached to it. It cannot be undone.
                {{ $hasPassword ? 'Enter your password to confirm.' : 'Type your email to confirm.' }}
            </p>

            @if($hasPassword)
                <label class="mt-5 block">
                    <span class="field-label">Your password</span>
                    <input wire:model="password" type="password" autocomplete="current-password" class="field">
                    @error('password')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                </label>
            @else
                <label class="mt-5 block">
                    <span class="field-label">Your email</span>
                    <input wire:model="confirmation" type="email" autocomplete="off" placeholder="{{ auth()->user()->email }}" class="field">
                    @error('confirmation')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                </label>
            @endif

            <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" class="con-btn" x-on:click="$dispatch('close')">Cancel</button>
                <button class="con-btn border-terra-deep bg-terra-deep text-cream hover:border-terra-deep hover:bg-terra-deep/90">Delete account</button>
            </div>
        </form>
    </x-modal>
</div>
