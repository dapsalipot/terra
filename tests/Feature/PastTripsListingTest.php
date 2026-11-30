<?php

use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDeparture;

/** A published trip whose one date is `$when`. */
function datedTrip(string $title, DateTimeInterface $when, string $status = 'open'): Trip
{
    $trip = Trip::factory()->published()->create(['title' => $title]);
    TripDeparture::factory()->for($trip)->create(['starts_at' => $when, 'ends_at' => $when, 'status' => $status]);

    return $trip;
}

beforeEach(function () {
    $this->next = datedTrip('Next Week Ridge', now()->addWeek());
    $this->soldOut = datedTrip('Sold Out Summit', now()->addWeek(), 'full');
    $this->ran = datedTrip('Last Month Peak', now()->subMonth(), 'completed');
    // Gone, but the daily job has not marked it yet.
    datedTrip('Yesterday Climb', now()->subDay());
    datedTrip('Called Off Cave', now()->addWeek(), 'cancelled');
});

it('offers only trips that can still be joined on home and explore', function (string $page) {
    $this->get($page)->assertOk()
        ->assertSeeText('Next Week Ridge')
        // Still offered: a sold-out date has a waitlist.
        ->assertSeeText('Sold Out Summit')
        ->assertDontSeeText('Last Month Peak')
        ->assertDontSeeText('Yesterday Climb')
        ->assertDontSeeText('Called Off Cave');
})->with(['/', '/trips']);

it('still opens a past trip by its link', function () {
    $this->get(route('trips.show', $this->ran))->assertOk()->assertSeeText('Last Month Peak');
});

// Hidden trips did happen, so nobody is told they would be the first.
it('invites the next host, not the first, when every trip has already left', function () {
    Trip::whereKey([$this->next->id, $this->soldOut->id])->update(['status' => 'draft']);

    $this->get('/trips')->assertOk()
        ->assertSeeText('Host the next trip here')
        ->assertDontSeeText('Be the first to host');
});

it('says the same of a province where trips have already run', function () {
    $this->ran->update(['place_id' => Place::factory()->create(['country' => 'Philippines', 'province' => 'palawan'])->id]);

    $this->get('/trips?province=palawan')->assertOk()
        ->assertSeeText('Host the next trip in Palawan')
        ->assertDontSeeText('Be the first to host');
});
