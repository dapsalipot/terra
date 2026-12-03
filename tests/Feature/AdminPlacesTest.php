<?php

use App\Livewire\Admin\Dashboard;
use App\Livewire\Host\Trips\Create;
use App\Models\Municipality;
use App\Models\Place;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripDraft;
use App\Models\User;
use App\Services\PlaceService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** A place a host added, in Benguet, and in a town when one is given. */
function addedPlace(string $name, ?Municipality $town = null): Place
{
    $place = $town === null ? Place::factory()->inProvince('benguet') : Place::factory()->inMunicipality($town);

    return $place->create(['name' => $name, 'added_by' => newWizardHost()->id, 'added_at' => now()]);
}

it('lists host-added places with who added them and the trips using them', function () {
    $ulap = addedPlace('Mt. Ulap');
    $builtIn = Place::factory()->inProvince('benguet')->create();
    Trip::factory()->create(['place_id' => $ulap->id]);

    Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)->set('tab', 'places')
        ->assertSeeHtml('dusk="admin-place-'.$ulap->id.'"')->assertDontSeeHtml('dusk="admin-place-'.$builtIn->id.'"')
        ->assertSee($ulap->addedBy->name)->assertSee('1 trip');
});

it('lets staff rename a place and move it to another town, broad names included, then merge and delete', function () {
    [$ulap, $ugo, $spare] = [addedPlace('Mt. Ulap'), addedPlace('Mt. Ugo'), addedPlace('Mt. Kupapey')];
    [$kabayan, $lagawe] = [townIn('benguet', 'Kabayan'), townIn('ifugao', 'Lagawe')];

    Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)->set('tab', 'places')
        ->call('editPlace', $ulap->id)
        // the town list is the province's own
        ->assertSeeHtml('dusk="place-municipality"')->assertSee('Kabayan')->assertDontSee('Lagawe')
        ->set('placeProvince', 'ifugao')->assertSee('Lagawe')
        ->set('placeName', 'Benguet mountains')->set('placeMunicipalityId', (string) $lagawe->id)->set('placeCategory', 'city')
        ->call('savePlace')->assertHasNoErrors()
        ->set("mergeInto.{$ugo->id}", $ulap->id)->call('mergePlace', $ugo->id)
        ->call('deletePlace', $spare->id);

    expect($ulap->fresh()->only(['name', 'province', 'municipality_id', 'category']))
        ->toBe(['name' => 'Benguet mountains', 'province' => 'ifugao', 'municipality_id' => $lagawe->id, 'category' => 'city'])
        ->and($ulap->fresh()->checked_at)->not->toBeNull()
        ->and(Place::whereKey([$ugo->id, $spare->id])->count())->toBe(0);
});

it('opens a place with the town it is in, and asks for one when it has none yet', function () {
    $kabayan = townIn('benguet', 'Kabayan');
    [$filed, $loose] = [addedPlace('Mt. Ulap', $kabayan), addedPlace('Mt. Ugo')];

    Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)->set('tab', 'places')
        ->call('editPlace', $filed->id)->assertSet('placeProvince', 'benguet')->assertSet('placeMunicipalityId', (string) $kabayan->id)
        ->call('editPlace', $loose->id)->assertSet('placeProvince', 'benguet')->assertSet('placeMunicipalityId', '')
        ->call('savePlace')->assertHasErrors(['municipality_id']);

    expect($loose->fresh()->municipality_id)->toBeNull();
});

it('refuses a rename onto a name already in that town, but not onto one in another town', function () {
    [$kabayan, $itogon] = [townIn('benguet', 'Kabayan'), townIn('benguet', 'Itogon')];
    addedPlace('Mt. Ulap', $kabayan);
    $ugo = addedPlace('Mt. Ugo', $kabayan);

    expect(fn () => app(PlaceService::class)->update($ugo, 'Mount Ulap', $kabayan->id, 'hike'))
        ->toThrow(ValidationException::class, 'Merge them instead.');

    app(PlaceService::class)->update($ugo, 'Mount Ulap', $itogon->id, 'hike');
    expect($ugo->fresh()->only(['name', 'municipality_id']))->toBe(['name' => 'Mount Ulap', 'municipality_id' => $itogon->id]);
});

