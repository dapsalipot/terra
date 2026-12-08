<?php

namespace App\Mail;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * News about a request to join, written to the host.
 *
 * Beside PaymentSubmittedMail, the only booking email whose reader is the host rather than the
 * joiner. Its kinds are the moments a host can still do something about a request.
 */
class HostRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    /** kind => [subject template, view]. 1 is the joiner, 2 the trip, 3 how long is left. */
    private const KINDS = [
        'new_request' => ['%1$s asked to join %2$s', 'emails.host-new-request'],
        'new_booking' => ['%1$s booked %2$s', 'emails.host-new-booking'],
        'lapsing' => ['%1$s\'s request for %2$s lapses in about %3$s', 'emails.host-request-lapsing'],
        'moved' => ['%1$s moved to a new date on %2$s', 'emails.host-booking-moved'],
    ];

    /** @return array<int, string> every kind this mailable writes */
    public static function kinds(): array
    {
        return array_keys(self::KINDS);
    }

    public function __construct(
        public Reservation $reservation,
        public string $kind = 'new_request',
        /** For `moved`: the date the booking was on, as text, and what the admin said about it. */
        public ?string $was = null,
        public ?string $reason = null,
    ) {}

    public function build(): self
    {
        $departure = $this->reservation->departure;
        $trip = $departure->trip;
        $joiner = $this->reservation->displayName();

        [$subject, $view] = self::KINDS[$this->kind] ?? self::KINDS['new_request'];

        $remaining = $this->reservation->holdLeft();

        return $this->subject(vsprintf($subject, [$joiner, $trip->title, $remaining]))
            ->view($view, [
                'hostName' => $trip->host->name,
                'joiner' => $joiner,
                'tripTitle' => $trip->title,
                'when' => $departure->starts_at->format('D, j M Y'),
                'seats' => $this->reservation->seatsLabel(),
                'holdHours' => $this->reservation->holdHours(),
                'remaining' => $remaining,
                'proofBy' => $this->reservation->proof_due_at?->format('D, j M \\a\\t g:ia'),
                'url' => route('host.roster', $departure),
                'was' => $this->was,
                'reason' => $this->reason,
            ]);
    }
}
