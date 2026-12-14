<?php

use App\Exceptions\TripFullException;
use App\Mail\BookingMail;
use App\Mail\HostRequestMail;
use App\Mail\MagicLinkMail;
use App\Mail\PaymentSubmittedMail;
use App\Models\HostProfile;
use App\Models\PaymentSubmission;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\User;
use App\Services\RegistrationService;
use App\Services\ReservationService;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

/*
 * The emails that follow a booking from request to the morning after the trip. A faked mailable is only
 * built when an assertion renders it, so each check below looks at the html before it asks for the subject.
 */

it('tells a guest their request is with the host, and gives them the booking link', function () {
    Mail::fake();
    $result = app(RegistrationService::class)->register(journeyDeparture(), journeyRegistration());

    Mail::assertSent(BookingMail::class, function ($m) use ($result) {
        $m->assertSeeInHtml(route('reservations.show', $result->reservation->public_token));
        $m->assertSeeInHtml('Nothing to pay yet.');
        $m->assertSeeInHtml('within 24 hours');
        $m->assertSeeInHtml('Save that link — it is how you get back to this booking.');
        $m->assertSeeInHtml('never holds your money');
        $m->assertDontSeeInHtml('Pay now');

        return $m->kind === 'received' && $m->hasTo('maria@example.com')
            && $m->hasSubject('Your request for Pulag Sunrise Trek is with Ridgeline Treks');
    });
});

it('tells the host a joiner asked to join, under a footer about hosting', function () {
    Mail::fake();
    $departure = journeyDeparture();
    app(RegistrationService::class)->register($departure, journeyRegistration());

    Mail::assertSent(HostRequestMail::class, function ($m) use ($departure) {
        $m->assertSeeInHtml('Maria Santos asked to join Pulag Sunrise Trek.');
        $m->assertSeeInHtml(route('host.roster', $departure));
        $m->assertSeeInHtml('You are getting this because you host Pulag Sunrise Trek on joinr.ph.');
        $m->assertDontSeeInHtml('never holds your money');

        return $m->kind === 'new_request' && $m->hasTo($departure->trip->host->email)
            && $m->hasSubject('Maria Santos asked to join Pulag Sunrise Trek');
    });
});

it('says seat for one and seats for more', function (int $party, string $says, ?string $never) {
    Mail::fake();
    app(RegistrationService::class)->register(journeyDeparture(), journeyRegistration(['party_size' => $party]));

    foreach ([BookingMail::class, HostRequestMail::class] as $class) {
        Mail::assertSent($class, function ($m) use ($says, $never) {
            $m->assertSeeInHtml($says);

            if ($never) {
                $m->assertDontSeeInHtml($never);
            }

            return true;
        });
    }
})->with([
    'one seat' => [1, '1 seat', '1 seats'],
    'two seats' => [2, '2 seats', null],
]);

it('names the hold the booking really has, not a number typed into the email', function () {
    $departure = journeyDeparture();
    $held = journeyBooking(['expires_at' => now()->addHours(36)], $departure);
    $unheld = journeyBooking(['expires_at' => null], $departure);

    expect((new BookingMail($held, 'received'))->render())->toContain('within 36 hours')
        ->and((new BookingMail($unheld, 'received'))->render())->toContain('within 24 hours');
});

it('sends an account booker the booking email as well as the sign-in link', function (bool $addressHasAnAccount) {
    Mail::fake();

    if ($addressHasAnAccount) {
        User::factory()->create(['email' => 'maria@example.com', 'role' => 'joiner']);
    }

    app(RegistrationService::class)->register(journeyDeparture(), journeyRegistration(['create_account' => true]));

    Mail::assertSent(MagicLinkMail::class, 1);
    Mail::assertSent(BookingMail::class, 1);
    Mail::assertSent(BookingMail::class, fn ($m) => $m->kind === 'received' && $m->hasTo('maria@example.com'));
})->with([
    'a new account' => false,
    'an address that already has one' => true,
]);

