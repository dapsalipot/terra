<?php

use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;

/**
 * A sweep of the public site's pages for the phone bar. Every page of the joiner's and the guest's site carries it, so a page
 * added without it fails here rather than being found on a phone. Host and admin pages carry their consoles' own bars.
 */
function barPages(): array
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'sweephost']);
    HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'price' => 2000]);
    $departure = TripDeparture::factory()->for($trip)->create(['capacity' => 10, 'starts_at' => now()->addWeek()]);
    $joiner = User::factory()->create(['role' => 'joiner']);
    $booking = Reservation::factory()->for($departure, 'departure')->create([
        'joiner_id' => $joiner->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'party_size' => 1,
    ]);
    ReservationParticipant::factory()->for($booking)->create(['position' => 1, 'is_booker' => true, 'pass_code' => 'TRA-BARSWEEP0001']);

    // A second trip nobody has booked, so the join form shows its form rather than sending a booked joiner on to their booking.
    $open = Trip::factory()->published()->create(['host_id' => $host->id, 'price' => 1500]);
    TripDeparture::factory()->for($open)->create(['capacity' => 10, 'starts_at' => now()->addWeeks(2)]);

    return [
        $joiner,
        [
            // [signed in as, url]
            [null, '/trips'], [null, '/hosts'], [null, '/@sweephost'], [null, '/discover'], [null, '/help'], [null, '/privacy'], [null, '/terms'],
            [null, route('trips.show', $trip)], [null, route('trips.join', $open)],
            [null, route('reservations.show', $booking->public_token)], [null, route('reservations.pass', $booking->public_token)],
            [null, '/login'], [null, '/forgot-password'], [null, '/reset-password/abc'],
            [null, '/no/such/page'],
            ['joiner', '/my-trips'], ['joiner', '/my-map'], ['joiner', '/profile'], ['joiner', '/trips'],
            ['joiner', route('trips.show', $trip)], ['joiner', route('trips.join', $open)],
            ['joiner', route('reservations.show', $booking->public_token)], ['joiner', route('reservations.pass', $booking->public_token)],
            ['joiner', route('chat.show', $departure)],
            ['joiner', '/verify-email'], ['joiner', '/confirm-password'], ['joiner', '/no/such/page'],
        ],
    ];
}

it('carries the phone bar on every page of the public site', function () {
    [$joiner, $pages] = barPages();
    $missing = [];

    foreach ($pages as [$as, $url]) {
        $this->app['auth']->forgetGuards();
        $response = $as ? $this->actingAs($joiner)->get($url) : $this->get($url);

        if (! str_contains($response->getContent(), 'data-tabbar="site"')) {
            $missing[] = ($as ?? 'guest').' '.$url.' ('.$response->getStatusCode().')';
        }
    }

    expect($missing)->toBe([]);
});

// Two pages are a photo that fills the screen, with their own way forward (the search and the hosting button, Register Now): the bar would sit on the photo.
it('keeps the bar off the two full-screen entrance pages, the home page and sign-up', function (string $url) {
    $this->get($url)->assertOk()->assertDontSee('data-tabbar', false);
})->with(['/', '/register']);

// A printed pass or booking would otherwise print the bar, as a fixed element, on every sheet.
it('does not print the bar', function () {
    $html = $this->get('/trips')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $nav = (new DOMXPath($dom))->query('//nav[@data-tabbar="site"]')->item(0);

    expect($nav->getAttribute('class'))->toContain('print:hidden');
});

it('lights Log in on the log in page', function () {
    expect($this->get('/login')->getContent())->toMatch('/aria-current="page"\s+dusk="tab-login"/');
});
