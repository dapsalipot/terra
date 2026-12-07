<?php

use App\Models\Place;
use App\Models\Trip;
use App\Services\PlaceImporter;
use Illuminate\Support\Facades\File;

/** The importer run over a copy of the fixture folder with this list as its featured.json; `$edit` may change the folder first. */
function importWithFeatured(array $entries, ?Closure $edit = null): array
{
    $dir = sys_get_temp_dir().'/places-featured-'.uniqid();
    File::copyDirectory(base_path('tests/fixtures/places'), $dir);
    File::put($dir.'/featured.json', json_encode($entries));
    $edit?->__invoke($dir);

    try {
        return app(PlaceImporter::class)->run($dir);
    } finally {
        File::deleteDirectory($dir);
    }
}

function featuredEntry(array $overrides = []): array
{
    return $overrides + ['name' => 'Hidden Falls', 'category' => 'waterfall', 'province' => 'benguet', 'town' => 'Kabayan', 'importance' => 2];
}

it('ranks a place the data already holds, by any of its names, and keeps the name the data gave it', function () {
    $stats = importWithFeatured([featuredEntry(['name' => 'Ulap Peak', 'category' => 'hike', 'town' => 'Itogon', 'importance' => 3, 'aliases' => ['Mt. Ulap', 'Ampucao Ulap']])]);

    $ulap = Place::where('name', 'Mt. Ulap')->sole();

    expect($stats['featured'])->toBe(1)->and($stats['created'])->toBe(11)
        ->and($ulap->importance)->toBe(3)
        ->and($ulap->alias_key)->toBe('|ulap peak|ampucao ulap|')
        ->and($ulap->slug)->toBe('mt-ulap')
        ->and(Place::where('name', 'Ulap Peak')->exists())->toBeFalse();
});

it('makes a featured place the data does not hold, and no second one on the next run', function () {
    $entry = featuredEntry(['aliases' => ['Kabayan Falls']]);

    $stats = importWithFeatured([$entry]);
    $falls = Place::where('name', 'Hidden Falls')->sole();

    expect($stats['featured'])->toBe(1)->and($stats['created'])->toBe(12)
        ->and($falls->only(['category', 'province', 'source', 'importance', 'alias_key']))
        ->toBe(['category' => 'waterfall', 'province' => 'benguet', 'source' => 'seed', 'importance' => 2, 'alias_key' => '|kabayan falls|'])
        ->and($falls->municipality->name)->toBe('Kabayan')->and($falls->isChecked())->toBeTrue();

    expect(importWithFeatured([$entry])['created'])->toBe(0)
        ->and(Place::where('name', 'Hidden Falls')->sole()->alias_key)->toBe('|kabayan falls|');
});

it('files a place that has no town yet under the featured town, and keeps its id, slug and trips', function () {
    $seeded = Place::factory()->inProvince('benguet')->create(['name' => 'Hidden Falls', 'category' => 'waterfall', 'source' => 'seed']);
    $trip = Trip::factory()->create(['place_id' => $seeded->id]);

    $stats = importWithFeatured([featuredEntry()]);

    expect(Place::where('name', 'Hidden Falls')->sole()->id)->toBe($seeded->id)
        ->and($seeded->fresh()->municipality->name)->toBe('Kabayan')
        ->and($seeded->fresh()->importance)->toBe(2)
        ->and($seeded->fresh()->slug)->toBe($seeded->slug)
        ->and($trip->fresh()->place_id)->toBe($seeded->id)
        ->and($stats['created'])->toBe(11)->and($stats['adopted'])->toBe(1);
});

it('does not take the town place for a place named like the town, unless the entry is a city', function () {
    importWithFeatured([featuredEntry(['name' => 'Coron Island', 'category' => 'island', 'province' => 'palawan', 'town' => 'Coron', 'importance' => 3, 'aliases' => ['Coron']])]);

    expect(Place::where('name', 'Coron')->sole()->only(['category', 'importance']))->toBe(['category' => 'city', 'importance' => 0])
        ->and(Place::where('name', 'Coron Island')->sole()->importance)->toBe(3);

    importWithFeatured([featuredEntry(['name' => 'Coron', 'category' => 'city', 'province' => 'palawan', 'town' => 'Coron', 'importance' => 3])]);

    expect(Place::where('name', 'Coron')->sole()->importance)->toBe(3);
});

it('skips a featured entry whose town the data does not have, or whose name is too broad', function () {
    $stats = importWithFeatured([featuredEntry(['town' => 'Nowhere']), featuredEntry(['name' => 'Benguet mountains', 'category' => 'hike'])]);

    // the three rows the fixture data already skips, and these two
    expect($stats['featured'])->toBe(0)->and($stats['skipped'])->toBe(5)
        ->and(Place::where('name', 'Hidden Falls')->exists())->toBeFalse();
});

it('folds a row the data gains later into the featured place instead of making a twin', function () {
    $entry = featuredEntry();
    importWithFeatured([$entry]);

    $stats = importWithFeatured([$entry], function (string $dir) {
        $rows = json_decode(File::get($dir.'/places.json'), true);
        $rows[] = ['ref' => 'osm:node/2001', 'name' => 'Hidden Falls', 'category' => 'waterfall', 'municipality' => '141107000', 'elevation_m' => 1200];
        File::put($dir.'/places.json', json_encode($rows));
    });

    expect(Place::where('name', 'Hidden Falls')->count())->toBe(1)
        ->and(Place::where('name', 'Hidden Falls')->sole()->only(['elevation_m', 'importance']))->toBe(['elevation_m' => 1200, 'importance' => 2])
        ->and($stats['created'])->toBe(0);
});

it('takes the town place for an entry named like the town, whatever its kind, and makes no twin on the next run', function () {
    $entry = featuredEntry(['name' => 'Coron', 'category' => 'lake', 'province' => 'palawan', 'town' => 'Coron', 'importance' => 2]);

    importWithFeatured([$entry]);
    importWithFeatured([$entry]);

    expect(Place::where('name', 'Coron')->sole()->only(['category', 'importance']))->toBe(['category' => 'city', 'importance' => 2]);
});
