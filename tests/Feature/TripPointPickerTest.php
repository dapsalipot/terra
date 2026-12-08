<?php

use App\Livewire\Host\PointDialog;
use App\Livewire\Host\Trips\Create;
use App\Models\HostMeetupPreset;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDraft;
use App\Models\User;
use Livewire\Livewire;

/*
 * A trip does not hold typed-in pickup and drop-off spots. A host chooses from their saved points, or adds a new one to that list from
 * inside the trip, and a point marked "always" is already chosen when a new trip or a new schedule is started.
 */

function pickerPoint(User $host, string $kind, string $label, array $extra = []): HostMeetupPreset
{
    return HostMeetupPreset::create(['host_id' => $host->id, 'kind' => $kind, 'label' => $label, ...$extra]);
}

it('starts a new trip with the points marked always already chosen', function () {
    $host = newWizardHost();
    pickerPoint($host, 'pickup', 'Cubao terminal', ['always_include' => true, 'address' => 'EDSA']);
    pickerPoint($host, 'pickup', 'Only sometimes');
    pickerPoint($host, 'dropoff', 'Victory Liner', ['always_include' => true]);
    // another host's point, even one marked always, is none of this host's trip
    pickerPoint(newWizardHost(), 'pickup', 'Their terminal', ['always_include' => true]);

    Livewire::actingAs($host)->test(Create::class)
        ->assertCount('meetups', 1)
        ->assertSet('meetups.0.label', 'Cubao terminal')
        ->assertSet('meetups.0.address', 'EDSA')
        ->assertSet('meetups.0.time', '')
        ->assertCount('dropoffs', 1)
        ->assertSet('dropoffs.0.label', 'Victory Liner');
});

it('starts empty when no point is marked always', function () {
    $host = newWizardHost();
    pickerPoint($host, 'pickup', 'Cubao terminal');

    Livewire::actingAs($host)->test(Create::class)->assertSet('meetups', [])->assertSet('dropoffs', []);
});

it('leaves a parked draft as the host left it, so a point they took off stays off', function () {
    $host = newWizardHost();
    pickerPoint($host, 'pickup', 'Cubao terminal', ['always_include' => true]);
    TripDraft::create(['host_id' => $host->id, 'step' => 2, 'payload' => ['title' => 'Parked', 'meetups' => [], 'dropoffs' => []]]);

    Livewire::actingAs($host)->test(Create::class)->assertSet('title', 'Parked')->assertSet('meetups', []);
});

it('drops the blank row an older draft was saved with', function () {
    $host = newWizardHost();
    TripDraft::create(['host_id' => $host->id, 'step' => 2, 'payload' => [
        'title' => 'Parked',
        'meetups' => [['label' => '', 'address' => '', 'time' => ''], ['label' => 'Cubao terminal', 'address' => 'EDSA', 'time' => '06:00', 'save_to_library' => true]],
    ]]);

    Livewire::actingAs($host)->test(Create::class)
        ->assertCount('meetups', 1)
        ->assertSet('meetups.0.label', 'Cubao terminal')
        ->assertSet('meetups.0.time', '06:00');
});

it('adds the always points to a new schedule copied from a trip, without doubling the ones it has', function () {
    $host = newWizardHost();
    $town = townIn('benguet', 'Kabayan');
    pickerPoint($host, 'pickup', 'Baguio terminal', ['always_include' => true, 'municipality_id' => $town->id]);
    pickerPoint($host, 'pickup', 'Cubao terminal', ['always_include' => true]);

    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'place_id' => Place::factory()->inMunicipality($town)->create()->id]);
    $trip->meetups()->create(['kind' => 'pickup', 'label' => 'baguio terminal', 'position' => 0, 'municipality_id' => $town->id, 'time' => '05:30']);

    Livewire::actingAs($host)->test(Create::class, ['from' => $trip->fresh()])
        ->assertCount('meetups', 2)
        // the copy keeps its own time, and its own spelling
        ->assertSet('meetups.0.label', 'baguio terminal')
        ->assertSet('meetups.0.time', '05:30')
        ->assertSet('meetups.1.label', 'Cubao terminal');
});

it('does not change the points of a trip being edited', function () {
    $host = newWizardHost();
    pickerPoint($host, 'pickup', 'Cubao terminal', ['always_include' => true]);
    $trip = Trip::factory()->published()->create(['host_id' => $host->id]);

    Livewire::actingAs($host)->test(Create::class, ['trip' => $trip->fresh()])->assertSet('meetups', []);
});

it('chooses a saved point, once, and takes it off again without losing it from the list', function () {
    $host = newWizardHost();
    $point = pickerPoint($host, 'pickup', 'Cubao terminal', ['address' => 'EDSA']);

    $wizard = Livewire::actingAs($host)->test(Create::class)
        ->call('goToStep', 4)
        ->assertViewHas('pointChoices', fn ($choices) => collect($choices['pickup'])->pluck('label')->all() === ['Cubao terminal'])
        ->call('addSpot', 'pickup', $point->id)
        ->assertCount('meetups', 1)
        ->assertViewHas('pointChoices', fn ($choices) => $choices['pickup'] === [])
        ->assertSee('Cubao terminal');

    $wizard->call('removeSpot', 'pickup', 0)
        ->assertCount('meetups', 0)
        ->assertViewHas('pointChoices', fn ($choices) => count($choices['pickup']) === 1);

    expect(HostMeetupPreset::count())->toBe(1);
});

