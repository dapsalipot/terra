<?php

use App\Livewire\Host\Trips\AddPlace;
use App\Livewire\Host\Trips\Create;
use App\Models\Place;
use App\Models\Trip;
use App\Services\PlaceService;
use App\Support\VisitedProvinces;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

it('saves a Philippine place under its town and puts it on a trip', function () {
    $town = townIn('benguet', 'Kabayan');
    $host = newWizardHost();
    $form = Livewire::actingAs($host)->test(AddPlace::class)
        ->call('open', 'Mt. Ulap')->assertSet('name', 'Mt. Ulap')
        ->set('province', 'benguet')->set('municipality_id', (string) $town->id)->set('category', 'hike')
        ->call('save')->assertHasNoErrors();

    $place = Place::where('name', 'Mt. Ulap')->sole();
    $form->assertDispatched('place-added', placeId: $place->id);
    expect($place->only(['country', 'province', 'municipality_id', 'category', 'difficulty', 'added_by']))->toBe([
        'country' => 'Philippines', 'province' => 'benguet', 'municipality_id' => $town->id, 'category' => 'hike', 'difficulty' => null, 'added_by' => $host->id,
    ])->and($place->added_at)->not->toBeNull();

    // another host can use it at once
    Livewire::actingAs(newWizardHost())->test(Create::class)
        ->dispatch('place-added', placeId: $place->id)
        ->assertSet('destinations.0.place_id', $place->id)->assertSee('Mt. Ulap');
});

it('adds a place under a town, unchecked and usable at once', function () {
    $town = townIn('benguet', 'Kabayan');
    $host = newWizardHost();

    $place = app(PlaceService::class)->add($host, 'Mt. Ulap', $town->id, 'hike');

    expect($place->only(['country', 'province', 'municipality_id', 'category', 'source', 'added_by']))->toBe([
        'country' => 'Philippines', 'province' => 'benguet', 'municipality_id' => $town->id, 'category' => 'hike', 'source' => 'host', 'added_by' => $host->id,
    ])->and($place->checked_at)->toBeNull()->and($place->added_at)->not->toBeNull()
        ->and($place->isChecked())->toBeFalse();
});

it('fills maps and the province filter, and gets a cover by type', function () {
    $place = app(PlaceService::class)->add(newWizardHost(), 'Mt. Ulap', townIn()->id, 'hike');
    $trip = Trip::factory()->create(['place_id' => $place->id]);

    expect(VisitedProvinces::tripProvinces()->where('trip_id', $trip->id)->pluck('province')->all())->toBe(['benguet'])
        ->and($trip->cover_url)->toContain('images/stock/');
});

it('refuses what it cannot place', function (array $input, array $errors) {
    $town = townIn('benguet', 'Kabayan');
    $form = Livewire::actingAs(newWizardHost())->test(AddPlace::class)->call('open', '');
    foreach ($input + ['category' => 'hike'] as $field => $value) {
        $form->set($field, $value === 'the town' ? (string) $town->id : $value);
    }

    $form->call('save')->assertHasErrors($errors);
    expect(Place::count())->toBe(0);
})->with([
    'no town' => [['name' => 'Mt. Ulap', 'province' => 'benguet'], ['municipality_id']],
    'a town that is not on the list' => [['name' => 'Mt. Ulap', 'province' => 'benguet', 'municipality_id' => '999999'], ['municipality_id']],
    'one letter' => [['name' => 'A', 'province' => 'benguet', 'municipality_id' => 'the town'], ['name' => 'min']],
    '81 letters' => [['name' => str_repeat('a', 81), 'province' => 'benguet', 'municipality_id' => 'the town'], ['name' => 'max']],
    'unknown type' => [['name' => 'Mt. Ulap', 'province' => 'benguet', 'municipality_id' => 'the town', 'category' => 'volcano'], ['category' => 'in']],
]);

it('asks for the town in plain words', function () {
    Livewire::actingAs(newWizardHost())->test(AddPlace::class)
        ->call('open', 'Mt. Ulap')->set('province', 'benguet')->set('category', 'hike')
        ->call('save')->assertSee('Pick the city or municipality it is in.');
});

it('refuses a broad name and a repeat in the same town, and offers the place that is there', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    $pulag = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Mount Pulag']);
    $form = Livewire::actingAs(newWizardHost())->test(AddPlace::class)
        ->call('open', 'Benguet mountains')->set('province', 'benguet')->set('municipality_id', (string) $kabayan->id);

    $form->call('save')->assertSee('Name the exact spot, like Mt. Ulap.');
    $form->set('name', 'mt. PULAG')->call('save')
        ->assertSee('Mount Pulag is already in Kabayan, Benguet. Pick it instead.')->assertSee('Use Mount Pulag');
    $form->call('pick', $pulag->id)->assertDispatched('place-added', placeId: $pulag->id);

    expect(Place::count())->toBe(1);
});

