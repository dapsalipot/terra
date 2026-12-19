<?php

use App\Models\Trip;
use App\Models\User;
use App\Services\WishlistService;
use App\Support\Visibility;

beforeEach(fn () => $this->joiner = wishJoiner());

/** @return list<int> the matching trips' ids, lowest first */
function wishIds(User $user, ?array $targets = null): array
{
    return app(WishlistService::class)->matches($user, $targets)->pluck('id')->sort()->values()->all();
}

it('matches a saved place as the main place or a stop', function () {
    $main = wishTrip();
    $stop = wishTrip('bukidnon');
    $stop->syncDestinations([['place_id' => $stop->place_id], ['place_id' => $main->place_id]]);
    wishTrip('cebu');

    expect(wishIds($this->joiner, ['places' => [$main->place_id]]))->toBe([$main->id, $stop->id]);
});

it('matches any trip with a place in a saved province', function () {
    $pulag = wishTrip('benguet');
    wishTrip('cebu');

    expect(wishIds($this->joiner, ['provinces' => ['benguet']]))->toBe([$pulag->id]);
});

it('matches a followed host, followers-first dates included, and shows them to no one else', function () {
    $early = wishTrip(trip: ['visibility' => Visibility::FOLLOWERS, 'public_at' => now()->addDays(3)]);
    $this->joiner->following()->attach($early->host_id);

    expect(wishIds($this->joiner))->toBe([$early->id])
        ->and(wishIds(wishJoiner(), ['places' => [$early->place_id]]))->toBe([]);
});

it('leaves out a date that cannot be booked', function (Closure $spoil) {
    $trip = wishTrip(departure: ['capacity' => 2]);
    expect(wishIds($this->joiner, ['places' => [$trip->place_id]]))->toBe([$trip->id]);

    $spoil($trip, $this->joiner);

    expect(wishIds($this->joiner, ['places' => [$trip->place_id]]))->toBe([]);
})->with([
    'full' => [fn (Trip $t) => journeyBooking(['party_size' => 2, 'status' => 'confirmed'], $t->departure)],
    'already booked by them' => [fn (Trip $t, User $me) => journeyBooking(['joiner_id' => $me->id], $t->departure)],
    'departed' => [fn (Trip $t) => $t->departure->update(['starts_at' => now()->subDay()])],
    'called off' => [fn (Trip $t) => $t->departure->update(['status' => 'cancelled'])],
    'not published' => [fn (Trip $t) => $t->update(['status' => 'draft'])],
    'host suspended' => [fn (Trip $t) => $t->host->update(['suspended_at' => now()])],
]);

it('lists a trip once however many ways it matches', function () {
    $trip = wishTrip();

    expect(wishIds($this->joiner, ['places' => [$trip->place_id], 'provinces' => ['benguet'], 'hosts' => [$trip->host_id]]))->toBe([$trip->id]);
});

it('matches nothing with nothing saved and no one followed', function () {
    wishTrip();

    expect(wishIds($this->joiner))->toBe([]);
});
