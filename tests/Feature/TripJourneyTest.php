<?php

use App\Livewire\Joiner\Dashboard;
use App\Livewire\Reservations\Register;
use App\Models\Municipality;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripMeetup;
use App\Models\User;
use App\Support\GoogleMaps;
use App\Support\TripJourney;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * The journey: pickups in order, the destination, then drop-offs, as one road route in Google's free embed.
 */

beforeEach(fn () => config(['services.google.maps_key' => 'test-key']));

/** A trip to Mount Pulag with a pinned pickup, an address-only pickup, and a pinned drop-off. */
function journeyTrip(): Trip
{
    $trip = Trip::factory()->published()->create([
        'place_id' => Place::factory()->create(['name' => 'Mount Pulag', 'country' => 'Philippines'])->id,
    ]);

    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 0, 'label' => 'Victory Liner Cubao', 'lat' => 14.622, 'lng' => 121.053]);
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 1, 'label' => 'Baguio stop', 'address' => 'Session Road']);
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'dropoff', 'position' => 0, 'label' => 'Cubao terminal', 'lat' => 14.62, 'lng' => 121.05]);

    return $trip->fresh();
}

it('builds a road route from the first stop through the others to the last', function () {
    $url = GoogleMaps::journeyUrl(['14.622,121.053', 'Mount Pulag, Philippines', 'Baguio City, Philippines']);

    expect($url)->toStartWith('https://www.google.com/maps/embed/v1/directions?')
        ->toContain('key=test-key')
        ->toContain('origin=14.622%2C121.053')
        ->toContain('waypoints=Mount%20Pulag%2C%20Philippines')
        ->toContain('destination=Baguio%20City%2C%20Philippines')
        ->toContain('mode=driving');
});

it('leaves out waypoints for two stops and joins several with an encoded pipe', function () {
    expect(GoogleMaps::journeyUrl(['A', 'B']))->not->toContain('waypoints=')
        ->and(GoogleMaps::journeyUrl(['A', 'B', 'C', 'D']))->toContain('waypoints=B%7CC');
});

it('cannot be split or broken by a stop with a pipe or an ampersand in it', function () {
    $url = GoogleMaps::journeyUrl(['Cubao | EDSA & Aurora', 'Mount Pulag']);

    expect(substr_count($url, 'destination='))->toBe(1)
        ->and($url)->toContain('origin=Cubao%20%20EDSA%20%26%20Aurora')
        ->and($url)->not->toContain('%7C');
});

it('gives no route without a key, with one stop, or with more than ten', function () {
    expect(GoogleMaps::journeyUrl(['A']))->toBeNull()
        ->and(GoogleMaps::journeyUrl(array_map(fn ($i) => "Stop $i", range(1, 11))))->toBeNull()
        ->and(GoogleMaps::journeyUrl(array_map(fn ($i) => "Stop $i", range(1, 10))))->not->toBeNull();

    config(['services.google.maps_key' => null]);

    expect(GoogleMaps::journeyUrl(['A', 'B']))->toBeNull();
});

it('collects the pickups, the destination and the drop-offs in order', function () {
    $journey = TripJourney::for(journeyTrip());

    expect($journey['labels'])->toBe(['Victory Liner Cubao', 'Baguio stop', 'Mount Pulag', 'Cubao terminal'])
        ->and($journey['url'])->toContain('origin=14.622%2C121.053')
        ->toContain('waypoints=Session%20Road%7CMount%20Pulag%2C%20Philippines')
        ->toContain('destination=14.62%2C121.05');
});

it('leaves a stop with neither a pin nor an address off the route and the caption', function () {
    $trip = journeyTrip();
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 2, 'label' => 'Somewhere vague']);

    expect(TripJourney::for($trip->fresh())['labels'])->not->toContain('Somewhere vague');
});

it('has no journey when only the destination can be placed', function () {
    $trip = Trip::factory()->published()->create(['place_id' => Place::factory()->create(['name' => 'Mount Pulag', 'country' => 'Philippines'])->id]);

    expect(TripJourney::for($trip))->toBeNull();
});

it('does nothing and asks the database nothing without a key', function () {
    config(['services.google.maps_key' => null]);
    $trip = journeyTrip();

    DB::enableQueryLog();
    DB::flushQueryLog();

    expect(TripJourney::for($trip))->toBeNull()
        ->and(DB::getQueryLog())->toBe([]);
});

