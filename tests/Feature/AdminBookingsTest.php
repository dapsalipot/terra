<?php

use App\Livewire\Admin\Dashboard;
use App\Models\Reservation;
use App\Models\User;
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
