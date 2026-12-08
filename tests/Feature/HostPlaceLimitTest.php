<?php

use App\Livewire\Host\Trips\Create;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripDraft;
use App\Models\User;
use App\Support\HostPlaceLimit;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** The host's published trip to these places, a week out unless the date says otherwise. */
function limitTrip(User $host, array $places, array $date = [], array $trip = []): Trip
{
    $made = Trip::factory()->published()->create($trip + ['host_id' => $host->id, 'place_id' => $places[0]->id]);
    $made->syncDestinations(limitStops(...$places));
    TripDeparture::factory()->for($made)->create($date + ['starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()]);

    return $made;
}

function limitStops(Place ...$places): array
{
    return array_map(fn (Place $p) => ['place_id' => $p->id, 'days' => ['']], $places);
}

function limitPublish(User $host, array $places, int $dates = 1): Testable
{
    return wizardAtReview($host, $dates)->set('destinations', limitStops(...$places))->call('publish');
}

beforeEach(function () {
    // These cases are written for a limit of 3; the shipped default is 5 and comes from JOINR_FREE_PLACES.
    config(['joinr.free_places' => 3]);
    $this->host = newWizardHost();
    $this->p = Place::factory()->count(5)->create()->all();
});

it('lets the third place through and stops the fourth', function () {
    limitTrip($this->host, [$this->p[0]]);
    limitTrip($this->host, [$this->p[1]]);

    limitPublish($this->host, [$this->p[2]])->assertHasNoErrors();
    limitPublish($this->host, [$this->p[3]])->assertHasErrors('placeLimit')->assertSee('This would make 4.');

    expect(Trip::where('host_id', $this->host->id)->where('place_id', $this->p[3]->id)->exists())->toBeFalse();
});

it('takes any number of dates for places in use, and a blocked publish creates none', function () {
    limitTrip($this->host, [$this->p[0], $this->p[1], $this->p[2]]); // every stop counts

    limitPublish($this->host, [$this->p[0]], dates: 5)->assertHasNoErrors();
    limitPublish($this->host, [$this->p[3]], dates: 3)->assertHasErrors('placeLimit');

    expect(Trip::where('host_id', $this->host->id)->count())->toBe(6)
        ->and(TripDraft::where('host_id', $this->host->id)->exists())->toBeTrue();
});

it('counts only published trips still to come, link-only ones included', function () {
    limitTrip($this->host, [$this->p[0]], ['starts_at' => now()->subDay(), 'ends_at' => now()->subDay()]);
    limitTrip($this->host, [$this->p[1]], ['status' => 'cancelled']);
    limitTrip($this->host, [$this->p[2]], trip: ['status' => 'draft']);
    limitTrip($this->host, [$this->p[3]], trip: ['status' => 'archived']);
    limitTrip($this->host, [$this->p[4]], trip: ['visibility' => 'link']);

    expect(HostPlaceLimit::inUse($this->host))->toBe([$this->p[4]->id]);
});

it('treats a never-published draft as new when it is published', function () {
    foreach ([0, 1, 2] as $i) {
        limitTrip($this->host, [$this->p[$i]]);
    }
    $draft = limitTrip($this->host, [$this->p[3]], trip: ['status' => 'draft']);

    expect(HostPlaceLimit::allows($this->host, [$this->p[3]->id], $draft))->toBeFalse()
        ->and(HostPlaceLimit::allows($this->host, [$this->p[0]->id], $draft))->toBeTrue();
});

it('lets a host over the limit edit a trip, but not add a place', function () {
    $trips = collect(range(0, 3))->map(fn (int $i) => limitTrip($this->host, [$this->p[$i]]));

    saveTripEdit($trips[0], ['title' => 'Same places, new name']);
    Livewire::actingAs($this->host)->test(Create::class, ['trip' => $trips[0]->fresh()])
        ->set('destinations', limitStops($this->p[0], $this->p[4]))->call('publish')->assertHasErrors('placeLimit');
});

it('never checks an edit of a trip that has left, and checks a copy of it', function () {
    foreach ([0, 1, 2] as $i) {
        limitTrip($this->host, [$this->p[$i]]);
    }
    $past = limitTrip($this->host, [$this->p[3]], ['starts_at' => now()->subMonth(), 'ends_at' => now()->subMonth(), 'status' => 'completed']);

    Livewire::actingAs($this->host)->test(Create::class, ['trip' => $past->fresh()])
        ->set('destinations', limitStops($this->p[3], $this->p[4]))->call('publish')->assertHasNoErrors();
    Livewire::actingAs($this->host)->test(Create::class, ['from' => $past->fresh()])
        ->set('departures', [['starts_at' => now()->addWeek()->toDateString(), 'ends_at' => '', 'capacity' => 9]])
        ->call('publish')->assertHasErrors('placeLimit');
});

it('never checks Premium', function () {
    foreach ([0, 1, 2] as $i) {
        limitTrip($this->host, [$this->p[$i]]);
    }
    $this->host->turnPremiumOn();

    limitPublish($this->host, [$this->p[3], $this->p[4]])->assertHasNoErrors();
});

it('shows the count in the wizard and warns as soon as a place would go over', function () {
    limitTrip($this->host, [$this->p[0]]);
    limitTrip($this->host, [$this->p[1]]);

    Livewire::actingAs($this->host)->test(Create::class)->assertSee('2 of 3 places used')
        ->call('addDestination', $this->p[2]->id)->assertDontSee('This would take you')
        ->call('addDestination', $this->p[3]->id)->assertSee('This would take you to 4 places. Free includes 3.')
        ->assertSee('Premium lets you post trips to any number of places.');
});

it('shows free hosts their place count on My trips', function () {
    limitTrip($this->host, [$this->p[0], $this->p[1]]);

    $this->actingAs($this->host)->get(route('host.trips.index'))->assertSee('2 of 3 places in use');
    $this->host->turnPremiumOn();
    $this->actingAs($this->host->fresh())->get(route('host.trips.index'))->assertDontSee('places in use');
});

it('reads the free place limit from config', function () {
    config(['joinr.free_places' => 5]);

    expect(HostPlaceLimit::free())->toBe(5)
        ->and(HostPlaceLimit::allows($this->host, [$this->p[0]->id, $this->p[1]->id, $this->p[2]->id, $this->p[3]->id, $this->p[4]->id]))->toBeTrue();
});
