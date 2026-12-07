<?php

use App\Exceptions\CannotMoveException;
use App\Exceptions\InvalidTransitionException;
use App\Exceptions\TripFullException;
use App\Mail\BookingMail;
use App\Mail\HostRequestMail;
use App\Mail\SeatOpenedMail;
use App\Models\PaymentSubmission;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Services\BookingNotifier;
use App\Services\ReservationService;
use App\Services\WaitlistService;
use App\Support\PaymentTerms;
use Illuminate\Support\Facades\Mail;

/*
 * An admin moves a whole booking to another date of its trip. The joiner and the host are each told, in an email of its own;
 * the rules of the move itself are further down.
 */

it('writes the joiner the old date, the new date and the reason', function () {
    $booking = journeyBooking(['status' => 'confirmed']);
    $html = (new BookingMail($booking, 'moved', 'Host asked to shift it', 0, 'Sat, 3 Jan 2027'))->render();

    expect($html)->toContain('Sat, 3 Jan 2027')
        ->toContain($booking->departure->starts_at->format('D, j M Y'))
        ->toContain('Host asked to shift it');
});

it('writes the moved email with no reason and no old date, as the preview does', function () {
    $mail = new BookingMail(journeyBooking(), 'moved');
    $html = $mail->render();

    expect($html)->toBeString()->not->toBeEmpty()->not->toContain('It was on')
        ->and($mail->subject)->toContain('moved to a new date');
});

it('writes the host the same news with a way to the roster', function () {
    $booking = journeyBooking(['status' => 'confirmed']);
    $html = (new HostRequestMail($booking, 'moved', 'Sat, 3 Jan 2027', 'Host asked to shift it'))->render();

    expect($html)->toContain('Maria Santos')
        ->toContain('Sat, 3 Jan 2027')
        ->toContain('Host asked to shift it')
        ->toContain(route('host.roster', $booking->departure));
});

it('mails the joiner only where there is an address, and always the host', function () {
    Mail::fake();
    $booking = journeyBooking(['status' => 'confirmed', 'contact_email' => null, 'guest_name' => 'Walk In']);
    $notifier = new BookingNotifier;

    $notifier->send($booking, 'moved', null, 0, 'Sat, 3 Jan 2027');
    Mail::assertNothingSent();

    $notifier->notifyHostOfMove($booking, 'Sat, 3 Jan 2027', null);
    Mail::assertSent(HostRequestMail::class, fn ($mail) => $mail->hasTo('ridgeline@example.com') && $mail->kind === 'moved');
});

/** A trip with two dates, the first holding a confirmed booking of `$party` seats. @return array{0: Reservation, 1: TripDeparture} the booking and the other date */
function moveFixture(int $party = 1, int $capacity = 4): array
{
    $from = journeyDeparture(['capacity' => $capacity, 'starts_at' => now()->addWeek()]);
    $to = TripDeparture::factory()->for($from->trip)->create(['capacity' => $capacity, 'starts_at' => now()->addWeeks(3)]);
    $booking = journeyBooking(['status' => 'confirmed', 'party_size' => $party, 'confirmed_at' => now(), 'expires_at' => null], $from);

    return [$booking, $to];
}

it('moves the whole booking and leaves everything else as it was', function () {
    Mail::fake();
    [$booking, $to] = moveFixture(2);
    ReservationParticipant::factory()->for($booking)->count(2)->create();
    PaymentSubmission::factory()->for($booking)->create(['amount' => 1500, 'confirmed_at' => now()]);
    $token = $booking->public_token;

    $moved = app(ReservationService::class)->moveToDeparture($booking, $to, 'Host asked to shift it');

    expect($moved->trip_departure_id)->toBe($to->id)
        ->and($moved->public_token)->toBe($token)
        ->and($moved->status)->toBe('confirmed')
        ->and($moved->party_size)->toBe(2)
        ->and($moved->participants)->toHaveCount(2)
        ->and($moved->paymentSubmissions)->toHaveCount(1);

    Mail::assertSent(BookingMail::class, fn ($m) => $m->kind === 'moved' && $m->reason === 'Host asked to shift it' && $m->hasTo('maria@example.com'));
    Mail::assertSent(HostRequestMail::class, fn ($m) => $m->kind === 'moved' && $m->hasTo('ridgeline@example.com'));
});

it('takes a deadline counted from the trip to the new date and leaves one counted in hours where it was given', function () {
    Mail::fake();
    [$booking, $to] = moveFixture();
    $from = $booking->departure;
    // the down payment is due on the trip's day; the balance was promised in hours
    $from->trip->update(['downpayment_due_days_before' => 0, 'full_payment_due_days_before' => null]);
    $booking->update([
        'downpayment_due_at' => PaymentTerms::onDay($from->starts_at, 0),
        'full_payment_due_at' => now()->addDays(2),
    ]);
    $hours = $booking->fresh()->full_payment_due_at->toDateTimeString();

    $moved = app(ReservationService::class)->moveToDeparture($booking->fresh(), $to);

    // The first was "the day the trip starts", and the trip now starts on another day. The second was a promise in hours.
    expect($moved->downpayment_due_at->toDateTimeString())->toBe(PaymentTerms::onDay($to->starts_at, 0)->toDateTimeString())
        ->and($moved->full_payment_due_at->toDateTimeString())->toBe($hours);
});

