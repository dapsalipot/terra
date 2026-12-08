<?php

use App\Livewire\Host\Trips\Create;
use App\Models\HostMeetupPreset;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDraft;
use App\Models\TripHikeDetail;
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
        ->call('next')->assertHasNoErrors()->assertSet('step', 5);
});

it('saves the town on the pickup and the drop-off, and the address stays the rest of the line', function () {
    $quezon = townIn('metro-manila', 'Quezon City');
    $wizard = philippineWizard($quezon)->set('title', 'Lock Trip')->set('price', '500')
        ->set('meetups.0', ['label' => 'Cubao terminal', 'address' => 'EDSA cor. Aurora Blvd', 'province' => 'metro-manila', 'municipality_id' => (string) $quezon->id] + Create::BLANK_SPOT)
        ->set('dropoffs.0', ['label' => 'Cubao terminal', 'province' => 'metro-manila', 'municipality_id' => (string) $quezon->id] + Create::BLANK_SPOT)
        ->call('publish')->assertHasNoErrors();

    $pickup = TripMeetup::where('kind', 'pickup')->sole();
    expect($pickup->municipality_id)->toBe($quezon->id)
        ->and($pickup->fullAddress())->toBe('EDSA cor. Aurora Blvd, Quezon City, Metro Manila')
        ->and($pickup->map_link)->toContain(urlencode('EDSA cor. Aurora Blvd, Quezon City, Metro Manila'))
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

it('asks for the town of a chosen point that has none, only on a trip with a Philippine stop', function () {
    $kabayan = townIn('benguet', 'Kabayan');

    // a point with no town saved shows the pickers for this trip; a point with one reads as it will on the trip page, with none
    philippineWizard($kabayan)
        ->set('meetups', [array_merge(Create::BLANK_SPOT, ['label' => 'Old spot', 'address' => 'Somewhere', 'province' => 'benguet'])])
        ->set('dropoffs', [array_merge(Create::BLANK_SPOT, ['label' => 'Baguio return', 'address' => 'Gate 3', 'province' => 'benguet', 'municipality_id' => (string) $kabayan->id])])
        ->assertSeeHtml('dusk="meetup-0-province"')->assertSeeHtml('dusk="meetup-0-municipality"')
        ->assertSee('This point has no town saved')
        // the towns of the province the row names, and no others
        ->assertSeeHtml('<option value="'.$kabayan->id.'"')
        ->assertDontSeeHtml('dusk="drop-0-province"')->assertSee('Gate 3, Kabayan, Benguet');

    Livewire::actingAs(newWizardHost())->test(Create::class)->call('addDestination', Place::factory()->create()->id)->call('goToStep', 4)
        ->set('meetups', [array_merge(Create::BLANK_SPOT, ['label' => 'Narita arrivals', 'address' => 'Terminal 2'])])
        ->assertDontSeeHtml('dusk="meetup-0-province"')->assertDontSee('This point has no town saved')->assertSee('Terminal 2');
});

it('lists the towns of the provinces the rows use with one query, not one per row', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    townIn('palawan', 'El Nido');
    townIn('cebu', 'Moalboal');   // a province no row names stays out
    $row = fn (string $province) => array_merge(Create::BLANK_SPOT, ['label' => 'A point', 'province' => $province]);
    $wizard = philippineWizard($kabayan)->set('meetups', [$row('benguet'), $row('benguet')])->set('dropoffs', [$row('palawan'), $row('benguet')]);

    $wizard->assertViewHas('towns', fn ($towns) => $towns->keys()->sort()->values()->all() === ['benguet', 'palawan']);

    DB::enableQueryLog();
    $wizard->set('meetups.0.note', 'Look for the van');
    // the stops' own towns are a second, separate query; this counts the one for the rows' provinces
    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "municipalities" where "province" in'))->count())->toBe(1);
});

it('copies the town of a saved point into the row it makes, and nothing for an old point without one', function () {
    $host = newWizardHost();
    $kabayan = townIn('benguet', 'Kabayan');
    $preset = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Baguio terminal', 'address' => 'Gate 3', 'municipality_id' => $kabayan->id]);
    $dropPreset = HostMeetupPreset::create(['host_id' => $host->id, 'kind' => 'dropoff', 'label' => 'Baguio return', 'municipality_id' => $kabayan->id]);
    $old = HostMeetupPreset::create(['host_id' => $host->id, 'label' => 'Old spot', 'address' => 'Somewhere']);

    Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', Place::factory()->inMunicipality($kabayan)->create()->id)
        ->call('addSpot', 'pickup', $preset->id)
        ->assertSet('meetups.0.province', 'benguet')->assertSet('meetups.0.municipality_id', (string) $kabayan->id)
        ->call('addSpot', 'dropoff', $dropPreset->id)
        ->assertSet('dropoffs.0.province', 'benguet')->assertSet('dropoffs.0.municipality_id', (string) $kabayan->id)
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

it('takes the host to the earliest step that wants an answer when publish finds one missing', function () {
    // a form on its review step can hold what an earlier step now refuses: a draft saved before the lock, or a blank title
    $wizard = philippineWizard(townIn('benguet', 'Kabayan'))->set('title', '')->set('price', '500')
        ->set('meetups.0.label', 'Cubao terminal')
        ->call('goToStep', Create::LAST_STEP)->call('publish');

    $wizard->assertHasErrors(['title'])->assertSet('step', 2);

    $wizard->set('title', 'Lock Trip')->call('goToStep', Create::LAST_STEP)->call('publish')
        ->assertHasErrors(['meetups.0.municipality_id' => 'required_with'])->assertSet('step', 4);

    expect(Trip::where('title', 'Lock Trip')->exists())->toBeFalse();
});

// ── the trail's jump-off ────────────────────────────────────────

it('starts the jump-off at the mountain\'s own town, and at none for a mountain abroad', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    $pulag = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Mt. Pulag']);
    $fuji = Place::factory()->create(['name' => 'Mount Fuji']);

    trailWizard($pulag, $fuji)
        ->assertSet("hikes.{$pulag->id}.province", 'benguet')->assertSet("hikes.{$pulag->id}.municipality_id", (string) $kabayan->id)
        ->assertSet("hikes.{$fuji->id}.province", '')->assertSet("hikes.{$fuji->id}.municipality_id", '');
});

it('wants a town for a typed jump-off line and keeps it inside the province', function () {
    $elNido = townIn('palawan', 'El Nido');
    $kabayan = townIn('benguet', 'Kabayan');
    $pulag = Place::factory()->inMunicipality($kabayan)->create();
    $card = "hikes.{$pulag->id}";

    $wizard = trailWizard($pulag)->set("$card.jump_off", 'Brgy. Ambangeg')->set("$card.province", '')->set("$card.municipality_id", '')->call('next');
    $wizard->assertHasErrors(["$card.province" => 'required_with', "$card.municipality_id" => 'required_with'])->assertSet('step', 1);
    expect($wizard->html())->toContain('Pick the province.')->toContain('Pick the city or municipality.');

    // a town of another province, and a town that is not on the list at all
    $wizard->set("$card.province", 'benguet')->set("$card.municipality_id", (string) $elNido->id)->call('next')->assertHasErrors(["$card.municipality_id"]);
    $wizard->set("$card.municipality_id", '999999')->call('next')->assertHasErrors(["$card.municipality_id"]);

    // inside its province it goes on
    $wizard->set("$card.municipality_id", (string) $kabayan->id)->call('next')->assertHasNoErrors()->assertSet('step', 2);
});

it('asks nothing of a card with no jump-off line, a mountain abroad, or a stop taken off the trip', function () {
    $pulag = Place::factory()->inMunicipality(townIn('benguet', 'Kabayan'))->create();
    $fuji = Place::factory()->create();   // abroad, on a trip that also has a Philippine stop
    $legacy = Place::factory()->inProvince('benguet')->create();   // no town filed

    trailWizard($pulag, $fuji, $legacy)
        // no line: the town the card started with is not needed, and neither is any
        ->set("hikes.{$pulag->id}.province", '')->set("hikes.{$pulag->id}.municipality_id", '')
        // abroad there is no Philippine town to pick
        ->set("hikes.{$fuji->id}.jump_off", 'Fujinomiya 5th Station')
        // a card the host cannot see any more is not asked either
        ->set("hikes.{$legacy->id}.jump_off", 'Brgy. Somewhere')->call('removeDestination', 2)
        ->call('next')->assertHasNoErrors()->assertSet('step', 2);
});

it('writes no trail detail for a card that only holds the default town, and the trail is still to do', function () {
    $pulag = Place::factory()->inMunicipality(townIn('benguet', 'Kabayan'))->create(['elevation_m' => null]);
    $wizard = trailWizard($pulag);

    expect(collect($wizard->instance()->readiness())->firstWhere(0, 'Trail detail'))->toBe(['Trail detail', false]);

    $wizard->call('publish')->assertHasNoErrors();

    expect(Trip::count())->toBe(1)->and(TripHikeDetail::count())->toBe(0);
});

it('files the jump-off line under its town, and keeps no town for a trail with no line', function () {
    $bokod = townIn('benguet', 'Bokod');
    $pulag = Place::factory()->inMunicipality(townIn('benguet', 'Kabayan'))->create(['elevation_m' => null]);
    $card = "hikes.{$pulag->id}";

    trailWizard($pulag)->set("$card.jump_off", 'Brgy. Ambangeg')->set("$card.municipality_id", (string) $bokod->id)->call('publish')->assertHasNoErrors();
    $detail = TripHikeDetail::sole();
    expect($detail->jump_off)->toBe('Brgy. Ambangeg')->and($detail->municipality_id)->toBe($bokod->id)
        ->and($detail->jumpOffLabel())->toBe('Brgy. Ambangeg, Bokod, Benguet');

    // a trail with numbers and no line says nothing of where it starts: the card's own town was only a starting point
    TripHikeDetail::query()->delete();
    trailWizard($pulag)->set("$card.masl", '2922')->call('publish')->assertHasNoErrors();
    expect(TripHikeDetail::sole()->masl)->toBe(2922)->and(TripHikeDetail::sole()->municipality_id)->toBeNull();
});

it('keeps the town off a trail on a mountain abroad', function () {
    $fuji = Place::factory()->create();
    $abroad = trailWizard($fuji)->set("hikes.{$fuji->id}.jump_off", 'Fujinomiya 5th Station')
        ->set("hikes.{$fuji->id}.province", 'benguet')->set("hikes.{$fuji->id}.municipality_id", (string) townIn()->id);

    $abroad->call('publish')->assertHasNoErrors();

    expect(TripHikeDetail::sole()->jump_off)->toBe('Fujinomiya 5th Station')->and(TripHikeDetail::sole()->municipality_id)->toBeNull();
});

it('shows the province and town pickers on a Philippine mountain\'s trail, and an open line on one abroad', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    $pulag = Place::factory()->inMunicipality($kabayan)->create();
    $fuji = Place::factory()->create();

    trailWizard($pulag, $fuji)
        ->assertSeeHtml("dusk=\"hike-{$pulag->id}-province\"")->assertSeeHtml("dusk=\"hike-{$pulag->id}-municipality\"")
        ->assertSeeHtml('<option value="'.$kabayan->id.'"')->assertSee('Barangay or trailhead')
        ->assertDontSeeHtml("dusk=\"hike-{$fuji->id}-province\"")->assertSee('Jump-off point');
});

it('lists the towns of the trail cards\' provinces with the rows\' in one query', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    townIn('palawan', 'El Nido');
    townIn('cebu', 'Moalboal');   // a province nothing names stays out
    $pulag = Place::factory()->inMunicipality($kabayan)->create();

    // benguet is named by the trail card alone, palawan by the pickup alone
    $wizard = trailWizard($pulag)->set('meetups.0.province', 'palawan');

    $wizard->assertViewHas('towns', fn ($towns) => $towns->keys()->sort()->values()->all() === ['benguet', 'palawan']);

    DB::enableQueryLog();
    $wizard->set("hikes.{$pulag->id}.trail_name", 'Akiki');
    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "municipalities" where "province" in'))->count())->toBe(1);
});

