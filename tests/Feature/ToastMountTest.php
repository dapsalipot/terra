<?php

use App\Models\Reservation;

/*
 * A component says what it did with a `notify` event, and the words appear only on a page that has a toast listening.
 * The admin console has had one from the start. The host console and the joiner's trips dispatch the same event
 * ("Marked as refunded.", "Booking cancelled."), so they need one too, or nobody sees or hears the confirmation.
 */

it('has the toast ready on the pages whose components say what they did', function (string $page) {
    $trip = publishViaWizard()->sole();
    $booking = Reservation::factory()->confirmed()->create(['trip_departure_id' => $trip->departure->id]);

    [$who, $url] = match ($page) {
        'the host dashboard' => [$trip->host, route('host.dashboard')],
        'the roster' => [$trip->host, route('host.roster', $trip->departure)],
        'the joiner\'s trips' => [$booking->joiner, route('my.trips')],
    };

    $this->actingAs($who)->get($url)->assertOk()->assertSeeHtml('dusk="toast"');
})->with(['the host dashboard', 'the roster', 'the joiner\'s trips']);
