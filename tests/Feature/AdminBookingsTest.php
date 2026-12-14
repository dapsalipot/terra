<?php

use App\Livewire\Admin\Dashboard;
use App\Mail\BookingMail;
use App\Models\Reservation;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * The admin's Bookings tab: every booking on the platform, found by who made it, what it is on or who runs it,
 * with the one thing staff do to a live one, move it to another date of its trip.
 */

function bookingsDesk(): Testable
{
    return Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)->set('tab', 'bookings');
}

it('lists a booking with who it is for, what it is on and when', function () {
    $booking = journeyBooking(['status' => 'confirmed', 'party_size' => 2]);

    bookingsDesk()
        ->assertSee('Maria Santos')
        ->assertSee('Pulag Sunrise Trek')
        ->assertSee($booking->departure->starts_at->format('j M Y'))
        ->assertSee('2 seats')
        ->assertSeeHtml('dusk="admin-booking-'.$booking->id.'"');
});

it('finds a booking by the joiner, the link, the trip or the host', function (string $term) {
    $booking = journeyBooking(['contact_email' => 'maria@example.com']);
    $other = journeyBooking(['contact_first_name' => 'Someone', 'contact_last_name' => 'Else', 'contact_email' => 'else@example.com'], journeyDeparture([], ['title' => 'Other trek']));
    $other->departure->trip->update(['host_id' => User::factory()->create(['role' => 'host', 'name' => 'Basecamp Co'])->id]);

    $term = $term === 'token' ? $booking->public_token : $term;

    bookingsDesk()->set('search', $term)->assertSeeHtml('dusk="admin-booking-'.$booking->id.'"')->assertDontSee('Someone Else');
})->with(['maria@example.com', 'Maria', 'token', 'Pulag Sunrise', 'Ridgeline']);

it('takes a percent sign in the search literally', function () {
    journeyBooking();

    bookingsDesk()->set('search', '%')->assertDontSee('Maria Santos');
});

it('narrows by status and counts each chip', function () {
    $live = journeyBooking(['status' => 'confirmed']);
    $owing = journeyBooking(['status' => 'confirmed', 'contact_first_name' => 'Owes', 'contact_email' => 'owes@example.com', 'fully_paid_at' => null]);
    $paid = journeyBooking(['status' => 'confirmed', 'contact_first_name' => 'Paid', 'contact_email' => 'paid@example.com', 'fully_paid_at' => now()]);
    $gone = journeyBooking(['status' => 'cancelled', 'contact_first_name' => 'Gone', 'contact_email' => 'gone@example.com']);

    bookingsDesk()
        ->assertSet('filter', 'all')
        ->set('filter', 'ended')->assertSee('Gone Santos')->assertDontSee('Paid Santos')
        ->set('filter', 'live')->assertSee('Paid Santos')->assertDontSee('Gone Santos')
        ->set('filter', 'owing')->assertSee('Owes Santos')->assertDontSee('Paid Santos')->assertDontSee('Gone Santos');

    expect(Reservation::count())->toBe(4);
});

it('falls back to all when the address names a filter the tab does not have', function () {
    Livewire::actingAs(User::factory()->create(['role' => 'admin']))
        ->withQueryParams(['tab' => 'bookings', 'filter' => 'nonsense'])
        ->test(Dashboard::class)
        ->assertSet('filter', 'all');
});

it('offers to move a live booking and not one that has ended', function () {
    $live = journeyBooking(['status' => 'confirmed']);
    $ended = journeyBooking(['status' => 'cancelled', 'contact_first_name' => 'Gone', 'contact_email' => 'gone@example.com']);

    bookingsDesk()
        ->assertSeeHtml('dusk="move-booking-'.$live->id.'"')
        ->assertDontSeeHtml('dusk="move-booking-'.$ended->id.'"');
});

it('is out of reach of a host', function () {
    $host = User::factory()->create(['role' => 'host']);

    $this->actingAs($host)->get('/admin?tab=bookings')->assertNotFound();
});

/** A confirmed booking on the first of a trip's two dates, and the second. @return array{0: Reservation, 1: TripDeparture} */
function movingFixture(): array
{
    $from = journeyDeparture(['capacity' => 4, 'starts_at' => now()->addWeek()]);
    $to = TripDeparture::factory()->for($from->trip)->create(['capacity' => 4, 'starts_at' => now()->addWeeks(3)]);

    return [journeyBooking(['status' => 'confirmed', 'confirmed_at' => now(), 'expires_at' => null], $from), $to];
}