it('copies the jump-off town of a trip the host has run, and loads one without a town blank', function () {
    $host = newWizardHost();
    $bokod = townIn('benguet', 'Bokod');
    $pulag = Place::factory()->inMunicipality($bokod)->create();
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'place_id' => $pulag->id]);
    $trip->syncDestinations([['place_id' => $pulag->id, 'days' => ['']]]);
    $detail = $trip->destinations->sole()->hikeDetail()->create(['masl' => 2922, 'jump_off' => 'Brgy. Ambangeg', 'municipality_id' => $bokod->id]);

    Livewire::actingAs($host)->test(Create::class, ['from' => $trip->fresh()])
        ->assertSet("hikes.{$pulag->id}.jump_off", 'Brgy. Ambangeg')
        ->assertSet("hikes.{$pulag->id}.province", 'benguet')->assertSet("hikes.{$pulag->id}.municipality_id", (string) $bokod->id);

    // a line typed before the list existed has no town: the form loads it blank and asks on save
    $detail->update(['municipality_id' => null]);

    Livewire::actingAs($host)->test(Create::class, ['trip' => $trip->fresh()])
        ->assertSet("hikes.{$pulag->id}.jump_off", 'Brgy. Ambangeg')
        ->assertSet("hikes.{$pulag->id}.province", '')->assertSet("hikes.{$pulag->id}.municipality_id", '')
        ->call('publish')->assertHasErrors(["hikes.{$pulag->id}.municipality_id" => 'required_with']);
});
