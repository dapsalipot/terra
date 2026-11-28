<?php

namespace App\Support;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The provinces a traveler has been to, for the Your Philippines map. Only their Tarana bookings say so.
 *
 * A booking counts when it is the traveler's own and confirmed, on a departure that has started and was
 * not cancelled. What the trip is now (published, taken down, a draft) changes nothing: the booking
 * happened. Such a trip counts once in each Philippine province it has a place in, however many places
 * it has there and however many bookings the traveler holds on it.
 */
class VisitedProvinces
{
    /** @return array<string, int> province key => trips there, only for provinces with at least one */
    public static function for(User $user): array
    {
        return self::counted($user)
            ->toBase()
            ->distinct()
            ->get(['places.province', 'trip_departures.trip_id'])
            ->countBy('province')
            ->all();
    }

    /**
     * The bookings behind a province's count, one for each trip, soonest first.
     *
     * @return Collection<int, Reservation> each with `departure.trip` loaded
     */
    public static function trips(User $user, string $province): Collection
    {
        return self::counted($user)
            ->where('places.province', $province)
            ->orderBy('trip_departures.starts_at')
            ->orderBy('reservations.id')
            ->with('departure.trip')
            ->get(['reservations.*'])
            // Rows repeat: one for each of the trip's places here, and for each booking held on it.
            ->unique('departure.trip_id')
            ->values();
    }

    /** The traveler's counted bookings, a row for each place of the trip that is in a Philippine province. */
    private static function counted(User $user): Builder
    {
        // A trip's places are its stops and its own place, which is all that a trip without stops has.
        // ponytail: gathers every trip's places on each call. Narrow both halves to the traveler's trips if it gets slow.
        $tripPlaces = DB::table('trip_destinations')->select('trip_id', 'place_id')
            ->union(DB::table('trips')->select('id as trip_id', 'place_id'));

        return Reservation::query()
            ->join('trip_departures', 'trip_departures.id', '=', 'reservations.trip_departure_id')
            ->joinSub($tripPlaces, 'trip_places', 'trip_places.trip_id', '=', 'trip_departures.trip_id')
            ->join('places', 'places.id', '=', 'trip_places.place_id')
            ->where('reservations.joiner_id', $user->id)
            // With a null id the line above means "has no joiner", which is every guest booking.
            ->whereNotNull('reservations.joiner_id')
            ->where('reservations.status', 'confirmed')
            ->where('trip_departures.starts_at', '<', now())
            ->where('trip_departures.status', '!=', 'cancelled')
            ->where('places.country', 'Philippines')
            ->whereNotNull('places.province');
    }
}