it('opens a dialog with the trip\'s other dates and none of another trip\'s', function () {
    [$booking, $to] = movingFixture();
    $elsewhere = journeyDeparture(['starts_at' => now()->addWeeks(2)], ['title' => 'Other trek']);

    bookingsDesk()->call('moveBooking', $booking->id)
        ->assertSet('movingId', $booking->id)
        ->assertSeeHtml('dusk="move-dialog"')
        ->assertSeeHtml('dusk="move-date-'.$to->id.'"')
        ->assertDontSeeHtml('dusk="move-date-'.$elsewhere->id.'"')
        ->assertSee($to->starts_at->format('D, j M Y'));
});

it('shows a date that is full as full and does not let it be picked', function () {
    [$booking, $to] = movingFixture();
    journeyBooking(['status' => 'confirmed', 'party_size' => 4], $to);

    bookingsDesk()->call('moveBooking', $booking->id)
        ->assertSee('Full')
        ->set('moveTo', (string) $to->id)
        ->call('confirmMove')
        ->assertHasErrors('moveTo')
        ->assertSet('movingId', $booking->id);

    expect($booking->fresh()->trip_departure_id)->not->toBe($to->id);
});

it('moves the booking, closes, and says so', function () {
    Mail::fake();
    [$booking, $to] = movingFixture();

    bookingsDesk()->call('moveBooking', $booking->id)
        ->set('moveTo', (string) $to->id)
        ->set('moveReason', 'The host asked to shift it')
        ->call('confirmMove')
        ->assertHasNoErrors()
        ->assertSet('movingId', null)
        ->assertDispatched('notify', 'Booking moved to '.$to->starts_at->format('D, j M Y').'.')
        ->assertSee($to->starts_at->format('j M Y'));

    expect($booking->fresh()->trip_departure_id)->toBe($to->id);
    Mail::assertSent(BookingMail::class, fn ($m) => $m->kind === 'moved' && $m->reason === 'The host asked to shift it');
});

it('asks for a date before it moves anything', function () {
    [$booking] = movingFixture();

    bookingsDesk()->call('moveBooking', $booking->id)->call('confirmMove')
        ->assertHasErrors(['moveTo' => 'required'])->assertSee('Pick a date.');
});

it('says what went wrong when the date filled while the dialog was open', function () {
    [$booking, $to] = movingFixture();
    $desk = bookingsDesk()->call('moveBooking', $booking->id)->set('moveTo', (string) $to->id);

    journeyBooking(['status' => 'confirmed', 'party_size' => 4], $to);

    $desk->call('confirmMove')->assertHasErrors('moveTo')->assertSet('movingId', $booking->id)->assertSee('does not have room');

    expect($booking->fresh()->trip_departure_id)->not->toBe($to->id);
});

it('says there is no other date when the trip has one, and offers nothing to confirm', function () {
    $only = journeyDeparture(['starts_at' => now()->addWeek()]);
    $booking = journeyBooking(['status' => 'confirmed'], $only);

    bookingsDesk()->call('moveBooking', $booking->id)
        ->assertSee('no other date')
        ->assertDontSeeHtml('dusk="confirm-move"');
});

it('opens nothing for a booking that has ended, and Cancel puts it all back', function () {
    [$booking, $to] = movingFixture();
    $ended = journeyBooking(['status' => 'cancelled', 'contact_first_name' => 'Gone', 'contact_email' => 'gone@example.com']);

    bookingsDesk()->call('moveBooking', $ended->id)->assertSet('movingId', null)
        ->call('moveBooking', $booking->id)->set('moveTo', (string) $to->id)->set('moveReason', 'x')
        ->call('cancelMove')
        ->assertSet('movingId', null)->assertSet('moveTo', '')->assertSet('moveReason', '');
});

it('keeps the reason to a short note', function () {
    [$booking, $to] = movingFixture();

    bookingsDesk()->call('moveBooking', $booking->id)->set('moveTo', (string) $to->id)
        ->set('moveReason', str_repeat('a', 201))->call('confirmMove')
        ->assertHasErrors('moveReason');
});

// A schedule's date is a date, not a moment: the wizard stores it at midnight. Reading it as a moment in Manila put a later one on the next
// day, on the admin's pages only, and made the date tests above pass or fail with the hour they were run.
it('prints a schedule on the date it is stored with, however late in that day', function () {
    $booking = journeyBooking(['status' => 'confirmed', 'confirmed_at' => now(), 'expires_at' => null],
        journeyDeparture(['starts_at' => now()->addWeek()->setTime(20, 0)]));
    $stored = $booking->departure->starts_at;

    bookingsDesk()->assertSee($stored->format('j M Y'))
        ->set('tab', 'trips')->assertSee($stored->format('j M Y'));

    $other = TripDeparture::factory()->for($booking->departure->trip)->create(['capacity' => 4, 'starts_at' => $stored->copy()->addWeeks(2)]);

    bookingsDesk()->call('moveBooking', $booking->id)->assertSee($other->starts_at->format('D, j M Y'));
});
