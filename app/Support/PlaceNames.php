<?php

namespace App\Support;

use App\Models\Place;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Place names: how two spellings count as one, which names are too broad to be one destination, and which places a
 * name being typed might mean. Hosts add places and the free plan counts them, so each has to be one spot.
 */
class PlaceNames
{
    /** Areas besides the 82 provinces in Provinces::CATALOG. A name made of these and general words alone is broad. */
    private const AREAS = [
        'Luzon', 'Visayas', 'Mindanao', 'Philippines', 'NCR', 'National Capital Region', 'Cordillera',
        'Cordillera Administrative Region', 'CAR', 'Ilocos', 'Ilocos Region', 'Cagayan Valley', 'Central Luzon',
        'Calabarzon', 'Mimaropa', 'Bicol', 'Bicolandia', 'Western Visayas', 'Central Visayas', 'Eastern Visayas',
        'Negros', 'Negros Island Region', 'Mindoro', 'Zamboanga', 'Zamboanga Peninsula', 'Northern Mindanao',
        'Davao', 'Davao Region', 'Soccsksargen', 'Caraga', 'Bangsamoro', 'BARMM', 'Lanao', 'Surigao', 'Agusan',
        'Camarines', 'Misamis', 'Dinagat', 'Dinagat Island',
    ];

    /**
     * Words for the kind of place or trip, or a side of an area. They never say which spot. "Lake", "river" and
     * "volcano" are left out, though their plurals are here: Lake Lanao or Biliran Volcano is one real place.
     */
    private const GENERAL = [
        'mountain', 'mountains', 'mount', 'mounts', 'peak', 'peaks', 'summit', 'summits', 'hill', 'hills', 'range',
        'ranges', 'volcanoes', 'hike', 'hikes', 'hiking', 'trail', 'trails', 'trek', 'treks', 'trekking',
        'camp', 'camps', 'camping', 'island', 'islands', 'isle', 'isles', 'beach', 'beaches', 'sandbar', 'sandbars',
        'resort', 'resorts', 'surf', 'surfing', 'spot', 'spots', 'city', 'cities', 'lakes', 'rivers',
        'falls', 'waterfall', 'waterfalls', 'cave', 'caves', 'tour', 'tours', 'trip', 'trips', 'adventure',
        'adventures', 'destination', 'destinations', 'north', 'northern', 'south', 'southern', 'east', 'eastern',
        'west', 'western', 'central', 'all', 'and', 'the', 'of', 'in', 'at', 'area', 'areas', 'region', 'regions',
        'province', 'provinces',
    ];

    /** Island provinces small enough to be one destination. */
    private const SMALL_ISLANDS = [
        'batanes', 'biliran', 'camiguin', 'catanduanes', 'dinagat', 'guimaras', 'marinduque', 'siquijor',
    ];

    /** A name as it is compared: ASCII, lowercase words, with "mt" read as "mount". */
    public static function normalize(string $name): string
    {
        $words = preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($name)));

        return trim(preg_replace('/\bmt\b/', 'mount', $words));
    }

    /** Whether a name only says roughly where, like "Benguet mountains", instead of naming one spot. */
    public static function isTooBroad(string $name, string $category): bool
    {
        $name = self::normalize($name);
        $areas = self::areas();

        // Cebu City, Davao City and Quezon City are each one place.
        if (preg_match('/^(.+) city$/', $name, $match) && in_array($match[1], $areas, true)) {
            return false;
        }

        if ($category === 'island' && in_array(preg_replace('/ islands?$/', '', $name), self::SMALL_ISLANDS, true)) {
            return false;
        }

        // Areas go before general words, because "Mountain Province" and "Dinagat Islands" are areas.
        foreach ($areas as $area) {
            $name = preg_replace('/\b'.$area.'\b/', ' ', $name);
        }

        return array_diff(self::words($name), self::GENERAL) === [];
    }

    /**
     * The places a typed name might mean: the place's name holds the typed one or is held by it, or has every typed
     * word that is not a general one. Exact matches come first.
     *
     * @return Collection<int, Place>
     */
    public static function similar(string $name, int $limit = 5): Collection
    {
        $typed = self::normalize($name);

        if (strlen($typed) < 2) {
            return collect();
        }

        $specific = array_diff(self::words($typed), self::GENERAL);

        // ponytail: fine for a few thousand places, store the normalized name if it grows
        return Place::orderBy('name')->get()
            ->filter(function (Place $place) use ($typed, $specific) {
                $known = self::normalize($place->name);

                return $known !== '' && (str_contains($known, $typed) || str_contains($typed, $known)
                    || ($specific !== [] && array_diff($specific, self::words($known)) === []));
            })
            ->sortBy(fn (Place $place) => [self::normalize($place->name) !== $typed, $place->name])
            ->take($limit)
            ->values();
    }

    /** The place in this province with the same name, if there is one, other than the place `$exceptId` names. */
    public static function existing(string $name, string $province, ?int $exceptId = null): ?Place
    {
        $wanted = self::normalize($name);

        return Place::where('province', $province)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->orderBy('id')
            ->get()
            ->first(fn (Place $place) => self::normalize($place->name) === $wanted);
    }

    /** @return list<string> every area, normalized, longest first, so "Davao del Sur" is taken out before "Davao" */
    private static function areas(): array
    {
        return collect(self::AREAS)->concat(array_values(Provinces::CATALOG))
            ->map(fn (string $area) => self::normalize($area))
            ->unique()
            ->sortByDesc(fn (string $area) => strlen($area))
            ->values()
            ->all();
    }

    /** @return list<string> */
    private static function words(string $normalized): array
    {
        return preg_split('/\s+/', $normalized, -1, PREG_SPLIT_NO_EMPTY);
    }
}
