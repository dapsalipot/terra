<?php

namespace App\Livewire\Joiner;

use App\Models\WishlistPlace;
use App\Services\WishlistService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The wishlist on Your trips: the dates it has turned up, what is saved, and the switch for the emails.
 *
 * The page loads it lazily, so it mounts only when scrolled to. That is when a date counts as seen, and is not emailed.
 */
class Wishlist extends Component
{
    /** The dates not seen before this visit. Kept, so they stay marked New while the visit lasts. */
    #[Locked]
    public array $new = [];

    public function mount(WishlistService $wishlist): void
    {
        $user = Auth::user();

        if (! WishlistService::isFor($user)) {
            return;
        }

        $dates = $wishlist->matches($user)->modelKeys();
        $this->new = $wishlist->unseen($user, $dates);
        $wishlist->tell($user, $dates, 'seen_at');
    }

    public function remove(int $id): void
    {
        WishlistPlace::where('user_id', Auth::id())->whereKey($id)->delete();
    }

    /** `$on` is what the tapped switch asked for: the emails may have been turned off since this page was drawn. */
    public function toggleEmails(bool $on): void
    {
        // Not mass assignable: only this switch and the turn-off link write it.
        Auth::user()->forceFill(['wishlist_emails' => $on])->save();
    }

    public function placeholder(): string
    {
        return '<div class="min-h-[6rem]"></div>';
    }

    public function render()
    {
        $user = Auth::user();
        $joiner = WishlistService::isFor($user);
        $wishlist = app(WishlistService::class);

        return view('livewire.joiner.wishlist', [
            'shown' => $joiner,
            'offerings' => $joiner ? $wishlist->offerings($wishlist->matches($user)) : collect(),
            'saves' => $joiner ? WishlistPlace::where('user_id', $user->id)->with('place')->oldest('id')->get() : collect(),
            'follows' => $joiner && $user->following()->exists(),
            'emails' => $user->wantsWishlistEmails(),
        ]);
    }
}
