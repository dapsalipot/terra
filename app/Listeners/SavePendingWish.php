<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\WishlistService;
use Illuminate\Auth\Events\Login;

/** A guest tapped a save button and was sent to sign up: the save is made now they are signed in, however they did it. */
class SavePendingWish
{
    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            app(WishlistService::class)->claimPending($event->user);
        }
    }
}
