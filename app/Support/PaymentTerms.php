<?php

namespace App\Support;

use App\Models\TripDeparture;
use Illuminate\Support\Carbon;

/**
 * When money is due, and how to say so in a sentence.
 *
 * A trip expresses each deadline one of three ways: a stretch of hours after the host confirms
 * the seat, the day the trip starts, or nothing at all. This resolves that policy against a real
 * booking, which is the only point at which either becomes a date: the hours need the moment the
 * host said yes, and the trip's day needs the date the booking is on. Never a calendar date typed
 * once for the trip, because a trip is published for several dates at a time and one date cannot
 * be right for all of them.
 *
 * Kept out of the Trip model because both the wizard (validating what a host typed) and the
 * reservation service (stamping a booking) need it, and neither should have to reach through the
 * other to get at it.
 */
class PaymentTerms
{
    /** Longest deadline a host can set: a year of hours. Beyond that it is a typo, not a policy. */
    public const MAX_HOURS = 8760;

    /**
     * The moment a payment is due, or null when the trip asks for no deadline.
     *
     * `$tripDay` is the day the booking's trip starts, passed only when the trip falls due on it. It wins over hours.
     * Both should never be set — the form enforces that — but if data ever arrives with both, the day the joiner was
     * told is the reading least likely to surprise them.
     *
     * The deadline is the end of that day: one that bit at midnight would give the joiner none of the day they were
     * told they had.
     */
    public static function resolve(?int $hours, ?Carbon $tripDay, Carbon $confirmedAt): ?Carbon
    {
        if ($tripDay !== null) {
            return $tripDay->copy()->endOfDay();
        }

        if ($hours !== null && $hours > 0) {
            return $confirmedAt->copy()->addHours(min($hours, self::MAX_HOURS));
        }

        return null;
    }

    /** The downpayment deadline for a booking on this date, confirmed at this moment, if the trip sets one. */
    public static function downpaymentDue(TripDeparture $departure, Carbon $confirmedAt): ?Carbon
    {
        $trip = $departure->trip;

        // A trip with no deposit has nothing to pay early, whatever the field says.
        if (! $trip->takesDeposit()) {
            return null;
        }

        return self::resolve(
            $trip->downpayment_due_hours,
            $trip->downpayment_due_on_trip_day ? $departure->starts_at : null,
            $confirmedAt,
        );
    }

    /** The deadline for settling in full. Applies whether or not a deposit was taken. */
    public static function fullPaymentDue(TripDeparture $departure, Carbon $confirmedAt): ?Carbon
    {
        $trip = $departure->trip;

        return self::resolve(
            $trip->full_payment_due_hours,
            $trip->full_payment_due_on_trip_day ? $departure->starts_at : null,
            $confirmedAt,
        );
    }

    /**
     * A deadline a booking takes with it when it moves from one date to another.
     *
     * One that sat on the day of the date it is leaving goes to the day of the date it is going to: it was the trip's day,
     * and the trip is now another day. Any other stays as it was given. Hours from the host's go-ahead were promised in
     * hours, and a deadline the trip's day cannot account for is not ours to move. The stored date has no memory of how
     * it was worked out, so it is read for what it is: the end of the old date's day, or not.
     */
    public static function followToDate(?Carbon $due, TripDeparture $from, TripDeparture $to): ?Carbon
    {
        $onFromDay = $due !== null
            && $due->toDateTimeString() === $from->starts_at->copy()->endOfDay()->toDateTimeString();

        return $onFromDay ? $to->starts_at->copy()->endOfDay() : $due;
    }

    /**
     * "48 hours" / "3 days" — hours divided back into days when they go in evenly.
     *
     * Hosts think in days and the storage is in hours, so 72 has to come back out as "3 days"
     * or the setting reads as though somebody else typed it.
     */
    public static function describeHours(int $hours): string
    {
        if ($hours >= 24 && $hours % 24 === 0) {
            $days = intdiv($hours, 24);

            return $days.' '.str('day')->plural($days);
        }

        return $hours.' '.str('hour')->plural($hours);
    }

    /** One line a joiner can act on: what is owed and by when. */
    public static function sentence(?Carbon $due, string $what): ?string
    {
        if ($due === null) {
            return null;
        }

        if ($due->isPast()) {
            return $what.' was due '.$due->diffForHumans();
        }

        return $what.' due '.$due->format('j M').' at '.$due->format('g:ia');
    }
}
