<?php

namespace App\Livewire\Premium;

use App\Models\PremiumVoucher;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The page a voucher link opens. Opening it never claims: it says what the link is, and the signed-in person taps to claim. A guest
 * signs up or in first and comes back to this page, as the Go Premium button does.
 *
 * A link made by `vouchers:make` says which side to sign up on (`?as=host` or `?as=joiner`). It takes a guest straight to that form, and
 * once they are back the year is claimed for them: they have just made or opened an account for it.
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

        $voucher = PremiumVoucher::where('code', $code)->first();
        abort_unless($voucher, 404);

        $side = request()->query('as');

        if (! Auth::check() && ! $voucher->isClaimed() && in_array($side, ['host', 'joiner'], true)) {
            session()->put(['url.intended' => $voucher->url(), 'voucher.claim' => $code]);
            $this->redirectRoute('register', ['role' => $side]);

            return;
        }

        if (Auth::check() && session()->pull('voucher.claim') === $code) {
            $this->claim();
        }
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
