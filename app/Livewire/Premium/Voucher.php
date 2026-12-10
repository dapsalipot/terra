<?php

namespace App\Livewire\Premium;

use App\Models\PremiumVoucher;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The page a voucher link opens. It never claims by itself: it says what the link is, and the signed-in person taps to claim. A guest
 * signs up or in first and comes back to this page, as the Go Premium button does.
 */
class Voucher extends Component
{
    #[Locked]
    public string $code = '';

    /** What the last tap came to, one of PremiumVoucher's outcomes. */
    public ?string $outcome = null;

    public function mount(string $code): void
    {
        $this->code = $code;

        abort_unless(PremiumVoucher::where('code', $code)->exists(), 404);
    }

    public function claim(): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $this->outcome = PremiumVoucher::where('code', $this->code)->firstOrFail()->claimFor($user);
    }

    public function goTo(string $route): void
    {
        session()->put('url.intended', route('premium.voucher', ['code' => $this->code]));

        $this->redirectRoute($route, navigate: true);
    }

    public function render()
    {
        $voucher = PremiumVoucher::where('code', $this->code)->firstOrFail();
        $user = Auth::user();

        return view('livewire.premium.voucher', [
            'user' => $user,
            'usedByOther' => $voucher->isClaimed() && $voucher->redeemed_by !== $user?->id,
            'mine' => $voucher->isClaimed() && $voucher->redeemed_by === $user?->id,
            'until' => $user?->isPremium() ? $user->premium_until : null,
        ])->layout('components.layouts.site', ['title' => 'joinr.ph · A year of Premium']);
    }
}
