<?php

use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\TripCard;
use Illuminate\Support\Js;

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

/** A booking on a trip, confirmed unless `$attributes` say otherwise, whose one date is past (`$departure` completed) or still ahead (`open`). A guest's, with no account, unless `$attributes` name a joiner. */
function ranBooking(array $attributes = [], string $departure = 'completed'): Reservation
{
    $trip = discoverTrip();
    $trip->departure->update(['status' => $departure, 'starts_at' => now()->subWeeks(2), 'ends_at' => now()->subWeeks(2)->addDays(2)]);

    return Reservation::factory()->confirmed()->create($attributes + ['trip_departure_id' => $trip->departure->id, 'joiner_id' => null, 'contact_first_name' => 'Mika']);
}

it('gives a confirmed booking on a trip that has run a button to share it, to a guest by the link and to the joiner', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $guest = ranBooking();
    $member = ranBooking(['joiner_id' => $joiner->id]);

    $this->get(route('reservations.show', ['token' => $guest->public_token]))->assertOk()
        ->assertSee('dusk="card-open"', false)
        ->assertSee('Share this trip')
        ->assertSee('shareTrip(', false);
    $this->actingAs($joiner)->get(route('reservations.show', ['token' => $member->public_token]))->assertOk()
        ->assertSee('dusk="card-open"', false)
        ->assertSee('Share this trip');
});

it("hands the page the joiner's card for that booking, named by the booking's contact first name", function () {
    $booking = ranBooking(['contact_first_name' => 'Mika']);
    $card = TripCard::data($booking->departure->trip, null, 'joiner', $booking);

    expect($card['name'])->toBe('Mika')
        ->and($this->get(route('reservations.show', ['token' => $booking->public_token]))->getContent())->toContain((string) Js::from($card));
});

it('gives a booking no button until it is confirmed and its trip has run', function (array $booking, string $departure) {
    $reservation = ranBooking($booking, $departure);

    $this->get(route('reservations.show', ['token' => $reservation->public_token]))->assertOk()
        ->assertDontSee('dusk="card-open"', false)
        ->assertDontSee('Share this trip');
})->with([
    'pending' => [['status' => 'pending'], 'completed'],
    'awaiting payment' => [['status' => 'awaiting_payment'], 'completed'],
    'payment sent' => [['status' => 'payment_submitted'], 'completed'],
    'cancelled' => [['status' => 'cancelled'], 'completed'],
    'confirmed, trip still ahead' => [[], 'open'],
]);

it('keeps the sticker locked for a guest, and unlocked for a Premium joiner', function () {
    $premium = User::factory()->create(['role' => 'joiner']);
    $premium->turnPremiumOn();

    $this->get(route('reservations.show', ['token' => ranBooking()->public_token]))->assertSee('Premium adds the stats sticker.');
    $this->actingAs($premium)->get(route('reservations.show', ['token' => ranBooking(['joiner_id' => $premium->id])->public_token]))
        ->assertOk()->assertDontSee('Premium adds the stats sticker.')->assertSee('dusk="card-tone-light"', false);
});
