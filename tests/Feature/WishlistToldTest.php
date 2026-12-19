<?php

use App\Models\Place;
use App\Models\User;
use App\Models\WishlistPlace;
use App\Services\PlaceService;
use App\Services\WishlistService;

beforeEach(function () {
    $this->joiner = wishJoiner();
    $this->wishlist = app(WishlistService::class);
});

/** @return list<int> the matching dates the joiner has not been told about, lowest id first */
function untoldIds(User $user): array
{
    $wishlist = app(WishlistService::class);

    return $wishlist->untold($user, $wishlist->matches($user))->pluck('id')->sort()->values()->all();
}

it('records what is already listed as told when saving, and only that', function () {
    $listed = wishTrip();
    $this->wishlist->save($this->joiner, $listed->place_id);
    $later = wishTrip(trip: ['place_id' => $listed->place_id]);

    expect(untoldIds($this->joiner))->toBe([$later->id]);
});

it('does not swallow a waiting date when the joiner then follows someone', function () {
    $listed = wishTrip();
    $this->wishlist->save($this->joiner, $listed->place_id);
    $waiting = wishTrip(trip: ['place_id' => $listed->place_id]);
    $theirs = wishTrip('cebu');

    $this->joiner->follow($theirs->host);

    expect(untoldIds($this->joiner))->toBe([$waiting->id]);
});

it('records existing follows when this ships', function () {
    $listed = wishTrip();
    $this->joiner->following()->attach($listed->host_id);
    expect(untoldIds($this->joiner))->toBe([$listed->id]);

    $this->wishlist->baselineFollows();
    $later = wishTrip(trip: ['host_id' => $listed->host_id]);

    expect(untoldIds($this->joiner))->toBe([$later->id]);
});

it('counts a full date that gets a seat as new', function () {
    $trip = wishTrip(departure: ['capacity' => 1]);
    $booking = journeyBooking(['status' => 'confirmed'], $trip->departure);
    $this->wishlist->save($this->joiner, $trip->place_id);
    $booking->update(['status' => 'cancelled']);

    expect(untoldIds($this->joiner))->toBe([$trip->id]);
});

it('keeps one save however often it is tapped', function () {
    $this->wishlist->save($this->joiner, province: 'benguet');
    $this->wishlist->save($this->joiner, province: 'benguet');

    expect(WishlistPlace::count())->toBe(1)
        ->and($this->wishlist->saved($this->joiner, province: 'benguet'))->toBeTrue();

    $this->wishlist->remove($this->joiner, province: 'benguet');
    expect(WishlistPlace::count())->toBe(0);
});

it('saves nothing for a host, for a province that is not one, or for nothing at all', function () {
    $this->wishlist->save(User::factory()->host()->create(), province: 'benguet');
    $this->wishlist->save($this->joiner, province: 'narnia');
    $this->wishlist->save($this->joiner);

    expect(WishlistPlace::count())->toBe(0);
});

it('moves a save when staff merge its place into another', function () {
    $from = Place::factory()->inProvince('benguet')->create(['added_at' => now()]);
    $into = Place::factory()->inProvince('benguet')->create();
    $other = wishJoiner();
    $this->wishlist->save($this->joiner, $from->id);
    $this->wishlist->save($this->joiner, $into->id);
    $this->wishlist->save($other, $from->id);

    app(PlaceService::class)->merge($from, $into);

    expect(WishlistPlace::where('user_id', $this->joiner->id)->pluck('place_id')->all())->toBe([$into->id])
        ->and(WishlistPlace::where('user_id', $other->id)->pluck('place_id')->all())->toBe([$into->id]);
});
