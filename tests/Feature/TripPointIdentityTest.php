<?php

use App\Livewire\Host\Trips\Create;
use App\Models\Trip;
use App\Models\TripMeetup;
use Livewire\Livewire;

/*
 * A joiner's booking points at the pickup and drop-off they chose, so those rows have to survive the host editing the trip.
 */

/** A published trip with one pickup and one drop-off, made through the wizard as a host makes one. */
function tripWithPoints(): Trip
{
    $row = fn (string $label) => ['label' => $label, 'address' => '', 'province' => '', 'municipality_id' => '', 'lat' => '', 'lng' => '', 'time' => '', 'note' => '', 'image' => null];

    return publishViaWizard(['meetups' => [$row('Cubao pickup')], 'dropoffs' => [$row('Cubao drop-off')]])->sole();
}

it('keeps the same rows when the host edits a point and saves', function () {
    $trip = tripWithPoints();
    $ids = TripMeetup::where('trip_id', $trip->id)->pluck('id', 'kind')->all();

    saveTripEdit($trip, ['meetups.0.label' => 'Cubao terminal', 'dropoffs.0.time' => '18:30']);

    $rows = TripMeetup::where('trip_id', $trip->id)->get();

    expect($rows)->toHaveCount(2)
        ->and($rows->firstWhere('kind', 'pickup')->id)->toBe($ids['pickup'])
        ->and($rows->firstWhere('kind', 'pickup')->label)->toBe('Cubao terminal')
        ->and($rows->firstWhere('kind', 'dropoff')->id)->toBe($ids['dropoff'])
        ->and($rows->firstWhere('kind', 'dropoff')->time_label)->toBe('18:30');
});

it('deletes only the points taken out of the form and adds new ones beside the kept', function () {
    $trip = tripWithPoints();
    $kept = $trip->meetups()->sole()->id;

    $form = Livewire::actingAs($trip->host)->test(Create::class, ['trip' => $trip->fresh()]);
    $pickups = $form->instance()->meetups;
    $pickups[] = [...Create::BLANK_SPOT, 'label' => 'Baguio pickup'];

    $form->set('meetups', $pickups)->set('dropoffs', [])->call('publish')->assertHasNoErrors();

    $fresh = $trip->fresh();

    expect($fresh->meetups->pluck('label')->all())->toBe(['Cubao pickup', 'Baguio pickup'])
        ->and($fresh->meetups->first()->id)->toBe($kept)
        ->and($fresh->dropoffs)->toHaveCount(0);
});

it('never updates another trip\'s point named by an id in the form', function () {
    $mine = tripWithPoints();
    $theirs = TripMeetup::create(['trip_id' => Trip::factory()->published()->create()->id, 'kind' => 'pickup', 'position' => 0, 'label' => 'Not yours']);

    $form = Livewire::actingAs($mine->host)->test(Create::class, ['trip' => $mine->fresh()]);
    $form->set('meetups', [[...Create::BLANK_SPOT, 'id' => $theirs->id, 'label' => 'Hijacked']])->call('publish')->assertHasNoErrors();

    expect($theirs->fresh()->label)->toBe('Not yours')
        ->and($mine->fresh()->meetups->pluck('label')->all())->toBe(['Hijacked']);
});

it('gives a copy of a trip new points without ids, so saving it leaves the original alone', function () {
    $original = tripWithPoints();

    Livewire::actingAs($original->host)->test(Create::class, ['from' => $original->fresh()])
        ->assertSet('meetups.0.id', null)->assertSet('dropoffs.0.id', null);
});
