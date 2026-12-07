<?php

use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Place;
use App\Models\Province;
use App\Models\Region;
use App\Services\PsgcSync;
use Illuminate\Support\Facades\Http;

const PSGC_FIXTURES = __DIR__.'/../fixtures/psgc';

it('saves the regions, provinces, towns and barangays, and a town it had not seen gets a place', function () {
    $stats = app(PsgcSync::class)->run(PSGC_FIXTURES);

    expect($stats)->toMatchArray(['regions' => 2, 'provinces' => 2, 'municipalities' => 3, 'new_municipalities' => 3, 'new_places' => 3, 'barangays' => 3, 'orphan_barangays' => 2])
        ->and(Region::where('psgc_code', '010000000')->sole()->region_name)->toBe('Region I')
        ->and(Province::where('name', 'Ilocos Norte')->sole()->province_key)->toBe('ilocos-norte')
        ->and(Municipality::where('psgc_code', '012805000')->sole()->only(['name', 'province', 'is_city']))->toBe(['name' => 'Batac City', 'province' => 'ilocos-norte', 'is_city' => true])
        ->and(Place::where('source_ref', 'psgc:012805000')->sole()->only(['name', 'category', 'province']))->toBe(['name' => 'Batac City', 'category' => 'city', 'province' => 'ilocos-norte'])
        ->and(Barangay::where('psgc_code', '012805001')->sole()->only(['name', 'old_name']))->toBe(['name' => 'Ablan', 'old_name' => 'Ablan Sr.']);
});

it('files a district of Manila under Metro Manila and keeps the barangay\'s own district', function () {
    app(PsgcSync::class)->run(PSGC_FIXTURES);

    $manila = Municipality::where('psgc_code', '133900000')->sole();
    expect($manila->province)->toBe('metro-manila')
        ->and($manila->barangays()->sole()->only(['name', 'sub_municipality']))->toBe(['name' => 'Barangay 1', 'sub_municipality' => 'Tondo I/ii']);
});

it('leaves out a town whose province the site has no key for, and says so', function () {
    $stats = app(PsgcSync::class)->run(PSGC_FIXTURES);

    expect($stats['unmapped'])->toBe(['Lemuria (019901000)'])
        ->and(Municipality::where('psgc_code', '019901000')->exists())->toBeFalse()
        ->and(Barangay::where('psgc_code', '019901001')->exists())->toBeFalse();
});

it('adds nothing on a second run and never takes a place or a trip away', function () {
    app(PsgcSync::class)->run(PSGC_FIXTURES);
    $counts = [Municipality::count(), Place::count(), Barangay::count(), Province::count()];

    $stats = app(PsgcSync::class)->run(PSGC_FIXTURES);

    expect($stats['new_municipalities'])->toBe(0)->and($stats['new_places'])->toBe(0)
        ->and([Municipality::count(), Place::count(), Barangay::count(), Province::count()])->toBe($counts);
});

it('follows a renamed barangay and keeps the ones the source no longer lists', function () {
    app(PsgcSync::class)->run(PSGC_FIXTURES);
    Barangay::where('psgc_code', '012805001')->update(['name' => 'Old spelling']);
    Barangay::create(['psgc_code' => '012805999', 'municipality_id' => Municipality::where('psgc_code', '012805000')->value('id'), 'name' => 'Gone from the list']);

    app(PsgcSync::class)->run(PSGC_FIXTURES);

    expect(Barangay::where('psgc_code', '012805001')->value('name'))->toBe('Ablan')
        ->and(Barangay::where('psgc_code', '012805999')->exists())->toBeTrue();
});

it('reads the files from a web address', function () {
    Http::fake(fn ($request) => Http::response(file_get_contents(PSGC_FIXTURES.'/'.basename($request->url()))));

    expect(app(PsgcSync::class)->run('https://example.test/api')['barangays'])->toBe(3);
});

it('says why when the source sits behind a bot check', function () {
    Http::fake(['*' => Http::response('Just a moment...', 403, ['cf-mitigated' => 'challenge'])]);

    expect(fn () => app(PsgcSync::class)->run('https://example.test/api'))->toThrow(RuntimeException::class, 'bot check');
});

it('refuses a folder with a file missing, and changes nothing', function () {
    expect(fn () => app(PsgcSync::class)->run(__DIR__))->toThrow(RuntimeException::class, 'Cannot read regions.json')
        ->and(Region::count())->toBe(0);
});

it('runs from the command line and reports a failure', function () {
    $this->artisan('psgc:sync', ['--source' => PSGC_FIXTURES])->expectsOutputToContain('barangays: 3')->expectsOutputToContain('Lemuria')->assertSuccessful();
    $this->artisan('psgc:sync', ['--source' => __DIR__])->expectsOutputToContain('Cannot read')->assertFailed();
});
