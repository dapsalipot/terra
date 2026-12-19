<?php

use App\Livewire\Joiner\Dashboard;
use App\Livewire\Joiner\Wishlist;
use App\Models\Place;
use App\Models\User;
use App\Models\WishlistPlace;
use App\Services\WishlistService;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(fn () => $this->joiner = wishJoiner());

/** A save made with nothing recorded as told, as if it was there before the trips were listed. */
function wished(User $user, int $placeId): WishlistPlace
{
    return WishlistPlace::create(['user_id' => $user->id, 'place_id' => $placeId]);
}

it('lists soonest first, one row for dates published together', function () {
    $group = (string) Str::uuid();
    $later = wishTrip(trip: ['title' => 'Later Climb'], departure: ['starts_at' => now()->addMonths(3)]);
    foreach ([1, 2] as $weeks) {
        wishTrip(trip: ['title' => 'Soon Climb', 'trip_group_id' => $group, 'place_id' => $later->place_id], departure: ['starts_at' => now()->addWeeks($weeks)]);
    }
    wished($this->joiner, $later->place_id);

    Livewire::actingAs($this->joiner)->test(Wishlist::class)->assertSeeInOrder(['Soon Climb', '2 dates', 'Later Climb']);
});

it('counts only the dates that have a seat', function () {
    $group = (string) Str::uuid();
    $open = wishTrip(trip: ['trip_group_id' => $group]);
    $full = wishTrip(trip: ['trip_group_id' => $group, 'place_id' => $open->place_id], departure: ['capacity' => 1]);
    journeyBooking(['status' => 'confirmed'], $full->departure);
    wished($this->joiner, $open->place_id);

    Livewire::actingAs($this->joiner)->test(Wishlist::class)->assertDontSee('2 dates')->assertSee($open->title);
});

it('marks a date New for the whole visit and not on the next, and it is never emailed', function () {
    wished($this->joiner, wishTrip()->place_id);

    Livewire::actingAs($this->joiner)->test(Wishlist::class)
        ->assertSeeHtml('dusk="wish-new"')->call('$refresh')->assertSeeHtml('dusk="wish-new"');
    Livewire::actingAs($this->joiner)->test(Wishlist::class)->assertDontSeeHtml('dusk="wish-new"');

    $wishlist = app(WishlistService::class);
    expect($wishlist->untold($this->joiner, $wishlist->matches($this->joiner)))->toBeEmpty();
});

it('says what to do with nothing saved, and names a place that has no dates', function () {
    Livewire::actingAs($this->joiner)->test(Wishlist::class)->assertSee('Save a place and we will tell you when there are dates you can book.');

    wished($this->joiner, Place::factory()->create(['name' => 'Mount Fuji', 'country' => 'Japan'])->id);

    Livewire::actingAs($this->joiner)->test(Wishlist::class)->assertSee('Mount Fuji')->assertSee('Nothing yet. We will tell you.');
});

it('removes only a save of their own', function () {
    $mine = wished($this->joiner, wishTrip()->place_id);
    $theirs = wished(wishJoiner(), wishTrip()->place_id);

    Livewire::actingAs($this->joiner)->test(Wishlist::class)->call('remove', $theirs->id)->call('remove', $mine->id);

    expect(WishlistPlace::pluck('id')->all())->toBe([$theirs->id]);
});

it('turns the alert emails off and on', function () {
    wished($this->joiner, wishTrip()->place_id);
    $page = Livewire::actingAs($this->joiner)->test(Wishlist::class)->call('toggleEmails', false);
    expect($this->joiner->fresh()->wantsWishlistEmails())->toBeFalse();

    $page->call('toggleEmails', true);
    expect($this->joiner->fresh()->wantsWishlistEmails())->toBeTrue();
});

it('counts what is new on Your trips', function () {
    wished($this->joiner, wishTrip()->place_id);

    Livewire::actingAs($this->joiner)->test(Dashboard::class)->assertSet('wishNew', 1)->assertSee('1 new');
});

it('shows no wishlist to a host', function () {
    Livewire::actingAs(User::factory()->host()->create())->test(Wishlist::class)->assertDontSee('New for you');
});

it('leaves the emails off when a switch still showing on is tapped', function () {
    wished($this->joiner, wishTrip()->place_id);
    $stale = Livewire::actingAs($this->joiner)->test(Wishlist::class);
    // Turned off from the link in an email while this page stayed open.
    $this->joiner->forceFill(['wishlist_emails' => false])->save();

    $stale->call('toggleEmails', false);

    expect($this->joiner->fresh()->wantsWishlistEmails())->toBeFalse();
});
