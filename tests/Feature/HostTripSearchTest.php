<?php

use App\Livewire\Host\Trips\Index as HostTripsIndex;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Livewire\Livewire;

/*
 * My trips finds a trip by what a host remembers of it: part of its title, the place it goes to, a stop on the way or the
 * province. The Upcoming, Past and All tabs still apply to what was found.
 */

/** A published trip of `$host` with one date, `$daysAway` from now (negative for one that has run). */
function searchTrip(User $host, string $title, ?string $place = null, int $daysAway = 7, ?string $province = null): Trip
{
    // a place is one row however many trips go there, so each trip gets a place of its own unless the test names one
    $where = Place::factory()->create(['name' => $place ?? $title.' Ridge'] + ($province ? ['country' => 'Philippines', 'province' => $province] : []));
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => $title, 'place_id' => $where->id]);
    TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addDays($daysAway)]);

    return $trip;
}

it('lists every trip until something is typed', function () {
    $host = newWizardHost();
    searchTrip($host, 'Pulag Dawn Hike');
    searchTrip($host, 'Siargao Surf Week');

    Livewire::actingAs($host)->test(HostTripsIndex::class)
        ->assertSee('Pulag Dawn Hike')->assertSee('Siargao Surf Week');
});

it('finds a trip by its title', function () {
    $host = newWizardHost();
    searchTrip($host, 'Pulag Dawn Hike');
    searchTrip($host, 'Siargao Surf Week');

    Livewire::actingAs($host)->test(HostTripsIndex::class)->set('search', 'dawn')
        ->assertSee('Pulag Dawn Hike')->assertDontSee('Siargao Surf Week');
});

it('finds a trip by the place it goes to and the province that place is in', function () {
    $host = newWizardHost();
    searchTrip($host, 'Weekend one', 'Mount Ulap', province: 'benguet');
    searchTrip($host, 'Weekend two', 'Mount Mayon', province: 'albay');

    $page = Livewire::actingAs($host)->test(HostTripsIndex::class);

    $page->set('search', 'ulap')->assertSee('Weekend one')->assertDontSee('Weekend two');
    $page->set('search', 'mt mayon')->assertSee('Weekend two')->assertDontSee('Weekend one');
    $page->set('search', 'albay')->assertSee('Weekend two')->assertDontSee('Weekend one');
});

it('finds a trip by a stop on the way, not only its first place', function () {
    $host = newWizardHost();
    $trip = searchTrip($host, 'Cordillera crossing', 'Mount Pulag');
    $trip->syncDestinations([
        ['place_id' => $trip->place_id, 'days' => ['Day one']],
        ['place_id' => Place::factory()->create(['name' => 'Kabayan Cave'])->id, 'days' => ['Day two']],
    ]);
    searchTrip($host, 'Another trip', 'Mount Ulap');

    Livewire::actingAs($host)->test(HostTripsIndex::class)->set('search', 'kabayan')
        ->assertSee('Cordillera crossing')->assertDontSee('Another trip');
});

it('narrows what the tab shows rather than replacing it', function () {
    $host = newWizardHost();
    searchTrip($host, 'Pulag Dawn Hike', daysAway: 7);
    searchTrip($host, 'Pulag Night Hike', daysAway: -7);

    $page = Livewire::actingAs($host)->test(HostTripsIndex::class)->set('search', 'pulag');

    $page->assertSee('Pulag Dawn Hike')->assertDontSee('Pulag Night Hike');
    $page->set('filter', 'past')->assertSee('Pulag Night Hike')->assertDontSee('Pulag Dawn Hike');
    $page->set('filter', 'all')->assertSee('Pulag Dawn Hike')->assertSee('Pulag Night Hike');
});

it('never shows another host\'s trips, whatever is typed', function () {
    $host = newWizardHost();
    searchTrip($host, 'Pulag Dawn Hike');
    searchTrip(newWizardHost(), 'Pulag Secret Hike');

    Livewire::actingAs($host)->test(HostTripsIndex::class)->set('search', 'pulag')
        ->assertSee('Pulag Dawn Hike')->assertDontSee('Pulag Secret Hike');
});

it('says nothing matched, with a way back to the whole list', function () {
    $host = newWizardHost();
    searchTrip($host, 'Pulag Dawn Hike');

    Livewire::actingAs($host)->test(HostTripsIndex::class)->set('search', 'zzz')
        ->assertSee('No trip matches')->assertSee('zzz')->assertDontSee('Pulag Dawn Hike')
        ->assertSeeHtml('dusk="clear-search"')
        ->call('clearSearch')->assertSet('search', '')->assertSee('Pulag Dawn Hike');
});

it('keeps what was typed in the address, so a reload or a shared link finds the same trips', function () {
    $host = newWizardHost();
    searchTrip($host, 'Pulag Dawn Hike');
    searchTrip($host, 'Siargao Surf Week');

    $this->actingAs($host)->get(route('host.trips.index', ['q' => 'siargao']))
        ->assertOk()->assertSee('Siargao Surf Week')->assertDontSee('Pulag Dawn Hike');
});

it('draws the search box on My trips', function () {
    $host = newWizardHost();
    searchTrip($host, 'Pulag Dawn Hike');

    $this->actingAs($host)->get(route('host.trips.index'))->assertSeeHtml('dusk="search"');
});
