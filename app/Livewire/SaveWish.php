<?php

namespace App\Livewire;

use App\Services\WishlistService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Livewire;

/** The button that saves one place or one province to a joiner's wishlist, and takes it off again. */
class SaveWish extends Component
{
    #[Locked]
    public ?int $placeId = null;

    #[Locked]
    public ?string $province = null;

    #[Locked]
    public string $label = 'Tell me about new dates';

    /** The page a guest comes back to after signing up. */
    #[Locked]
    public string $returnTo = '';

    public function mount(?string $returnTo = null): void
    {
        // The page showing the button, even when it first appears during one of that page's own updates.
        $this->returnTo = $returnTo ?? Livewire::originalUrl();
    }

    /** `$on` is what the tapped button offered, not the opposite of what is stored: a page left open may be behind. */
    public function toggle(bool $on, WishlistService $wishlist): void
    {
        $user = Auth::user();

        if (! $user) {
            $wishlist->hold($this->placeId, $this->province);
            session()->put('url.intended', $this->returnTo);
            $this->redirectRoute('register', navigate: true);

            return;
        }

        $on
            ? $wishlist->save($user, $this->placeId, $this->province)
            : $wishlist->remove($user, $this->placeId, $this->province);
    }

    public function render()
    {
        $user = Auth::user();
        $joiner = WishlistService::isFor($user);

        return view('livewire.save-wish', [
            'shown' => ! $user || $joiner,
            'saved' => $joiner && app(WishlistService::class)->saved($user, $this->placeId, $this->province),
        ]);
    }
}
