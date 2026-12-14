<?php

namespace App\Support;

/**
 * Google Maps links and the one browser key behind them. The key is public by nature (it is in the page); what protects it is the
 * restriction set in Google Cloud. With no key, everything here gives the keyless address it always did.
 */
class GoogleMaps
{
    /** The browser key, or null when none is set (blank counts as none). */
    public static function key(): ?string
    {
        $key = trim((string) config('services.google.maps_key'));

        return $key === '' ? null : $key;
    }

    /** A map of one pin to put in an iframe. The Embed API with a key, the older keyless embed without. */
    public static function embedUrl(float $lat, float $lng): string
    {
        $key = self::key();

        return $key
            ? 'https://www.google.com/maps/embed/v1/place?key='.rawurlencode($key)."&q={$lat},{$lng}&zoom=15"
            : "https://maps.google.com/maps?q={$lat},{$lng}&z=15&output=embed";
    }

    /** The same for a place known only by name, which Google finds itself; zoomed out far enough to show where it sits. */
    public static function placeUrl(string $where): string
    {
        $key = self::key();
        $where = rawurlencode($where);

        return $key
            ? 'https://www.google.com/maps/embed/v1/place?key='.rawurlencode($key)."&q={$where}&zoom=11"
            : "https://maps.google.com/maps?q={$where}&z=11&output=embed";
    }

    /**
     * One road route through every stop in order, for an iframe: the first is the start, the last the end, the rest waypoints.
     * Stops are places as Google reads them ("lat,lng" or an address). Null without a key, with fewer than two stops, or with more than ten:
     * the Embed API does not say how many waypoints it takes, so ten is the ceiling we trust. (ponytail: raise it if Google documents more.)
     *
     * @param  list<string>  $stops
     */
    public static function journeyUrl(array $stops): ?string
    {
        $key = self::key();
        // A pipe is what separates waypoints, so one inside an address would split it in two.
        $stops = array_values(array_map(fn ($stop) => trim(str_replace('|', '', $stop)), $stops));

        if (! $key || count($stops) < 2 || count($stops) > 10) {
            return null;
        }

        $query = ['key' => $key, 'origin' => $stops[0], 'destination' => $stops[count($stops) - 1], 'mode' => 'driving'];

        if (count($stops) > 2) {
            $query['waypoints'] = implode('|', array_slice($stops, 1, -1));
        }

        return 'https://www.google.com/maps/embed/v1/directions?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** Turn-by-turn to a spot from wherever the person is: to the pin if there is one, else to the address, else nowhere. */
    public static function directionsUrl(?float $lat, ?float $lng, ?string $address): ?string
    {
        $base = 'https://www.google.com/maps/dir/?api=1&destination=';

        return match (true) {
            $lat !== null && $lng !== null => $base."{$lat},{$lng}",
            filled($address) => $base.urlencode($address),
            default => null,
        };
    }
}