it('sends the sign-in link once the booking is saved, not while its transaction is open', function (bool $addressHasAnAccount) {
    // Not faked: the array driver sends for real, and the event shows how deep in a transaction each send was.
    $levels = [];
    Event::listen(MessageSending::class, function (MessageSending $sending) use (&$levels) {
        $levels[$sending->message->getSubject()] = DB::transactionLevel();
    });

    if ($addressHasAnAccount) {
        User::factory()->create(['email' => 'maria@example.com', 'role' => 'joiner']);
    }
    $outside = DB::transactionLevel();

    app(RegistrationService::class)->register(journeyDeparture(), journeyRegistration(['create_account' => true]));

    // A send inside it would hold the departure's row lock through a slow mail server, and would go out for a booking that then rolled back.
    expect($levels)->toHaveKey('Your joinr.ph sign-in link')
        ->and($levels['Your joinr.ph sign-in link'])->toBe($outside)
        ->and(array_unique(array_values($levels)))->toBe([$outside]);
})->with([
    'a new account' => false,
    'an address that already has one' => true,
]);

it('sends nothing for a walk-in the host adds', function () {
    Mail::fake();

    app(ReservationService::class)->addManualParticipant(journeyDeparture(), ['guest_name' => 'Walk In', 'party_size' => 1]);

    Mail::assertNothingSent();
});

it('sends nothing for a booking that fails', function () {
    Mail::fake();

    expect(fn () => app(RegistrationService::class)->register(journeyDeparture(['capacity' => 1]), journeyRegistration(['party_size' => 2])))
        ->toThrow(TripFullException::class);

    Mail::assertNothingSent();
});

it('does not let a mail failure undo a booking', function () {
    // Both sends are tried (the booker's and the host's) and both throw; neither may cost the booking.
    Mail::shouldReceive('to')->twice()->andThrow(new RuntimeException('smtp down'));

    $result = app(RegistrationService::class)->register(journeyDeparture(), journeyRegistration());

    expect(Reservation::count())->toBe(1)
        ->and($result->reservation->status)->toBe('pending');
});

it('does not let a failed sign-in link undo a booking or its new account', function () {
    // The link, the booker's email and the host's are all tried after the commit, and all three throw.
    Mail::shouldReceive('to')->times(3)->andThrow(new RuntimeException('smtp down'));

    $result = app(RegistrationService::class)->register(journeyDeparture(), journeyRegistration(['create_account' => true]));

    expect(Reservation::count())->toBe(1)
        ->and(User::where('email', 'maria@example.com')->exists())->toBeTrue()
        ->and($result->reservation->status)->toBe('pending');
});

it('still sends both emails when the host has no profile', function () {
    Mail::fake();
    $departure = journeyDeparture();

    app(RegistrationService::class)->register($departure, journeyRegistration());
    // A host with no payment details takes no booking, so the profile goes after it, and the assertions below build the mails without it.
    HostProfile::where('user_id', $departure->trip->host_id)->delete();

    // Rendered, not just counted: a faked mailable is only built when an assertion looks inside it, and the profile is what the money line reads.
    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('Nothing to pay yet.');
        $m->assertSeeInHtml('never holds your money');

        return $m->kind === 'received';
    });
    Mail::assertSent(HostRequestMail::class, function ($m) {
        $m->assertSeeInHtml('Maria Santos asked to join Pulag Sunrise Trek.');

        return $m->kind === 'new_request';
    });
});

it('gives the payment-submitted email the host footer too', function () {
    $booking = journeyBooking(['status' => 'confirmed']);
    $booking->paymentSubmissions()->create(['reference_no' => '4821', 'submitted_at' => now()]);

    $html = (new PaymentSubmittedMail($booking->fresh()))->render();

    expect($html)->toContain('You are getting this because you host Pulag Sunrise Trek on joinr.ph.')
        ->and($html)->not->toContain('never holds your money');
});

/*
 * The warning in the last hours before a request lapses. It goes to the joiner, who has nothing to pay
 * for a seat they were never given, and to the host, who is the only one who can save the request.
 */

it('tells a waiting joiner the request lapses, and that there is nothing to pay', function () {
    Mail::fake();
    $this->travelTo('2026-12-03 10:00:00');
    journeyBooking(['expires_at' => now()->addHours(2)]);

    app(ReservationService::class)->remindExpiringHolds();

    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('lapses in about 2 hours.');
        $m->assertSeeInHtml('Nothing to pay in the meantime');
        $m->assertDontSeeInHtml('Pay now');
        $m->assertDontSeeInHtml('receipt');

        return $m->kind === 'expiring' && $m->hasTo('maria@example.com')
            && $m->hasSubject('Your request for Pulag Sunrise Trek lapses in about 2 hours');
    });
});

