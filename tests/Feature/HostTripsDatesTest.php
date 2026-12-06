<?php

use App\Livewire\Host\Trips\Index;
use App\Models\HostProfile;
use App\Models\PaymentSubmission;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Services\ModerationService;
use Livewire\Livewire;

/*
 * A date's row on My trips reads as sentences: how full, what it has brought in, and how many proofs of payment wait on it, with
 * the roster and Edit on the row and the public page and the share link behind one more button.
 */

function datesHost(): User
{
    static $n = 0;

    $host = User::factory()->create(['role' => 'host', 'handle' => 'dateshost'.++$n]);
    HostProfile::factory()->for($host)->create([
        'currency' => 'PHP',
        'payment_methods' => [['label' => 'GCash', 'name' => 'Dates Host', 'detail' => '0917 000 0000']],
    ]);

    return $host;
}

/** A published trip of one date, priced at 1,000 a head. */
function datesTrip(User $host, string $title = 'Pulag Traverse'): Trip
{
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => $title, 'price' => 1000]);
    TripDeparture::factory()->for($trip)->create(['capacity' => 10, 'starts_at' => now()->addMonth()]);

    return $trip->fresh();
}

/** A confirmed booking of two on the trip's date, with a proof sent for it. */
function datesBooking(Trip $trip, array $payment = []): PaymentSubmission
{
    $reservation = Reservation::factory()->confirmed()->for($trip->departure, 'departure')->create(['party_size' => 2]);
    ReservationParticipant::factory()->count(2)->create(['reservation_id' => $reservation->id]);

    return PaymentSubmission::factory()->create($payment + ['reservation_id' => $reservation->id, 'submitted_at' => now()->subHour()]);
}

function datesRow(Trip $trip): string
{
    $html = Livewire::actingAs($trip->host)->test(Index::class)->html();

    return preg_replace('/\s+/', ' ', trim(strip_tags($html)));
}

it('says what a date has collected of what it is owed, and what one head costs', function () {
    $trip = datesTrip(datesHost());
    datesBooking($trip, ['confirmed_at' => now(), 'amount' => 1500]);
    datesBooking($trip);

    expect(datesRow($trip))->toContain('PHP 1,500 of 4,000 collected')->toContain('PHP 1,000 per person');
});

it('says nothing is to be collected on a date nobody has booked', function () {
    $trip = datesTrip(datesHost());

    expect(datesRow($trip))->toContain('Nothing to collect yet')->not->toContain('collected');
});

it('links a date to the proofs waiting on it, counted, and to nothing when none waits', function () {
    $host = datesHost();
    $trip = datesTrip($host);

    Livewire::actingAs($host)->test(Index::class)->assertDontSeeHtml('dusk="review-'.$trip->id.'"');

    datesBooking($trip);
    datesBooking($trip);
    datesBooking($trip, ['confirmed_at' => now(), 'amount' => 500]);

    $page = Livewire::actingAs($host)->test(Index::class)->assertSeeHtml('dusk="review-'.$trip->id.'"');

    expect(datesRow($trip))->toContain('2 payments to review');
    $page->assertSeeHtml(e(route('host.payments', ['tab' => 'payments', 'show' => 'pending', 'q' => $trip->title])));
});

it('counts only the proofs waiting on this date, and only this host\'s', function () {
    $host = datesHost();
    $mine = datesTrip($host, 'Mine');
    $other = datesTrip($host, 'Another');
    datesBooking($other);
    datesBooking(datesTrip(datesHost(), 'Somebody else'));

    Livewire::actingAs($host)->test(Index::class)
        ->assertDontSeeHtml('dusk="review-'.$mine->id.'"')
        ->assertSeeHtml('dusk="review-'.$other->id.'"');
});

it('keeps the roster and Edit on the row and the public page and the link behind one button', function () {
    $trip = datesTrip(datesHost());

    $page = Livewire::actingAs($trip->host)->test(Index::class)
        ->assertSeeHtml(['dusk="roster-'.$trip->id.'"', 'dusk="edit-'.$trip->id.'"', 'dusk="date-menu-'.$trip->id.'"', 'dusk="view-'.$trip->id.'"']);

    expect(datesRow($trip))->toContain('View public page')->toContain('Share link');
    $page->assertSeeHtml('href="'.route('trips.show', $trip).'"');
});

it('offers a taken-down date no menu, since its page is off', function () {
    $trip = datesTrip(datesHost());
    app(ModerationService::class)->unpublish($trip);

    Livewire::actingAs($trip->host)->test(Index::class)
        ->assertDontSeeHtml('dusk="date-menu-'.$trip->id.'"')
        ->assertSeeHtml('dusk="roster-'.$trip->id.'"');
});
