<?php

namespace App\Livewire\Onboarding;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * The card on a new account's dashboard that offers the tour of the site. It is a component of its own, so that answering it never
 * redraws the dashboard under it, and so that the dashboards' own queries are the same with it or without it.
 *
 * Nothing starts by itself: "Take the tour" sends the page the event the tour listens for (resources/js/coach.js) and "Skip" is only a
 * no. Both call answered(), which is the one time the account is marked, so the card is not offered again.
 */
class Welcome extends Component
{
    public function answered(): void
    {
        Auth::user()?->markWelcomed();
    }

    public function render()
    {
        $user = Auth::user();

        return view('livewire.onboarding.welcome', ['offer' => $user?->needsWelcome() ? ($user->isHost() ? 'host' : 'joiner') : null]);
    }
}
