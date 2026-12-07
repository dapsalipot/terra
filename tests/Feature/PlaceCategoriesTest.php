<?php

use App\Livewire\Trips\Index;
use App\Models\Place;
use App\Models\Trip;
use App\Support\PlaceCategories;

it('draws a label and an icon for every kind of place, the waterfalls, caves, lakes and landmarks too', function () {
    expect(array_keys(PlaceCategories::CATALOG))->toBe(['hike', 'island', 'beach', 'surf', 'city', 'waterfall', 'cave', 'lake', 'landmark'])
        ->and(PlaceCategories::label('waterfall'))->toBe('Waterfall')
        ->and(collect(PlaceCategories::CATALOG)->every(fn ($meta) => $meta[1] !== ''))->toBeTrue()
        ->and(array_diff(PlaceCategories::HEADLINE, array_keys(PlaceCategories::CATALOG)))->toBe([]);
});

it('offers only the kinds a trip goes to in the trips filter, and the one picked', function () {
    Trip::factory()->published()->create(['place_id' => Place::factory()->create(['category' => 'hike'])->id]);
    Place::factory()->create(['category' => 'cave']);
    Place::factory()->create(['category' => 'lake']);

    Livewire\Livewire::test(Index::class)
        ->assertViewHas('categories', fn ($kinds) => $kinds->all() === ['hike'])
        ->set('category', 'cave')
        ->assertViewHas('categories', fn ($kinds) => $kinds->all() === ['cave', 'hike']);
});
