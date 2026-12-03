<?php

namespace App\Services;

use App\Models\Reservation;

/**
 * The emails that go out because of the date: the evening before a trip, and the morning after it.
 *
 * Each runs from a daily command and stamps the booking it wrote to, so a job that runs twice, or a
 * scheduler that catches up, still writes to a booking once.
 *
 * The day is Manila's. The app clock is UTC, in which "tomorrow" turns over at 08:00 in Manila: a job
 * run at 02:00 there would otherwise count a trip that starts today as one that starts tomorrow.
 */
class TripReminderService
{
    /** The day the emails and the completion of a trip count in: where the trips are. */
    public const TIMEZONE = 'Asia/Manila';

    public function __construct(private BookingNotifier $notifier = new BookingNotifier) {}

    /**
     * Tell each confirmed booker the trip is tomorrow. Returns how many were told.
     *
     * Confirmed seats only: a request nobody granted has not got a trip to be reminded of.
     */
    public function sendPreTrip(): int
    {
        $tomorrow = now(self::TIMEZONE)->addDay()->toDateString();

        $bookings = $this->liveBookings()
            ->whereNull('pre_trip_sent_at')
            ->whereHas('departure', fn ($q) => $q->whereDate('starts_at', $tomorrow))
            ->get();

        return $this->tell($bookings, 'pre_trip', 'pre_trip_sent_at');
    }

    /**
     * Thank each confirmed booker the morning after the trip's last day. Returns how many were told.
     *
     * The last day is the end date, or the start date for a trip with no end date.
     *
     * The email waits for the departure to be completed, because completing it is what opens the review
     * box and the share picture that the email points to. The daily completion has, by this hour, but it
     * can run late (a scheduler that was down for a day), and an email sent before it would link to a page
     * with no box on it. So the last day may be up to three days back, and the stamp still keeps it to one email.
     */
    public function sendAfterTrip(): int
    {
        $yesterday = now(self::TIMEZONE)->subDay()->toDateString();
        $earliest = now(self::TIMEZONE)->subDays(3)->toDateString();

        $bookings = $this->liveBookings()
            ->whereNull('after_trip_sent_at')
            ->whereHas('departure', fn ($q) => $q->where('status', 'completed')
                ->whereRaw('date(coalesce(ends_at, starts_at)) between ? and ?', [$earliest, $yesterday]))
            ->get();

        return $this->tell($bookings, 'after_trip', 'after_trip_sent_at');
    }

    /**
     * Confirmed bookings on a departure that has not been called off, on a trip the platform has not taken down, with what the emails read.
     *
     * A taken-down trip gets neither email. The evening-before one tells people to settle the balance with the host, and the
     * morning-after one points at a trip page that is gone.
     */
    private function liveBookings()
    {
        return Reservation::where('status', 'confirmed')
            ->whereHas('departure', fn ($q) => $q->where('status', '!=', 'cancelled')
                ->whereHas('trip', fn ($t) => $t->where('status', '!=', 'archived')))
            ->with('departure.trip.host.hostProfile', 'participants', 'joiner');
    }

    /**
     * Send `$kind` to each booking that has an address, stamp it, and count it.
     *
     * The stamp is set whether or not the send worked: the notifier reports a failure and carries on,
     * and a job that retried would write twice to the ones that had worked.
     */
    private function tell($bookings, string $kind, string $stamp): int
    {
        $told = 0;

        // An offline walk-in the host added by hand has nobody to write to.
        foreach ($bookings->filter(fn (Reservation $r) => $r->recipientEmail()) as $booking) {
            $this->notifier->send($booking, $kind);
            $booking->update([$stamp => now()]);
            $told++;
        }

        return $told;
    }
}
