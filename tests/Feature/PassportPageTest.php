<?php

use App\Livewire\Joiner\Passport;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Livewire\Livewire;

/** A confirmed booking of `$user`'s on a trip to `$place` that left a week ago. */
function passportBooking(User $user, string $place = 'Mount Pulag', string $title = 'Pulag Sunrise Climb'): Reservation
{
    $trip = Trip::factory()->create(['title' => $title, 'place_id' => Place::factory()->inProvince('benguet')->create(['name' => $place])]);
    $departure = TripDeparture::factory()->create(['trip_id' => $trip->id, 'starts_at' => now()->subDays(7)]);

    return Reservation::factory()->confirmed()->create(['trip_departure_id' => $departure->id, 'joiner_id' => $user->id]);
}

/** How many stamps on the page can be tapped. */
function stampButtons(string $html): int
{
    return preg_match_all('/dusk="passport-stamp-\d+"/', $html);
}

beforeEach(function () {
    $this->joiner = User::factory()->create(['role' => 'joiner']);
});

it('asks a guest to sign in and sends a host to their console', function () {
    $this->get(route('my.passport'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create(['role' => 'host']))->get(route('my.passport'))->assertRedirect(route('host.dashboard'));
});

it('shows a stamp for each place and how many there are', function () {
    passportBooking($this->joiner);

    Livewire::actingAs($this->joiner)->test(Passport::class)->assertSee('1 stamp')->assertDontSee('1 stamps')->assertSee('Mount Pulag');

    passportBooking($this->joiner, 'Mount Apo', 'Apo Traverse');

    $page = Livewire::actingAs($this->joiner)->test(Passport::class)->assertSee('2 stamps')->assertSee('Mount Apo');

    expect(stampButtons($page->html()))->toBe(2);
});

it('invites a joiner with no stamps to explore', function () {
    $page = Livewire::actingAs($this->joiner)->test(Passport::class)
        ->assertSee('Your first stamp comes after your first trip')
        ->assertSeeHtml('dusk="passport-explore"')
        ->assertSeeHtml('href="'.route('trips.index').'"');

    expect(stampButtons($page->html()))->toBe(0);
});

it('opens a stamp to its bookings', function () {
    $booking = passportBooking($this->joiner);
    $date = $booking->departure->starts_at->setTimezone('Asia/Manila')->format('j M Y');

    Livewire::actingAs($this->joiner)->test(Passport::class)
        ->assertDontSee('Pulag Sunrise Climb')
        ->call('select', $booking->departure->trip->place_id)
        ->assertSee('Pulag Sunrise Climb')
        ->assertSee($date)
        ->assertSee('Benguet')
        ->assertSeeHtml('href="'.route('reservations.show', $booking->public_token).'"')
        ->call('select', null)
        ->assertDontSee('Pulag Sunrise Climb');
});

it('keeps the panel shut for a place the joiner has no stamp for', function () {
    passportBooking($this->joiner);
    $theirs = passportBooking(User::factory()->create(['role' => 'joiner']), 'Mount Apo', 'Apo Traverse');

    Livewire::actingAs($this->joiner)->test(Passport::class)
        ->call('select', 999999)
        ->assertSet('selected', null)
        ->call('select', $theirs->departure->trip->place_id)
        ->assertSet('selected', null)
        ->assertDontSee('Apo Traverse');
});

it('pads the row with empty rings that cannot be tapped', function () {
    passportBooking($this->joiner);

    $html = Livewire::actingAs($this->joiner)->test(Passport::class)->html();

    expect(stampButtons($html))->toBe(1)
        ->and(substr_count($html, 'data-empty-stamp'))->toBe(7);
});

it('inks a scanned stamp in terracotta and leaves the others pine', function () {
    $scanned = passportBooking($this->joiner);
    ReservationParticipant::factory()->create(['reservation_id' => $scanned->id, 'checked_in_at' => now()]);
    passportBooking($this->joiner, 'Mount Apo', 'Apo Traverse');

    $html = Livewire::actingAs($this->joiner)->test(Passport::class)->html();

    expect(substr_count($html, 'data-stamp="inked"'))->toBe(1)
        ->and(substr_count($html, 'data-stamp="plain"'))->toBe(1)
        ->and($html)->toMatch('/data-stamp="inked"[^>]*text-terra/')
        ->and($html)->toMatch('/data-stamp="plain"[^>]*text-pine/');
});

it('is linked from the dashboard with the number of stamps', function () {
    passportBooking($this->joiner);

    $this->actingAs($this->joiner)->get(route('my.trips'))
        ->assertSeeHtml('href="'.route('my.passport').'"')
        ->assertSee('Your passport')
        ->assertSee('>1 stamp</span>', false);

    passportBooking($this->joiner, 'Mount Apo', 'Apo Traverse');

    $this->actingAs($this->joiner)->get(route('my.trips'))->assertSee('>2 stamps</span>', false);
});

it('is linked to and from the map', function () {
    $this->actingAs($this->joiner)->get(route('my.map'))->assertSeeHtml('dusk="map-passport"');
    $this->actingAs($this->joiner)->get(route('my.passport'))->assertSeeHtml('dusk="passport-map"');
});

it('is in the phone actions for a joiner only', function () {
    $link = 'href="'.route('my.passport').'"';

    $this->get(route('trips.index'))->assertDontSee($link, false);
    $this->actingAs(User::factory()->create(['role' => 'host']))->get(route('trips.index'))->assertDontSee($link, false);
    $this->actingAs($this->joiner)->get(route('trips.index'))->assertSee($link, false)->assertSee('Your passport');
});

it('lights the Home tab on the phone bar, as the map does', function () {
    $lit = '/dusk="tab-home"[^>]*aria-current|aria-current="page"[^>]*dusk="tab-home"/';

    expect($this->actingAs($this->joiner)->get(route('my.map'))->getContent())->toMatch($lit)
        ->and($this->actingAs($this->joiner)->get(route('my.passport'))->getContent())->toMatch($lit);
});