it('lists the saved points of the kind, not the other, as the ones left to choose', function () {
    $host = newWizardHost();
    pickerPoint($host, 'pickup', 'Cubao terminal');
    pickerPoint($host, 'dropoff', 'Victory Liner');
    pickerPoint(newWizardHost(), 'pickup', 'Their terminal');

    Livewire::actingAs($host)->test(Create::class)->call('goToStep', 4)
        ->assertViewHas('pointChoices', fn ($c) => collect($c['pickup'])->pluck('label')->all() === ['Cubao terminal']
            && collect($c['dropoff'])->pluck('label')->all() === ['Victory Liner'])
        ->assertSeeHtml('dusk="pickup-search"')->assertSeeHtml('dusk="dropoff-search"')
        ->assertSeeHtml('dusk="pickup-new"')->assertSeeHtml('dusk="dropoff-new"')
        ->assertDontSee('Their terminal');
});

it('does not draw a box to type a spot into the trip', function () {
    Livewire::actingAs(newWizardHost())->test(Create::class)->call('goToStep', 4)
        ->assertDontSeeHtml('dusk="meetup-0-label"')->assertDontSeeHtml('dusk="drop-0-label"')
        ->assertDontSee('Save this spot to my library');
});

it('chooses the point a host has just made in the dialog', function () {
    $host = newWizardHost();
    $point = pickerPoint($host, 'dropoff', 'Burnham Park gate');

    Livewire::actingAs($host)->test(Create::class)
        ->dispatch('point-saved', kind: 'dropoff', id: $point->id)
        ->assertCount('dropoffs', 1)
        ->assertSet('dropoffs.0.label', 'Burnham Park gate')
        ->assertCount('meetups', 0);
});

it('copies a saved point’s photo path into the row, to be copied again when the trip is published', function () {
    $host = newWizardHost();
    $point = pickerPoint($host, 'pickup', 'Cubao terminal', ['image' => 'meetups/cubao.jpg']);

    Livewire::actingAs($host)->test(Create::class)->call('addSpot', 'pickup', $point->id)->assertSet('meetups.0.image', 'meetups/cubao.jpg');
});

/*
 * ── The "add a point" dialog inside the trip ──────────────────────────────────────────────
 */

it('opens with the typed words as the name, and only for its own list', function () {
    $host = newWizardHost();

    Livewire::actingAs($host)->test(PointDialog::class, ['kind' => 'pickup', 'philippine' => true])
        ->dispatch('add-point', kind: 'dropoff', name: 'Not mine')
        ->assertSet('open', false)
        ->dispatch('add-point', kind: 'pickup', name: '  Cubao terminal ')
        ->assertSet('open', true)
        ->assertSet('label', 'Cubao terminal')
        ->assertSee('Add a pickup point');
});

it('saves a new point into the host’s list for its kind and tells the trip to choose it', function () {
    $host = newWizardHost();
    $town = townIn('benguet', 'Kabayan');

    Livewire::actingAs($host)->test(PointDialog::class, ['kind' => 'dropoff', 'philippine' => true])
        ->dispatch('add-point', kind: 'dropoff', name: 'Burnham Park gate')
        ->set('province', 'benguet')->set('municipality_id', (string) $town->id)->set('address', 'Session Road')->set('always', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('open', false)
        ->assertSet('label', '')
        ->assertDispatched('point-saved', kind: 'dropoff', id: HostMeetupPreset::sole()->id);

    expect(HostMeetupPreset::sole())
        ->kind->toBe('dropoff')->label->toBe('Burnham Park gate')->address->toBe('Session Road')
        ->municipality_id->toBe($town->id)->always_include->toBeTrue()->host_id->toBe($host->id);
});

it('asks for the town of a Philippine trip’s point, but not of a trip abroad', function () {
    $host = newWizardHost();

    Livewire::actingAs($host)->test(PointDialog::class, ['kind' => 'pickup', 'philippine' => true])
        ->dispatch('add-point', kind: 'pickup', name: 'Cubao terminal')
        ->call('save')
        ->assertHasErrors(['province' => 'required', 'municipality_id' => 'required']);

    expect(HostMeetupPreset::count())->toBe(0);

    Livewire::actingAs($host)->test(PointDialog::class, ['kind' => 'pickup', 'philippine' => false])
        ->dispatch('add-point', kind: 'pickup', name: 'Narita arrivals')
        ->assertDontSeeHtml('dusk="preset-province"')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('point-saved');

    expect(HostMeetupPreset::sole())->label->toBe('Narita arrivals')->municipality_id->toBeNull();
});

it('needs a name', function () {
    Livewire::actingAs(newWizardHost())->test(PointDialog::class, ['kind' => 'pickup', 'philippine' => false])
        ->dispatch('add-point', kind: 'pickup', name: '')
        ->call('save')
        ->assertHasErrors(['label' => 'required'])
        ->assertNotDispatched('point-saved');
});

it('closes without saving anything', function () {
    Livewire::actingAs(newWizardHost())->test(PointDialog::class, ['kind' => 'pickup', 'philippine' => false])
        ->dispatch('add-point', kind: 'pickup', name: 'Half typed')
        ->call('cancel')
        ->assertSet('open', false)->assertSet('label', '');

    expect(HostMeetupPreset::count())->toBe(0);
});