it('confirms a host-added place, and only that', function () {
    $mine = addedPlace('Mt. Ulap');
    $builtIn = Place::factory()->inProvince('benguet')->create();
    expect($mine->isChecked())->toBeFalse();

    app(PlaceService::class)->confirm($mine);

    expect($mine->fresh()->isChecked())->toBeTrue()
        ->and(fn () => app(PlaceService::class)->confirm($builtIn))->toThrow(ValidationException::class);
});

it('deletes only a host-added place no trip uses', function () {
    $stop = addedPlace('Mt. Ulap');
    $builtIn = Place::factory()->inProvince('benguet')->create();
    $trip = Trip::factory()->create();
    $trip->syncDestinations([['place_id' => $trip->place_id], ['place_id' => $stop->id]]);

    expect(fn () => app(PlaceService::class)->delete($stop))->toThrow(ValidationException::class)
        ->and(fn () => app(PlaceService::class)->delete($builtIn))->toThrow(ValidationException::class)
        ->and(Place::whereKey([$stop->id, $builtIn->id])->count())->toBe(2);
});

it('merges a place into another, folding two stops on one trip into one', function () {
    $keep = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    $dupe = addedPlace('Pulag Summit');
    $both = Trip::factory()->create(['place_id' => $dupe->id]);
    $both->syncDestinations([['place_id' => $dupe->id, 'days' => ['Jump-off', 'Camp']], ['place_id' => $keep->id, 'days' => ['Summit']]]);
    $both->destinations()->where('place_id', $keep->id)->sole()->hikeDetail()->create(['masl' => 2922]);
    $own = Trip::factory()->create(['place_id' => $dupe->id]);

    app(PlaceService::class)->merge($dupe, $keep);

    $stop = $both->fresh()->destinations->sole();
    expect($stop->place_id)->toBe($keep->id)->and($stop->days)->toBe(['Jump-off', 'Camp', 'Summit'])
        ->and($stop->hikeDetail->masl)->toBe(2922)
        ->and($both->fresh()->place_id)->toBe($keep->id)->and($own->fresh()->place_id)->toBe($keep->id)
        ->and(Place::find($dupe->id))->toBeNull();
});

it('moves reviews on merge, keeping the newer where a joiner reviewed both', function () {
    $keep = Place::factory()->inProvince('benguet')->create();
    $dupe = addedPlace('Pulag Summit');
    [$ana, $ben] = User::factory()->count(2)->create(['role' => 'joiner']);
    $rate = fn (User $who, Place $place, int $stars) => Review::create([
        'joiner_id' => $who->id, 'reviewable_type' => Place::class, 'reviewable_id' => $place->id, 'rating' => $stars,
    ]);
    $rate($ana, $keep, 5);
    $this->travel(1)->minutes();
    $rate($ana, $dupe, 1);
    $rate($ben, $dupe, 3);

    app(PlaceService::class)->merge($dupe, $keep);

    expect(Review::where('reviewable_type', Place::class)->where('reviewable_id', $keep->id)->orderBy('rating')->pluck('rating')->all())->toBe([1, 3])
        ->and((float) $keep->fresh()->aggregate_rating)->toBe(2.0)
        ->and($keep->fresh()->reviews_count)->toBe(2);
});

it('moves a saved draft to the kept place on merge', function () {
    $keep = Place::factory()->inProvince('benguet')->create();
    $dupe = addedPlace('Pulag Summit');
    $host = newWizardHost();
    TripDraft::create(['host_id' => $host->id, 'step' => 1, 'payload' => [
        'destinations' => [['place_id' => $dupe->id, 'days' => ['Climb']]],
        'hikes' => [$dupe->id => ['masl' => '2000']],
    ]]);

    app(PlaceService::class)->merge($dupe, $keep);

    Livewire::actingAs($host)->test(Create::class)
        ->assertSet('destinations.0.place_id', $keep->id)->assertSet("hikes.{$keep->id}.masl", '2000');
});

