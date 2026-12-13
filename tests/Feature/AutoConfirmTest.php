<?php

use App\Livewire\Host\Trips\Create;
use App\Livewire\Reservations\Register;
use App\Mail\BookingMail;
use App\Mail\HostRequestMail;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Services\RegistrationService;
use App\Services\ReservationService;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/*
 * A trip confirms its own bookings unless its host asks to confirm each one first. The seat is granted the moment it is booked, and
 * the joiner has the trip's window (two days unless changed) to send proof of payment before the registration is revoked and the seat
 * goes back on sale. The request-and-confirm flow, the other choice, is covered by the tests written for it before this existed.
 */

/** A departure of the usual journey trip, which confirms on the spot unless `$trip` says otherwise. */
function autoDeparture(array $trip = [], array $departure = []): TripDeparture
{
    return journeyDeparture($departure, $trip + ['auto_confirm' => true]);
}

function bookOn(TripDeparture $departure, array $overrides = []): Reservation
{
    return app(RegistrationService::class)->register($departure, journeyRegistration($overrides))->reservation;
}

it('confirms a booking the moment it is made, and sets the deadline for proof of payment', function () {
    Mail::fake();
    $this->freezeSecond();

    $booking = bookOn(autoDeparture());

    expect($booking->status)->toBe('confirmed')
        ->and($booking->confirmed_at->equalTo(now()))->toBeTrue()
        ->and($booking->expires_at)->toBeNull()
        ->and($booking->proof_due_at->equalTo(now()->addHours(48)))->toBeTrue()
        ->and($booking->awaitingProof())->toBeTrue()
        ->and($booking->nextPaymentDue()->equalTo(now()->addHours(48)))->toBeTrue();
});

it('gives the window the trip sets, not always two days', function () {
    Mail::fake();
    $this->freezeSecond();

    $booking = bookOn(autoDeparture(['proof_window_hours' => 12]));

    expect($booking->proof_due_at->equalTo(now()->addHours(12)))->toBeTrue();
});

it('asks for the proof of a down payment on a trip that takes one', function () {
    Mail::fake();

    $booking = bookOn(autoDeparture(['deposit_amount' => 500]));

    expect($booking->status)->toBe('confirmed')->and($booking->proof_due_at)->not->toBeNull();
});

it('confirms a free trip without a deadline, because there is nothing to send proof of', function () {
    Mail::fake();

    $booking = bookOn(autoDeparture(['price' => 0]));

    expect($booking->status)->toBe('confirmed')->and($booking->proof_due_at)->toBeNull()->and($booking->awaitingProof())->toBeFalse();
});

it('words the window only where there is one: a trip that confirms itself and takes money to book', function () {
    expect(autoDeparture(['proof_window_hours' => 12])->trip->proofWindowLabel())->toBe(\App\Support\PaymentTerms::describeHours(12))
        ->and(autoDeparture(['price' => 0])->trip->proofWindowLabel())->toBeNull()
        ->and(autoDeparture(['auto_confirm' => false])->trip->proofWindowLabel())->toBeNull();
});

it('leaves a booking a request when the host confirms first', function () {
    Mail::fake();

    $booking = bookOn(autoDeparture(['auto_confirm' => false]));

    expect($booking->status)->toBe('pending')->and($booking->proof_due_at)->toBeNull()->and($booking->expires_at)->not->toBeNull();
    Mail::assertSent(BookingMail::class, fn ($mail) => $mail->kind === 'received');
    Mail::assertNotSent(BookingMail::class, fn ($mail) => $mail->kind === 'booked');
    Mail::assertSent(HostRequestMail::class, fn ($mail) => $mail->kind === 'new_request');
});

it('tells the joiner they are booked and by when to pay, and the host who booked, in one email each', function () {
    Mail::fake();

    bookOn(autoDeparture());

    Mail::assertSent(BookingMail::class, 1);
    Mail::assertSent(BookingMail::class, fn ($mail) => $mail->kind === 'booked' && $mail->hasTo('maria@example.com'));
    Mail::assertSent(HostRequestMail::class, fn ($mail) => $mail->kind === 'new_booking' && $mail->hasTo('ridgeline@example.com'));
});

