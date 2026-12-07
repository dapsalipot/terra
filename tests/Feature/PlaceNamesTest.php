<?php

use App\Models\Place;
use App\Support\PlaceNames;
use Illuminate\Support\Facades\DB;

it('refuses names that only name an area', function (string $name, string $type) {
    expect(PlaceNames::isTooBroad($name, $type))->toBeTrue();
})->with([
    ['Luzon peaks', 'hike'], ['Benguet mountains', 'hike'], ['Cordillera trails', 'hike'], ['Palawan', 'island'],
    ['Mountain Province', 'hike'], ['All of Visayas and Mindanao', 'beach'], ['Siquijor Island', 'hike'],
    ['Dinagat Island', 'hike'], ['Bicol Beach Tour', 'beach'], ['Lanao lakes', 'hike'], ['Benguet volcanoes', 'hike'],
    ['Cagayan rivers', 'city'], ['Panay Island', 'island'],
    // a surveyor's number is not a name
    ['Mount 387', 'hike'], ['Peak 2', 'hike'], ['Mt. 12', 'hike'], ['Cove 3', 'beach'], ['Benguet Peak 4', 'hike'],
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
    // a numbered summit or cove of a named place is still that place's
    ['Makiling Peak 2', 'hike'], ['Fuego Beach 1', 'beach'],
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

it('finds the same name in the same town only, skipping the place asked to', function () {
    [$kabayan, $itogon] = [townIn('benguet', 'Kabayan'), townIn('benguet', 'Itogon')];
    $ulap = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Mount Ulap']);

    expect(PlaceNames::existing('mt. ULAP', $kabayan->id)?->id)->toBe($ulap->id)
        ->and(PlaceNames::existing('Mt. Ulap', $itogon->id))->toBeNull()
        ->and(PlaceNames::existing('Mt. Ulap', $kabayan->id, $ulap->id))->toBeNull();
});

it('finds a place with a name in another town of the province, or in no town yet', function () {
    [$kabayan, $itogon, $coron] = [townIn('benguet', 'Kabayan'), townIn('benguet', 'Itogon'), townIn('palawan', 'Coron')];
    $ulap = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Mount Ulap']);
    $loose = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Kupapey']);

    expect(PlaceNames::elsewhere('mt. ULAP', 'benguet', $itogon->id)?->id)->toBe($ulap->id)
        ->and(PlaceNames::elsewhere('Mt. Kupapey', 'benguet', $itogon->id)?->id)->toBe($loose->id)
        // the same town is "existing", another province is another place
        ->and(PlaceNames::elsewhere('Mt. Ulap', 'benguet', $kabayan->id))->toBeNull()
        ->and(PlaceNames::elsewhere('Mt. Ulap', 'palawan', $coron->id))->toBeNull();
});

it('finds a name as the database holds it, however long it is', function () {
    $town = townIn('benguet', 'Kabayan');
    $name = str_repeat('€', 40);
    Place::factory()->inMunicipality($town)->create(['name' => $name]);

    expect(PlaceNames::existing($name, $town->id))->not->toBeNull();
});

it('keeps the duplicate check to a handful of rows however long the list is', function () {
    Place::factory()->count(300)->sequence(fn ($s) => ['name' => 'Mount Test '.$s->index])->create();
    $loaded = 0;
    Place::retrieved(function () use (&$loaded) {
        $loaded++;
    });
    DB::enableQueryLog();

    $found = PlaceNames::similar('mount test 7');

    expect($found)->toHaveCount(5)->and($found->first()->name)->toBe('Mount Test 7')
        ->and($loaded)->toBeLessThanOrEqual(200);
    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "places"'))->count())->toBe(1);
});

it('finds every word typed somewhere in the text, whatever its case or order', function (string $typed, bool $found) {
    expect(PlaceNames::found($typed, 'Mount Pulag Dawn Hike', 'Benguet'))->toBe($found);
})->with([
    'a whole word' => ['pulag', true],
    'in capitals' => ['PULAG', true],
    'mt for mount' => ['mt pulag', true],
    'two words, either order' => ['hike pulag', true],
    'a word from another field' => ['benguet', true],
    'the start of a word' => ['pula', true],
    'every word has to be there' => ['pulag siargao', false],
    'something that is not there' => ['taal', false],
    'nothing typed finds everything' => ['', true],
    'only spaces find everything' => ['   ', true],
]);

it('reads accents and punctuation the same on both sides', function () {
    expect(PlaceNames::found('penablanca', 'Peñablanca, Cagayan'))->toBeTrue()
        ->and(PlaceNames::found('Peñablanca', 'penablanca'))->toBeTrue()
        ->and(PlaceNames::found('mt. pulag', 'Mt Pulag'))->toBeTrue();
});
