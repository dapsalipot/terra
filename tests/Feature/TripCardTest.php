<?php

use App\Models\Place;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\Provinces;
use App\Support\TripCard;
use Illuminate\Support\Facades\Storage;

/** A published trip by Ridgeline Club to Mount Pulag in Benguet, one stop carrying `$trail`, running `$dates` (one day unless it says otherwise). */
function cardTrip(array $trail = [], array $dates = ['2026-12-14', '2026-12-14'], array $attributes = [], ?Place $place = null): Trip
{
    $host = User::factory()->create(['role' => 'host', 'name' => 'Ridgeline Club']);
    $place ??= Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    $trip = discoverTrip($attributes + ['title' => 'Pulag Sunrise Climb', 'place_id' => $place->id], $host);
    $trip->syncDestinations([['place_id' => $place->id, 'days' => ['']]]);

    if ($trail) {
        $trip->destinations()->sole()->hikeDetail()->create($trail);
    }

    TripDeparture::where('trip_id', $trip->id)->update(['starts_at' => $dates[0], 'ends_at' => $dates[1]]);

    return $trip->fresh();
}

/** Seats booked on the trip's one date. */
function cardSeats(Trip $trip, int $party, string $status = 'confirmed', array $attributes = []): Reservation
{
    return Reservation::factory()->create($attributes + ['trip_departure_id' => $trip->departure->id, 'party_size' => $party, 'status' => $status]);
}

it('lists the figures in order, three in the main row and the rest in the second', function () {
    $trip = cardTrip(['masl' => 2922, 'distance_km' => 14.2, 'elevation_gain_m' => 1100, 'duration_hours' => 9, 'difficulty' => 4]);
    cardSeats($trip, 12);

    $card = TripCard::data($trip, null, 'host');

    expect($card['figures'])->toBe([
        ['label' => 'Summit', 'value' => '2,922 m'],
        ['label' => 'Distance', 'value' => '14.2 km'],
        ['label' => 'Climbed', 'value' => '1,100 m'],
    ])->and($card['more'])->toBe([
        ['label' => 'Time', 'value' => '9 h'],
        ['label' => 'Difficulty', 'value' => '4 / 9'],
        ['label' => 'With', 'value' => '12 joiners'],
    ])->and($card['trail'])->toBeTrue();
});

it('keeps the second row to three', function () {
    $trip = cardTrip(['masl' => 2922, 'distance_km' => 14.2, 'elevation_gain_m' => 1100, 'duration_hours' => 9, 'difficulty' => 4], ['2026-12-14', '2026-12-16']);
    cardSeats($trip, 12);

    $card = TripCard::data($trip, null, 'host');

    expect(array_column($card['more'], 'label'))->toBe(['Time', 'Difficulty', 'Days']);
});

it('leaves a missing figure, and a figure of 0, out', function () {
    $trip = cardTrip(['masl' => 2922, 'duration_hours' => 9.5, 'elevation_gain_m' => 0, 'distance_km' => null]);

    $card = TripCard::data($trip, null, 'host');

    expect($card['figures'])->toBe([['label' => 'Summit', 'value' => '2,922 m'], ['label' => 'Time', 'value' => '9.5 h']])
        ->and($card['more'])->toBe([])
        ->and(json_encode($card))->not->toContain('Climbed')->not->toContain('Distance')->not->toContain(' 0 ');
});

it("sums a traverse's stops and takes its highest summit and hardest stop", function () {
    $trip = cardTrip();
    $other = Place::factory()->inProvince('benguet')->create();
    $trip->syncDestinations([['place_id' => $trip->place_id, 'days' => ['']], ['place_id' => $other->id, 'days' => ['']]]);
    [$first, $second] = $trip->destinations()->orderBy('position')->get();
    $first->hikeDetail()->create(['masl' => 2000, 'distance_km' => 5.5, 'elevation_gain_m' => 500, 'duration_hours' => 4, 'difficulty' => 3]);
    $second->hikeDetail()->create(['masl' => 2922, 'distance_km' => 8.7, 'elevation_gain_m' => 600, 'duration_hours' => 5.5, 'difficulty' => 6]);

    $card = TripCard::data($trip->fresh(), null, 'host');

    expect(array_column([...$card['figures'], ...$card['more']], 'value', 'label'))
        ->toBe(['Summit' => '2,922 m', 'Distance' => '14.2 km', 'Climbed' => '1,100 m', 'Time' => '9.5 h', 'Difficulty' => '6 / 9']);
});

