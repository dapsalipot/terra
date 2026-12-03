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

    /** kind => [subject template, view]. 1 is the joiner, 2 the trip. */
    private const KINDS = [
        'new_request' => ['%1$s asked to join %2$s', 'emails.host-new-request'],
    ];

    public function __construct(
        public Reservation $reservation,
        public string $kind = 'new_request',
    ) {}

    public function build(): self
    {
        $departure = $this->reservation->departure;
        $trip = $departure->trip;
        $joiner = $this->reservation->displayName();

        [$subject, $view] = self::KINDS[$this->kind] ?? self::KINDS['new_request'];

        return $this->subject(vsprintf($subject, [$joiner, $trip->title]))
            ->view($view, [
                'hostName' => $trip->host->name,
                'joiner' => $joiner,
                'tripTitle' => $trip->title,
                'when' => $departure->starts_at->format('D, j M Y'),
                'seats' => $this->reservation->seatsLabel(),
                'holdHours' => $this->reservation->holdHours(),
                'url' => route('host.roster', $departure),
            ]);
    }
}
