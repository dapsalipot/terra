<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\User;

/**
 * The free plan's limit on hosts: trips to a few places at a time (config joinr.free_places), with any number of dates. A place counts while one of
 * the host's published trips to it has not left or been cancelled. Premium has no limit.
 */
class HostPlaceLimit
{
    /** How many places a free host may have at a time, from .env (JOINR_FREE_PLACES). */
    public static function free(): int
    {
        return max(1, (int) config('joinr.free_places'));
    }

    /** @return list<int> every place, stops and own place, on the host's published trips still to come */
    public static function inUse(User $host, ?int $exceptTripId = null): array
    {
        return Trip::where('host_id', $host->id)
            ->where('status', 'published')
            ->notDeparted()
            ->when($exceptTripId, fn ($query) => $query->whereKeyNot($exceptTripId))
            ->with('destinations')
            ->get(['id', 'place_id'])
            ->flatMap(fn (Trip $trip) => self::placesOf($trip))
            ->unique()
            ->values()
            ->all();
    }

    /** @return list<int> a trip's places: its stops and its own place */
    public static function placesOf(Trip $trip): array
    {
        return $trip->destinations->pluck('place_id')
            ->push($trip->place_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Whether a free host may save a trip with these places. Allowed when it brings nothing new, each place being on
     * another of their trips or on this one already, and otherwise only while their places stay within the limit.
     *
     * @param  list<int>  $placeIds  the places in the form
     * @param  Trip|null  $editing  the trip being edited, or null for a new one
     */
    public static function allows(User $host, array $placeIds, ?Trip $editing = null): bool
    {
        if ($host->isPremium()) {
            return true;
        }

        $others = self::inUse($host, $editing?->id);
        // A draft was never published, so publishing it brings all of its places in as new.
        $before = $editing && $editing->status !== 'draft' ? self::placesOf($editing) : [];

        if (array_diff($placeIds, $others, $before) === []) {
            return true;
        }

        return count(array_unique([...$others, ...$placeIds])) <= self::free();
    }
}
