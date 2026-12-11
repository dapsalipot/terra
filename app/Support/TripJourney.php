<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\TripMeetup;
use Illuminate\Support\Collection;

/**
 * A trip as one journey: the pickups in order, the place it goes to, then the drop-offs. The place has no coordinates of its own, so
 * Google finds it by name, town, province and country; the stops the host pinned or gave an address for are sent as they are. A stop with neither cannot
 * be placed and is left off, both from the route and from the caption.
 */
class TripJourney
{
    /**
     * `$pickups` and `$dropoffs` are the points the journey runs through: a booking's own two, or the form's choice so far. Left out,
     * they are every point the host listed.
     *
     * @param  Collection<int, TripMeetup>|null  $pickups
     * @param  Collection<int, TripMeetup>|null  $dropoffs
     * @return array{url: string, labels: list<string>}|null Null when there is no key or fewer than two stops can be placed.
     */
    public static function for(Trip $trip, ?Collection $pickups = null, ?Collection $dropoffs = null): ?array
    {
        if (! GoogleMaps::key()) {
            return null;
        }

        $trip->loadMissing('place.municipality');
        $pickups ??= $trip->loadMissing('meetups.municipality')->meetups;
        $dropoffs ??= $trip->loadMissing('dropoffs.municipality')->dropoffs;

        $stops = [];

        foreach ($pickups as $spot) {
            $stops[] = [$spot->label, self::where($spot)];
        }

        if ($trip->place) {
            // Town and province too: Google reads a bare "White Beach" as whichever one it likes best.
            $stops[] = [$trip->place->name, implode(', ', array_filter([$trip->place->name, $trip->place->locationLabel(), $trip->place->country]))];
        }

        foreach ($dropoffs as $spot) {
            $stops[] = [$spot->label, self::where($spot)];
        }

        $stops = array_values(array_filter($stops, fn ($stop) => filled($stop[1])));
        $url = GoogleMaps::journeyUrl(array_column($stops, 1));

        return $url ? ['url' => $url, 'labels' => array_column($stops, 0)] : null;
    }

    /** The pin if there is one, else the address. */
    private static function where($spot): ?string
    {
        return $spot->hasPin() ? "{$spot->lat},{$spot->lng}" : $spot->fullAddress();
    }
}
