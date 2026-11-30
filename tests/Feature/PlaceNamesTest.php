<?php

use App\Models\Place;
use App\Support\PlaceNames;

it('refuses names that only name an area', function (string $name, string $type) {
    expect(PlaceNames::isTooBroad($name, $type))->toBeTrue();
})->with([
    ['Luzon peaks', 'hike'], ['Benguet mountains', 'hike'], ['Cordillera trails', 'hike'], ['Palawan', 'island'],
    ['Mountain Province', 'hike'], ['All of Visayas and Mindanao', 'beach'], ['Siquijor Island', 'hike'],
    ['Dinagat Island', 'hike'], ['Bicol Beach Tour', 'beach'], ['Lanao lakes', 'hike'], ['Benguet volcanoes', 'hike'],
    ['Cagayan rivers', 'city'],
]);

it('accepts the name of one real place', function (string $name, string $type) {
    expect(PlaceNames::isTooBroad($name, $type))->toBeFalse();
})->with([
    ['Mt. Pulag', 'hike'], ['Mt. Pulag, Benguet', 'hike'], ['Mt. Ulap', 'hike'], ['Cebu City', 'city'],
    ['Davao City', 'city'], ['Quezon City', 'city'], ['Siquijor Island', 'island'], ['Camiguin', 'island'],
    ['Dinagat Island', 'island'],
    // one lake, river or volcano named after its province is one real place
    ['Lake Lanao', 'hike'], ['Laguna Lake', 'beach'], ['Agusan River', 'city'], ['Biliran Volcano', 'hike'],
    // longer names for spots whose short ones read as a province
    ['Mt. Camiguin de Babuyanes', 'hike'], ['Romblon Town', 'city'],
]);

it('reads case, accents and Mt. against Mount as the same name', function () {
    expect(PlaceNames::normalize('  MT.   Ulap '))->toBe('mount ulap')
        ->and(PlaceNames::normalize('Peñablanca Caves'))->toBe('penablanca caves');
});

it('lists similar places as a name is typed', function () {
    $pulag = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    Place::factory()->inProvince('benguet')->create(['name' => 'Mount Ulap']);

    foreach (['mt pulag', 'Pulag Mountain', 'Mt. Pulag via Akiki', 'pula'] as $typed) {
        expect(PlaceNames::similar($typed)->pluck('id')->all())->toBe([$pulag->id]);
    }
    expect(PlaceNames::similar('p'))->toBeEmpty();
});

it('finds the same name in the same province only, skipping the place asked to', function () {
    $ulap = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Ulap']);

    expect(PlaceNames::existing('mt. ULAP', 'benguet')?->id)->toBe($ulap->id)
        ->and(PlaceNames::existing('Mt. Ulap', 'ifugao'))->toBeNull()
        ->and(PlaceNames::existing('Mt. Ulap', 'benguet', $ulap->id))->toBeNull();
});
