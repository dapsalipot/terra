<?php

use App\Livewire\Host\Trips\Create;
use App\Models\HostMeetupPreset;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDraft;
use App\Models\TripMeetup;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('asks for a province and a town on a named pickup and drop-off of a trip with a Philippine stop', function () {
    $wizard = philippineWizard(townIn('benguet', 'Kabayan'))
        ->set('meetups.0.label', 'Cubao terminal')->set('dropoffs.0.label', 'Cubao terminal')->call('next');

    $wizard->assertHasErrors(['meetups.0.province' => 'required_with', 'meetups.0.municipality_id' => 'required_with',
        'dropoffs.0.province' => 'required_with', 'dropoffs.0.municipality_id' => 'required_with']);
});

it('says in words what is missing', function () {
    $html = philippineWizard(townIn())->set('meetups.0.label', 'Cubao terminal')->call('next')->html();

    expect($html)->toContain('Pick the province.')->toContain('Pick the city or municipality.');
});

it('refuses a town outside the chosen province, and asks nothing of a blank row', function () {
    $itogon = townIn('benguet', 'Itogon');
    $wizard = philippineWizard(townIn('benguet', 'Kabayan'))
        ->set('meetups.0.label', 'Baguio terminal')->set('meetups.0.province', 'palawan')->set('meetups.0.municipality_id', (string) $itogon->id)->call('next');

    $wizard->assertHasErrors(['meetups.0.municipality_id'])->assertHasNoErrors(['dropoffs.0.province']);
});

it('refuses a town that is not on the list at all', function () {
    philippineWizard(townIn())
        ->set('meetups.0.label', 'Baguio terminal')->set('meetups.0.province', 'benguet')->set('meetups.0.municipality_id', '999999')->call('next')
        ->assertHasErrors(['meetups.0.municipality_id']);
});

it('lets a trip go on with its pickup and drop-off in a town of their own province', function () {
    $kabayan = townIn('benguet', 'Kabayan');

    philippineWizard($kabayan)
        ->set('meetups.0.label', 'Baguio terminal')->set('meetups.0.province', 'benguet')->set('meetups.0.municipality_id', (string) $kabayan->id)
        ->set('dropoffs.0.label', 'Baguio terminal')->set('dropoffs.0.province', 'benguet')->set('dropoffs.0.municipality_id', (string) $kabayan->id)
        ->call('next')->assertHasNoErrors()->assertSet('step', Create::LAST_STEP);
});

it('saves the town on the pickup, the drop-off and a saved preset, and the address stays the rest of the line', function () {
    $quezon = townIn('metro-manila', 'Quezon City');
    $wizard = philippineWizard($quezon)->set('title', 'Lock Trip')->set('price', '500')
        ->set('meetups.0', ['label' => 'Cubao terminal', 'address' => 'EDSA cor. Aurora Blvd', 'province' => 'metro-manila', 'municipality_id' => (string) $quezon->id, 'save_to_library' => true] + Create::BLANK_SPOT)
        ->set('dropoffs.0', ['label' => 'Cubao terminal', 'province' => 'metro-manila', 'municipality_id' => (string) $quezon->id] + Create::BLANK_SPOT)
        ->call('publish')->assertHasNoErrors();

    $pickup = TripMeetup::where('kind', 'pickup')->sole();
    expect($pickup->municipality_id)->toBe($quezon->id)
        ->and($pickup->fullAddress())->toBe('EDSA cor. Aurora Blvd, Quezon City, Metro Manila')
        ->and($pickup->map_link)->toContain(urlencode('EDSA cor. Aurora Blvd, Quezon City, Metro Manila'))
        ->and(HostMeetupPreset::sole()->municipality_id)->toBe($quezon->id)
        ->and(TripMeetup::where('kind', 'dropoff')->sole()->municipality_id)->toBe($quezon->id);
});

it('leaves open lines on a trip whose stops are all abroad', function () {
    $trips = publishViaWizard(['meetups.0.label' => 'Narita arrivals', 'meetups.0.address' => 'Terminal 2']);   // factory place: abroad

    expect($trips)->toHaveCount(1)->and(TripMeetup::sole()->municipality_id)->toBeNull();
});

it('drops a town left on a row after the stop that needed it was swapped for one abroad', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    $host = newWizardHost();
    $wizard = Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', Place::factory()->create()->id)   // abroad
        ->set('departures', [['starts_at' => now()->addWeek()->toDateString(), 'ends_at' => '', 'capacity' => 9]])
        ->set('title', 'Swapped Trip')->set('price', '500')
        ->set('meetups.0', ['label' => 'Baguio terminal', 'province' => 'benguet', 'municipality_id' => (string) $kabayan->id] + Create::BLANK_SPOT)
        ->call('publish')->assertHasNoErrors();

    expect(TripMeetup::sole()->municipality_id)->toBeNull();
});

it('loads and shows an old pickup without a town, and asks for one when the host saves it again', function () {
    $trip = Trip::factory()->published()->create(['place_id' => Place::factory()->inMunicipality(townIn())->create()->id]);
    $trip->syncDestinations([['place_id' => $trip->place_id, 'days' => ['']]]);
    $old = TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'label' => 'Cubao', 'address' => 'EDSA, Quezon City', 'position' => 0]);

    expect($old->fullAddress())->toBe('EDSA, Quezon City');
    Livewire::actingAs($trip->host)->test(Create::class, ['trip' => $trip])->assertSet('meetups.0.municipality_id', '')->call('publish')
        ->assertHasErrors(['meetups.0.municipality_id']);
});

