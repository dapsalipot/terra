<?php

use App\Mail\BookingMail;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\TripMeetup;
use App\Models\User;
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

/** reminderBooking() on a departure that has been completed, which is what the after-trip email waits for. */
function finishedBooking(array $booking = [], array $departure = []): Reservation
{
    return reminderBooking($booking, $departure + ['status' => 'completed']);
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

it('says nothing about a trip the platform took down', function () {
    Mail::fake();
    $this->travelTo('2026-12-19 09:00:00');
    // The email would tell a joiner to settle the balance with a host the platform has just pulled the trip from.
    $booking = reminderBooking();
    $booking->departure->trip->update(['status' => 'archived']);
    $service = app(TripReminderService::class);

    expect($service->sendPreTrip())->toBe(0)
        ->and($booking->fresh()->pre_trip_sent_at)->toBeNull();
    Mail::assertNothingSent();

    // Put back, it goes: nothing was stamped, so the booking is still waiting for it.
    $booking->departure->trip->update(['status' => 'published']);

    expect($service->sendPreTrip())->toBe(1);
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

/*
 * The morning after the trip's last day, at 10:00 Manila time, once the departure is completed: that is what
 * opens the review box and the share picture, and the email is about both.
 */

it('emails each confirmed booker the morning after the last day, once', function () {
    Mail::fake();
    $this->travelTo('2026-12-22 02:00:00');   // 10:00 on the 22nd in Manila; the trip ended the 21st
    $booking = finishedBooking();
    $service = app(TripReminderService::class);

    expect($service->sendAfterTrip())->toBe(1)
        ->and($booking->fresh()->after_trip_sent_at)->not->toBeNull()
        ->and($service->sendAfterTrip())->toBe(0);

    Mail::assertSent(BookingMail::class, 1);
    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('Thanks for joining Ridgeline Treks on Pulag Sunrise Trek.');

        return $m->kind === 'after_trip' && $m->hasTo('maria@example.com')
            && $m->hasSubject('How was Pulag Sunrise Trek?');
    });
});

it('uses the start date when there is no end date', function () {
    Mail::fake();
    $this->travelTo('2026-12-22 02:00:00');
    finishedBooking([], ['starts_at' => '2026-12-21', 'ends_at' => null]);

    expect(app(TripReminderService::class)->sendAfterTrip())->toBe(1);
});

it('counts yesterday in Manila, not in UTC', function () {
    Mail::fake();
    $this->travelTo('2026-12-21 17:00:00');   // 01:00 on the 22nd in Manila: a trip that ended the 21st ended yesterday there, not in UTC
    finishedBooking(['contact_email' => 'ended-21st@example.com'], ['starts_at' => '2026-12-20', 'ends_at' => '2026-12-21']);
    finishedBooking(['contact_email' => 'ends-today@example.com'], ['starts_at' => '2026-12-22', 'ends_at' => '2026-12-22']);   // the 22nd in Manila: today

    expect(app(TripReminderService::class)->sendAfterTrip())->toBe(1);

    Mail::assertSent(BookingMail::class, fn ($m) => $m->hasTo('ended-21st@example.com'));
});

it('is not sent on the last day itself, nor for a request, a cancelled booking or a cancelled departure', function () {
    Mail::fake();
    $this->travelTo('2026-12-22 02:00:00');
    finishedBooking([], ['starts_at' => '2026-12-22', 'ends_at' => '2026-12-22']);   // the last day is today
    finishedBooking(['status' => 'pending']);
    finishedBooking(['status' => 'cancelled']);
    finishedBooking(['after_trip_sent_at' => now()]);
    finishedBooking([], ['status' => 'cancelled']);

    expect(app(TripReminderService::class)->sendAfterTrip())->toBe(0);

    Mail::assertNothingSent();
});

it('says nothing about a trip the platform took down, whose page and review box are gone', function () {
    Mail::fake();
    $this->travelTo('2026-12-22 02:00:00');
    $booking = finishedBooking(['joiner_id' => User::factory()->create(['role' => 'joiner'])->id]);
    $booking->departure->trip->update(['status' => 'archived']);

    expect(app(TripReminderService::class)->sendAfterTrip())->toBe(0)
        ->and($booking->fresh()->after_trip_sent_at)->toBeNull();

    Mail::assertNothingSent();
});

/*
 * A day trip has no end date, and the daily completion leaves it open until its start date is more than a day old.
 * Run in the first second of the day that comparison is still equal, and the trip stays open a day longer. The
 * email sends "Rate this trip" to a page whose review box needs a completed departure, so it waits for one.
 */
it('waits for the departure to be completed, then goes once', function () {
    Mail::fake();
    $this->travelTo('2026-12-21 02:00:00');   // 10:00 on the 21st in Manila; the day trip was the 20th
    $booking = reminderBooking([], ['starts_at' => '2026-12-20', 'ends_at' => null]);   // still open
    $service = app(TripReminderService::class);

    expect($service->sendAfterTrip())->toBe(0)
        ->and($booking->fresh()->after_trip_sent_at)->toBeNull();
    Mail::assertNothingSent();

    $booking->departure->update(['status' => 'completed']);   // what the next day's completion does
    $this->travelTo('2026-12-22 02:00:00');

    expect($service->sendAfterTrip())->toBe(1)
        ->and($service->sendAfterTrip())->toBe(0);
    Mail::assertSent(BookingMail::class, 1);
});

it('catches up a completion that ran late, for three days after the last day and no longer', function () {
    Mail::fake();
    $this->travelTo('2026-12-25 02:00:00');   // 10:00 on the 25th in Manila
    finishedBooking(['contact_email' => 'ended-24th@example.com'], ['starts_at' => '2026-12-23', 'ends_at' => '2026-12-24']);
    finishedBooking(['contact_email' => 'ended-22nd@example.com'], ['starts_at' => '2026-12-21', 'ends_at' => '2026-12-22']);
    finishedBooking(['contact_email' => 'ended-21st@example.com'], ['starts_at' => '2026-12-20', 'ends_at' => '2026-12-21']);

    expect(app(TripReminderService::class)->sendAfterTrip())->toBe(2);

    Mail::assertSent(BookingMail::class, fn ($m) => $m->hasTo('ended-24th@example.com'));
    Mail::assertSent(BookingMail::class, fn ($m) => $m->hasTo('ended-22nd@example.com'));
    Mail::assertNotSent(BookingMail::class, fn ($m) => $m->hasTo('ended-21st@example.com'));
});

it('gives an account holder the review button and a guest the booking button', function (bool $hasAccount) {
    Mail::fake();
    $this->travelTo('2026-12-22 02:00:00');
    $booking = finishedBooking($hasAccount ? ['joiner_id' => User::factory()->create(['role' => 'joiner'])->id] : []);

    app(TripReminderService::class)->sendAfterTrip();

    Mail::assertSent(BookingMail::class, function ($m) use ($booking, $hasAccount) {
        $m->assertSeeInHtml('Want a picture of the trip to post? Open your booking and tap Share this trip.');

        if ($hasAccount) {
            $m->assertSeeInHtml('How was it? A short review helps the next joiner know what to expect.');
            $m->assertSeeInHtml('>Rate this trip</a>', false);
            $m->assertSeeInHtml(route('trips.show', $booking->departure->trip));
            $m->assertDontSeeInHtml('>Open your booking</a>', false);
        } else {
            $m->assertDontSeeInHtml('How was it?');
            $m->assertDontSeeInHtml('Rate this trip');
            $m->assertSeeInHtml('>Open your booking</a>', false);
            $m->assertSeeInHtml(route('reservations.show', ['token' => $booking->public_token]));
        }

        return true;
    });
})->with([
    'an account holder' => true,
    'a guest' => false,
]);

it('runs at 10:00 Manila time', function () {
    $this->artisan('reservations:after-trip')->expectsOutput('0 booking(s) told.')->assertSuccessful();

    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'reservations:after-trip'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 10 * * *')
        ->and($event->timezone)->toBe('Asia/Manila');
});
