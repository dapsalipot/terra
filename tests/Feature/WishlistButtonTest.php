<?php

use App\Livewire\Joiner\Map;
use App\Livewire\SaveWish;
use App\Livewire\Trips\Index;
use App\Models\Place;
use App\Models\User;
use App\Models\WishlistPlace;
use App\Services\WishlistService;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

beforeEach(fn () => $this->joiner = wishJoiner());

it('saves and removes with one tap', function () {
    $trip = wishTrip();

    Livewire::actingAs($this->joiner)->test(SaveWish::class, ['placeId' => $trip->place_id])
        ->assertSee('Tell me about new dates')
        ->call('toggle', true)->assertSee('On your wishlist')
        ->call('toggle', false)->assertSee('Tell me about new dates');

    expect(WishlistPlace::count())->toBe(0);
});

it('sends a guest to sign up and makes the save when they sign in', function () {
    $trip = wishTrip();

    Livewire::test(SaveWish::class, ['placeId' => $trip->place_id, 'returnTo' => route('trips.show', $trip)])
        ->call('toggle', true)->assertRedirect(route('register'));
    expect(session('url.intended'))->toBe(route('trips.show', $trip));

    Auth::login($this->joiner);

    expect(WishlistPlace::where('user_id', $this->joiner->id)->value('place_id'))->toBe($trip->place_id)
        ->and(session()->has('wishlist.pending'))->toBeFalse();
});

it('drops a held save when the guest turns out to be a host', function () {
    session()->put('wishlist.pending', ['place_id' => wishTrip()->place_id, 'province' => null]);

    Auth::login(User::factory()->host()->create());

    expect(WishlistPlace::count())->toBe(0)->and(session()->has('wishlist.pending'))->toBeFalse();
});

it('signs in all the same when the held place is gone', function () {
    session()->put('wishlist.pending', ['place_id' => 999999, 'province' => null]);

    Auth::login($this->joiner);

    expect(Auth::id())->toBe($this->joiner->id)->and(WishlistPlace::count())->toBe(0);
});

it('offers the button on the trip page to a guest or joiner, not to the host', function () {
    $trip = wishTrip();

    $this->get(route('trips.show', $trip))->assertSeeLivewire(SaveWish::class);
    $this->actingAs($this->joiner)->get(route('trips.show', $trip))->assertSeeLivewire(SaveWish::class);
    $this->actingAs($trip->host)->get(route('trips.show', $trip))->assertDontSeeLivewire(SaveWish::class);
});

it('offers it in every province panel', function () {
    Livewire::actingAs($this->joiner)->test(Map::class)->call('select', 'benguet')
        ->assertSeeHtml('dusk="save-wish"')->assertSee('Tell me about trips here');
});

it('offers the province, or the first place the words match, when Explore finds nothing', function () {
    Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);

    Livewire::test(Index::class, ['province' => 'benguet'])->assertSee('Tell me about trips here');
    Livewire::test(Index::class)->set('search', 'pulag')->assertSee('Tell me about Mount Pulag');
    Livewire::test(Index::class)->set('search', 'zzzz')->assertDontSee('Tell me about');
});

it('keeps a save when a button still showing unsaved is tapped', function () {
    $trip = wishTrip();
    $stale = Livewire::actingAs($this->joiner)->test(SaveWish::class, ['placeId' => $trip->place_id]);
    app(WishlistService::class)->save($this->joiner, $trip->place_id);

    // Drawn before the save was made elsewhere, so what it asks for is still "save".
    $stale->call('toggle', true)->assertSee('On your wishlist');

    expect(WishlistPlace::count())->toBe(1);
});