it('shows Days and joiners where a trip has no trail figures', function () {
    $trip = cardTrip([], ['2026-12-14', '2026-12-16']);
    cardSeats($trip, 12);

    $card = TripCard::data($trip, null, 'host');

    expect($card['figures'])->toBe([['label' => 'Days', 'value' => '3'], ['label' => 'With', 'value' => '12 joiners']])
        ->and($card['more'])->toBe([])
        ->and($card['trail'])->toBeFalse();
});

it('has no figures at all for a one-day trip with no trail figures and no seats', function () {
    $card = TripCard::data(cardTrip(), null, 'host');

    expect($card['figures'])->toBe([])->and($card['more'])->toBe([])->and($card['trail'])->toBeFalse();
});

it('forms the date', function (string $from, string $to, string $date) {
    expect(TripCard::data(cardTrip([], [$from, $to]), null, 'host')['date'])->toBe($date);
})->with([
    'one day' => ['2026-12-14', '2026-12-14', '14 DEC 2026'],
    'days of one month' => ['2026-12-14', '2026-12-16', '14–16 DEC 2026'],
    'across months' => ['2026-12-30', '2027-01-02', '30 DEC – 2 JAN 2027'],
]);

it('counts confirmed seats only', function () {
    $trip = cardTrip();
    cardSeats($trip, 4);
    cardSeats($trip, 3);
    cardSeats($trip, 2, 'pending');
    cardSeats($trip, 5, 'cancelled');
    cardSeats($trip, 6, 'awaiting_payment');

    expect(TripCard::data($trip, null, 'host')['joiners'])->toBe(7);
});

it("words a joiner's card and a host's", function () {
    $trip = cardTrip();
    cardSeats($trip, 11);
    $daniel = User::factory()->create(['role' => 'joiner', 'first_name' => 'Daniel', 'name' => 'Daniel Salipot']);
    $booking = cardSeats($trip, 1, 'confirmed', ['joiner_id' => $daniel->id]);

    $joiner = TripCard::data($trip, $daniel, 'joiner', $booking);
    $host = TripCard::data($trip, $trip->host, 'host');

    expect($joiner)->toMatchArray(['as' => 'joiner', 'name' => 'Daniel', 'top' => 'DANIEL · 14 DEC 2026', 'line' => 'Daniel, with Ridgeline Club and 11 other joiners', 'host' => 'Ridgeline Club', 'joiners' => 12])
        ->and($host)->toMatchArray(['as' => 'host', 'name' => null, 'top' => 'HOSTED BY RIDGELINE CLUB · 14 DEC 2026', 'line' => 'Hosted by Ridgeline Club, 12 joiners']);
});

it("leaves the joiner's own party out of the others, and drops the others when there are none", function () {
    $trip = cardTrip();
    cardSeats($trip, 9);
    $party = cardSeats($trip, 3, 'confirmed', ['contact_first_name' => 'Daniel']);
    $alone = cardTrip();
    $only = cardSeats($alone, 1, 'confirmed', ['contact_first_name' => 'Daniel']);

    expect(TripCard::data($trip, null, 'joiner', $party)['line'])->toBe('Daniel, with Ridgeline Club and 9 other joiners')
        ->and(TripCard::data($alone, null, 'joiner', $only)['line'])->toBe('Daniel, with Ridgeline Club')
        ->and(TripCard::data($alone, $alone->host, 'host')['line'])->toBe('Hosted by Ridgeline Club, 1 joiner')
        ->and(TripCard::data(cardTrip(), null, 'host')['line'])->toBe('Hosted by Ridgeline Club');
});

