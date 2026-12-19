<?php

use App\Models\Place;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\PassportStamps;
use Illuminate\Support\Carbon;

/**
 * A booking that earns a stamp unless an argument says otherwise: confirmed, `$user`'s, on a departure that left a week ago,
 * for a trip whose own place is in Benguet. Pass `place_id` in `$place` to book a second trip to a place that exists.
 */
function stampBooking(User $user, array $place = [], array $departure = [], array $booking = [], array $trip = []): Reservation
{
    $placeId = $place['place_id'] ?? Place::factory()->inProvince('benguet')->create($place)->id;
    $trip = Trip::factory()->create($trip + ['place_id' => $placeId]);
    $departure = TripDeparture::factory()->create($departure + ['trip_id' => $trip->id, 'starts_at' => now()->subDays(7)]);

    return Reservation::factory()->confirmed()->create($booking + ['trip_departure_id' => $departure->id, 'joiner_id' => $user->id]);
}

beforeEach(function () {
    $this->joiner = User::factory()->create(['role' => 'joiner']);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('stamps the place of a confirmed booking on a departure that has started', function () {
    $booking = stampBooking($this->joiner, ['name' => 'Mount Pulag']);

    $stamp = PassportStamps::for($this->joiner)->sole();

    expect($stamp['name'])->toBe('Mount Pulag')
        ->and($stamp['province'])->toBe('Benguet')
        ->and($stamp['trips'])->toBe(1)
        ->and($stamp['place_id'])->toBe($booking->departure->trip->place_id);
});

it('gives no stamp for a booking that does not count', function (array $departure, array $booking) {
    stampBooking($this->joiner, departure: $departure, booking: $booking);

    expect(PassportStamps::for($this->joiner))->toBeEmpty();
})->with([
    'not confirmed' => [[], ['status' => 'pending']],
    'cancelled departure' => [['status' => 'cancelled'], []],
    'not started yet' => fn () => [['starts_at' => now()->addDay()], []],
]);

it('gives no stamp for another joiner\'s booking or a guest\'s', function () {
    stampBooking(User::factory()->create(['role' => 'joiner']));
    stampBooking($this->joiner, booking: ['joiner_id' => null]);

    expect(PassportStamps::for($this->joiner))->toBeEmpty();
});

it('keeps one stamp for a place visited twice, with both dates and the latest first', function () {
    Carbon::setTestNow('2026-12-20 04:00:00');
    $first = stampBooking($this->joiner, departure: ['starts_at' => '2026-03-07 21:00:00']);
    stampBooking($this->joiner, ['place_id' => $first->departure->trip->place_id], ['starts_at' => '2026-10-10 21:00:00']);

    $stamp = PassportStamps::for($this->joiner)->sole();

    expect($stamp['trips'])->toBe(2)
        ->and($stamp['first']->format('Y-m-d'))->toBe('2026-03-08')
        ->and($stamp['last']->format('Y-m-d'))->toBe('2026-10-11')
        ->and($stamp['when'])->toBe('OCT 2026')
        ->and(array_column($stamp['bookings'], 'date'))->toBe(['11 Oct 2026', '8 Mar 2026']);
});

it('lists the place visited last first', function () {
    stampBooking($this->joiner, ['name' => 'Older Peak'], ['starts_at' => now()->subMonths(3)]);
    stampBooking($this->joiner, ['name' => 'Newer Peak'], ['starts_at' => now()->subDays(2)]);

    expect(PassportStamps::for($this->joiner)->pluck('name')->all())->toBe(['Newer Peak', 'Older Peak']);
});

it('keeps the stamp when the host takes the trip down', function () {
    stampBooking($this->joiner, trip: ['status' => 'draft']);

    expect(PassportStamps::for($this->joiner))->toHaveCount(1);
});

it('inks the stamp only when someone on a booking there was scanned in', function () {
    $booking = stampBooking($this->joiner);

    expect(PassportStamps::for($this->joiner)->sole()['inked'])->toBeFalse();

    ReservationParticipant::factory()->create(['reservation_id' => $booking->id, 'checked_in_at' => now()]);

    expect(PassportStamps::for($this->joiner)->sole()['inked'])->toBeTrue();
});

it('gives no stamp for a place with no name', function () {
    stampBooking($this->joiner, ['name' => '']);

    expect(PassportStamps::for($this->joiner))->toBeEmpty();
});

it('dates a stamp by the day in Manila', function () {
    Carbon::setTestNow('2026-12-20 04:00:00');
    stampBooking($this->joiner, departure: ['starts_at' => '2026-11-30 17:00:00']);

    expect(PassportStamps::for($this->joiner)->sole()['when'])->toBe('DEC 2026');
});

it('tilts a place the same way every time', function () {
    $booking = stampBooking($this->joiner);
    $placeId = $booking->departure->trip->place_id;

    expect(PassportStamps::for($this->joiner)->sole()['tilt'])->toBe($placeId % 17 - 8)
        ->and(PassportStamps::for($this->joiner)->sole()['tilt'])->toBe($placeId % 17 - 8);
});

it('gives a booking its own stamp, and none when the booking does not count', function () {
    Carbon::setTestNow('2026-12-20 04:00:00');
    $counted = stampBooking($this->joiner, ['name' => 'Mount Pulag'], ['starts_at' => '2026-10-10 21:00:00']);

    // The picture leans its stamp as the passport page does.
    expect(PassportStamps::forBooking($counted))->toBe(['name' => 'Mount Pulag', 'when' => 'OCT 2026', 'inked' => false, 'tilt' => PassportStamps::for($this->joiner)->firstWhere('name', 'Mount Pulag')['tilt']]);

    ReservationParticipant::factory()->create(['reservation_id' => $counted->id, 'checked_in_at' => now()]);

    expect(PassportStamps::forBooking($counted->fresh())['inked'])->toBeTrue()
        ->and(PassportStamps::forBooking(stampBooking($this->joiner, booking: ['joiner_id' => null])))->toBeNull()
        ->and(PassportStamps::forBooking(stampBooking($this->joiner, booking: ['status' => 'pending'])))->toBeNull()
        ->and(PassportStamps::forBooking(stampBooking($this->joiner, departure: ['starts_at' => now()->addDay()])))->toBeNull()
        ->and(PassportStamps::forBooking(stampBooking($this->joiner, ['name' => ''])))->toBeNull();
});