it('refuses the same name in the same town but not elsewhere in the province', function () {
    [$coron, $busuanga] = [townIn('palawan', 'Coron'), townIn('palawan', 'Busuanga')];
    $host = newWizardHost();
    app(PlaceService::class)->add($host, 'White Beach', $coron->id, 'beach');

    expect(fn () => app(PlaceService::class)->add($host, 'white beach', $coron->id, 'beach'))
        ->toThrow(ValidationException::class, 'is already in Coron, Palawan');
    expect(app(PlaceService::class)->add($host, 'White Beach', $busuanga->id, 'beach')->municipality_id)->toBe($busuanga->id);
});

it('asks "is it this one?" for the same name in another town, and still saves', function () {
    [$coron, $busuanga] = [townIn('palawan', 'Coron'), townIn('palawan', 'Busuanga')];
    $existing = Place::factory()->inMunicipality($coron)->create(['name' => 'White Beach']);

    $form = Livewire::actingAs(newWizardHost())->test(AddPlace::class)->call('open', 'White Beach')
        ->set('province', 'palawan')->set('municipality_id', (string) $busuanga->id)->set('category', 'beach')
        ->assertSee('Is it this one?')->assertSeeHtml('dusk="use-elsewhere-place"')->assertSee('Coron');

    $form->call('save')->assertHasNoErrors()->assertDispatched('place-added');
    expect(Place::where('name', 'White Beach')->count())->toBe(2);

    // the one it may be is a click away
    Livewire::actingAs(newWizardHost())->test(AddPlace::class)->call('open', 'White Beach')
        ->set('province', 'palawan')->set('municipality_id', (string) $busuanga->id)
        ->call('pick', $existing->id)->assertDispatched('place-added', placeId: $existing->id);
});

it('does not ask "is it this one?" before a town is picked or for a name nobody has', function () {
    $coron = townIn('palawan', 'Coron');
    Place::factory()->inMunicipality($coron)->create(['name' => 'White Beach']);

    Livewire::actingAs(newWizardHost())->test(AddPlace::class)->call('open', 'White Beach')
        ->set('province', 'palawan')->assertDontSee('Is it this one?')
        ->set('municipality_id', (string) $coron->id)->assertDontSee('Is it this one?')
        ->set('name', 'Black Beach')->assertDontSee('Is it this one?');
});

it('lists similar places with where they are while the name is typed', function () {
    Place::factory()->inMunicipality(townIn('benguet', 'Kabayan'))->create(['name' => 'Mount Pulag']);

    Livewire::actingAs(newWizardHost())->test(AddPlace::class)->call('open', '')
        ->set('name', 'mt pulag')->assertSee('Mount Pulag · Kabayan, Benguet');
});

it('lets a host add 10 places a day, by the Philippine day', function () {
    $this->travelTo(Carbon::parse('2026-12-01 10:00', 'Asia/Manila')->utc());
    $town = townIn('benguet', 'Kabayan');
    $host = newWizardHost();
    Place::factory()->count(10)->inMunicipality($town)->create(['added_by' => $host->id, 'added_at' => now()]);
    $add = fn () => Livewire::actingAs($host)->test(AddPlace::class)
        ->call('open', 'Mt. Ulap')->set('province', 'benguet')->set('municipality_id', (string) $town->id)->call('save');

    $add()->assertSee('You can add up to 10 places a day. Try again tomorrow.');
    $this->travelTo(Carbon::parse('2026-12-02 00:01', 'Asia/Manila')->utc());
    $add()->assertHasNoErrors();
});

it('refuses every new place while unlisted places are off', function () {
    config(['joinr.allow_unlisted_places' => false]);

    expect(fn () => app(PlaceService::class)->add(newWizardHost(), 'Mt. Ulap', townIn()->id, 'hike'))
        ->toThrow(ValidationException::class, 'Email '.config('mail.from.address'));
    expect(Place::count())->toBe(0);

    Livewire::actingAs(newWizardHost())->test(AddPlace::class)
        ->call('open', 'Mt. Ulap')->set('province', 'benguet')->set('municipality_id', (string) townIn()->id)->call('save')
        ->assertSee('New places are closed for now.');
});

it('keeps a name with quotes out of the search script', function () {
    $place = Place::factory()->inProvince('benguet')->create(['name' => "Kapitan's \"Peak\" x'+alert(1)+'"]);
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8">'.Livewire::actingAs(newWizardHost())->test(Create::class)->html());
    $button = (new DOMXPath($dom))->query("//button[@dusk='place-option-{$place->id}']")->item(0);

    // getAttribute() decodes entities, as the browser does before Alpine runs the expression.
    expect($button->getAttribute('x-show'))->not->toContain('alert')
        ->and($button->getAttribute('data-search'))->toContain("kapitan's");
});