it('still words a card when a booking has no name at all', function () {
    $trip = cardTrip();
    $nameless = cardSeats($trip, 2);

    expect(TripCard::data($trip, null, 'joiner', $nameless))->toMatchArray(['name' => null, 'top' => '14 DEC 2026', 'line' => 'With Ridgeline Club']);
});

it("takes a guest's name from the booking, then the account's first name, then the first word of its name", function () {
    $trip = cardTrip();
    $guest = cardSeats($trip, 1, 'confirmed', ['joiner_id' => null, 'contact_first_name' => 'Mika']);
    $named = User::factory()->create(['role' => 'joiner', 'first_name' => null, 'name' => 'Jun Reyes']);
    $account = cardSeats($trip, 1, 'confirmed', ['joiner_id' => $named->id, 'contact_first_name' => null]);

    expect(TripCard::data($trip, null, 'joiner', $guest)['name'])->toBe('Mika')
        ->and(TripCard::data($trip, $named, 'joiner', $account)['name'])->toBe('Jun');
});

it('draws the province outline, and none outside the Philippines or without a province', function () {
    $benguet = collect(Provinces::paths())->firstWhere('key', 'benguet')['d'];
    $inside = TripCard::data(cardTrip(), null, 'host');
    $abroad = TripCard::data(cardTrip([], ['2026-12-14', '2026-12-14'], [], Place::factory()->create(['name' => 'Mount Fuji', 'country' => 'Japan'])), null, 'host');
    $unmatched = TripCard::data(cardTrip([], ['2026-12-14', '2026-12-14'], [], Place::factory()->create(['name' => 'Somewhere', 'country' => 'Philippines'])), null, 'host');

    expect($inside)->toMatchArray(['place' => 'Mount Pulag', 'where' => 'Benguet, Philippines', 'outline' => $benguet])
        ->and($abroad)->toMatchArray(['place' => 'Mount Fuji', 'where' => 'Japan', 'outline' => null])
        ->and($unmatched)->toMatchArray(['where' => 'Philippines', 'outline' => null]);
});

it('says the town before the province on a card, and does not say a town twice', function () {
    $kabayan = Place::factory()->inMunicipality(townIn('benguet', 'Kabayan'))->create(['name' => 'Mount Pulag']);
    $baguio = Place::factory()->inMunicipality(townIn('benguet', 'Baguio City'))->create(['name' => 'Baguio City']);

    expect(TripCard::data(cardTrip([], ['2026-12-14', '2026-12-14'], [], $kabayan), null, 'host')['where'])->toBe('Kabayan, Benguet, Philippines')
        ->and(TripCard::data(cardTrip([], ['2026-12-14', '2026-12-14'], [], $baguio), null, 'host')['where'])->toBe('Benguet, Philippines');
});

it('offers the cover only when the host uploaded one', function () {
    $with = cardTrip([], ['2026-12-14', '2026-12-14'], ['cover_photo' => 'trips/pulag.jpg']);
    $without = cardTrip([], ['2026-12-14', '2026-12-14'], ['cover_photo' => null]);

    expect(TripCard::data($with, null, 'host')['cover'])->toBe(Storage::disk('public')->url('trips/pulag.jpg'))
        ->and(TripCard::data($without, null, 'host')['cover'])->toBeNull();
});

it('names the trip and carries the Premium flag of whoever is looking', function () {
    $trip = cardTrip();
    $paying = User::factory()->create(['role' => 'joiner']);
    $paying->turnPremiumOn();
    $free = User::factory()->create(['role' => 'joiner']);

    expect(TripCard::data($trip, $paying, 'host'))->toMatchArray(['slug' => $trip->slug, 'title' => 'Pulag Sunrise Climb', 'premium' => true])
        ->and(TripCard::data($trip, $free, 'host')['premium'])->toBeFalse()
        ->and(TripCard::data($trip, null, 'host')['premium'])->toBeFalse();
});

