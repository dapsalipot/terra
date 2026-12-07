<?php

use App\Models\Place;
use App\Services\PlaceImporter;
use App\Support\PlaceCategories;
use App\Support\PlaceNames;
use App\Support\Provinces;
use Illuminate\Support\Collection;

// The hand-checked list of destinations (resources/data/places/featured.json) the importer ranks and adds.

function featuredList(): Collection
{
    return collect(json_decode(file_get_contents(resource_path('data/places/featured.json')), true));
}

it('lists destinations that each sit in a real town of a real province', function () {
    $towns = collect(json_decode(file_get_contents(resource_path('data/places/municipalities.json')), true))
        ->map(fn ($t) => $t['province'].'|'.PlaceNames::key($t['name']))->flip();
    $list = featuredList();

    expect($list->count())->toBeGreaterThanOrEqual(400)
        ->and($list->every(fn ($e) => is_string($e['name']) && $e['name'] !== '' && mb_strlen($e['name']) <= 80))->toBeTrue()
        ->and($list->every(fn ($e) => isset(PlaceCategories::CATALOG[$e['category']])))->toBeTrue()
        ->and($list->every(fn ($e) => isset(Provinces::CATALOG[$e['province']])))->toBeTrue()
        ->and($list->every(fn ($e) => $towns->has($e['province'].'|'.PlaceNames::key($e['town']))))->toBeTrue()
        ->and($list->every(fn ($e) => in_array($e['importance'], [1, 2, 3], true)))->toBeTrue()
        ->and($list->every(fn ($e) => collect($e['aliases'] ?? [])->every(fn ($a) => is_string($a) && $a !== '')))->toBeTrue();
});

it('names a spot, not an area, except a town, which is named like itself', function () {
    $list = featuredList();

    expect($list->where('category', '!=', 'city')->filter(fn ($e) => PlaceNames::isTooBroad($e['name'], $e['category']))->pluck('name')->all())->toBe([])
        ->and($list->where('category', 'city')->filter(fn ($e) => PlaceNames::key($e['name']) !== PlaceNames::key($e['town']))->pluck('name')->all())->toBe([]);
});

it('gives one town no two places that go by the same name, a town excepted, which any place in it may be named for', function () {
    $keys = featuredList()->where('category', '!=', 'city')->flatMap(fn ($e) => collect([$e['name'], ...($e['aliases'] ?? [])])
        ->map(fn ($name) => $e['province'].'|'.PlaceNames::key($e['town']).'|'.PlaceNames::key($name))->unique());

    expect($keys->duplicates()->values()->all())->toBe([]);
});

it('ranks few destinations as the best known, and has some of every kind of place', function () {
    $list = featuredList();

    expect($list->where('importance', 3)->count())->toBeBetween(20, 60)
        ->and(collect(array_keys(PlaceCategories::CATALOG))->diff($list->pluck('category'))->values()->all())->toBe([]);
});

it('finds the places people ask for, best known first, from the real data', function () {
    app(PlaceImporter::class)->run();

    $top = fn (string $typed, int $count = 8) => Place::matching($typed)->with('municipality')->limit($count)->get();

    expect($top('boracay', 1)->first()->name)->toBe('Boracay')
        ->and($top('malay')->pluck('name'))->toContain('Boracay', 'White Beach')
        ->and($top('la union')->pluck('name'))->toContain('Urbiztondo Beach', 'San Juan')
        ->and($top('pulag', 1)->first()->name)->toBe('Mount Pulag')
        ->and($top('apo', 1)->first()->name)->toBe('Mount Apo')
        // the map names the cave "Underground River", and the entry joins it instead of making a twin
        ->and($top('underground river', 1)->first()->importance)->toBe(3)
        ->and($top('underground river', 1)->first()->municipality->name)->toBe('Puerto Princesa City')
        ->and($top('puerto princesa underground river', 1)->first()->municipality->name)->toBe('Puerto Princesa City')
        ->and($top('mantalingahan', 1)->first()->name)->toBe('Mount Mantalingajan')
        ->and($top('calaguas', 1)->first()->name)->toBe('Calaguas Islands')
        ->and($top('port barton', 1)->first()->name)->toBe('Port Barton');

    // a second run adds no second Boracay, and no twin of a place the map data already had
    expect(app(PlaceImporter::class)->run()['created'])->toBe(0);
});
