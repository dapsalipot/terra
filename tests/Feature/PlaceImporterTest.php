<?php

use App\Models\Municipality;
use App\Models\Place;
use App\Models\Trip;
use App\Models\User;
use App\Services\PlaceImporter;
use Illuminate\Support\Facades\File;

it('files every municipality, its own town place, and the points inside it', function () {
    $stats = app(PlaceImporter::class)->run(base_path('tests/fixtures/places'));

    expect($stats)->toBe(['municipalities' => 6, 'created' => 11, 'adopted' => 0, 'folded' => 2, 'skipped' => 3, 'retired' => 0, 'featured' => 0])
        ->and(Place::where('name', 'White Beach')->count())->toBe(3)         // one per town, never merged
        ->and(Place::where('name', 'Mt. Ulap')->sole()->elevation_m)->not->toBeNull()
        ->and(Place::whereIn('name', ['Hill', 'Benguet mountains'])->count())->toBe(0);
});

it('adds nothing on a second run', function () {
    app(PlaceImporter::class)->run($dir = base_path('tests/fixtures/places'));
    $count = Place::count();

    expect(app(PlaceImporter::class)->run($dir)['created'])->toBe(0)->and(Place::count())->toBe($count);
});

it('keeps a seeded place, its trips and its id, and files it under a town', function () {
    $pulag = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag', 'source' => 'seed', 'elevation_m' => 2926]);
    $trip = Trip::factory()->create(['place_id' => $pulag->id]);
    $siargao = Place::factory()->inProvince('surigao-del-norte')->create(['name' => 'Siargao', 'category' => 'surf']);
    $coron = Place::factory()->inProvince('palawan')->create(['name' => 'Coron', 'category' => 'beach']);

    app(PlaceImporter::class)->run(base_path('tests/fixtures/places'));

    expect(Place::where('name', 'Mount Pulag')->sole()->id)->toBe($pulag->id)
        ->and($pulag->fresh()->municipality->name)->toBe('Kabayan')
        ->and($pulag->fresh()->elevation_m)->toBe(2926)
        ->and($trip->fresh()->place_id)->toBe($pulag->id)
        ->and($siargao->fresh()->municipality->name)->toBe('General Luna')
        // a seeded place that is also a town joins the town's row and keeps its own type
        ->and(Place::where('name', 'Coron')->sole()->only(['id', 'category']))->toBe(['id' => $coron->id, 'category' => 'beach']);
});

it('lets a host-typed twin join the official row, and leaves an unmatched one unchecked', function () {
    $twin = Place::factory()->inProvince('benguet')->create(['name' => 'Mt. Ulap', 'added_by' => User::factory(), 'added_at' => now(), 'source' => 'host']);
    $stray = Place::factory()->inProvince('benguet')->create(['name' => 'Hidden Falls', 'added_by' => User::factory(), 'added_at' => now(), 'source' => 'host']);

    app(PlaceImporter::class)->run(base_path('tests/fixtures/places'));

    expect(Place::where('name', 'Mt. Ulap')->count())->toBe(1)
        ->and($twin->fresh()->municipality->name)->toBe('Itogon')->and($twin->fresh()->isChecked())->toBeTrue()
        ->and($stray->fresh()->municipality_id)->toBeNull()->and($stray->fresh()->isChecked())->toBeFalse();
});

it('leaves a host-added place in the town it was added to, and files the official one beside it', function () {
    $laTrinidad = townIn('benguet', 'La Trinidad');
    $mine = Place::factory()->inMunicipality($laTrinidad)->create(['name' => 'Mt. Ulap', 'added_by' => User::factory(), 'added_at' => now(), 'source' => 'host']);

    app(PlaceImporter::class)->run(base_path('tests/fixtures/places'));

    // the same name in two towns is two places: a place with a town is never moved to another, nor stamped checked for it
    expect($mine->fresh()->municipality_id)->toBe($laTrinidad->id)->and($mine->fresh()->isChecked())->toBeFalse()
        ->and(Place::where('name', 'Mt. Ulap')->count())->toBe(2);
});

it('gives every place the province of its municipality', function () {
    app(PlaceImporter::class)->run(base_path('tests/fixtures/places'));

    expect(Place::with('municipality')->whereNotNull('municipality_id')->get()->every(fn ($p) => $p->province === $p->municipality->province))->toBeTrue();
});

it('applies a correction in the data to a row it imported', function () {
    app(PlaceImporter::class)->run($fixtures = base_path('tests/fixtures/places'));

    $dir = sys_get_temp_dir().'/places-'.uniqid();
    File::makeDirectory($dir);
    File::copy($fixtures.'/municipalities.json', $dir.'/municipalities.json');
    File::put($dir.'/places.json', str_replace('2922', '2930', File::get($fixtures.'/places.json')));

    $stats = app(PlaceImporter::class)->run($dir);
    File::deleteDirectory($dir);

    expect($stats['created'])->toBe(0)
        ->and(Place::where('name', 'Mount Pulag')->sole()->elevation_m)->toBe(2930);
});

it('does not rename a place it files', function () {
    $pulag = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    Place::factory()->inProvince('abra')->create(['name' => 'Mount Pulag']);

    app(PlaceImporter::class)->run(base_path('tests/fixtures/places'));

    expect($pulag->fresh()->slug)->toBe('mount-pulag')->and($pulag->fresh()->municipality->name)->toBe('Kabayan');
});

it('runs from the command and says what it did', function () {
    $this->artisan('places:import', ['--path' => base_path('tests/fixtures/places')])
        ->expectsOutput('municipalities: 6')
        ->expectsOutput('created: 11')
        ->assertSuccessful();
});

it('says so when the data folder is not there', function () {
    $this->artisan('places:import', ['--path' => base_path('tests/fixtures/nowhere')])->assertFailed();

    expect(Place::count())->toBe(0);
});

it('removes a leftover imported place whose name is only a number, and keeps one with trips', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    $junk = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Mount 387', 'source' => 'osm', 'source_ref' => 'osm:node/9001']);
    $used = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Peak 1', 'source' => 'osm', 'source_ref' => 'osm:node/9002']);
    Trip::factory()->create(['place_id' => $used->id]);
    // a name a host typed is theirs to keep, whatever it says
    $typed = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Peak 2', 'source' => 'host', 'added_by' => User::factory(), 'added_at' => now()]);

    $stats = app(PlaceImporter::class)->run(base_path('tests/fixtures/places'));

    expect(Place::whereKey($junk->id)->exists())->toBeFalse()
        ->and(Place::whereKey($used->id)->exists())->toBeTrue()
        ->and(Place::whereKey($typed->id)->exists())->toBeTrue()
        ->and($stats['retired'])->toBe(1);
});

it('files the towns by a search key, so a town is found whatever its accents', function () {
    app(PlaceImporter::class)->run(base_path('tests/fixtures/places'));

    expect(Municipality::where('name', 'Puerto Galera')->sole()->name_key)->toBe('puerto galera');
});
