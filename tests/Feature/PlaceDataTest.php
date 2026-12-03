<?php

use App\Support\PlaceNames;
use App\Support\Provinces;

// No database: these read the committed data files the importer loads.

it('holds every city and municipality once, each in a real province', function () {
    $rows = json_decode(file_get_contents(resource_path('data/places/municipalities.json')), true);

    expect($rows)->toHaveCount(1634)
        ->and(array_unique(array_column($rows, 'code')))->toHaveCount(1634)
        ->and(array_diff(array_unique(array_column($rows, 'province')), Provinces::keys()))->toBe([])
        ->and(collect($rows)->filter(fn ($r) => $r['city'])->count())->toBe(146);
});

it('files the cities the map files elsewhere where the map does', function () {
    $by = collect(json_decode(file_get_contents(resource_path('data/places/municipalities.json')), true))->keyBy('name');

    expect($by['Isabela City']['province'])->toBe('basilan')
        ->and($by['Cotabato City']['province'])->toBe('maguindanao')
        ->and($by['Manila City']['province'])->toBe('metro-manila')
        ->and($by['Quezon City']['province'])->toBe('metro-manila');
});

it('holds named peaks and beaches, once per town, each in a known town', function () {
    $codes = array_column(json_decode(file_get_contents(resource_path('data/places/municipalities.json')), true), 'code');
    $places = collect(json_decode(file_get_contents(resource_path('data/places/places.json')), true));

    expect($places->where('category', 'hike')->count())->toBeGreaterThanOrEqual(2000)
        ->and($places->where('category', 'beach')->count())->toBeGreaterThanOrEqual(500)
        ->and($places->pluck('ref')->unique())->toHaveCount($places->count())
        ->and($places->pluck('municipality')->unique()->diff($codes)->all())->toBe([])
        ->and($places->groupBy(fn ($p) => $p['municipality'].'|'.PlaceNames::normalize($p['name']))->filter(fn ($g) => $g->count() > 1)->count())->toBe(0)
        ->and($places->filter(fn ($p) => PlaceNames::isTooBroad($p['name'], $p['category']) || mb_strlen($p['name']) > 80)->count())->toBe(0)
        ->and($places->filter(fn ($p) => $p['elevation_m'] !== null && ($p['elevation_m'] < 1 || $p['elevation_m'] > 3000))->count())->toBe(0);
});

it('carries the licence notice beside the data', function () {
    $readme = file_get_contents(resource_path('data/places/README.md'));

    expect($readme)->toContain('ODbL')->toContain('OpenStreetMap contributors')->toContain('CC BY 3.0 IGO');
});
