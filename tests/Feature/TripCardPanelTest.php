<?php

use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;

it('gives the host of a published trip a button for a picture, with the card handed over by @js only', function () {
    $trip = discoverTrip(['title' => 'Pulag Sunrise Climb']);

    $this->actingAs($trip->host)->get(route('trips.show', $trip))->assertOk()
        ->assertSee('dusk="card-open"', false)
        ->assertSee('Share a picture')
        ->assertSeeInOrder(['shareTrip(', 'Pulag Sunrise Climb'], false);
});

it('keeps the sticker locked in the panel of a free host, with the Premium note', function () {
    $trip = discoverTrip();

    $this->actingAs($trip->host)->get(route('trips.show', $trip))->assertOk()
        ->assertSee('Premium adds the stats sticker.');
});

it('offers the trip\'s own photo only when the host uploaded one', function () {
    $with = discoverTrip(['cover_photo' => 'trips/pulag.jpg']);
    $without = discoverTrip(['cover_photo' => null]);

    $this->actingAs($with->host)->get(route('trips.show', $with))->assertSee('dusk="card-cover"', false);
    $this->actingAs($without->host)->get(route('trips.show', $without))->assertDontSee('dusk="card-cover"', false);
});

it('gives nobody else the button', function () {
    $trip = discoverTrip();

    $this->get(route('trips.show', $trip))->assertOk()->assertDontSee('dusk="card-open"', false);
    $this->actingAs(User::factory()->create(['role' => 'joiner']))->get(route('trips.show', $trip))->assertOk()->assertDontSee('dusk="card-open"', false);
    $this->actingAs(User::factory()->create(['role' => 'host']))->get(route('trips.show', $trip))->assertOk()->assertDontSee('dusk="card-open"', false);
});

it('gives the host of a draft or archived trip no button', function (string $status) {
    $trip = discoverTrip();
    $trip->update(['status' => $status]);

    $this->actingAs($trip->host)->get(route('trips.show', $trip))->assertDontSee('dusk="card-open"', false);
})->with(['draft', 'archived']);

it('gives the host of a trip with no date no button', function () {
    $trip = Trip::factory()->published()->create();

    $this->actingAs($trip->host)->get(route('trips.show', $trip))->assertDontSee('dusk="card-open"', false);
    expect(TripDeparture::where('trip_id', $trip->id)->exists())->toBeFalse();
});