it('lets the host of a published trip with a date have a card, and nobody else', function () {
    $trip = cardTrip();
    $other = User::factory()->create(['role' => 'host']);
    $joiner = User::factory()->create(['role' => 'joiner']);
    $draft = Trip::factory()->create(['host_id' => $trip->host_id, 'status' => 'draft']);
    $archived = Trip::factory()->create(['host_id' => $trip->host_id, 'status' => 'archived']);
    $undated = Trip::factory()->published()->create(['host_id' => $trip->host_id]);
    foreach ([$draft, $archived] as $unlisted) {
        TripDeparture::factory()->create(['trip_id' => $unlisted->id]);
    }

    expect(TripCard::hostMay($trip->host, $trip))->toBeTrue()
        ->and(TripCard::hostMay($other, $trip))->toBeFalse()
        ->and(TripCard::hostMay($joiner, $trip))->toBeFalse()
        ->and(TripCard::hostMay(null, $trip))->toBeFalse()
        ->and(TripCard::hostMay($trip->host, $draft))->toBeFalse()
        ->and(TripCard::hostMay($trip->host, $archived))->toBeFalse()
        ->and(TripCard::hostMay($trip->host, $undated))->toBeFalse();
});

it('lets a joiner have a card only from a confirmed booking on a trip that has run', function () {
    $trip = cardTrip();
    $ran = $trip->departure;
    $ran->update(['status' => 'completed']);
    $open = TripDeparture::factory()->create(['trip_id' => $trip->id, 'status' => 'open']);

    expect(TripCard::joinerMay(Reservation::factory()->confirmed()->create(['trip_departure_id' => $ran->id])))->toBeTrue()
        ->and(TripCard::joinerMay(Reservation::factory()->create(['trip_departure_id' => $ran->id, 'status' => 'pending'])))->toBeFalse()
        ->and(TripCard::joinerMay(Reservation::factory()->create(['trip_departure_id' => $ran->id, 'status' => 'cancelled'])))->toBeFalse()
        ->and(TripCard::joinerMay(Reservation::factory()->confirmed()->create(['trip_departure_id' => $open->id])))->toBeFalse()
        ->and(TripCard::joinerMay(null))->toBeFalse();
});

it("draws a joiner's card from the date they were booked on, when the trip has run on more than one", function () {
    $trip = cardTrip();
    cardSeats($trip, 3);
    $later = TripDeparture::factory()->create(['trip_id' => $trip->id, 'starts_at' => '2027-02-06', 'ends_at' => '2027-02-06', 'status' => 'completed']);
    $booking = Reservation::factory()->confirmed()->create(['trip_departure_id' => $later->id, 'party_size' => 2, 'joiner_id' => null, 'contact_first_name' => 'Mika']);

    expect(TripCard::data($trip, null, 'joiner', $booking))->toMatchArray(['date' => '6 FEB 2027', 'top' => 'MIKA · 6 FEB 2027', 'joiners' => 2])
        ->and(TripCard::data($trip, $trip->host, 'host'))->toMatchArray(['date' => '14 DEC 2026', 'joiners' => 3]);
});

it('gives a joiner\'s card the passport stamp of that booking, inked once they are scanned in', function () {
    $trip = cardTrip();
    $joiner = User::factory()->create(['role' => 'joiner']);
    $booking = cardSeats($trip, 1, attributes: ['joiner_id' => $joiner->id]);

    expect(TripCard::data($trip, $joiner, 'joiner', $booking)['stamp'])->toBe(['name' => 'Mount Pulag', 'when' => 'DEC 2026', 'inked' => false, 'tilt' => $trip->place_id % 17 - 8]);

    ReservationParticipant::factory()->create(['reservation_id' => $booking->id, 'checked_in_at' => now()]);

    expect(TripCard::data($trip, $joiner, 'joiner', $booking->fresh())['stamp']['inked'])->toBeTrue()
        ->and(TripCard::data($trip, null, 'host')['stamp'])->toBeNull();
});

it('gives a guest booking no stamp, whoever opens its link', function () {
    $trip = cardTrip();
    $booking = cardSeats($trip, 1, attributes: ['joiner_id' => null]);

    expect(TripCard::data($trip, null, 'joiner', $booking)['stamp'])->toBeNull()
        ->and(TripCard::data($trip, User::factory()->create(['role' => 'joiner']), 'joiner', $booking)['stamp'])->toBeNull();
});
