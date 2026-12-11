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
