<?php

namespace App\Services;

use App\Mail\BookingMail;
use App\Mail\HostRequestMail;
use App\Mail\PaymentSubmittedMail;
use App\Models\Reservation;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the booking emails, and never lets a send failure undo the thing it is announcing.
 *
 * A confirmation that throws because SMTP is down would roll the host's decision back out of the
 * database, which is far worse than a missing email — the money conversation happens outside this
 * app anyway. Failures are reported and swallowed.
 */
class BookingNotifier
{
    /** Tell the host a receipt is waiting on them. */
    public function notifyHost(Reservation $reservation): void
    {
        $this->toHost($reservation, new PaymentSubmittedMail($reservation));
    }

    /** Tell the host somebody has asked to join, or, on a trip that confirms its own bookings, that they are booked. */
    public function notifyHostOfRequest(Reservation $reservation): void
    {
        $this->toHost($reservation, new HostRequestMail($reservation, $reservation->status === 'confirmed' ? 'new_booking' : 'new_request'));
    }

    /** Tell the host a request they have not answered is about to lapse. */
    public function notifyHostLapsing(Reservation $reservation): void
    {
        $this->toHost($reservation, new HostRequestMail($reservation, 'lapsing'));
    }

    /** Tell the host a booking on one of their trips was moved to another date. */
    public function notifyHostOfMove(Reservation $reservation, ?string $was, ?string $reason): void
    {
        $this->toHost($reservation, new HostRequestMail($reservation, 'moved', $was, $reason));
    }

    private function toHost(Reservation $reservation, Mailable $mail): void
    {
        $host = $reservation->departure?->trip?->host;

        if (! $host?->email) {
            return;
        }

        try {
            Mail::to($host->email)->send($mail);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function send(Reservation $reservation, string $kind, ?string $reason = null, int $passes = 0, ?string $was = null): void
    {
        $to = $reservation->recipientEmail();

        if (! $to) {
            return;   // an offline walk-in the host added by hand has nobody to write to
        }

        try {
            Mail::to($to)->send(new BookingMail($reservation, $kind, $reason, $passes, $was));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
