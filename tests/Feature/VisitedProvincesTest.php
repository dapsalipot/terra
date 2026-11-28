<?php

use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\VisitedProvinces;
use Illuminate\Support\Facades\DB;

/**
 * A booking that counts: confirmed, on a departure that left `$daysAgo` days ago, for a trip whose own
 * place is in `$province` and which has no destination rows. It is `$traveler`'s, or a new traveler's.
 *
 * @return array{0: User, 1: Reservation}
 */
function visitedBooking(string $province, ?User $traveler = null, int $daysAgo = 7): array
{
    $traveler ??= User::factory()->create(['role' => 'joiner']);
    $trip = Trip::factory()->create(['place_id' => Place::factory()->inProvince($province)]);
    $departure = TripDeparture::factory()->create(['trip_id' => $trip->id, 'starts_at' => now()->subDays($daysAgo)]);
    $reservation = Reservation::factory()->confirmed()->create([
        'trip_departure_id' => $departure->id,
        'joiner_id' => $traveler->id,
    ]);

    return [$traveler, $reservation];
}

/** Saves an itinerary on the booking's trip the way the wizard does: one stop, at a new place, per province. */
function visitedStops(Reservation $reservation, string ...$provinces): void
{
    $reservation->departure->trip->syncDestinations(array_map(
        fn (string $province) => ['place_id' => Place::factory()->inProvince($province)->create()->id],
        $provinces,
    ));
}

it('counts a confirmed booking on a departure that has started', function () {
    [$traveler] = visitedBooking('palawan');

    expect(VisitedProvinces::for($traveler))->toBe(['palawan' => 1]);
});

it('counts a departure that has started even before it has ended', function () {
    [$traveler, $reservation] = visitedBooking('palawan');
    $reservation->departure->update(['starts_at' => now()->subHour(), 'ends_at' => now()->addDay()]);

    expect(VisitedProvinces::for($traveler))->toBe(['palawan' => 1]);
});

it('counts a trip once per province however many stops it has there, and once per trip', function () {
    [$traveler, $reservation] = visitedBooking('palawan');
    visitedStops($reservation, 'palawan', 'palawan');

    expect(VisitedProvinces::for($traveler))->toBe(['palawan' => 1]);

    visitedBooking('palawan', $traveler);

    expect(VisitedProvinces::for($traveler))->toBe(['palawan' => 2]);
});

/*
 * Every guest booking made with one address is attached to the account that proves it owns the address,
 * so a traveler can come to hold two bookings on one departure.
 */
it('counts and lists a trip once however many bookings the traveler holds on it', function () {
    [$traveler, $first] = visitedBooking('palawan');
    Reservation::factory()->confirmed()->create([
        'trip_departure_id' => $first->trip_departure_id,
        'joiner_id' => $traveler->id,
    ]);

    expect(VisitedProvinces::for($traveler))->toBe(['palawan' => 1])
        ->and(VisitedProvinces::trips($traveler, 'palawan')->pluck('id')->all())->toBe([$first->id]);
});

it('credits every province on a multi-stop trip', function () {
    [$traveler, $reservation] = visitedBooking('benguet');
    visitedStops($reservation, 'benguet', 'palawan');

    expect(VisitedProvinces::for($traveler))->toEqual(['benguet' => 1, 'palawan' => 1]);
});

it('credits the trip place as well as the stops when no stop is at it', function () {
    [$traveler, $reservation] = visitedBooking('benguet');
    $reservation->departure->trip->destinations()->create([
        'place_id' => Place::factory()->inProvince('palawan')->create()->id,
    ]);

    expect(VisitedProvinces::for($traveler))->toEqual(['benguet' => 1, 'palawan' => 1]);
});

it('uses the trip place when a trip has no destination rows', function () {
    [$traveler, $reservation] = visitedBooking('batanes');

    expect($reservation->departure->trip->destinations)->toBeEmpty()
        ->and(VisitedProvinces::for($traveler))->toBe(['batanes' => 1]);
});

it('counts a finished trip whatever the trip itself is now', function (string $status) {
    [$traveler, $reservation] = visitedBooking('palawan');
    $reservation->departure->trip->update(['status' => $status]);

    expect(VisitedProvinces::for($traveler))->toBe(['palawan' => 1]);
})->with(['published', 'archived', 'draft']);

