<?php

use App\Livewire\Joiner\Dashboard;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Services\ModerationService;
use Livewire\Livewire;

/*
 * A taken-down trip's page is a 404. The pages a joiner or its host still use for a booking on it must not send
 * them there.
 */

/** A confirmed booking on a published trip. `$departure` sets the date's own columns. */
function seatOnLiveTrip(array $departure = []): Reservation
{
    $trip = Trip::factory()->published()->create(['title' => 'Taal Sunrise']);
    $date = TripDeparture::factory()->for($trip)->create($departure + ['starts_at' => now()->addWeeks(2)]);

    return Reservation::factory()->confirmed()->create(['trip_departure_id' => $date->id]);
}

it('drops the way back to the trip page from a taken-down trip’s chat', function (string $who) {
    $booking = seatOnLiveTrip();
    $trip = $booking->departure->trip;
    $this->actingAs($who === 'the host' ? $trip->host : $booking->joiner);
    $chat = route('chat.show', $booking->departure);

    // the control: the link is there while the trip is up
    $this->get($chat)->assertOk()->assertSee('href="'.route('trips.show', $trip).'"', false);

    app(ModerationService::class)->unpublish($trip);

    $this->get($chat)->assertOk()->assertDontSee('/t/'.$trip->slug, false);
})->with(['the host', 'a joiner']);

it('sends the booking page’s Back home, not to a taken-down trip', function () {
    $booking = seatOnLiveTrip();
    $trip = $booking->departure->trip;
    $page = route('reservations.show', ['token' => $booking->public_token]);

    // Back uses the browser's history when there is one. The href is where it goes when there is none.
    $this->get($page)->assertOk()->assertSee('href="'.route('trips.show', $trip).'" wire:navigate dusk="back"', false);

    app(ModerationService::class)->unpublish($trip);

    $this->get($page)->assertOk()
        ->assertSee('href="'.route('home').'" wire:navigate dusk="back"', false)
        ->assertDontSee('/t/'.$trip->slug, false);
});

it('stops asking for a review once the page that takes it is taken down', function () {
    $booking = seatOnLiveTrip(['status' => 'completed', 'starts_at' => now()->subWeeks(2)]);
    $reviews = fn () => Livewire::actingAs($booking->joiner)->test(Dashboard::class)->call('setPanel', 'review');

    $reviews()->assertSee('How was Taal Sunrise?');

    app(ModerationService::class)->unpublish($booking->departure->trip);

    $reviews()->assertDontSee('How was Taal Sunrise?')->assertDontSeeHtml('dusk="attention-review-'.$booking->id.'"');
});
