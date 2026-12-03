<?php

namespace App\Http\Controllers;

use App\Models\MagicLink;
use App\Models\Reservation;
use App\Services\MagicLinkService;
use Illuminate\Support\Facades\Auth;

class MagicLinkController extends Controller
{
    public function __invoke(string $token, MagicLinkService $links)
    {
        $link = $links->consume($token);

        if (! $link) {
            return redirect()->route('login')
                ->with('status', 'That link has expired or was already used. Sign in below, or use Forgot your password to set one.');
        }

        /*
         * Only a link we emailed to an address may create a session, which is why this keys off
         * the link's own user_id rather than anything in the request. Spec 2's host-shared invite
         * links carry no user_id — a link pasted into a group chat must never log anyone in, and
         * must never attach a stranger's booking either.
         */
        if ($link->user) {
            Auth::login($link->user, remember: true);

            if ($link->purpose === 'attach') {
                $this->attachBookings($link);
            }
        }

        if ($link->reservation) {
            return redirect()->route('reservations.show', ['token' => $link->reservation->public_token]);
        }

        return redirect()->route('home');
    }

    /**
     * Attach the named booking, and any other guest booking made with the same address.
     *
     * Clicking a link we emailed proves control of that mailbox, which is exactly the claim every
     * one of those bookings needs. One link per booking would be noise, and leaving the rest
     * behind would send someone hunting for /r/ links they may never have saved.
     *
     * A joiner holds one live booking per departure, which registering enforces for someone signed in. This is
     * the other way a booking reaches an account, so it keeps the rule: a live booking on a departure the account
     * already holds is left as a guest booking, open by its own link. Of two live ones on the same departure, the
     * one the link is for goes first. A booking that holds no seat (cancelled) breaks nothing and still comes along.
     */
    private function attachBookings(MagicLink $link): void
    {
        $user = $link->user;

        $held = Reservation::where('joiner_id', $user->id)->whereIn('status', Reservation::HOLDING)
            ->pluck('trip_departure_id')->flip();

        // Never one that already belongs to somebody: the link proves this mailbox, not their account.
        $guests = Reservation::whereNull('joiner_id')
            ->where(fn ($q) => $q->where('id', $link->reservation_id)
                ->when(filled($link->email), fn ($w) => $w->orWhere('contact_email', $link->email)))
            ->get()
            ->sortBy(fn (Reservation $r) => [$r->id === $link->reservation_id ? 0 : 1, $r->id]);

        foreach ($guests as $booking) {
            $holdsSeat = in_array($booking->status, Reservation::HOLDING, true);

            if ($holdsSeat && $held->has($booking->trip_departure_id)) {
                continue;
            }

            $booking->update(['joiner_id' => $user->id]);

            if ($holdsSeat) {
                $held->put($booking->trip_departure_id, true);
            }
        }
    }
}