it('moves a merged stop in a form left open, keeping its days and trail, even after the form saves', function () {
    $keep = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    $dupe = addedPlace('Pulag Summit');
    $host = newWizardHost();
    $open = wizardAtReview($host)
        ->set('destinations', [['place_id' => $dupe->id, 'days' => ['Climb']]])
        ->set("hikes.{$dupe->id}.masl", '2000');

    app(PlaceService::class)->merge($dupe, $keep);

    // the next thing typed saves the form, so the stop has to follow, on screen and from the saved draft
    $open->set('title', 'Still Open')
        ->assertSet('destinations.0.place_id', $keep->id)->assertSet('destinations.0.days', ['Climb'])
        ->assertSet("hikes.{$keep->id}.masl", '2000')->assertDontSee('was removed from joinr.ph');

    Livewire::actingAs($host)->test(Create::class)
        ->assertSet('destinations.0.place_id', $keep->id)->assertSet("hikes.{$keep->id}.masl", '2000')
        ->assertDontSee('was removed from joinr.ph');

    $open->call('publish')->assertHasNoErrors();
    $trip = Trip::where('host_id', $host->id)->sole();
    expect($trip->place_id)->toBe($keep->id)->and($trip->destinations->sole()->hikeDetail->masl)->toBe(2000);
});

it('folds the two stops of a form left open when staff merge them', function () {
    $keep = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    $dupe = addedPlace('Pulag Summit');
    $open = wizardAtReview(newWizardHost())
        ->set('destinations', [['place_id' => $dupe->id, 'days' => ['Jump-off']], ['place_id' => $keep->id, 'days' => ['Summit']]])
        ->set("hikes.{$dupe->id}.trail_name", 'Akiki')
        ->set("hikes.{$keep->id}.trail_name", ''); // a card opened and left blank

    app(PlaceService::class)->merge($dupe, $keep);

    $open->set('title', 'Still Open')
        ->assertCount('destinations', 1)->assertSet('destinations.0.place_id', $keep->id)
        ->assertSet('destinations.0.days', ['Jump-off', 'Summit'])->assertSet("hikes.{$keep->id}.trail_name", 'Akiki');
});

it('follows a place merged more than once', function () {
    [$first, $second] = [addedPlace('Pulag Summit'), addedPlace('Pulag Ambangeg Side')];
    $final = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    $open = wizardAtReview(newWizardHost())->set('destinations', [['place_id' => $first->id, 'days' => ['']]]);

    app(PlaceService::class)->merge($first, $second);
    app(PlaceService::class)->merge($second, $final);

    $open->set('title', 'Still Open')->assertSet('destinations.0.place_id', $final->id);
});

it('takes a deleted place off a form left open on its next change, never showing it blank', function () {
    $stays = Place::factory()->create();
    $gone = addedPlace('Mt. Ugo');
    $open = wizardAtReview(newWizardHost())
        ->set('destinations', [['place_id' => $gone->id, 'days' => ['']], ['place_id' => $stays->id, 'days' => ['']]]);

    app(PlaceService::class)->delete($gone);

    $open->set('title', 'Still Open')
        ->assertCount('destinations', 1)->assertSet('destinations.0.place_id', $stays->id)
        ->assertSet('step', 1)->assertSee('A stop on this trip was removed from joinr.ph.');
});

it('takes a deleted place off a draft and off a form being published', function () {
    $stays = Place::factory()->create();
    $gone = addedPlace('Mt. Ugo');
    $host = newWizardHost();
    TripDraft::create(['host_id' => $host->id, 'step' => 3, 'payload' => [
        'destinations' => [['place_id' => $gone->id, 'days' => ['']], ['place_id' => $stays->id, 'days' => ['']]],
    ]]);
    $open = wizardAtReview(newWizardHost())->set('destinations', [['place_id' => $gone->id, 'days' => ['']]]);

    app(PlaceService::class)->delete($gone);

    // a reopened draft says what happened, on the step where it can be put right
    Livewire::actingAs($host)->test(Create::class)->assertCount('destinations', 1)->assertSet('destinations.0.place_id', $stays->id)
        ->assertSet('step', 1)->assertSee('A stop on this trip was removed from joinr.ph.');

    $open->call('publish')->assertHasErrors('destinations')->assertSet('step', 1)
        ->assertSee('A stop on this trip was removed from joinr.ph. Check your stops, then publish again.');
    expect(Trip::count())->toBe(0);
});
