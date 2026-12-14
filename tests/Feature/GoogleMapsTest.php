<?php

use App\Models\Trip;
use App\Models\TripMeetup;
use App\Support\GoogleMaps;

it('treats a blank key as no key', function () {
    config(['services.google.maps_key' => '  ']);
    expect(GoogleMaps::key())->toBeNull();

    config(['services.google.maps_key' => null]);
    expect(GoogleMaps::key())->toBeNull();

    config(['services.google.maps_key' => ' KEY1 ']);
    expect(GoogleMaps::key())->toBe('KEY1');
});

it('embeds with the Embed API when a key is set and keyless otherwise', function () {
    config(['services.google.maps_key' => 'KEY1']);
    expect(GoogleMaps::embedUrl(14.622, 121.053))
        ->toBe('https://www.google.com/maps/embed/v1/place?key=KEY1&q=14.622,121.053&zoom=15');

    config(['services.google.maps_key' => null]);
    expect(GoogleMaps::embedUrl(14.622, 121.053))
        ->toBe('https://maps.google.com/maps?q=14.622,121.053&z=15&output=embed');
});

it('embeds a place known only by name, for Google to find', function () {
    config(['services.google.maps_key' => 'KEY1']);
    expect(GoogleMaps::placeUrl('Mount Pulag, Philippines'))
        ->toBe('https://www.google.com/maps/embed/v1/place?key=KEY1&q=Mount%20Pulag%2C%20Philippines&zoom=11');

    config(['services.google.maps_key' => null]);
    expect(GoogleMaps::placeUrl('Mount Pulag, Philippines'))
        ->toBe('https://maps.google.com/maps?q=Mount%20Pulag%2C%20Philippines&z=11&output=embed');
});

it('links directions to the pin, else the address, else nothing', function () {
    expect(GoogleMaps::directionsUrl(14.622, 121.053, 'Cubao'))
        ->toBe('https://www.google.com/maps/dir/?api=1&destination=14.622,121.053')
        ->and(GoogleMaps::directionsUrl(null, null, 'Cubao & Aurora #1'))
        ->toBe('https://www.google.com/maps/dir/?api=1&destination='.urlencode('Cubao & Aurora #1'))
        ->and(GoogleMaps::directionsUrl(null, null, null))->toBeNull()
        ->and(GoogleMaps::directionsUrl(null, null, ''))->toBeNull();
});

/** A published trip with a pinned pickup, an address-only pickup and a bare one. */
function mapsTrip(): Trip
{
    $trip = Trip::factory()->published()->create();

    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 0, 'label' => 'Pinned spot', 'lat' => 14.622, 'lng' => 121.053]);
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 1, 'label' => 'Address spot', 'address' => 'EDSA cor. Aurora Blvd']);
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 2, 'label' => 'Bare spot']);

    return $trip->fresh();
}

it('gives a spot its directions link', function () {
    [$pinned, $address, $bare] = mapsTrip()->meetups->all();

    expect($pinned->directions_link)->toBe('https://www.google.com/maps/dir/?api=1&destination=14.622,121.053')
        ->and($address->directions_link)->toBe('https://www.google.com/maps/dir/?api=1&destination='.urlencode('EDSA cor. Aurora Blvd'))
        ->and($bare->directions_link)->toBeNull()
        ->and($address->map_embed_url)->toBeNull()
        ->and($bare->map_embed_url)->toBeNull();
});

it('shows Directions on the trip page only where there is somewhere to go', function () {
    $trip = mapsTrip();

    $html = $this->get(route('trips.show', $trip))->assertOk()->assertSeeHtml('destination=14.622,121.053')->getContent();

    expect(substr_count($html, 'Directions'))->toBe(2);
});