it('draws the map and a caption in the hosts own words', function () {
    $this->blade('<x-trip-journey :journey="$journey" />', ['journey' => ['url' => 'https://www.google.com/maps/embed/v1/directions?key=x', 'labels' => ['Cubao & Aurora', 'Mount Pulag']]])
        ->assertSee('<iframe', false)
        ->assertSee('title="Map of the journey"', false)
        ->assertSee('Cubao &amp; Aurora → Mount Pulag', false);
});

it('prints nothing for no journey', function () {
    expect(trim((string) $this->blade('<x-trip-journey :journey="null" />')))->toBe('');
});

/** A journey trip with an upcoming departure and a confirmed booking for $joiner. Returns [trip, reservation]. */
function journeyBooked(User $joiner): array
{
    $trip = journeyTrip();
    $departure = TripDeparture::factory()->create(['trip_id' => $trip->id, 'capacity' => 10, 'starts_at' => now()->addWeeks(2)]);
    $reservation = Reservation::factory()->create(['trip_departure_id' => $departure->id, 'joiner_id' => $joiner->id, 'status' => 'confirmed', 'confirmed_at' => now()]);

    return [$trip, $reservation];
}

it('leaves the journey off the trip page, where nobody has chosen their points yet, and keeps the per-point maps', function () {
    $this->get(route('trips.show', journeyTrip()))->assertOk()
        ->assertDontSee('The journey')->assertDontSeeHtml('embed/v1/directions')->assertSeeHtml('q=14.622,121.053&amp;zoom=15');
});

it('maps where the trip goes on the trip page', function () {
    $this->get(route('trips.show', journeyTrip()))->assertOk()
        ->assertDontSee('Where it is')->assertSeeHtml('title="Map of Mount Pulag"')->assertSeeHtml('q=Mount%20Pulag%2C%20Philippines&amp;zoom=11');
});

it('puts the journey at the top of Where to meet on the booking page', function () {
    [, $reservation] = journeyBooked(User::factory()->create(['role' => 'joiner']));

    $html = $this->get(route('reservations.show', $reservation->public_token))->assertOk()
        ->assertSee('Where to meet')->assertSeeHtml('embed/v1/directions')->getContent();

    expect(strpos($html, 'embed/v1/directions'))->toBeLessThan(strpos($html, 'embed/v1/place'));
});

it('replaces the single-pin map with the journey on the dashboard card and the booking summary', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    [$trip] = journeyBooked($joiner);

    Livewire::actingAs($joiner)->test(Dashboard::class)
        ->assertSeeHtml('embed/v1/directions')->assertDontSeeHtml('embed/v1/place');

    $this->actingAs(User::factory()->create(['role' => 'joiner']))->get(route('trips.join', $trip))->assertOk()
        ->assertSeeHtml('embed/v1/directions')->assertDontSeeHtml('embed/v1/place');
});

it('runs the dashboard card\'s journey map from one edge of the card to the other, with its caption inset', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    journeyBooked($joiner);

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8">'.Livewire::actingAs($joiner)->test(Dashboard::class)->html());
    $xpath = new DOMXPath($dom);
    $figure = $xpath->query('//figure[@dusk="trip-journey"]')->item(0);

    expect($figure)->not->toBeNull()
        // a child of the card's padded body, so not narrowed by the icon column of the Meet at row, and pulled out of the padding
        ->and($figure->getAttribute('class'))->toContain('-mx-5')
        ->and($figure->parentNode->getAttribute('class'))->toContain('p-5')
        ->and($xpath->query('.//iframe', $figure)->item(0)->getAttribute('class'))->not->toContain('rounded')
        ->and($xpath->query('.//figcaption', $figure)->item(0)->getAttribute('class'))->toContain('px-5');
});

it('falls back to the single-pin map, and shows no journey anywhere, without a key', function () {
    config(['services.google.maps_key' => null]);
    $joiner = User::factory()->create(['role' => 'joiner']);
    [$trip, $reservation] = journeyBooked($joiner);

    Livewire::actingAs($joiner)->test(Dashboard::class)
        ->assertSeeHtml('maps.google.com/maps?q=14.622,121.053')->assertDontSeeHtml('embed/v1/directions');

    $this->get(route('trips.show', $trip))->assertOk()->assertDontSee('The journey')->assertDontSeeHtml('embed/v1/directions');
    $this->get(route('reservations.show', $reservation->public_token))->assertOk()->assertDontSeeHtml('embed/v1/directions');
});

