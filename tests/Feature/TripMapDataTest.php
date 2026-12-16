<?php

use App\Models\Municipality;
use App\Models\Place;
use App\Models\Trip;
use App\Models\User;
use App\Support\TripMap;

it('counts a trip once per province and once per town, stops included', function () {
    [$a, $b] = [tripMapTown('benguet', 'Atok'), tripMapTown('benguet', 'Kabayan')];
    $trip = tripMapTrip($a);
    foreach ([$a, $b] as $i => $town) {
        $trip->destinations()->create(['position' => $i, 'place_id' => Place::factory()->inMunicipality($town)->create()->id, 'days' => []]);
    }

    $map = TripMap::for(null);

    expect($map['total'])->toBe(1)
        ->and($map['provinces']['benguet'])->name->toBe('Benguet')->count->toBe(1)
        ->and(array_column($map['provinces']['benguet']['towns'], 'name'))->toBe(['Atok', 'Kabayan'])
        ->and($map['provinces']['benguet']['towns'][$a->id]['trips'])->toBe([$trip->id])
        ->and($map['provinces']['benguet']['towns'][$b->id]['count'])->toBe(1);
});

it('leaves out what /trips does not list', function () {
    $town = tripMapTown();
    tripMapTrip($town, ['status' => 'draft']);
    tripMapTrip($town, departure: ['starts_at' => now()->subDay()]);
    tripMapTrip($town, departure: ['status' => 'cancelled']);
    tripMapTrip($town)->host->forceFill(['suspended_at' => now()])->save();
    tripMapTrip($town)->host->hostProfile->update(['payment_methods' => []]);
    tripMapTrip($town, ['visibility' => 'followers', 'public_at' => now()->addDay()]);

    $map = TripMap::for(null);

    expect($map['total'])->toBe(0)->and($map['provinces'])->toBe([]);
});

it('leaves out places with no town or outside the Philippines', function () {
    tripMapTrip(Place::factory()->inProvince('benguet')->create());
    tripMapTrip(Place::factory()->create(['country' => 'Japan', 'province' => null]));

    expect(TripMap::for(null)['total'])->toBe(0);
});

it('counts two dates of one offering once', function () {
    $town = tripMapTown();
    tripMapTrip($town, ['trip_group_id' => 'group-1']);
    tripMapTrip($town, ['trip_group_id' => 'group-1']);

    expect(TripMap::for(null)['provinces']['benguet']['count'])->toBe(1);
});

it('filters by category but still lists every category', function () {
    tripMapTrip(tripMapTown(), category: 'hike');
    tripMapTrip(tripMapTown('la-union', 'San Juan'), category: 'beach');

    $map = TripMap::for(null, 'beach');

    expect($map['total'])->toBe(1)->and(array_keys($map['provinces']))->toBe(['la-union'])
        ->and($map['categories'])->toBe(['beach', 'hike']);
});
