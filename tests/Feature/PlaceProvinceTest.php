<?php

use App\Models\Place;
use App\Support\Provinces;
use Database\Seeders\PlaceSeeder;
use Illuminate\Support\Facades\Log;

/** The one-off data migration, run over rows saved without a province: what it meets on a database that predates the column. */
function runProvinceBackfill(): void
{
    (require database_path('migrations/2026_11_27_100100_backfill_place_provinces.php'))->up();
}

it('gives every seeded Philippine place a province that is in the catalogue', function () {
    $this->seed(PlaceSeeder::class);
    $ph = Place::where('country', 'Philippines')->get();
    expect($ph)->not->toBeEmpty()
        ->and($ph->every(fn ($p) => in_array($p->province, Provinces::keys(), true)))->toBeTrue()
        ->and(Place::where('country', '!=', 'Philippines')->whereNotNull('province')->count())->toBe(0)
        // A key that is in the catalogue can still be the wrong one.
        ->and($ph->pluck('province', 'name')->all())->toEqual([
            'Mount Pulag' => 'benguet',
            'El Nido' => 'palawan',
            'Coron' => 'palawan',
            'Siargao' => 'surigao-del-norte',
        ]);
});

it('labels a place by its province', function () {
    $palawan = Place::factory()->inProvince('palawan')->make();

    expect($palawan->country)->toBe('Philippines')->and($palawan->provinceLabel())->toBe('Palawan');
    expect(Place::factory()->make(['province' => null])->provinceLabel())->toBeNull();
});

it('backfills a province from a region that names one and leaves the rest null', function () {
    $benguet = Place::factory()->create(['country' => 'Philippines', 'region' => 'Benguet']);
    $lombok = Place::factory()->create(['country' => 'Indonesia', 'region' => 'Lombok']);

    runProvinceBackfill();

    expect($benguet->fresh()->province)->toBe('benguet')
        ->and($lombok->fresh()->province)->toBeNull();
});

it('reads a region as a catalogue name or an alias, whatever its case, prefix or spacing', function () {
    // region as saved => the key it should get
    $expected = [
        'PALAWAN' => 'palawan',
        'surigao del sur' => 'surigao-del-sur',
        ' Ilocos Norte ' => 'ilocos-norte',
        'Mountain Province' => 'mountain-province',
        'Province of Cebu' => 'cebu',
        'PROVINCE OF Tawi-Tawi' => 'tawi-tawi',
        'Prov. Bohol' => 'bohol',
        'prov.Aklan' => 'aklan',
        'Province of Compostela Valley' => 'davao-de-oro',
        'Compostela Valley' => 'davao-de-oro',
        'NCR' => 'metro-manila',
        'Metro Manila' => 'metro-manila',
        'Western Samar' => 'samar',
        'North Cotabato' => 'cotabato',
        'Maguindanao del Norte' => 'maguindanao',
        'Maguindanao del Sur' => 'maguindanao',
        'Cotabato City' => 'maguindanao',
        'City of Isabela' => 'basilan',
        // Stray spaces as pasted text can carry them: doubled, non-breaking inside, non-breaking at the end.
        'Davao  del Sur' => 'davao-del-sur',
        "Davao\u{00A0}del Norte" => 'davao-del-norte',
        "Occidental Mindoro\u{00A0}" => 'occidental-mindoro',
    ];
    $places = collect($expected)->map(
        fn (string $key, string $region) => Place::factory()->create(['country' => 'Philippines', 'region' => $region])
    );

    runProvinceBackfill();

    expect($places->map(fn (Place $place) => $place->fresh()->province)->all())->toBe($expected);
});

it('sets the four seeded places by name before it reads any region', function () {
    // Only the name can give these their key. Mount Pulag's region here names another province, so it also shows which step runs first.
    $regions = ['Mount Pulag' => 'Ifugao', 'El Nido' => null, 'Coron' => 'Visayas', 'Siargao' => 'Surigao'];
    foreach ($regions as $name => $region) {
        Place::factory()->create(['name' => $name, 'country' => 'Philippines', 'region' => $region]);
    }

    runProvinceBackfill();

    expect(Place::pluck('province', 'name')->all())->toEqual([
        'Mount Pulag' => 'benguet',
        'El Nido' => 'palawan',
        'Coron' => 'palawan',
        'Siargao' => 'surigao-del-norte',
    ]);
});

it('never writes outside the Philippines or over a province that is already set', function () {
    // Each of these would match, by region or by seeded name, if the country or the existing province were ignored.
    $abroadByRegion = Place::factory()->create(['country' => 'Indonesia', 'region' => 'Benguet']);
    $abroadByName = Place::factory()->create(['name' => 'Siargao', 'country' => 'Indonesia', 'region' => 'Palawan']);
    $setByRegion = Place::factory()->inProvince('cebu')->create(['region' => 'Benguet']);
    $setByName = Place::factory()->inProvince('ifugao')->create(['name' => 'Mount Pulag', 'region' => 'Benguet']);

    runProvinceBackfill();

    expect($abroadByRegion->fresh()->province)->toBeNull()
        ->and($abroadByName->fresh()->province)->toBeNull()
        ->and($setByRegion->fresh()->province)->toBe('cebu')
        ->and($setByName->fresh()->province)->toBe('ifugao');
});

it('leaves a region it cannot match null and logs only those Philippine places', function () {
    // A bare "Surigao" names two provinces, so it is not guessed.
    $surigao = Place::factory()->create(['name' => 'Lake Mainit', 'country' => 'Philippines', 'region' => 'Surigao']);
    $blank = Place::factory()->create(['name' => 'Unplaced Peak', 'country' => 'Philippines', 'region' => null]);
    Place::factory()->create(['country' => 'Philippines', 'region' => 'Palawan']);
    Place::factory()->create(['country' => 'Indonesia', 'region' => 'Lombok']);
    Log::spy();

    runProvinceBackfill();

    expect($surigao->fresh()->province)->toBeNull()->and($blank->fresh()->province)->toBeNull();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context['places'] === [
        ['id' => $surigao->id, 'name' => 'Lake Mainit', 'region' => 'Surigao'],
        ['id' => $blank->id, 'name' => 'Unplaced Peak', 'region' => null],
    ]);
});

it('logs nothing when every Philippine place has a province', function () {
    Place::factory()->create(['country' => 'Philippines', 'region' => 'Palawan']);
    Place::factory()->create(['country' => 'Indonesia', 'region' => 'Lombok']);
    Log::spy();

    runProvinceBackfill();

    Log::shouldNotHaveReceived('warning');
});

it('finds the provinces with a word that starts with what is typed', function () {
    expect(Provinces::startingWith('la union'))->toBe(['la-union'])
        ->and(Provinces::startingWith('union'))->toBe(['la-union'])
        ->and(Provinces::startingWith('LA'))->toContain('la-union', 'laguna', 'lanao-del-norte', 'lanao-del-sur')
        ->and(Provinces::startingWith('del'))->toContain('davao-del-sur', 'zamboanga-del-norte')
        ->and(Provinces::startingWith('xyz'))->toBe([])
        ->and(Provinces::startingWith(''))->toBe([]);
});
