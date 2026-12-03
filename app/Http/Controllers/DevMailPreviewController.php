<?php

namespace App\Http\Controllers;

use App\Mail\BookingMail;
use App\Mail\HostRequestMail;
use App\Models\Reservation;
use Illuminate\Http\Request;

/**
 * Every email for one booking, as its reader would get it, to look at before any delivery is set up.
 *
 * Local only (a 404 anywhere else), and read only: it renders the emails and sends nothing, stamps
 * nothing, saves nothing. Rendering is the whole of it, so there is no way for it to write to a booking.
 */
class DevMailPreviewController extends Controller
{
    /** What an email shows for a refund nobody owes, when the page stands one in. */
    private const SAMPLE_REFUND = 1500;

    public function __invoke(Request $request)
    {
        abort_unless(app()->isLocal(), 404);

        $bookings = Reservation::with('departure.trip')->latest('id')->limit(20)->get();
        $booking = Reservation::find($request->integer('reservation')) ?? $bookings->first();

        return view('dev.mail-preview', [
            'bookings' => $bookings,
            'booking' => $booking,
            'emails' => $booking ? $this->emails($booking) : [],
        ]);
    }

    /** @return array<int, array{kind: string, to: ?string, subject: string, html: string, sample: ?string}> */
    private function emails(Reservation $booking): array
    {
        $emails = [];

        foreach (BookingMail::kinds() as $kind) {
            [$drawnFrom, $sample] = $this->drawnFrom($booking, $kind);
            // The pass email announces one pass; a pass code is never in an email, so the figure is the only thing it changes.
            $mail = new BookingMail($drawnFrom, $kind, null, 1);

            $emails[] = ['kind' => $kind, 'html' => $mail->render(), 'subject' => $mail->subject, 'to' => $booking->recipientEmail(), 'sample' => $sample];
        }

        foreach (HostRequestMail::kinds() as $kind) {
            $mail = new HostRequestMail($booking, $kind);

            $emails[] = ['kind' => $kind, 'html' => $mail->render(), 'subject' => $mail->subject, 'to' => $booking->departure->trip->host->email, 'sample' => null];
        }

        return $emails;
    }

    /**
     * The booking an email is drawn from, and the reason when that is a stand-in rather than the real one.
     *
     * Where the booking has nothing for an email to say (no refund owed, nothing left to pay) an unsaved copy
     * with figures in it takes its place, so the other face of that email can be seen too.
     *
     * @return array{0: Reservation, 1: ?string}
     */
    private function drawnFrom(Reservation $booking, string $kind): array
    {
        if ($kind === 'refunded' && (float) $booking->refund_due <= 0) {
            return [$this->copyOf($booking, ['refund_due' => self::SAMPLE_REFUND]), 'this booking is owed no refund, so a refund of '.number_format(self::SAMPLE_REFUND).' stands in'];
        }

        if (in_array($kind, ['pass_ready', 'pre_trip'], true) && $booking->money()['due'] <= 0) {
            // The copy has no payments either, so it owes the whole price.
            return [$this->copyOf($booking, ['fully_paid_at' => null]), 'nothing is left to pay on this booking, so the whole price stands in'];
        }

        return [$booking, null];
    }

    /**
     * An unsaved copy: its relations are the booking's own, bar the payments, which it has none of.
     *
     * replicate() carries over every relation already loaded, and reading what the booking owes loads its
     * payments, so they are emptied here rather than left to a lookup that an unsaved row would answer with nothing.
     */
    private function copyOf(Reservation $booking, array $attributes): Reservation
    {
        $copy = $booking->replicate()->fill($attributes);

        foreach (['departure', 'joiner', 'participants'] as $relation) {
            $copy->setRelation($relation, $booking->$relation);
        }

        return $copy->setRelation('paymentSubmissions', collect())->setRelation('latestPayment', null);
    }
}
