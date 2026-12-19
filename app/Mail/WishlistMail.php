<?php

namespace App\Mail;

use App\Models\Trip;
use App\Models\User;
use App\Services\WishlistService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** The day's new dates for one joiner's wishlist, each with why it is there. */
class WishlistMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  Collection<int, array{trip: Trip, ids: list<int>, dates: int, when: string}>  $offerings */
    public function __construct(public User $user, public Collection $offerings) {}

    public function build(): self
    {
        $wishlist = app(WishlistService::class);

        return $this->subject('New trip dates for you')->view('emails.wishlist', [
            'rows' => $this->offerings->map(fn (array $offering) => [
                'title' => $offering['trip']->title,
                'url' => route('trips.show', $offering['trip']),
                'line' => $offering['trip']->place->name.' · '.$offering['when'].' · '.$offering['trip']->host->name,
                'why' => $wishlist->why($this->user, $offering['trip']),
            ]),
            'offUrl' => $wishlist->offUrl($this->user),
        ]);
    }
}
