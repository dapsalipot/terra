<?php

use App\Mail\BookingMail;
use App\Mail\HostRequestMail;
use App\Models\PaymentSubmission;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/*
 * /dev/mail: every email for one booking in the local database, as its reader would get it. It exists to
 * look at the emails before any delivery is set up, so it answers only locally and changes nothing.
 */

it('shows every email for a booking, in the local environment', function () {
    $this->app['env'] = 'local';
    journeyBooking();

    $html = $this->get(route('dev.mail'))
        ->assertOk()
        ->assertSee('Your request for Pulag Sunrise Trek is with Ridgeline Treks')
        ->assertSee('Maria Santos asked to join Pulag Sunrise Trek')
        ->assertSee('maria@example.com')
        ->assertSee('ridgeline@example.com')
        ->getContent();

    // One framed email for each kind of either mailable.
    expect(substr_count($html, '<iframe'))->toBe(count(BookingMail::kinds()) + count(HostRequestMail::kinds()));
});

it('is a 404 anywhere else', function () {
    journeyBooking();

    $this->get(route('dev.mail'))->assertNotFound();
});

it('shows the booking asked for, and the newest when none is', function () {
    $this->app['env'] = 'local';
    $older = journeyBooking(['contact_first_name' => 'Older', 'contact_email' => 'older@example.com']);
    journeyBooking(['contact_first_name' => 'Newest', 'contact_email' => 'newest@example.com']);

    $this->get(route('dev.mail'))->assertOk()->assertSee('Newest Santos asked to join')->assertDontSee('Older Santos asked to join');
    $this->get(route('dev.mail', ['reservation' => $older->id]))->assertOk()->assertSee('Older Santos asked to join')->assertDontSee('Newest Santos asked to join');
});

it('writes nothing', function () {
    $this->app['env'] = 'local';
    Mail::fake();
    // Tomorrow's trip, the one a stray run of the pre-trip job would stamp.
    $booking = journeyBooking(['status' => 'confirmed'], journeyDeparture(['starts_at' => now()->addDay()]));
    $row = $booking->fresh()->getAttributes();
    $count = Reservation::count();

    $this->get(route('dev.mail'))->assertOk();

    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    expect($booking->fresh()->getAttributes())->toBe($row)
        ->and(Reservation::count())->toBe($count);
});

it('is a 404 on a real domain even when the environment says local', function () {
    $this->app['env'] = 'local';
    journeyBooking();

    // A production server whose environment was copied from a laptop must not list people's booking links.
    $this->get('https://joinr.ph/dev/mail')->assertNotFound();
    $this->get('https://www.joinr.ph/dev/mail')->assertNotFound();
    $this->get('http://localhost/dev/mail')->assertOk();
    $this->get('https://terra.test/dev/mail')->assertOk();
});

it('stands in a hold that is running out where the booking has none, and says so', function () {
    $this->app['env'] = 'local';
    // Confirmed, so nothing about it can lapse and the warning has no time to name.
    journeyBooking(['status' => 'confirmed', 'expires_at' => null]);

    $html = $this->get(route('dev.mail'))->assertOk()->assertSee('sample figures')->getContent();

    // The joiner's warning and the host's nudge both name a time.
    expect($html)->not->toContain('a short while')
        ->and($html)->toContain('Your request for Pulag Sunrise Trek lapses in about 2 hours')
        ->and($html)->toContain('&#039;s request for Pulag Sunrise Trek lapses in about 2 hours')
        ->and($html)->toContain('no hold on this booking is running out');
});

it('names the real hold, and says nothing of a stand-in, when the booking has one', function () {
    $this->app['env'] = 'local';
    journeyBooking(['status' => 'pending', 'expires_at' => now()->addHours(5)->addMinutes(20)]);

    $html = $this->get(route('dev.mail'))->assertOk()->getContent();

    expect($html)->toContain('Your request for Pulag Sunrise Trek lapses in about 5 hours')
        ->and($html)->not->toContain('no hold on this booking is running out');
});

it('renders a note, not an error, with no bookings', function () {
    $this->app['env'] = 'local';

    $this->get(route('dev.mail'))->assertOk()->assertSee('No bookings yet');
});

it('fills in sample figures where a booking has none, and says so', function () {
    $this->app['env'] = 'local';
    // Confirmed, paid in full, nothing to refund: the amber balance line and the refund email have nothing of their own to say.
    $booking = journeyBooking(['status' => 'confirmed', 'fully_paid_at' => now()]);
    $row = $booking->fresh()->getAttributes();

    $html = $this->get(route('dev.mail'))->assertOk()->assertSee('sample figures')->getContent();

    // Each of the pass and the evening-before emails shows the whole price as still to pay, and the refund one a refund.
    expect(substr_count($html, 'PHP 1,500 is still to pay'))->toBe(2)
        ->and($html)->toContain('has refunded PHP 1,500')
        ->and($booking->fresh()->getAttributes())->toBe($row);
});

it('stands in the whole price even when the booking has a payment of its own', function () {
    $this->app['env'] = 'local';
    // Paid in full, and the host has confirmed the receipt: the copy that stands in must not carry that payment along.
    $booking = journeyBooking(['status' => 'confirmed', 'fully_paid_at' => now()]);
    PaymentSubmission::factory()->for($booking)->create(['amount' => 1500, 'confirmed_at' => now()]);

    $html = $this->get(route('dev.mail'))->assertOk()->assertSee('sample figures')->getContent();

    expect(substr_count($html, 'PHP 1,500 is still to pay'))->toBe(2);
});

it('says nothing about sample figures where the booking has its own', function () {
    $this->app['env'] = 'local';
    // Unpaid, so a balance is due; a refund of its own, so the refund email has a figure; a hold of its own, so the warning has a time;
    // and a deadline for proof of payment of its own, which the emails about a seat confirmed on the spot name.
    journeyBooking(['status' => 'cancelled', 'refund_due' => 900, 'refunded_at' => now(), 'expires_at' => now()->addHours(3), 'proof_due_at' => now()->addHours(5)]);

    $this->get(route('dev.mail'))->assertOk()->assertSee('has refunded PHP 900')->assertSee('PHP 1,500 is still to pay')->assertDontSee('sample figures');
});

it('renders every kind for a guest booking and an account holder\'s', function (bool $hasAccount) {
    $booking = journeyBooking($hasAccount ? ['joiner_id' => User::factory()->create(['role' => 'joiner'])->id] : []);

    foreach (BookingMail::kinds() as $kind) {
        $html = (new BookingMail($booking, $kind, null, 1))->render();

        expect($html)->toBeString()->not->toBeEmpty()->not->toContain('TRA-');
    }

    foreach (HostRequestMail::kinds() as $kind) {
        $html = (new HostRequestMail($booking, $kind))->render();

        expect($html)->toBeString()->not->toBeEmpty()->not->toContain('TRA-');
    }
})->with([
    'a guest' => false,
    'an account holder' => true,
]);
