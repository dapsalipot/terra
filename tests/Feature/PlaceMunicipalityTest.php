<?php

use App\Models\Municipality;
use App\Models\Place;

it('files a place under its town and builds its search key', function () {
    $town = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);
    $place = Place::factory()->inMunicipality($town)->create(['name' => 'Mt. Pulag']);

    expect($place->name_key)->toBe('mount pulag')
        ->and($place->municipality->is($town))->toBeTrue()
        ->and($place->province)->toBe('benguet')
        ->and($place->isChecked())->toBeFalse();
});

it('labels a place by its town, then its province', function () {
    $town = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);

    expect(Place::factory()->inMunicipality($town)->create(['name' => 'Mt. Pulag'])->locationLabel())->toBe('Kabayan, Benguet')
        // a town named for itself does not say its name twice
        ->and(Place::factory()->inMunicipality($town)->create(['name' => 'Kabayan'])->locationLabel())->toBe('Benguet')
        ->and(Place::factory()->inProvince('palawan')->create()->locationLabel())->toBe('Palawan')
        ->and(Place::factory()->create(['country' => 'Japan', 'province' => null])->locationLabel())->toBeNull();
});

it('matches the start of any word, exact name first', function () {
    foreach (['Mount Pulag', 'Pulag Ridge', 'Mount Ulap', 'Spulag Peak', 'Pulag'] as $name) {
        Place::factory()->create(['name' => $name]);
    }

    expect(Place::matching('pulag')->pluck('name')->all())->toBe(['Pulag', 'Pulag Ridge', 'Mount Pulag']);
});

it('keeps two places of one name apart by their towns', function () {
    $coron = Municipality::factory()->inProvince('palawan')->create(['name' => 'Coron']);
    $busuanga = Municipality::factory()->inProvince('palawan')->create(['name' => 'Busuanga']);
    $first = Place::factory()->inMunicipality($coron)->create(['name' => 'White Beach']);
    $second = Place::factory()->inMunicipality($busuanga)->create(['name' => 'White Beach']);

    expect($second->slug)->not->toBe($first->slug)->and($second->slug)->toContain('busuanga');
});

it('keeps its slug when saved again, and follows a new name', function () {
    $coron = townIn('palawan', 'Coron');
    $first = Place::factory()->inMunicipality($coron)->create(['name' => 'White Beach']);
    Place::factory()->inMunicipality(townIn('palawan', 'Busuanga'))->create(['name' => 'White Beach']);

    $first->update(['elevation_m' => 12]);
    expect($first->fresh()->slug)->toBe('white-beach');

    $first->update(['name' => 'Long Beach']);
    expect($first->fresh()->slug)->toBe('long-beach');
});

it('caps the search key at its column, whatever the script of the name', function () {
    // each "€" is written "EUR" in ASCII, so forty of them are 120 letters
    $place = Place::factory()->create(['name' => str_repeat('€', 40)]);

    expect($place->fresh()->name_key)->toHaveLength(100);
});