it('nudges the host in the same pass, once', function () {
    Mail::fake();
    $this->travelTo('2026-12-03 10:00:00');
    $booking = journeyBooking(['expires_at' => now()->addHours(2)]);
    $service = app(ReservationService::class);

    $service->remindExpiringHolds();
    $service->remindExpiringHolds();

    Mail::assertSent(HostRequestMail::class, 1);
    Mail::assertSent(HostRequestMail::class, function ($m) use ($booking) {
        $m->assertSeeInHtml('asked to join Pulag Sunrise Trek');
        $m->assertSeeInHtml('and has had no answer. The request lapses in about 2 hours.');
        $m->assertSeeInHtml(route('host.roster', $booking->departure));
        $m->assertSeeInHtml('You are getting this because you host Pulag Sunrise Trek on joinr.ph.');
        $m->assertDontSeeInHtml('never holds your money');

        return $m->kind === 'lapsing' && $m->hasTo($booking->departure->trip->host->email)
            && $m->hasSubject("Maria Santos's request for Pulag Sunrise Trek lapses in about 2 hours");
    });
});

it('warns about a request from the older pay-first order in the same words', function () {
    Mail::fake();
    $this->travelTo('2026-12-03 10:00:00');
    journeyBooking(['status' => 'awaiting_payment', 'expires_at' => now()->addHours(2)]);

    app(ReservationService::class)->remindExpiringHolds();

    Mail::assertSent(BookingMail::class, fn ($m) => $m->kind === 'expiring');
    Mail::assertSent(HostRequestMail::class, fn ($m) => $m->kind === 'lapsing');
});

it('nudges nobody for a request that is far off or already gone', function () {
    Mail::fake();
    $this->travelTo('2026-12-03 10:00:00');
    $departure = journeyDeparture();
    journeyBooking(['expires_at' => now()->addDays(2)], $departure);
    journeyBooking(['expires_at' => now()->subHour()], $departure);

    expect(app(ReservationService::class)->remindExpiringHolds())->toBe(0);

    Mail::assertNothingSent();
});

it('says seat in the nudge for a party of one and seats for more', function (int $party, string $says, ?string $never) {
    Mail::fake();
    $this->travelTo('2026-12-03 10:00:00');
    journeyBooking(['party_size' => $party, 'expires_at' => now()->addHours(2)]);

    app(ReservationService::class)->remindExpiringHolds();

    Mail::assertSent(HostRequestMail::class, function ($m) use ($says, $never) {
        $m->assertSeeInHtml($says);

        if ($never) {
            $m->assertDontSeeInHtml($never);
        }

        return true;
    });
})->with([
    'one seat' => [1, '1 seat', '1 seats'],
    'two seats' => [2, '2 seats', null],
]);

/*
 * The two emails that answer something the joiner did or was owed: the receipt they sent, the refund
 * the host says is on its way.
 */

it('tells a joiner their receipt is with the host', function () {
    Mail::fake();
    $this->travelTo('2026-12-03 10:00:00');
    $booking = journeyBooking(['status' => 'confirmed']);

    app(ReservationService::class)->submitPayment($booking, ['method' => 'GCash', 'reference_no' => '4821 7730']);

    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('Your receipt is with Ridgeline Treks.');
        $m->assertSeeInHtml('GCash · reference 4821 7730 · sent 3 Dec 2026');
        $m->assertSeeInHtml('You will get your check-in pass as soon as they do');

        return $m->kind === 'receipt' && $m->hasTo('maria@example.com')
            && $m->hasSubject('Ridgeline Treks has your receipt for Pulag Sunrise Trek');
    });
    Mail::assertSent(PaymentSubmittedMail::class, 1);
});

