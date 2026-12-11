<?php

use App\Models\TripMeetup;

/** A live booking on a trip with one pinned pickup and one address-only drop-off. */
function meetBooking(array $booking = ['status' => 'confirmed', 'confirmed_at' => null]): array
{
    $booking['confirmed_at'] ??= now();
    $reservation = journeyBooking($booking);
    $trip = $reservation->departure->trip;

    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 0, 'label' => 'Cubao terminal', 'time' => '22:00', 'lat' => 14.622, 'lng' => 121.053]);
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'dropoff', 'position' => 0, 'label' => 'Baguio drop', 'address' => 'Session Road']);

    return [$reservation, $trip];
}

it('lists the pickup and drop-off points with directions on a live booking', function () {
    [$reservation] = meetBooking();

    $html = $this->get(route('reservations.show', $reservation->public_token))->assertOk()
        ->assertSee('Where to meet')->assertSee('Cubao terminal')->assertSee('22:00')->assertSee('Baguio drop')
        ->assertSeeHtml('destination=14.622,121.053')
        ->assertSeeHtml('destination='.urlencode('Session Road'))
        ->getContent();

    // one map, for the pinned pickup; the address-only drop-off has no pin to draw
    expect(substr_count($html, 'title="Map of '))->toBe(1);
});

it('shows no card on a cancelled booking', function () {
    [$reservation] = meetBooking(['status' => 'cancelled', 'confirmed_at' => now(), 'cancelled_at' => now()]);

    $this->get(route('reservations.show', $reservation->public_token))->assertOk()->assertDontSee('Where to meet');
});

it('keeps the one-line meeting point when a trip has no points', function () {
    $reservation = journeyBooking(['status' => 'confirmed', 'confirmed_at' => now()], journeyDeparture([], ['meetup_point' => 'Jeepney stop at the market']));

    $this->get(route('reservations.show', $reservation->public_token))->assertOk()
        ->assertSee('Jeepney stop at the market')->assertDontSee('Where to meet');
});

it('shows a label with an ampersand intact', function () {
    [$reservation, $trip] = meetBooking();
    $trip->meetups()->update(['label' => 'Cubao & Aurora']);

    $this->get(route('reservations.show', $reservation->public_token))->assertSee('Cubao &amp; Aurora', false);
});
