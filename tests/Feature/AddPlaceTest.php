<?php

use App\Livewire\Host\Trips\AddPlace;
use App\Livewire\Host\Trips\Create;
use App\Models\Place;
use App\Models\Trip;
use App\Services\PlaceService;
use App\Support\VisitedProvinces;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

it('saves a Philippine place and puts it on a trip', function () {
    $host = newWizardHost();
    $form = Livewire::actingAs($host)->test(AddPlace::class)
        ->call('open', 'Mt. Ulap')->assertSet('name', 'Mt. Ulap')
        ->set('province', 'benguet')->set('category', 'hike')
        ->call('save')->assertHasNoErrors();

    $place = Place::where('name', 'Mt. Ulap')->sole();
    $form->assertDispatched('place-added', placeId: $place->id);
    expect($place->only(['country', 'province', 'category', 'difficulty', 'added_by']))->toBe([
        'country' => 'Philippines', 'province' => 'benguet', 'category' => 'hike', 'difficulty' => null, 'added_by' => $host->id,
    ])->and($place->added_at)->not->toBeNull();

    // another host can use it at once
    Livewire::actingAs(newWizardHost())->test(Create::class)
        ->dispatch('place-added', placeId: $place->id)
        ->assertSet('destinations.0.place_id', $place->id)->assertSee('Mt. Ulap');
});

it('fills maps and the province filter, and gets a cover by type', function () {
    $place = app(PlaceService::class)->add(newWizardHost(), 'Mt. Ulap', 'benguet', 'hike');
    $trip = Trip::factory()->create(['place_id' => $place->id]);

    expect(VisitedProvinces::tripProvinces()->where('trip_id', $trip->id)->pluck('province')->all())->toBe(['benguet'])
        ->and($trip->cover_url)->toContain('images/stock/');
});

it('refuses what it cannot place', function (array $input, array $errors) {
    $form = Livewire::actingAs(newWizardHost())->test(AddPlace::class)->call('open', '');
    foreach ($input + ['category' => 'hike'] as $field => $value) {
        $form->set($field, $value);
    }

    $form->call('save')->assertHasErrors($errors);
    expect(Place::count())->toBe(0);
})->with([
    'no province' => [['name' => 'Mt. Ulap'], ['province' => 'required']],
    'unknown province' => [['name' => 'Mt. Ulap', 'province' => 'atlantis'], ['province' => 'in']],
    'one letter' => [['name' => 'A', 'province' => 'benguet'], ['name' => 'min']],
    '81 letters' => [['name' => str_repeat('a', 81), 'province' => 'benguet'], ['name' => 'max']],
    'unknown type' => [['name' => 'Mt. Ulap', 'province' => 'benguet', 'category' => 'volcano'], ['category' => 'in']],
]);

it('refuses a broad name and a repeat, and offers the place that is there', function () {
    $pulag = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    $form = Livewire::actingAs(newWizardHost())->test(AddPlace::class)
        ->call('open', 'Benguet mountains')->set('province', 'benguet');

    $form->call('save')->assertSee('Name the exact spot, like Mt. Ulap.');
    $form->set('name', 'mt. PULAG')->call('save')
        ->assertSee('Mount Pulag is already in Benguet. Pick it instead.')->assertSee('Use Mount Pulag');
    $form->call('pick', $pulag->id)->assertDispatched('place-added', placeId: $pulag->id);

    expect(Place::count())->toBe(1);
});

it('lists similar places with their province while the name is typed', function () {
    Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);

    Livewire::actingAs(newWizardHost())->test(AddPlace::class)->call('open', '')
        ->set('name', 'mt pulag')->assertSee('Mount Pulag · Benguet');
});

it('lets a host add 10 places a day, by the Philippine day', function () {
    $this->travelTo(Carbon::parse('2026-12-01 10:00', 'Asia/Manila')->utc());
    $host = newWizardHost();
    Place::factory()->count(10)->inProvince('benguet')->create(['added_by' => $host->id, 'added_at' => now()]);
    $add = fn () => Livewire::actingAs($host)->test(AddPlace::class)
        ->call('open', 'Mt. Ulap')->set('province', 'benguet')->call('save');

    $add()->assertSee('You can add up to 10 places a day. Try again tomorrow.');
    $this->travelTo(Carbon::parse('2026-12-02 00:01', 'Asia/Manila')->utc());
    $add()->assertHasNoErrors();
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
