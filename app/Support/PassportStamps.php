<?php

namespace App\Support;

use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The stamps in a traveler's passport: one for each place their trips have taken them, the trip's own place and not each of its
 * stops. They are worked out from the bookings every time, by the map's rule (VisitedProvinces::bookings), so there is nothing to
 * store, fill in or take back.
 */
class PassportStamps
{
    /** The app keeps UTC; a stamp says the day it was in the Philippines. */
    private const ZONE = 'Asia/Manila';

    /**
     * One stamp for each place, the place visited last first. `inked` says a host scanned someone in on a booking there.
     *
     * @return Collection<int, array{place_id: int, name: string, province: string|null, first: CarbonImmutable, last: CarbonImmutable, when: string, trips: int, inked: bool, tilt: int, bookings: list<array{token: string, title: string, date: string}>}>
     */
    public static function for(User $user): Collection
    {
        return VisitedProvinces::bookings($user)
            ->with(['departure.trip.place', 'participants'])
            ->orderByDesc('trip_departures.starts_at')
            ->orderByDesc('reservations.id')
            ->get(['reservations.*'])
            ->filter(fn (Reservation $booking) => filled($booking->departure->trip?->place?->name))
            ->groupBy(fn (Reservation $booking) => $booking->departure->trip->place_id)
            ->map(function (Collection $bookings) {
                $place = $bookings->first()->departure->trip->place;
                $last = self::day($bookings->first());

                return [
                    'place_id' => $place->id,
                    'name' => $place->name,
                    'province' => $place->provinceLabel(),
                    'first' => self::day($bookings->last()),
                    'last' => $last,
                    'when' => self::month($last),
                    'trips' => $bookings->unique(fn (Reservation $booking) => $booking->departure->trip_id)->count(),
                    'inked' => $bookings->contains(fn (Reservation $booking) => self::scanned($booking)),
                    // A fixed lean for each place, -8 to 8 degrees, so a stamp never moves between visits to the page.
                    'tilt' => $place->id % 17 - 8,
                    'bookings' => $bookings->map(fn (Reservation $booking) => [
                        'token' => $booking->public_token,
                        'title' => $booking->departure->trip->title,
                        'date' => self::day($booking)->format('j M Y'),
                    ])->values()->all(),
                ];
            })
            ->values();
    }

    /**
     * The stamp of this one booking, for its trip's story picture: its own date, and inked only if it was scanned. Null when the
     * booking earns none.
     *
     * @return array{name: string, when: string, inked: bool}|null
     */
    public static function forBooking(Reservation $booking): ?array
    {
        if (! $booking->joiner || ! VisitedProvinces::bookings($booking->joiner)->whereKey($booking->id)->exists()) {
            return null;
        }

        $name = $booking->departure->trip?->place?->name;

        return filled($name)
            ? ['name' => $name, 'when' => self::month(self::day($booking)), 'inked' => self::scanned($booking)]
            : null;
    }

    private static function day(Reservation $booking): CarbonImmutable
    {
        return CarbonImmutable::instance($booking->departure->starts_at)->setTimezone(self::ZONE);
    }

    /** "DEC 2026". */
    private static function month(CarbonImmutable $day): string
    {
        return mb_strtoupper($day->format('M Y'));
    }

    private static function scanned(Reservation $booking): bool
    {
        return $booking->participants->contains(fn ($participant) => $participant->checked_in_at !== null);
    }
}
