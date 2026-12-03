<?php

namespace App\Mail;

use App\Models\Reservation;
use App\Support\Ics;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Every booking email in one mailable.
 *
 * Five separate Mailable classes would each repeat the same job: pull the trip off the booking,
 * format the money in the host's currency, build the token link. The kind is a parameter because
 * that is the only thing that actually differs between them.
 */
class BookingMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * kind => [subject template, view].
     *
     * A template names its parts by position, so one kind can lead with the host and another with the
     * trip: 1 is the host, 2 the trip, 3 what is being refunded, 4 how long is left.
     */
    private const KINDS = [
        'received' => ['Your request for %2$s is with %1$s', 'emails.booking-received'],
        'confirmed' => ['%1$s confirmed your spot', 'emails.booking-confirmed'],
        'rejected' => ['%1$s could not verify your payment', 'emails.payment-rejected'],
        'expiring' => ['Your seat on %2$s is about to be released', 'emails.hold-expiring'],
        'departure_cancelled' => ['%2$s has been cancelled', 'emails.departure-cancelled'],
        'cancelled' => ['Your booking on %2$s was cancelled', 'emails.booking-cancelled'],
    ];

    public function __construct(
        public Reservation $reservation,
        public string $kind,
        public ?string $reason = null,
    ) {}

    public function build(): self
    {
        $trip = $this->reservation->departure->trip;
        $host = $trip->host;
        $money = $this->reservation->money();

        // A cancelled booking holds nothing, so money() reads zero for it. What it is owed back is
        // what cancel() set aside at the moment it let go of the seat.
        $paid = $this->reservation->status === 'cancelled' ? (float) $this->reservation->refund_due : $money['paid'];
        $currency = $host->hostProfile?->currency ?? 'PHP';
        $fmt = fn (float $n) => $currency.' '.number_format($n);

        [$subject, $view] = self::KINDS[$this->kind] ?? self::KINDS['confirmed'];

        $remaining = $this->reservation->expires_at
            ? $this->reservation->expires_at->diffForHumans(['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 1])
            : 'a short while';

        // The host leads where the news is theirs ("Ridgeline confirmed your spot") and the trip where it is
        // about the trip ("Pulag hike has been cancelled"); which one each kind uses is in its template.
        $mail = $this->subject(vsprintf($subject, [$host->name, $trip->title, $fmt((float) $this->reservation->refund_due), $remaining]))
            ->view($view, [
                'name' => $this->reservation->contactName() ?: $this->reservation->displayName(),
                'hostName' => $host->name,
                'tripTitle' => $trip->title,
                'when' => $this->reservation->departure->starts_at->format('D, j M Y'),
                'seats' => $this->reservation->seatsLabel(),
                'holdHours' => $this->reservation->holdHours(),
                'meetup' => $trip->meetup_point,
                'due' => $money['due'] > 0 ? $fmt($money['due']) : 0,
                'paid' => $paid > 0 ? $fmt($paid) : 0,
                'reason' => $this->reason,
                'remaining' => $remaining,
                'url' => route('reservations.show', ['token' => $this->reservation->public_token]),
                // For clients that do not act on the invite, and for someone who deleted it.
                'calendarUrl' => route('calendar.booking', ['token' => $this->reservation->public_token]),
            ]);

        /*
         * The trip, delivered into their calendar rather than offered to them.
         *
         * An attachment whose Content-Type carries the method is what makes Gmail, Outlook and
         * Apple Mail treat this as an invitation: it is filed automatically where the recipient's
         * settings allow, and shown as an invite card where they do not. The method also has to
         * appear inside the file; the two must agree or a client ignores both.
         */
        if ($method = $this->inviteMethod()) {
            $mail->attachData(Ics::invite($this->reservation, $method), 'invite.ics', [
                'mime' => 'text/calendar; charset=UTF-8; method='.$method,
            ]);
        }

        return $mail;
    }

    /** @return 'REQUEST'|'CANCEL'|null */
    private function inviteMethod(): ?string
    {
        return match (true) {
            $this->kind === 'confirmed' => 'REQUEST',
            // Only take out what was put in. A request the host never accepted never reached
            // anybody's calendar, so a cancellation for it would be a stranger's event vanishing.
            in_array($this->kind, ['cancelled', 'departure_cancelled'], true)
                && $this->reservation->confirmed_at !== null => 'CANCEL',
            default => null,
        };
    }
}