it('shows the province and town pickers only on a trip with a Philippine stop', function () {
    $kabayan = townIn('benguet', 'Kabayan');

    philippineWizard($kabayan)->set('meetups.0.province', 'benguet')
        ->assertSeeHtml('dusk="meetup-0-province"')->assertSeeHtml('dusk="drop-0-province"')
        ->assertSeeHtml('dusk="meetup-0-address"')->assertSeeHtml('dusk="drop-0-address"')
        ->assertSee('Rest of the address')->assertSee('Street, barangay, landmark')
        // the towns of a province a row names, and no others
        ->assertSeeHtml('<option value="'.$kabayan->id.'"');

    Livewire::actingAs(newWizardHost())->test(Create::class)->call('addDestination', Place::factory()->create()->id)->call('goToStep', 4)
        ->assertDontSeeHtml('dusk="meetup-0-province"')->assertSeeHtml('dusk="meetup-0-address"')->assertDontSee('Rest of the address');
});

it('lists the towns of the provinces the rows use with one query, not one per row', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    townIn('palawan', 'El Nido');
    townIn('cebu', 'Moalboal');   // a province no row names stays out
    $wizard = philippineWizard($kabayan)->set('meetups.0.province', 'benguet')->call('addSpot', 'pickup')->call('addSpot', 'dropoff');
    $wizard->set('meetups.1.province', 'benguet')->set('dropoffs.0.province', 'palawan')->set('dropoffs.1.province', 'benguet');

    $wizard->assertViewHas('towns', fn ($towns) => $towns->keys()->sort()->values()->all() === ['benguet', 'palawan']);

    DB::enableQueryLog();
    $wizard->set('meetups.0.note', 'Look for the van');
    // the stops' own towns are a second, separate query; this counts the one for the rows' provinces
    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "municipalities" where "province" in'))->count())->toBe(1);
});

it('copies the town of a saved point into the row it fills, and nothing for an old point without one', function () {
    $host = newWizardHost();
    $kabayan = townIn('benguet', 'Kabayan');
    $preset = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Baguio terminal', 'address' => 'Gate 3', 'municipality_id' => $kabayan->id]);
    $old = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Old spot', 'address' => 'Somewhere']);

    Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', Place::factory()->inMunicipality($kabayan)->create()->id)
        ->call('applyPreset', 0, $preset->id)
        ->assertSet('meetups.0.province', 'benguet')->assertSet('meetups.0.municipality_id', (string) $kabayan->id)
        ->call('addSpot', 'dropoff', $preset->id)
        ->assertSet('dropoffs.1.province', 'benguet')->assertSet('dropoffs.1.municipality_id', (string) $kabayan->id)
        ->call('addSpot', 'pickup', $old->id)
        ->assertSet('meetups.1.label', 'Old spot')->assertSet('meetups.1.province', '')->assertSet('meetups.1.municipality_id', '');
});

it('copies the town of a pickup and a drop-off from a trip the host has run', function () {
    $host = newWizardHost();
    $town = townIn('benguet', 'Kabayan');
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'place_id' => Place::factory()->inMunicipality($town)->create()->id]);
    $trip->meetups()->create(['kind' => 'pickup', 'label' => 'Baguio terminal', 'position' => 0, 'municipality_id' => $town->id]);
    $trip->meetups()->create(['kind' => 'dropoff', 'label' => 'Baguio return', 'position' => 0, 'municipality_id' => $town->id]);

    Livewire::actingAs($host)->test(Create::class, ['from' => $trip->fresh()])
        ->assertSet('meetups.0.province', 'benguet')->assertSet('meetups.0.municipality_id', (string) $town->id)
        ->assertSet('dropoffs.0.province', 'benguet')->assertSet('dropoffs.0.municipality_id', (string) $town->id);
});

it('loads a draft written before the town existed, with the town left to pick', function () {
    $host = newWizardHost();
    $place = Place::factory()->inProvince('benguet')->create();

    TripDraft::create(['host_id' => $host->id, 'step' => 4, 'payload' => [
        'destinations' => [['place_id' => $place->id]],
        'meetups' => [['label' => 'Cubao terminal', 'address' => 'EDSA']],
        'dropoffs' => [['label' => 'Cubao return']],
    ]]);

    Livewire::actingAs($host)->test(Create::class)
        ->assertSet('meetups.0.label', 'Cubao terminal')
        ->assertSet('meetups.0.province', '')->assertSet('meetups.0.municipality_id', '')
        ->assertSet('dropoffs.0.province', '')->assertSet('dropoffs.0.municipality_id', '')
        ->assertSeeHtml('dusk="meetup-0-province"');
});

it('shows the town and province after the address on the review step', function () {
    $quezon = townIn('metro-manila', 'Quezon City');

    philippineWizard($quezon)
        ->set('meetups.0', ['label' => 'Cubao terminal', 'address' => 'EDSA cor. Aurora Blvd', 'province' => 'metro-manila', 'municipality_id' => (string) $quezon->id] + Create::BLANK_SPOT)
        ->call('goToStep', Create::LAST_STEP)
        ->assertSee('EDSA cor. Aurora Blvd, Quezon City, Metro Manila');
});
