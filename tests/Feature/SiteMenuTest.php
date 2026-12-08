<?php

use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The pages that carry a bottom bar of their own (the trip, the join form, the booking, its pass, the trip chat) have no
 * tab bar on a phone, so they used to offer nothing but the logo and a Back link. A signed-in person gets a Menu there.
 */
function menuTrip(): Trip
{
    $host = User::factory()->create(['role' => 'host', 'name' => 'Ridgeline', 'handle' => 'ridgeline']);
    HostProfile::factory()->for($host)->create();
    $trip = Trip::factory()->published()->create(['host_id' => $host->id]);
    TripDeparture::factory()->for($trip)->create(['capacity' => 10, 'starts_at' => now()->addWeek()]);

    return $trip;
}

function menuBooking(Trip $trip, ?User $joiner): Reservation
{
    return Reservation::factory()->for($trip->departures()->first(), 'departure')->create([
        'joiner_id' => $joiner?->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'party_size' => 1,
    ]);
}

/** The links inside the menu sheet, so a link that also sits in the footer cannot make an assertion pass by itself. */
function menuSheet(string $html): string
{
    expect($html)->toContain('dusk="menu-sheet"');

    return Str::between($html, 'dusk="menu-sheet"', 'dusk="more-logout"');
}

it('gives a signed-in joiner a menu on the pages that have no tab bar', function (string $page) {
    $trip = menuTrip();
    $joiner = User::factory()->create(['role' => 'joiner']);
    $url = match ($page) {
        'trip' => route('trips.show', $trip),
        'join' => route('trips.join', $trip),
        'booking' => route('reservations.show', ['token' => menuBooking($trip, $joiner)->public_token]),
    };

    $response = $this->actingAs($joiner)->get($url)->assertOk()
        ->assertDontSee('data-tabbar', false)
        ->assertSee('dusk="site-menu"', false)
        ->assertSee('aria-label="Menu"', false);

    expect(menuSheet($response->getContent()))
        ->toContain('href="'.route('my.trips').'"')
        ->toContain('href="'.route('trips.index').'"')
        ->toContain('href="'.route('discover').'"')
        ->toContain('href="'.route('hosts.index').'"')
        ->toContain('href="'.route('profile').'"')
        ->toContain('href="'.route('help').'"')
        ->not->toContain('View public site');
    $response->assertSee('dusk="more-logout"', false);
})->with(['trip', 'join', 'booking']);

it('leads a host back to the console from the same pages', function () {
    $trip = menuTrip();

    $html = $this->actingAs($trip->host)->get(route('trips.show', $trip))->assertOk()->getContent();

    expect(menuSheet($html))
        ->toContain('href="'.route('host.dashboard').'"')
        ->toContain('href="'.route('host.trips.index').'"')
        ->toContain('href="'.route('trips.index').'"')
        ->toContain('href="'.route('profile').'"');
});

it('opens the menu on the pass and the trip chat as well', function () {
    $trip = menuTrip();
    $joiner = User::factory()->create(['role' => 'joiner']);
    $reservation = menuBooking($trip, $joiner);
    ReservationParticipant::factory()->for($reservation)->create(['position' => 1, 'is_booker' => true, 'pass_code' => 'TRA-MENUTEST0001']);

    $this->actingAs($joiner)->get(route('reservations.pass', ['token' => $reservation->public_token]))
        ->assertOk()->assertSee('dusk="site-menu"', false);
    $this->actingAs($joiner)->get(route('chat.show', $trip->departures()->first()))
        ->assertOk()->assertSee('dusk="site-menu"', false);
});

it('does not repeat the menu on a page that already has the tab bar', function () {
    $this->actingAs(User::factory()->create(['role' => 'joiner']))
        ->get(route('trips.index'))
        ->assertOk()
        ->assertSee('data-tabbar="site"', false)
        ->assertDontSee('dusk="site-menu"', false)
        ->assertDontSee('dusk="menu-sheet"', false);
});

it('leaves a guest with the top bar they have, which already holds the sign-up invitation', function () {
    $trip = menuTrip();
    $reservation = menuBooking($trip, null);

    $this->get(route('reservations.show', ['token' => $reservation->public_token]))
        ->assertOk()
        ->assertDontSee('dusk="site-menu"', false)
        ->assertSee('dusk="nav-host"', false);
});