it('does not promise a pass the booking already has', function () {
    Mail::fake();
    $this->travelTo('2026-12-03 10:00:00');
    // The deposit was settled, the pass is out, and this receipt is for the balance.
    $booking = journeyBooking(['status' => 'confirmed']);
    ReservationParticipant::factory()->for($booking)->create(['position' => 0, 'is_booker' => true, 'pass_code' => 'TRA-ABCDEFGH1234']);

    app(ReservationService::class)->submitPayment($booking, ['method' => 'GCash', 'reference_no' => '4821 7730']);

    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('They check it against their own records, then record your payment.');
        $m->assertDontSeeInHtml('You will get your check-in pass');
        $m->assertSeeInHtml('Nothing more to do now.');

        return $m->kind === 'receipt';
    });
});

it('still promises the pass to a seat that has none yet', function () {
    Mail::fake();
    // Two seats: one was paid for and has its pass, the other has not.
    $booking = journeyBooking(['status' => 'confirmed', 'party_size' => 2]);
    ReservationParticipant::factory()->for($booking)->create(['position' => 0, 'is_booker' => true, 'pass_code' => 'TRA-ABCDEFGH1234']);
    ReservationParticipant::factory()->for($booking)->create(['position' => 1, 'is_booker' => false, 'pass_code' => null]);

    app(ReservationService::class)->submitPayment($booking, ['method' => 'GCash']);

    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('You will get your check-in pass as soon as they do');

        return $m->kind === 'receipt';
    });
});

it('leaves out what a receipt does not say', function (array $payment, string $line, ?string $never) {
    Mail::fake();
    $this->travelTo('2026-12-03 10:00:00');

    app(ReservationService::class)->submitPayment(journeyBooking(['status' => 'confirmed']), $payment);

    Mail::assertSent(BookingMail::class, function ($m) use ($line, $never) {
        $m->assertSeeInHtml($line);

        if ($never) {
            $m->assertDontSeeInHtml($never);
        }

        return $m->kind === 'receipt';
    });
})->with([
    'nothing entered' => [[], 'sent 3 Dec 2026', 'reference'],
    'a method only' => [['method' => 'GCash'], 'GCash · sent 3 Dec 2026', 'reference'],
    'a reference only' => [['reference_no' => '4821'], 'reference 4821 · sent 3 Dec 2026', 'GCash'],
]);

it('tells a joiner when the host has sent the refund, once', function () {
    Mail::fake();
    $this->travelTo('2026-12-04 09:00:00');
    $booking = journeyBooking(['status' => 'cancelled', 'refund_due' => 1500]);
    $host = $booking->departure->trip->host;
    $service = app(ReservationService::class);

    $service->markRefunded($booking, $host, 'Sent by GCash to 0917 ••• 0001');
    $service->markRefunded($booking->fresh(), $host);

    Mail::assertSent(BookingMail::class, 1);
    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('Ridgeline Treks has refunded PHP 1,500.');
        $m->assertSeeInHtml('Marked sent on 4 Dec 2026. It should be with you already.');
        $m->assertSeeInHtml('Sent by GCash to 0917 ••• 0001');
        $m->assertSeeInHtml('If it has not arrived, ask Ridgeline Treks');

        return $m->kind === 'refunded' && $m->hasTo('maria@example.com')
            && $m->hasSubject('Ridgeline Treks has refunded PHP 1,500');
    });
});

it('says nothing about a refund that was not owed', function () {
    Mail::fake();
    $booking = journeyBooking(['status' => 'cancelled', 'refund_due' => null]);

    app(ReservationService::class)->markRefunded($booking, $booking->departure->trip->host);

    Mail::assertNothingSent();
});

it('leaves out the quote box when the host wrote no note', function (?string $note) {
    Mail::fake();
    $booking = journeyBooking(['status' => 'cancelled', 'refund_due' => 1500]);

    app(ReservationService::class)->markRefunded($booking, $booking->departure->trip->host, $note);

    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('has refunded PHP 1,500.');
        $m->assertDontSeeInHtml('border-left');

        return true;
    });
})->with([
    'no note' => [null],
    'an empty note' => [''],
    'a blank note' => ['   '],
]);

it('names the refund in the host\'s own currency', function () {
    Mail::fake();
    $booking = journeyBooking(['status' => 'cancelled', 'refund_due' => 1500]);
    HostProfile::where('user_id', $booking->departure->trip->host_id)->update(['currency' => 'USD']);

    app(ReservationService::class)->markRefunded($booking, $booking->departure->trip->host);

    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('Ridgeline Treks has refunded USD 1,500.');

        return $m->hasSubject('Ridgeline Treks has refunded USD 1,500');
    });
});