it('counts the seats of a confirmed booking against the departure straight away', function () {
    Mail::fake();
    $departure = autoDeparture(departure: ['capacity' => 2]);

    bookOn($departure, ['party_size' => 2, 'participants' => [['first_name' => 'A'], ['first_name' => 'B']]]);

    expect($departure->fresh()->spotsLeft())->toBe(0);
});

/*
 * ── Proof arrives ─────────────────────────────────────────────────────────
 */

it('stops the clock when proof of payment is sent', function () {
    Mail::fake();
    $booking = bookOn(autoDeparture());

    app(ReservationService::class)->submitPayment($booking, ['method' => 'GCash', 'reference_no' => 'R-1']);

    expect($booking->fresh()->proof_due_at)->toBeNull()->and($booking->fresh()->status)->toBe('confirmed');

    $this->travel(5)->days();
    expect(app(ReservationService::class)->expireStaleHolds())->toBe(0);
    expect($booking->fresh()->status)->toBe('confirmed');
});

it('starts a fresh window when the host refuses the only proof, and not once any money has been accepted', function () {
    Mail::fake();
    $this->freezeSecond();
    $service = app(ReservationService::class);

    $booking = bookOn(autoDeparture());
    $host = User::firstWhere('email', 'ridgeline@example.com');
    $service->submitPayment($booking, ['method' => 'GCash', 'reference_no' => 'R-1']);
    $this->travel(30)->hours();
    $service->reject($booking->fresh(), $host, 'Blurry');

    expect($booking->fresh()->proof_due_at->equalTo(now()->addHours(48)))->toBeTrue();

    // A deposit taken: the seat is theirs, and a later refusal of the balance's proof does not put it back at risk.
    $paid = bookOn(autoDeparture(['deposit_amount' => 500]), ['contact' => ['first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ben@example.com', 'phone' => '09170000000']]);
    $service->submitPayment($paid, ['method' => 'GCash', 'reference_no' => 'R-2']);
    $service->verifyPayment($paid->fresh(), $host);
    $service->submitPayment($paid->fresh(), ['method' => 'GCash', 'reference_no' => 'R-3']);
    $service->reject($paid->fresh(), $host, 'Wrong amount');

    expect($paid->fresh()->proof_due_at)->toBeNull();
});

it('does not release a seat the host has marked paid or verified', function () {
    Mail::fake();
    $service = app(ReservationService::class);

    $marked = bookOn(autoDeparture());
    $host = User::firstWhere('email', 'ridgeline@example.com');
    $service->markFullyPaid($marked, $host);

    expect($marked->fresh()->proof_due_at)->toBeNull();
});

/*
 * ── No proof arrives ──────────────────────────────────────────────────────
 */

it('revokes a confirmed booking whose proof never came, frees the seats and says why', function () {
    Mail::fake();
    $departure = autoDeparture(departure: ['capacity' => 1]);
    $booking = bookOn($departure);
    expect($departure->fresh()->spotsLeft())->toBe(0);

    $this->travel(49)->hours();

    expect(app(ReservationService::class)->expireStaleHolds())->toBe(1);

    $booking = $booking->fresh();
    expect($booking->status)->toBe('cancelled')
        ->and($booking->cancel_reason)->toBe(ReservationService::NO_PROOF_REASON)
        ->and($booking->proof_due_at)->toBeNull()
        ->and($departure->fresh()->spotsLeft())->toBe(1);
    Mail::assertSent(BookingMail::class, fn ($mail) => $mail->kind === 'cancelled' && $mail->reason === ReservationService::NO_PROOF_REASON);
});

it('keeps a seat that is inside its window, one that sent proof, and one the host confirmed by hand', function () {
    Mail::fake();
    $service = app(ReservationService::class);

    $inside = bookOn(autoDeparture());
    $sent = bookOn(autoDeparture(), ['contact' => ['first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ben@example.com', 'phone' => '09170000000']]);
    $service->submitPayment($sent, ['method' => 'GCash', 'reference_no' => 'R-1']);
    $manual = journeyBooking(['status' => 'confirmed', 'confirmed_at' => now(), 'contact_email' => 'cy@example.com'], autoDeparture(['auto_confirm' => false]));

    $this->travel(47)->hours();
    expect($service->expireStaleHolds())->toBe(0);

    $this->travel(5)->days();
    expect($service->expireStaleHolds())->toBe(1);
    expect($inside->fresh()->status)->toBe('cancelled')
        ->and($sent->fresh()->status)->toBe('confirmed')
        ->and($manual->fresh()->status)->toBe('confirmed');
});

