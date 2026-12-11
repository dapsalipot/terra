<?php

namespace App\Http\Controllers;

use App\Models\ReservationParticipant;
use App\Support\Accents;
use App\Support\PassQr;
use Illuminate\Support\Facades\Auth;

/**
 * The QR square on a boarding pass.
 *
 * It encodes the pass code and nothing else — no URL, no name, no booking id. A code that a
 * scanner has to resolve server-side leaks nothing when someone photographs a stranger's pass,
 * and it is the only thing check-in needs.
 *
 * High error correction on purpose: this gets scanned off a cracked phone screen in daylight at
 * a trailhead, which is the worst case a QR has.
 */
class PassQrController extends Controller
{
    public function __invoke(ReservationParticipant $participant)
    {
        $reservation = $participant->reservation;
        $trip = $reservation?->departure?->trip;

        $isHost = $trip && $trip->host_id === Auth::id();
        $isJoiner = $reservation?->joiner_id && $reservation->joiner_id === Auth::id();

        $token = (string) request()->query('token');
        $holdsToken = $reservation && $token !== '' && hash_equals($reservation->public_token, $token);

        abort_unless($isHost || $isJoiner || $holdsToken, 403);
        abort_unless((bool) $participant->pass_code, 404);

        $accent = Accents::text($trip->host?->hostProfile?->accent);

        return response(PassQr::png($participant->pass_code, $accent), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="joinr-pass-'.$participant->pass_code.'.png"',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
