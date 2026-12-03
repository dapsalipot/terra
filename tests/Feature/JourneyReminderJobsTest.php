<?php

use App\Mail\BookingMail;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\TripMeetup;
use App\Services\TripReminderService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;

/*
 * The two emails that are sent because of the date, not because somebody did something: the evening
 * before a trip, and the morning after it. The app clock is UTC; the day they count is Manila's.
 */

/** A confirmed booking on a departure that starts 20 Dec 2026 and ends the 21st, unless told otherwise. */
function reminderBooking(array $booking = [], array $departure = []): Reservation
{
    return journeyBooking($booking + ['status' => 'confirmed'], journeyDeparture($departure + ['starts_at' => '2026-12-20', 'ends_at' => '2026-12-21']));
}

it('emails each confirmed booker the evening before, once', function () {
    Mail::fake();
    $this->travelTo('2026-12-19 09:00:00');   // 17:00 in Manila
    $booking = reminderBooking();
    $service = app(TripReminderService::class);

    expect($service->sendPreTrip())->toBe(1)
        ->and($booking->fresh()->pre_trip_sent_at)->not->toBeNull()
        ->and($service->sendPreTrip())->toBe(0);

    Mail::assertSent(BookingMail::class, 1);
    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('Pulag Sunrise Trek is tomorrow.');
        $m->assertSeeInHtml('Sun, 20 Dec 2026 · with Ridgeline Treks');

        return $m->kind === 'pre_trip' && $m->hasTo('maria@example.com')
            && $m->hasSubject('Tomorrow: Pulag Sunrise Trek');
    });
});

it('counts tomorrow in Manila, not in UTC', function () {
    Mail::fake();
    $this->travelTo('2026-12-19 18:00:00');   // already 02:00 on the 20th in Manila
    reminderBooking(['contact_email' => 'today@example.com'], ['starts_at' => '2026-12-20']);
    reminderBooking(['contact_email' => 'tomorrow@example.com'], ['starts_at' => '2026-12-21']);

    expect(app(TripReminderService::class)->sendPreTrip())->toBe(1);

    Mail::assertSent(BookingMail::class, fn ($m) => $m->hasTo('tomorrow@example.com'));
    Mail::assertNotSent(BookingMail::class, fn ($m) => $m->hasTo('today@example.com'));
});

it('skips what is not a confirmed seat on a running departure', function () {
    Mail::fake();
    $this->travelTo('2026-12-19 09:00:00');
    reminderBooking(['status' => 'pending']);
    reminderBooking(['status' => 'cancelled']);
    reminderBooking(['pre_trip_sent_at' => now()]);
    reminderBooking([], ['status' => 'cancelled']);
    reminderBooking([], ['starts_at' => '2026-12-21']);

    expect(app(TripReminderService::class)->sendPreTrip())->toBe(0);

    Mail::assertNothingSent();
});

it('names the pickups in the host\'s order, the packing list and the balance', function () {
    Mail::fake();
    $this->travelTo('2026-12-19 09:00:00');
    $booking = reminderBooking();
    $trip = $booking->departure->trip;
    $trip->update(['packing_items' => ['trail_shoes', 'warm_layer', 'jacket', 'water']]);
    TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 1, 'label' => 'Victory Liner, Cubao']);
    TripMeetup::create([
        'trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 0, 'time' => '04:30', 'label' => 'Burnham Park, Baguio City',
        'address' => 'Session Road', 'note' => 'By the Rizal monument',
    ]);

    app(TripReminderService::class)->sendPreTrip();

    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('Meet at 04:30');
        $m->assertSeeInHtml('Burnham Park, Baguio City');
        $m->assertSeeInHtml('Session Road');
        $m->assertSeeInHtml('By the Rizal monument');
        $m->assertSeeInHtml('Victory Liner, Cubao');
        $m->assertSeeInHtml('Bring: Trail shoes, Rain jacket, Warm layer, Water');
        $m->assertSeeInHtml('PHP 1,500 is still to pay.');
        $m->assertSeeInHtml('Settle it with Ridgeline Treks before you go.');

        $html = $m->render();
        expect(strpos($html, 'Burnham Park'))->toBeLessThan(strpos($html, 'Victory Liner'))
            ->and(substr_count($html, 'Meet at'))->toBe(1);   // the one with no time starts with its label

        return true;
    });
});

it('still goes for a trip with no pickup and no packing list, and with nothing left to pay', function () {
    Mail::fake();
    $this->travelTo('2026-12-19 09:00:00');
    $booking = reminderBooking(['fully_paid_at' => now()]);

    app(TripReminderService::class)->sendPreTrip();

    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('Pulag Sunrise Trek is tomorrow.');
        $m->assertDontSeeInHtml('Meet at');
        $m->assertDontSeeInHtml('Bring:');
        $m->assertDontSeeInHtml('still to pay');

        return $m->kind === 'pre_trip';
    });
});

it('links to the pass when there is one, and to the booking when there is not', function (bool $hasPass) {
    Mail::fake();
    $this->travelTo('2026-12-19 09:00:00');
    $booking = reminderBooking();
    ReservationParticipant::factory()->for($booking)->create(['is_booker' => true, 'pass_code' => $hasPass ? 'TRA-ABCDEFGH1234' : null]);

    app(TripReminderService::class)->sendPreTrip();

    Mail::assertSent(BookingMail::class, function ($m) use ($booking, $hasPass) {
        $m->assertSeeInHtml($hasPass ? 'Open your pass' : 'Open your booking');
        $m->assertSeeInHtml($hasPass
            ? route('reservations.pass', ['token' => $booking->public_token])
            : route('reservations.show', ['token' => $booking->public_token]));
        $m->assertDontSeeInHtml('TRA-');

        return true;
    });
})->with([
    'a pass' => true,
    'no pass' => false,
]);

it('tells a walk-in with no email nothing', function () {
    Mail::fake();
    $this->travelTo('2026-12-19 09:00:00');
    Reservation::factory()->manual()->for(journeyDeparture(['starts_at' => '2026-12-20']), 'departure')->create();

    expect(app(TripReminderService::class)->sendPreTrip())->toBe(0);

    Mail::assertNothingSent();
});

it('does not let a failed send stop the job', function () {
    $this->travelTo('2026-12-19 09:00:00');
    $booking = reminderBooking();
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('smtp down'));

    expect(app(TripReminderService::class)->sendPreTrip())->toBe(1)
        ->and($booking->fresh()->pre_trip_sent_at)->not->toBeNull();
});

it('runs at 17:00 Manila time', function () {
    $this->artisan('reservations:pre-trip')->expectsOutput('0 booking(s) told.')->assertSuccessful();

    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'reservations:pre-trip'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 17 * * *')
        ->and($event->timezone)->toBe('Asia/Manila');
});