it('releases a lapsed booking when the hourly command runs', function () {
    Mail::fake();
    $booking = bookOn(autoDeparture());

    $this->travel(3)->days();
    $this->artisan('reservations:expire')->expectsOutputToContain('Released 1')->assertSuccessful();

    expect($booking->fresh()->status)->toBe('cancelled');
});

it('tells the joiner once, while there is still time, that proof of payment is due', function () {
    Mail::fake();
    $service = app(ReservationService::class);
    bookOn(autoDeparture());

    // 30 hours left of 48: too early
    $this->travel(18)->hours();
    expect($service->remindExpiringHolds())->toBe(0);

    // 8 hours left: inside the 12-hour warning
    $this->travel(22)->hours();
    expect($service->remindExpiringHolds())->toBe(1);
    Mail::assertSent(BookingMail::class, fn ($mail) => $mail->kind === 'proof_expiring' && $mail->hasTo('maria@example.com'));

    // and never twice
    $this->travel(1)->hours();
    expect($service->remindExpiringHolds())->toBe(0);
});

/*
 * ── What a joiner sees ────────────────────────────────────────────────────
 */

it('says on the booking page that the seat is held until the proof arrives', function () {
    Mail::fake();
    $booking = bookOn(autoDeparture());

    $this->get(route('reservations.show', ['token' => $booking->public_token]))
        ->assertOk()
        ->assertSee("You're confirmed")
        ->assertSeeHtml('dusk="proof-deadline"')
        ->assertSee('or it is released.');
});

it('renders the three new emails', function () {
    Mail::fake();
    $booking = bookOn(autoDeparture());

    $booked = (new BookingMail($booking->fresh(), 'booked'))->render();
    expect($booked)->toContain("You're booked on Pulag Sunrise Trek")->toContain('Send proof of your PHP 1,500 payment')->toContain('Send proof of payment');

    expect((new BookingMail($booking->fresh(), 'proof_expiring'))->render())->toContain('Send your proof of payment for Pulag Sunrise Trek');
    expect((new HostRequestMail($booking->fresh(), 'new_booking'))->render())->toContain('booked Pulag Sunrise Trek')->toContain('confirmed automatically');
});

/*
 * ── The host's choice in the wizard ───────────────────────────────────────
 */

it('starts a new trip on automatic confirmation with two days to send proof', function () {
    Livewire::actingAs(newWizardHost())->test(Create::class)
        ->assertSet('confirmMode', 'auto')
        ->assertSet('proofHours', '48');
});

it('saves the choice and the window, and loads them back when the trip is edited', function () {
    $trips = publishViaWizard(['proofHours' => '72']);

    expect($trips->first())->auto_confirm->toBeTrue()->proof_window_hours->toBe(72);

    $manual = publishViaWizard(['confirmMode' => 'manual']);
    expect($manual->first())->auto_confirm->toBeFalse()->proof_window_hours->toBe(48);

    Livewire::actingAs($manual->first()->host)->test(Create::class, ['trip' => $manual->first()->fresh()])
        ->assertSet('confirmMode', 'manual');
    Livewire::actingAs($trips->first()->host)->test(Create::class, ['trip' => $trips->first()->fresh()])
        ->assertSet('confirmMode', 'auto')->assertSet('proofHours', '72');
});

it('asks for the window only while the trip confirms automatically, and keeps it within a month', function () {
    $wizard = fn () => Livewire::actingAs(newWizardHost())->test(Create::class)->set('price', '600');

    $wizard()->set('proofHours', '')->call('goToStep', 5)->call('next')->assertHasErrors(['proofHours' => 'required']);
    $wizard()->set('proofHours', '721')->call('goToStep', 5)->call('next')->assertHasErrors(['proofHours' => 'max']);
    $wizard()->set('confirmMode', 'manual')->set('proofHours', '')->call('goToStep', 5)->call('next')->assertHasNoErrors(['proofHours']);
});