it('shows no journey for a trip with a destination but no pickups', function () {
    $trip = Trip::factory()->published()->create(['place_id' => Place::factory()->create(['name' => 'Mount Pulag', 'country' => 'Philippines'])->id]);

    $this->get(route('trips.show', $trip))->assertOk()->assertDontSee('The journey');
});

it('names the town and province of a destination so a place with namesakes is not mistaken for another', function () {
    $town = Municipality::factory()->inProvince('oriental-mindoro')->create(['name' => 'Puerto Galera']);
    $trip = Trip::factory()->published()->create(['place_id' => Place::factory()->inMunicipality($town)->create(['name' => 'White Beach'])->id]);
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 0, 'label' => 'Manila pier', 'lat' => 14.58, 'lng' => 120.97]);

    $url = TripJourney::for($trip->fresh())['url'];

    expect(rawurldecode($url))->toContain('destination=White Beach, Puerto Galera, ')->toContain(', Philippines');
});

/** A Mount Pulag trip with two pinned pickups and two pinned drop-offs, and an upcoming departure. */
function choiceTrip(): Trip
{
    $trip = Trip::factory()->published()->create(['place_id' => Place::factory()->create(['name' => 'Mount Pulag', 'country' => 'Philippines'])->id]);
    $trip->departures()->create(['capacity' => 10, 'starts_at' => now()->addWeeks(2), 'status' => 'open']);

    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 0, 'label' => 'Cubao pickup', 'lat' => 14.6, 'lng' => 121.0]);
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 1, 'label' => 'Baguio pickup', 'lat' => 16.4, 'lng' => 120.6]);
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'dropoff', 'position' => 0, 'label' => 'Cubao drop-off', 'lat' => 14.7, 'lng' => 121.1]);
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'dropoff', 'position' => 1, 'label' => 'Manila drop-off', 'lat' => 14.5, 'lng' => 120.9]);

    return $trip->fresh();
}

/** A confirmed booking on `choiceTrip()` that chose the second pickup and the second drop-off, or none when `$choose` is false. */
function chosenBooking(User $joiner, bool $choose = true): Reservation
{
    $trip = choiceTrip();

    return Reservation::factory()->create([
        'trip_departure_id' => $trip->departures()->first()->id, 'joiner_id' => $joiner->id, 'status' => 'confirmed', 'confirmed_at' => now(),
        'pickup_id' => $choose ? $trip->meetups[1]->id : null, 'dropoff_id' => $choose ? $trip->dropoffs[1]->id : null,
    ]);
}

it('runs the journey between only the chosen pickup and drop-off', function () {
    $trip = choiceTrip();

    $journey = TripJourney::for($trip, collect([$trip->meetups[1]]), collect([$trip->dropoffs[1]]));

    expect($journey['labels'])->toBe(['Baguio pickup', 'Mount Pulag', 'Manila drop-off'])
        ->and($journey['url'])->toContain('origin=16.4%2C120.6')->toContain('destination=14.5%2C120.9');
});

it('draws a booking its own journey on the booking page and the dashboard', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $booking = chosenBooking($joiner);

    $this->get(route('reservations.show', $booking->public_token))->assertOk()
        ->assertSee('Baguio pickup → Mount Pulag → Manila drop-off');

    Livewire::actingAs($joiner)->test(Dashboard::class)->assertSee('Baguio pickup → Mount Pulag → Manila drop-off');
});

it('still draws every point for a booking that chose none', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $booking = chosenBooking($joiner, choose: false);

    $this->get(route('reservations.show', $booking->public_token))->assertOk()
        ->assertSee('Cubao pickup → Baguio pickup → Mount Pulag → Cubao drop-off → Manila drop-off');
});

it('draws the summary journey for whatever the joiner has chosen so far', function () {
    $trip = choiceTrip();
    $this->actingAs(User::factory()->create(['role' => 'joiner']));

    Livewire::test(Register::class, ['trip' => $trip])
        ->assertSeeHtml('origin=14.6%2C121')
        ->set('pickupId', (string) $trip->meetups[1]->id)->set('dropoffId', (string) $trip->dropoffs[1]->id)
        ->assertSeeHtml('origin=16.4%2C120.6')->assertSee('Baguio pickup → Mount Pulag → Manila drop-off');
});
