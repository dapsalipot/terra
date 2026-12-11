<?php

use App\Livewire\Reservations\Show;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripMeetup;
use App\Models\User;
use Livewire\Livewire;

/** A confirmed booking on a trip with two pickups and two drop-offs; it chose the first of each. Returns [booking, [pickups], [dropoffs]]. */
function changeableBooking(array $booking = [], ?DateTimeInterface $startsAt = null): array
{
    $trip = Trip::factory()->published()->create();
    $departure = TripDeparture::factory()->create(['trip_id' => $trip->id, 'capacity' => 10, 'starts_at' => $startsAt ?? now()->addWeek()]);
    $make = fn (string $kind, int $i) => TripMeetup::create(['trip_id' => $trip->id, 'kind' => $kind, 'position' => $i, 'label' => ucfirst($kind)." {$i}", 'time' => '0'.(5 + $i).':00']);
    $pickups = [$make('pickup', 0), $make('pickup', 1)];
    $dropoffs = [$make('dropoff', 0), $make('dropoff', 1)];

    $reservation = Reservation::factory()->create(array_merge([
        'trip_departure_id' => $departure->id, 'joiner_id' => null, 'status' => 'confirmed', 'confirmed_at' => now(),
        'pickup_id' => $pickups[0]->id, 'dropoff_id' => $dropoffs[0]->id,
    ], $booking));

    return [$reservation, $pickups, $dropoffs];
}

it('lets the joiner change their pickup and drop-off, and the page then shows the new ones', function () {
    $joiner = User::factory()->create();
    [$booking, $pickups, $dropoffs] = changeableBooking(['joiner_id' => $joiner->id]);

    Livewire::actingAs($joiner)->test(Show::class, ['token' => $booking->public_token])
        ->assertSee('Change where I join')
        ->call('changePoints')
        ->assertSet('changingPoints', true)
        ->assertSet('pickupId', (string) $pickups[0]->id)                      // starts on what they chose
        ->set('pickupId', (string) $pickups[1]->id)->set('dropoffId', (string) $dropoffs[1]->id)
        ->call('savePoints')
        ->assertHasNoErrors()->assertSet('changingPoints', false)
        ->assertSee('Pickup 1')->assertSee('Dropoff 1')->assertDontSee('Pickup 0')->assertDontSee('Dropoff 0');

    expect($booking->fresh())->pickup_id->toBe($pickups[1]->id)->dropoff_id->toBe($dropoffs[1]->id);
});

it('lets a guest booking change its points, but not another signed-in user', function () {
    [$booking, $pickups] = changeableBooking();   // joiner_id null: the link is the key, as for every other edit here

    Livewire::test(Show::class, ['token' => $booking->public_token])
        ->call('changePoints')->set('pickupId', (string) $pickups[1]->id)->call('savePoints')->assertHasNoErrors();

    [$mine, $minePickups] = changeableBooking(['joiner_id' => User::factory()->create()->id]);

    Livewire::actingAs(User::factory()->create())->test(Show::class, ['token' => $mine->public_token])
        ->call('changePoints')->assertForbidden();
    expect($mine->fresh()->pickup_id)->toBe($minePickups[0]->id);
});

it('refuses a point of another trip, and a drop-off named as the pickup', function () {
    [$booking, $pickups, $dropoffs] = changeableBooking();
    [, $otherPickups] = changeableBooking();

    $page = Livewire::test(Show::class, ['token' => $booking->public_token])->call('changePoints');

    $page->set('pickupId', (string) $otherPickups[0]->id)->call('savePoints')->assertHasErrors(['pickupId']);
    $page->set('pickupId', (string) $dropoffs[0]->id)->call('savePoints')->assertHasErrors(['pickupId']);
    $page->set('pickupId', '')->call('savePoints')->assertHasErrors(['pickupId' => 'required']);

    expect($booking->fresh()->pickup_id)->toBe($pickups[0]->id);
});

it('does not offer a change once the trip has started or the booking is no longer holding a seat', function () {
    [$started] = changeableBooking([], now()->subHour());
    [$cancelled] = changeableBooking(['status' => 'cancelled']);

    foreach ([$started, $cancelled] as $booking) {
        Livewire::test(Show::class, ['token' => $booking->public_token])->assertDontSee('Change where I join')
            ->call('changePoints')->assertSet('changingPoints', false);
    }
});

it('offers a change only when the host listed two or more points of a kind', function () {
    [$booking, $pickups, $dropoffs] = changeableBooking();
    $dropoffs[1]->delete();   // one drop-off left: nothing to choose there
    $pickups[1]->delete();   // and one pickup

    Livewire::test(Show::class, ['token' => $booking->public_token])->assertDontSee('Change where I join');
});

it('asks only about the kind with a choice, leaving the lone one as it was', function () {
    [$booking, $pickups, $dropoffs] = changeableBooking();
    $pickups[1]->delete();   // one pickup left; two drop-offs

    Livewire::test(Show::class, ['token' => $booking->public_token])
        ->assertSee('Change where I join')->call('changePoints')
        ->set('dropoffId', (string) $dropoffs[1]->id)->call('savePoints')->assertHasNoErrors();

    expect($booking->fresh())->dropoff_id->toBe($dropoffs[1]->id);
});
