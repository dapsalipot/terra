<?php

namespace App\Livewire\Premium;

use App\Support\Premium;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Livewire;

/**
 * Go Premium, shown where the free plan's limit is felt. It opens an email to joinr.ph with the account filled in and
 * notes the first time someone asked. A guest signs up first, then comes back to the same page.
 */
class GoButton extends Component
{
    /** The page a guest comes back to after signing up. Locked, so no request can point it somewhere else. */
    #[Locked]
    public string $returnTo = '';

    public function mount(?string $returnTo = null): void
    {
        // The page showing the button, even when it first appears during one of that page's own updates.
        $this->returnTo = $returnTo ?? Livewire::originalUrl();
    }

    public function tapped(): void
    {
        Auth::user()?->noteAskedForPremium();
    }

    public function signUpFirst(): void
    {
        session()->put('url.intended', $this->returnTo);

        $this->redirectRoute('register', navigate: true);
    }

    public function render()
    {
        $user = Auth::user();

        return view('livewire.premium.go-button', [
            'premium' => $user?->isPremium() ?? false,
            'address' => config('joinr.premium_email'),
            'mailto' => $user ? Premium::mailto($user) : null,
        ]);
    }
}
