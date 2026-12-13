<?php

namespace App\Support;

use App\Livewire\Host\Trips\Create;
use App\Models\User;

/**
 * The stops of the site tour: a short walk round the navigation for someone new, one stop for each part of it that is worth a word.
 *
 * A stop is found on the page by its key, which the layouts print as `data-coach` on that part of the navigation (the sidebar link and
 * the tab that mean the same thing share one key). The words are only what the part is for, and where a phone keeps it; the tour never
 * leaves the page it was started on. A stop whose part is not on screen is left out when the tour starts, which is how Payments is on
 * a desktop's sidebar and not on a phone's tab bar, and why the keys below are not all on every screen.
 *
 * `tests/Feature/CoachTest` checks that every key here is printed by the layout of the role it belongs to, so a renamed link cannot
 * quietly turn the tour into a shorter one.
 */
class Coach
{
    public const HOST = [
        ['key' => 'new-trip', 'title' => 'Post a trip', 'text' => 'Start here. A new trip takes '.Create::LAST_STEP.' short steps, and your draft saves as you go.'],
        ['key' => 'trips', 'title' => 'My trips', 'text' => 'Your trips and their dates. Open one to see who booked, and to share it as a link, a Facebook post or a QR code.'],
        ['key' => 'payments', 'title' => 'Payments', 'text' => 'Proof of payment waits here for you to check, and this is where you say how joiners pay you.'],
        ['key' => 'page', 'title' => 'Your page', 'text' => 'Your public page: a photo, a short bio and your trips. Joiners choose a host by their page.'],
        ['key' => 'more', 'title' => 'More', 'text' => 'Payments, your pickup and drop-off points, Settings and Help are in here.'],
        ['key' => 'help', 'title' => 'Help', 'text' => 'A guide to hosting, and what the words used here mean. You can take this tour again from there.'],
    ];

    public const JOINER = [
        ['key' => 'explore', 'title' => 'Explore', 'text' => 'Every trip hosts have posted. Search by place, type of trip and date.'],
        ['key' => 'discover', 'title' => 'Discover', 'text' => "Photos from hosts' trips, one after another. Tap Book on one you like."],
        ['key' => 'my-trips', 'title' => 'Your trips', 'text' => 'Your bookings, what is left to pay and your QR passes. On a phone this is Home.'],
        ['key' => 'account', 'title' => 'Account', 'text' => 'Your details, saved emergency contacts and settings.'],
        ['key' => 'actions', 'title' => 'Actions', 'text' => 'Your Philippines map, the hosts list and Help are in here.'],
        ['key' => 'help', 'title' => 'Help', 'text' => 'A guide to joining a trip, and what the words used here mean. You can take this tour again from there.'],
    ];

    /**
     * What this account is walked through: a host the console, a joiner the public site. A guest has no account to find its way round, and
     * an admin is staff who know the place, so neither is offered one.
     *
     * @return list<array{key: string, title: string, text: string}>
     */
    public static function stops(?User $user): array
    {
        return match (true) {
            $user === null, $user->isAdmin() => [],
            $user->isHost() => self::HOST,
            default => self::JOINER,
        };
    }
}
