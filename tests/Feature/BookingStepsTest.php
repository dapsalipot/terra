<?php

use App\Models\PaymentSubmission;
use App\Models\Reservation;
use App\Models\User;
use App\Services\RegistrationService;
use App\Services\ReservationService;
use App\Support\BookingSteps;
use Illuminate\Support\Facades\Mail;

/*
 * The strip on a booking page that says what comes between a seat and a QR pass: be booked, pay the host, send proof, get the pass. A
 * newcomer does not know that joinr.ph holds no money, so it says so, in order, once, for the step they are on.
 */

/** The steps as [key => state], which is how a test reads them. */
function stepStates(bool $manual, bool $proofSent): array
{
    return collect(BookingSteps::for($manual, $proofSent, 'Ridgeline Treks'))->pluck('state', 'key')->all();
}

it('goes from booked to pay to proof to pass on an Automatic trip, with no step for the host to accept', function () {
    expect(stepStates(false, false))->toBe(['book' => 'done', 'pay' => 'now', 'proof' => 'next', 'pass' => 'next']);
});

it('adds the host accepting the request when the host confirms each booking', function () {
    expect(stepStates(true, false))->toBe(['request' => 'done', 'seat' => 'done', 'pay' => 'now', 'proof' => 'next', 'pass' => 'next']);
});

it('moves to the pass once proof is with the host', function () {
    expect(stepStates(false, true))->toBe(['book' => 'done', 'pay' => 'done', 'proof' => 'done', 'pass' => 'now'])
        ->and(stepStates(true, true))->toBe(['request' => 'done', 'seat' => 'done', 'pay' => 'done', 'proof' => 'done', 'pass' => 'now']);
});

it('has exactly one step they are on, and words only for that one', function (bool $manual, bool $proofSent) {
    $steps = BookingSteps::for($manual, $proofSent, 'Ridgeline Treks');
    $now = collect($steps)->where('state', BookingSteps::NOW);

    expect($now)->toHaveCount(1)
        ->and(collect($steps)->whereNotNull('note'))->toHaveCount(1)
        ->and($now->first()['note'])->toContain('Ridgeline Treks');
})->with([[false, false], [true, false], [false, true], [true, true]]);

it('says that the host is paid directly, and that joinr.ph takes no cut, while they are to pay', function () {
    $note = collect(BookingSteps::for(false, false, 'Ridgeline Treks'))->firstWhere('state', BookingSteps::NOW)['note'];

    expect($note)->toContain('Pay Ridgeline Treks directly')->toContain('reference number and a screenshot')->toContain('takes no cut and holds no money');
});

/*
 * ── On the booking page ───────────────────────────────────────────────────
 */

/** A seat confirmed on the spot, waiting for the first payment: the state the strip is for. */
function bookingToPay(array $trip = [], array $booking = []): Reservation
{
    Mail::fake();

    $reservation = app(RegistrationService::class)->register(journeyDeparture([], $trip + ['auto_confirm' => true]), journeyRegistration())->reservation;
    $reservation->update($booking);

    return $reservation->fresh();
}

function bookingPage(Reservation $reservation)
{
    return test()->get(route('reservations.show', ['token' => $reservation->public_token]))->assertOk();
}

it('shows a booking that is to pay where it is, and what to do about it', function () {
    $page = bookingPage(bookingToPay());

    $page->assertSeeHtml('dusk="next-steps"')
        ->assertSeeInOrder(['Booked', 'Pay the host', 'Send proof', 'QR pass'])
        ->assertSee('Pay Ridgeline Treks directly')
        ->assertDontSee('Accepted');

    $html = $page->getContent();
    // the one step they are on is the one marked for a screen reader
    expect(preg_match_all('/aria-current="step"/', $html))->toBe(1)
        ->and($html)->toMatch('/aria-current="step"\s+dusk="step-pay"/');
});

it('adds the host accepting it to a trip where the host confirms first', function () {
    $reservation = bookingToPay(['auto_confirm' => false], ['status' => 'confirmed', 'confirmed_at' => now(), 'proof_due_at' => null]);

    bookingPage($reservation)->assertSeeHtml('dusk="next-steps"')->assertSeeInOrder(['Requested', 'Accepted', 'Pay the host', 'Send proof', 'QR pass']);
});

it('moves to the pass once proof has been sent, and says the host will check it', function () {
    $reservation = bookingToPay();
    PaymentSubmission::factory()->for($reservation)->create(['reference_no' => 'GC-1', 'method' => 'GCash', 'submitted_at' => now()]);

    $page = bookingPage($reservation->fresh());

    $page->assertSee('Ridgeline Treks checks your payment')->assertDontSee('Pay Ridgeline Treks directly');
    expect($page->getContent())->toMatch('/aria-current="step"\s+dusk="step-pass"/');
});

it('gives a signed-in joiner a big way to their dashboard once the proof is in', function () {
    $reservation = bookingToPay();
    PaymentSubmission::factory()->for($reservation)->create(['reference_no' => 'GC-4', 'method' => 'GCash', 'submitted_at' => now()]);

    // someone who only holds the link has no dashboard to go to
    bookingPage($reservation->fresh())->assertDontSeeHtml('dusk="to-dashboard"');

    $this->actingAs(User::factory()->create(['role' => 'joiner']));
    bookingPage($reservation->fresh())->assertSeeHtml('dusk="to-dashboard"')->assertSee('Go to dashboard')
        ->assertSeeHtml('href="'.route('dashboard').'"');
    bookingPage(bookingToPay())->assertDontSeeHtml('dusk="to-dashboard"');
});

it('is not shown before the seat is granted, as there is nothing to pay yet', function () {
    bookingPage(journeyBooking())->assertDontSeeHtml('dusk="next-steps"');
});

it('is not shown once a payment has been confirmed, whether the rest is owed or not', function () {
    // a deposit the host has confirmed, with the balance still to come: a smaller thing than the first payment
    $owing = bookingToPay();
    PaymentSubmission::factory()->for($owing)->create(['reference_no' => 'GC-2', 'method' => 'GCash', 'amount' => 500, 'confirmed_at' => now(), 'submitted_at' => now()]);
    expect($owing->fresh()->money()['due'])->toBeGreaterThan(0);
    bookingPage($owing->fresh())->assertDontSeeHtml('dusk="next-steps"');

    // and a booking that is paid in full
    $paid = bookingToPay();
    app(ReservationService::class)->markFullyPaid($paid->fresh(), $paid->departure->trip->host);
    bookingPage($paid->fresh())->assertDontSeeHtml('dusk="next-steps"');
});

it('says why a proof was refused, in place of the steps, so nobody pays twice', function () {
    $reservation = bookingToPay();
    PaymentSubmission::factory()->for($reservation)->create(['reference_no' => 'GC-3', 'method' => 'GCash', 'submitted_at' => now()]);
    app(ReservationService::class)->reject($reservation->fresh(), $reservation->departure->trip->host, 'The reference number matches no transfer.');

    $page = bookingPage($reservation->fresh())->assertDontSeeHtml('dusk="next-steps"')->assertSeeHtml('dusk="payment-refused"');

    // under the heading, and again in the payment sheet, where the next proof is sent from
    expect(substr_count($page->getContent(), "couldn't verify your last payment: The reference number matches no transfer."))->toBe(2);
});