it('counts a deadline of days before the trip from the new date, and gives a day when that has already gone', function () {
    $this->freezeTime();
    Mail::fake();
    [$booking, $to] = moveFixture();
    $from = $booking->departure;
    $from->trip->update(['full_payment_due_days_before' => 3]);
    $booking->update(['full_payment_due_at' => PaymentTerms::onDay($from->starts_at, 3)]);

    $moved = app(ReservationService::class)->moveToDeparture($booking->fresh(), $to);

    expect($moved->full_payment_due_at->toDateTimeString())->toBe(PaymentTerms::onDay($to->starts_at, 3)->toDateTimeString());

    // Back to a date 2 days off: 3 days before it was yesterday, so the joiner gets a day from the move, not an overdue flag.
    $near = TripDeparture::factory()->for($from->trip)->create(['capacity' => 4, 'starts_at' => now()->addDays(2)]);

    $again = app(ReservationService::class)->moveToDeparture($moved->fresh(), $near);

    expect($again->full_payment_due_at->toDateTimeString())->toBe(now()->addDay()->toDateTimeString());
});

it('lets the old date go back on sale and the new one fill', function () {
    Mail::fake();
    [$booking, $to] = moveFixture(2, 2);
    $from = $booking->departure;
    app(ReservationService::class)->syncDepartureFullness($from);
    expect($from->fresh()->status)->toBe('full');

    app(ReservationService::class)->moveToDeparture($booking, $to);

    expect($from->fresh()->status)->toBe('open')->and($to->fresh()->status)->toBe('full');
});

it('tells the old date\'s waitlist a seat is free', function () {
    Mail::fake();
    [$booking, $to] = moveFixture(1, 1);
    app(WaitlistService::class)->join($booking->departure, ['name' => 'Ada', 'email' => 'ada@example.com']);

    app(ReservationService::class)->moveToDeparture($booking, $to);

    Mail::assertSent(SeatOpenedMail::class, fn ($m) => $m->hasTo('ada@example.com'));
});

it('refuses a date that cannot take the whole party, and changes nothing', function () {
    Mail::fake();
    [$booking, $to] = moveFixture(2, 4);
    journeyBooking(['status' => 'confirmed', 'party_size' => 3], $to);
    $from = $booking->trip_departure_id;

    expect(fn () => app(ReservationService::class)->moveToDeparture($booking, $to))->toThrow(TripFullException::class);

    expect($booking->fresh()->trip_departure_id)->toBe($from);
    Mail::assertNothingSent();
});

it('refuses a date that is not another upcoming date of the same trip', function (string $why) {
    Mail::fake();
    [$booking, $to] = moveFixture();

    $target = match ($why) {
        'another trip' => journeyDeparture(['starts_at' => now()->addWeeks(4)], ['title' => 'Other trek']),
        'the same date' => $booking->departure,
        'a cancelled date' => tap($to)->update(['status' => 'cancelled']),
        'a completed date' => tap($to)->update(['status' => 'completed']),
        'a past date' => tap($to)->update(['starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addDay()]),
    };
    $target = $target instanceof TripDeparture ? $target : $to;
    $from = $booking->trip_departure_id;

    expect(fn () => app(ReservationService::class)->moveToDeparture($booking, $target))->toThrow(CannotMoveException::class);

    expect($booking->fresh()->trip_departure_id)->toBe($from);
    Mail::assertNothingSent();
})->with(['another trip', 'the same date', 'a cancelled date', 'a completed date', 'a past date']);

it('refuses a booking that no longer holds seats', function (string $status) {
    [$booking, $to] = moveFixture();
    $booking->update(['status' => $status]);

    expect(fn () => app(ReservationService::class)->moveToDeparture($booking->fresh(), $to))->toThrow(InvalidTransitionException::class);
})->with(['cancelled']);

it('refuses a joiner who already holds a booking on the new date', function () {
    [$booking, $to] = moveFixture();
    $joiner = User::factory()->create(['role' => 'joiner']);
    $booking->update(['joiner_id' => $joiner->id]);
    journeyBooking(['status' => 'confirmed', 'joiner_id' => $joiner->id], $to);

    expect(fn () => app(ReservationService::class)->moveToDeparture($booking->fresh(), $to))->toThrow(CannotMoveException::class, 'already has a booking');
});

it('moves a walk-in with no address, mailing only the host', function () {
    Mail::fake();
    [$booking, $to] = moveFixture();
    $booking->update(['contact_email' => null, 'guest_name' => 'Walk In', 'source' => 'manual']);

    app(ReservationService::class)->moveToDeparture($booking->fresh(), $to);

    expect($booking->fresh()->trip_departure_id)->toBe($to->id);
    Mail::assertSent(HostRequestMail::class, 1);
    Mail::assertNotSent(BookingMail::class);
});

it('lists only the other upcoming dates of the booking\'s trip, soonest first', function () {
    [$booking, $to] = moveFixture();
    $later = TripDeparture::factory()->for($to->trip)->create(['starts_at' => now()->addWeeks(5)]);
    TripDeparture::factory()->for($to->trip)->create(['starts_at' => now()->addWeeks(6), 'status' => 'cancelled']);
    journeyDeparture(['starts_at' => now()->addWeeks(2)], ['title' => 'Other trek']);

    $ids = app(ReservationService::class)->movableDepartures($booking)->pluck('id')->all();

    expect($ids)->toBe([$to->id, $later->id]);
});

it('knows which bookings can move', function (string $status, bool $can) {
    expect(Reservation::factory()->make(['status' => $status])->isMovable())->toBe($can);
})->with([['pending', true], ['awaiting_payment', true], ['payment_submitted', true], ['confirmed', true], ['cancelled', false]]);