// Each case starts from a booking that counts and changes one thing, so only that thing can be ruling it out.
it('ignores bookings that should not count', function (string $why) {
    [$traveler, $reservation] = visitedBooking('palawan');
    expect(VisitedProvinces::for($traveler))->toBe(['palawan' => 1]);

    match ($why) {
        'future' => $reservation->departure->update(['starts_at' => now()->addHour()]),
        'pending', 'awaiting_payment', 'payment_submitted', 'cancelled' => $reservation->update(['status' => $why]),
        'cancelled departure' => $reservation->departure->update(['status' => 'cancelled']),
        'someone else' => $reservation->update(['joiner_id' => User::factory()->create(['role' => 'joiner'])->id]),
        // Their own, made with their address: it counts only once it is attached to the account.
        'guest' => $reservation->update(['joiner_id' => null, 'contact_email' => $traveler->email]),
    };

    expect(VisitedProvinces::for($traveler))->toBe([])
        ->and(VisitedProvinces::trips($traveler, 'palawan'))->toBeEmpty();
})->with([
    'future', 'pending', 'awaiting_payment', 'payment_submitted', 'cancelled',
    'cancelled departure', 'someone else', 'guest',
]);

// With no id, "this traveler's bookings" would read as "bookings with no joiner".
it('gives a user that was never saved nothing, rather than every guest booking', function () {
    [, $reservation] = visitedBooking('palawan');
    $reservation->update(['joiner_id' => null]);

    expect(VisitedProvinces::for(new User))->toBe([])
        ->and(VisitedProvinces::trips(new User, 'palawan'))->toBeEmpty();
});

it('ignores places with no province and places outside the Philippines', function () {
    [$traveler, $reservation] = visitedBooking('palawan');
    expect(VisitedProvinces::for($traveler))->toBe(['palawan' => 1]);

    // The trip's own place: in the Philippines, with no province matched to it.
    $reservation->departure->trip->place->update(['province' => null]);
    // A stop abroad that carries a province key all the same, so only its country can rule it out.
    $reservation->departure->trip->destinations()->create([
        'place_id' => Place::factory()->inProvince('palawan')->create(['country' => 'Indonesia'])->id,
    ]);

    expect(VisitedProvinces::for($traveler))->toBe([])
        ->and(VisitedProvinces::trips($traveler, 'palawan'))->toBeEmpty();
});

it('lists the trips behind a province, soonest first', function () {
    // Booked in the opposite order to their dates, so the order cannot be coming from the ids.
    [$traveler, $later] = visitedBooking('palawan', daysAgo: 3);
    [, $sooner] = visitedBooking('palawan', $traveler, daysAgo: 30);
    $later->departure->trip->update(['title' => 'El Nido Lagoons']);
    $sooner->departure->trip->update(['title' => 'Coron Island Hop']);
    visitedStops($sooner, 'palawan', 'palawan'); // two stops there, one line in the list
    visitedBooking('benguet', $traveler);        // another province
    visitedBooking('palawan');                   // another traveler

    $trips = VisitedProvinces::trips($traveler, 'palawan');

    expect($trips->pluck('departure.trip.title')->all())->toBe(['Coron Island Hop', 'El Nido Lagoons'])
        // The links to the booking pages are built from these, so they must be the bookings' own columns.
        ->and($trips->pluck('id')->all())->toBe([$sooner->id, $later->id])
        ->and($trips->pluck('public_token')->all())->toBe([$sooner->public_token, $later->public_token]);
});

it('counts in one query, and lists in three however many trips there are', function () {
    [$traveler] = visitedBooking('palawan');
    visitedBooking('palawan', $traveler);
    visitedBooking('benguet', $traveler);

    DB::enableQueryLog();
    VisitedProvinces::for($traveler);
    expect(DB::getQueryLog())->toHaveCount(1);

    DB::flushQueryLog();
    VisitedProvinces::trips($traveler, 'palawan')->each(fn (Reservation $r) => $r->departure->trip->title);
    expect(DB::getQueryLog())->toHaveCount(3); // the bookings, their departures, those departures' trips
});
