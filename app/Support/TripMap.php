<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The open trips, by province and town, for the Trip map. "Open" is what Explore lists, one card an offering.
 * A trip counts once in each province and once in each town it has a place in, stops included. A place with no
 * town, or outside the Philippines, puts nothing on the map.
 */
class TripMap
{
    /**
     * @return array{total: int, categories: list<string>, trips: \Illuminate\Support\Collection<int, Trip>,
     *     provinces: array<string, array{name: string, count: int, towns: array<int, array{name: string, count: int, trips: list<int>}>}>}
     */
    public static function for(?User $viewer, string $category = ''): array
    {
        // ponytail: loads every open trip on each view. Count in SQL and fetch a popout on tap once there are hundreds.
        $open = Trip::collapseSchedules(Trip::listedFor($viewer)
            ->notDeparted()
            ->with(['place', 'host.hostProfile', 'departures', 'priceTiers'])
            ->get());

        $shown = $open->when($category !== '', fn ($trips) => $trips->filter(fn (Trip $t) => $t->place?->category === $category))
            ->keyBy('id');

        $places = DB::query()->fromSub(VisitedProvinces::tripPlaces(), 'trip_places')
            ->join('places', 'places.id', '=', 'trip_places.place_id')
            ->join('municipalities', 'municipalities.id', '=', 'places.municipality_id')
            ->where('places.country', 'Philippines')
            ->whereNotNull('places.province')
            ->whereIn('trip_places.trip_id', $shown->keys())
            ->orderBy('municipalities.name')
            ->get(['trip_places.trip_id', 'places.province', 'municipalities.id as town_id', 'municipalities.name as town'])
            ->groupBy('province');

        $provinces = [];

        // The catalogue's order, which is also what leaves out a province key the map has no shape for.
        foreach (Provinces::CATALOG as $key => $unused) {
            if (! $rows = $places->get($key)) {
                continue;
            }

            $towns = [];

            foreach ($rows->groupBy('town_id') as $townId => $inTown) {
                // $shown is soonest first, and keeps that order here.
                $ids = $shown->keys()->intersect($inTown->pluck('trip_id'))->values()->all();
                $towns[$townId] = ['name' => $inTown->first()->town, 'count' => count($ids), 'trips' => $ids];
            }

            $provinces[$key] = ['name' => Provinces::label($key), 'count' => $rows->unique('trip_id')->count(), 'towns' => $towns];
        }

        return [
            'total' => collect($provinces)->flatMap(fn ($p) => collect($p['towns'])->flatMap(fn ($t) => $t['trips']))->unique()->count(),
            'categories' => $open->pluck('place.category')->filter()->unique()->sort()->values()->all(),
            'trips' => $shown,
            'provinces' => $provinces,
        ];
    }
}
