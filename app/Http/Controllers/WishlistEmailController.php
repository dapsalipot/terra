<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;

/**
 * Turning the wishlist emails off from the link in one, with no signing in: the signature on the link is the proof. Opening it
 * changes nothing, because mail programs open links to look at them; only the button does.
 */
class WishlistEmailController extends Controller
{
    public function show(User $user): View
    {
        return view('wishlist.emails', ['off' => false]);
    }

    public function off(User $user): View
    {
        // Not mass assignable: only this and the switch on Your trips write it.
        $user->forceFill(['wishlist_emails' => false])->save();

        return view('wishlist.emails', ['off' => true]);
    }
}