it('shows the choice on the pricing step, with the window only for automatic confirmation', function () {
    $wizard = Livewire::actingAs(newWizardHost())->test(Create::class)->call('goToStep', 5);

    $wizard->assertSee('Confirming bookings')->assertSeeHtml('dusk="confirm-mode-auto"')->assertSeeHtml('dusk="confirm-mode-manual"')
        ->assertSeeHtml('dusk="proof-window"')->assertSee('Confirmed the moment you book.');

    $wizard->call('$set', 'confirmMode', 'manual')
        ->assertDontSeeHtml('dusk="proof-window"')->assertSeeHtml('dusk="confirm-manual-note"')
        ->assertSee('A request until the host confirms it.');
});

it('gives the trip default windows without a column value', function () {
    expect(Trip::factory()->make(['proof_window_hours' => null])->proofWindowHours())->toBe(48)
        ->and(Trip::factory()->make(['proof_window_hours' => 5000])->proofWindowHours())->toBe(Trip::MAX_PROOF_HOURS);
});

it('counts a deadline from the booking, not from a go-ahead, while the trip confirms automatically', function () {
    $wizard = Livewire::actingAs(newWizardHost())->test(Create::class)
        ->set('price', '2000')->set('fullDueMode', 'relative')->set('fullDueHours', '72')->call('goToStep', 5);

    $wizard->assertSee('After they book')->assertSee('from the moment someone books')->assertDontSee('After I confirm');
    expect($wizard->instance()->dueWords('full'))->toBe('within 3 days of booking');

    $wizard->set('confirmMode', 'manual')->assertSee('After I confirm')->assertSee('from the moment you accept someone');
    expect($wizard->instance()->dueWords('full'))->toBe('within 3 days of your go-ahead');
});

/*
 * ── The join page ─────────────────────────────────────────────────────────
 */

it('tells a joiner before they book that the seat is confirmed and how long they have to send proof', function () {
    $trip = autoDeparture(['proof_window_hours' => 72])->trip;

    $this->actingAs(User::factory()->create(['role' => 'joiner']))
        ->get(route('trips.join', $trip))
        ->assertOk()
        ->assertSeeHtml('dusk="proof-window-note"')
        ->assertSee('Your seat is confirmed straight away, then you have 3 days to send proof of payment');

    $manual = autoDeparture(['auto_confirm' => false, 'title' => 'Manual Trip'])->trip;

    $this->actingAs(User::factory()->create(['role' => 'joiner']))
        ->get(route('trips.join', $manual))
        ->assertOk()
        ->assertDontSeeHtml('dusk="proof-window-note"')
        ->assertSee('Nothing is charged here');
});

it('says on the trip page how long a joiner has to send proof, and keeps the 24 hour hold for a trip the host confirms', function () {
    $auto = autoDeparture(['proof_window_hours' => 72])->trip;

    $this->get(route('trips.show', $auto))->assertOk()
        ->assertSee('Send proof of payment within 3 days')
        ->assertDontSee('Spot held 24h');

    $free = autoDeparture(['price' => 0, 'title' => 'Free Trip'])->trip;

    $this->get(route('trips.show', $free))->assertOk()
        ->assertSee('Your seat is confirmed the moment you book')
        ->assertDontSee('Spot held 24h');

    $manual = autoDeparture(['auto_confirm' => false, 'title' => 'Manual Trip'])->trip;

    $this->get(route('trips.show', $manual))->assertOk()->assertSee('Spot held 24h');
});

it('books a signed-in joiner straight to a confirmed seat through the form', function () {
    Mail::fake();
    $departure = autoDeparture();
    $joiner = User::factory()->create(['role' => 'joiner', 'email' => 'maria@example.com']);

    Livewire::actingAs($joiner)->test(Register::class, ['trip' => $departure->trip])
        ->set('contact.first_name', 'Maria')->set('contact.last_name', 'Santos')->set('contact.email', 'maria@example.com')->set('contact.phone', '09171234567')
        ->set('participants.0.birthday', '1998-04-02')->set('participants.0.gender', 'female')
        ->set('participants.0.emergency_contact_name', 'Rosa Santos')->set('participants.0.emergency_contact_phone', '09171112222')
        ->call('submit')
        ->assertHasNoErrors();

    $booking = Reservation::sole();
    expect($booking->status)->toBe('confirmed')->and($booking->joiner_id)->toBe($joiner->id)->and($booking->proof_due_at)->not->toBeNull();
});
