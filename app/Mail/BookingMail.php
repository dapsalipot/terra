<?php

namespace App\Mail;

use App\Models\Reservation;
use App\Models\Trip;
use App\Support\Ics;
use App\Support\PackingItems;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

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
        'booked' => ['You are booked on %2$s', 'emails.booking-booked'],
        'expiring' => ['Your request for %2$s lapses in about %4$s', 'emails.hold-expiring'],
        'proof_expiring' => ['Send proof of payment for %2$s within about %4$s', 'emails.proof-expiring'],
        'confirmed' => ['%1$s confirmed your spot', 'emails.booking-confirmed'],
        'receipt' => ['%1$s has your receipt for %2$s', 'emails.receipt-received'],
        'pass_ready' => ['Your pass for %2$s is ready', 'emails.pass-ready'],
        'pre_trip' => ['Tomorrow: %2$s', 'emails.pre-trip'],
        'after_trip' => ['How was %2$s?', 'emails.after-trip'],
        'rejected' => ['%1$s could not verify your payment', 'emails.payment-rejected'],
        'cancelled' => ['Your booking on %2$s was cancelled', 'emails.booking-cancelled'],
        'departure_cancelled' => ['%2$s has been cancelled', 'emails.departure-cancelled'],
        'refunded' => ['%1$s has refunded %3$s', 'emails.refund-sent'],
        'moved' => ['Your booking on %2$s moved to a new date', 'emails.booking-moved'],
    ];

    /** @return array<int, string> every kind this mailable writes, in the order of a booking's journey */
    public static function kinds(): array
    {
        return array_keys(self::KINDS);
    }

    public function __construct(
        public Reservation $reservation,
        public string $kind,
        public ?string $reason = null,
        /** For `pass_ready`: how many passes this email announces. */
        public int $passes = 0,
        /** For `moved`: the date the booking was on, as text. */
        public ?string $was = null,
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

        if ($this->kind === 'pass_ready' && $this->passes > 1) {
            $subject = 'Your passes for %2$s are ready';
        }

        // The clock a booking is on depends on what kind of booking it is: a request lapses, a confirmed seat is released.
        $remaining = $this->kind === 'proof_expiring' && $this->reservation->proof_due_at
            ? $this->reservation->proof_due_at->diffForHumans(['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 1])
            : $this->reservation->holdLeft();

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
                // What a joiner sends to hold the seat (the deposit, or the whole price), and by when.
                'payNow' => $fmt($trip->payable_now * $this->reservation->party_size),
                'proofBy' => $this->reservation->proof_due_at?->format('D, j M \\a\\t g:ia'),
                'passes' => $this->passes,
                'was' => $this->was,
                'passUrl' => route('reservations.pass', ['token' => $this->reservation->public_token]),
                'dueBy' => $this->kind === 'pass_ready' ? $this->reservation->nextPaymentDue()?->format('j M') : null,
                ...($this->kind === 'pre_trip' ? $this->preTripDetails($trip) : []),
                // The confirmations list where to meet too (pre_trip brings its own above, with the rest of its details).
                ...(in_array($this->kind, ['booked', 'confirmed'], true) ? ['meetups' => $trip->loadMissing('meetups.municipality')->meetups] : []),
                'receiptLine' => $this->kind === 'receipt' ? $this->receiptLine() : null,
                'passPending' => $this->kind === 'receipt' ? $this->passPending() : null,
                'refund' => $fmt((float) $this->reservation->refund_due),
                'refundedOn' => ($this->reservation->refunded_at ?? now())->format('j M Y'),
                'refundNote' => $this->reservation->refund_note,
                'remaining' => $remaining,
                'url' => route('reservations.show', ['token' => $this->reservation->public_token]),
                // Where the review box is, for the after-trip email: only an account holder can use it.
                'tripUrl' => route('trips.show', $trip),
                'hasAccount' => $this->reservation->joiner_id !== null,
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

    /**
     * What the evening-before email adds to the rest: where to meet, what to bring, and which button.
     *
     * @return array{meetups: Collection, bring: array<int, string>, hasPass: bool}
     */
    private function preTripDetails(Trip $trip): array
    {
        return [
            'meetups' => $trip->loadMissing('meetups.municipality')->meetups,
            'bring' => array_column(PackingItems::resolve($trip->packing_items), 'label'),
            'hasPass' => $this->reservation->participants->contains(fn ($p) => filled($p->pass_code)),
        ];
    }

    /**
     * Whether a seat on this booking is still waiting for its pass.
     *
     * A receipt for the balance arrives after the deposit has been settled and the passes are out, so it must not promise them.
     */
    private function passPending(): bool
    {
        $seats = $this->reservation->participants;

        return $seats->isEmpty() || $seats->contains(fn ($p) => blank($p->pass_code));
    }

    /**
     * What the joiner sent, from only what they entered: "GCash · reference 4821 7730 · sent 3 Dec 2026".
     *
     * A fresh query, not the loaded relation: this runs the moment after the receipt was saved.
     */
    private function receiptLine(): ?string
    {
        $payment = $this->reservation->latestPayment()->first();

        return $payment === null ? null : implode(' · ', array_filter([
            $payment->method,
            $payment->reference_no ? 'reference '.$payment->reference_no : null,
            'sent '.($payment->submitted_at ?? now())->format('j M Y'),
        ]));
    }

    /** @return 'REQUEST'|'CANCEL'|null */
    private function inviteMethod(): ?string
    {
        return match (true) {
            in_array($this->kind, ['confirmed', 'booked'], true) => 'REQUEST',
            // Only take out what was put in. A request the host never accepted never reached
            // anybody's calendar, so a cancellation for it would be a stranger's event vanishing.
            in_array($this->kind, ['cancelled', 'departure_cancelled'], true)
                && $this->reservation->confirmed_at !== null => 'CANCEL',
            default => null,
        };
    }
}