/*
 * The pass. It is issued when the host records the money, and the joiner is told once for each batch
 * of passes that really is new.
 */

it('tells a joiner their pass is ready, once', function () {
    Mail::fake();
    $booking = journeyBooking(['status' => 'confirmed']);
    $host = $booking->departure->trip->host;
    ReservationParticipant::factory()->for($booking)->create(['is_booker' => true]);
    $service = app(ReservationService::class);

    $service->markFullyPaid($booking->fresh(), $host);
    $service->markFullyPaid($booking->fresh(), $host);

    Mail::assertSent(BookingMail::class, 1);
    Mail::assertSent(BookingMail::class, function ($m) use ($booking) {
        $m->assertSeeInHtml('Ridgeline Treks recorded your payment — your check-in pass is ready.');
        $m->assertSeeInHtml(route('reservations.pass', ['token' => $booking->public_token]));
        $m->assertSeeInHtml('Screenshot or print it — the trailhead may have no signal.');
        $m->assertDontSeeInHtml('TRA-');           // the code is on the page the button opens, never in the email
        $m->assertDontSeeInHtml('still to pay');   // marked fully paid, so nothing is left

        return $m->kind === 'pass_ready' && $m->hasTo('maria@example.com')
            && $m->hasSubject('Your pass for Pulag Sunrise Trek is ready');
    });
});

it('counts only the passes it has just issued', function () {
    Mail::fake();
    $booking = journeyBooking(['status' => 'confirmed', 'party_size' => 4]);
    $host = $booking->departure->trip->host;
    $travellers = ReservationParticipant::factory()->for($booking)->count(4)
        ->sequence(fn ($sequence) => ['position' => $sequence->index])->create();
    $service = app(ReservationService::class);

    PaymentSubmission::factory()->for($booking)->create();
    $service->verifyPayment($booking->fresh(), $host, 1500.0, [$travellers[0]->id, $travellers[1]->id]);
    PaymentSubmission::factory()->for($booking)->create();
    $service->verifyPayment($booking->fresh(), $host, 1500.0, [$travellers[2]->id, $travellers[3]->id]);

    expect(Mail::sent(BookingMail::class)->pluck('passes')->all())->toBe([2, 2]);
    Mail::assertSent(BookingMail::class, function ($m) {
        $m->assertSeeInHtml('2 check-in passes are ready.');

        return $m->kind === 'pass_ready' && $m->hasSubject('Your passes for Pulag Sunrise Trek are ready');
    });
});

it('puts the balance in the email, with its date when the trip sets one', function (?string $deadline, string $line, ?string $never) {
    Mail::fake();
    $booking = journeyBooking(['status' => 'confirmed', 'full_payment_due_at' => $deadline]);
    ReservationParticipant::factory()->for($booking)->create(['is_booker' => true]);
    PaymentSubmission::factory()->for($booking)->create();

    app(ReservationService::class)->verifyPayment($booking->fresh(), $booking->departure->trip->host, 500.0);

    Mail::assertSent(BookingMail::class, function ($m) use ($line, $never) {
        $m->assertSeeInHtml('PHP 1,000 is still to pay.');
        $m->assertSeeInHtml($line);

        if ($never) {
            $m->assertDontSeeInHtml($never);
        }

        return $m->kind === 'pass_ready';
    });
})->with([
    'a deadline' => ['2026-12-15 17:00:00', 'You can send it from your booking page by 15 Dec.', null],
    'no deadline' => [null, 'You can send it from your booking page.', 'page by'],
]);

it('sends nothing when no pass is newly issued', function () {
    Mail::fake();
    $booking = journeyBooking(['status' => 'confirmed']);

    app(ReservationService::class)->markFullyPaid($booking, $booking->departure->trip->host);

    Mail::assertNothingSent();
});

it('tells the host the amount the joiner was asked to send, not everything still owed', function () {
    $booking = journeyBooking(['status' => 'confirmed'], journeyDeparture([], ['price' => 8900, 'deposit_amount' => 3000]));
    $booking->paymentSubmissions()->create(['submitted_at' => now()]);

    expect((new PaymentSubmittedMail($booking->fresh()))->render())->toContain('PHP 3,000')->not->toContain('PHP 8,900');
});
