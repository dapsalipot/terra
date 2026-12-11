<?php

use App\Models\Place;
use App\Models\Trip;
use App\Models\TripMeetup;
use App\Support\GoogleMaps;
use App\Support\TripJourney;
use Illuminate\Support\Facades\DB;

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
