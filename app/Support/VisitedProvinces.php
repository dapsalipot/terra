<?php

namespace App\Support;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The provinces a traveler has been to, for the Your Philippines map. Only their joinr.ph bookings say so.
 *
 * A booking counts when it is the traveler's own and confirmed, on a departure that has started and was
 * not cancelled. What the trip is now (published, taken down, a draft) changes nothing: the booking
 * happened. Such a trip counts once in each Philippine province it has a place in, however many places
 * it has there and however many bookings the traveler holds on it.
 *
 * The map itself shows a free traveler only their latest 3 such trips (mapFor()). My trips counts them all.
 */
class VisitedProvinces
{
    /** How many of the latest trips fill a free traveler's map. */
    public const FREE_TRIPS = 3;

    /** @return array<string, int> province key => trips there, only for provinces with at least one */
    public static function for(User $user): array
    {
        return self::provinceCounts($user);
    }

    /** @return list<int> the traveler's counted trips, one each, the latest departure first */
    public static function latestTripIds(User $user, int $limit = self::FREE_TRIPS): array
    {
        return self::counted($user)
            ->toBase()
            ->select('trip_departures.trip_id')
            ->selectRaw('max(trip_departures.starts_at) as latest')
            ->groupBy('trip_departures.trip_id')
            ->orderByDesc('latest')
            ->orderByDesc('trip_departures.trip_id')
            ->limit($limit)
            ->pluck('trip_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * What the traveler's map shows them. All of it with Premium, or with 3 counted trips or fewer. Otherwise the latest
     * 3 fill it, and a province only older trips reached is veiled: it shows as visited, with nothing about those trips.
     * `total` counts filled and veiled, `earlier` counts the older trips in each filled province that has any, and
     * `only` holds the ids of the trips the free map may list (null for all).
     *
     * @return array{counts: array<string, int>, veiled: list<string>, total: int, earlier: array<string, int>, only: list<int>|null}
     */
    public static function mapFor(User $user): array
    {
        $all = self::for($user);
        $latest = $user->isPremium() ? [] : self::latestTripIds($user, self::FREE_TRIPS + 1);

        if (count($latest) <= self::FREE_TRIPS) {
            return ['counts' => $all, 'veiled' => [], 'total' => count($all), 'earlier' => [], 'only' => null];
        }

        $only = array_slice($latest, 0, self::FREE_TRIPS);
        $counts = self::provinceCounts($user, $only);

        return [
            'counts' => $counts,
            'veiled' => array_keys(array_diff_key($all, $counts)),
            'total' => count($all),
            'earlier' => collect($counts)->map(fn (int $count, string $province) => $all[$province] - $count)->filter()->all(),
            'only' => $only,
        ];
    }

    /**
     * The bookings behind a province's count, one for each trip, soonest first, among `$onlyTripIds` when given.
     *
     * @return Collection<int, Reservation> each with `departure.trip` loaded
     */
    public static function trips(User $user, string $province, ?array $onlyTripIds = null): Collection
    {
        return self::counted($user)
            ->where('trip_provinces.province', $province)
            ->when($onlyTripIds !== null, fn ($query) => $query->whereIn('trip_departures.trip_id', $onlyTripIds))
            ->orderBy('trip_departures.starts_at')
            ->orderBy('reservations.id')
            ->with('departure.trip')
            ->get(['reservations.*'])
            // Rows repeat: one for each of the trip's places here, and for each booking held on it.
            ->unique('departure.trip_id')
            ->values();
    }

    /**
     * One counted booking for each trip, soonest first, with its departure, trip and trail detail loaded: what the
     * share picture's figures add up.
     *
     * @return Collection<int, Reservation>
     */
    public static function allTrips(User $user): Collection
    {
        return self::counted($user)
            ->orderBy('trip_departures.starts_at')
            ->orderBy('reservations.id')
            ->with('departure.trip.hikeDetails')
            ->get(['reservations.*'])
            // A row for each of the trip's places, and for each booking held on it.
            ->unique('departure.trip_id')
            ->values();
    }

    /**
     * The Philippine provinces that trips have places in: `trip_id` and `province`, a row for each such place.
     * A trip's places are its stops and its own place, which is all that a trip without stops has. The map
     * counts these, and Explore's province filter matches and offers the same ones.
     */
    public static function tripProvinces(): QueryBuilder
    {
        return DB::query()->fromSub(
            DB::query()->fromSub(self::tripPlaces(), 'trip_places')
                ->join('places', 'places.id', '=', 'trip_places.place_id')
                ->where('places.country', 'Philippines')
                ->whereNotNull('places.province')
                ->select('trip_places.trip_id', 'places.province'),
            'trip_provinces',
        );
    }

    /** Every trip's places, its stops and its own: `trip_id` and `place_id`, once each. */
    public static function tripPlaces(): QueryBuilder
    {
        // ponytail: gathers every trip's places on each call. Narrow both halves to the trips asked about if it gets slow.
        return DB::table('trip_destinations')->select('trip_id', 'place_id')
            ->union(DB::table('trips')->select('id as trip_id', 'place_id'));
    }

    /** @return array<string, int> province key => counted trips there, among `$onlyTripIds` when given */
    private static function provinceCounts(User $user, ?array $onlyTripIds = null): array
    {
        return self::counted($user)
            ->when($onlyTripIds !== null, fn ($query) => $query->whereIn('trip_departures.trip_id', $onlyTripIds))
            ->toBase()
            ->distinct()
            ->get(['trip_provinces.province', 'trip_departures.trip_id'])
            ->countBy('province')
            ->all();
    }

    /**
     * The bookings that count as having been there: the traveler's own and confirmed, on a departure that has started
     * and was not cancelled, each joined to its departure. The passport's stamps (PassportStamps) go by the same rule.
     */
    public static function bookings(User $user): Builder
    {
        return Reservation::query()
            ->join('trip_departures', 'trip_departures.id', '=', 'reservations.trip_departure_id')
            ->where('reservations.joiner_id', $user->id)
            // With a null id the line above means "has no joiner", which is every guest booking.
            ->whereNotNull('reservations.joiner_id')
            ->where('reservations.status', 'confirmed')
            ->where('trip_departures.starts_at', '<', now())
            ->where('trip_departures.status', '!=', 'cancelled');
    }

    /** The traveler's counted bookings, a row for each place of the trip that is in a Philippine province. */
    private static function counted(User $user): Builder
    {
        return self::bookings($user)
            ->joinSub(self::tripProvinces(), 'trip_provinces', 'trip_provinces.trip_id', '=', 'trip_departures.trip_id');
    }
}
