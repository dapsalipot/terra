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
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * A date's card on My trips reads as sentences: how full, what it has brought in, and how many proofs of payment wait on it, with
 * the roster and Edit on the card and the public page and the share link behind one more button.
 *
 * The page is the trips down the left and one trip open on the right, so a host with ten trips sees all ten and the dates of one.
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

    // One trip is open at a time: its dates are the ones with buttons.
    Livewire::actingAs($host)->test(Index::class)
        ->set('open', 'solo-'.$mine->id)->assertDontSeeHtml('dusk="review-'.$mine->id.'"')
        ->set('open', 'solo-'.$other->id)->assertSeeHtml('dusk="review-'.$other->id.'"');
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

/** The markup of the list of trips down the side of the page. */
function datesList(string $html): string
{
    return preg_replace('/\s+/', ' ', trim(strip_tags(Str::between($html, 'aria-label="Your trips"', '</nav>'))));
}

it('lists every trip on the tab down the side, with its schedules, its next date and the proofs waiting on it', function () {
    $host = datesHost();
    datesTrip($host, 'Alpha Climb');
    $bravo = datesTrip($host, 'Bravo Hike');
    datesBooking($bravo);
    datesBooking($bravo);

    $list = datesList(Livewire::actingAs($host)->test(Index::class)->html());

    expect($list)->toContain('Alpha Climb')->toContain('Bravo Hike')
        ->toContain('1 schedule · next '.now()->addMonth()->format('j M'))
        ->toContain('2 to review');
    // Only the trip with proofs waiting on it carries the badge.
    expect(substr_count($list, 'to review'))->toBe(1);
});

it('opens the first trip, the one asked for, and the first again when the one asked for is not there', function () {
    $host = datesHost();
    $soon = datesTrip($host, 'Soon Trip');
    $later = datesTrip($host, 'Later Trip');
    $later->departure->update(['starts_at' => now()->addMonths(2), 'ends_at' => now()->addMonths(2)->addDays(2)]);
    $strangers = datesTrip(datesHost(), 'Not Mine');

    Livewire::actingAs($host)->test(Index::class)
        ->assertSeeHtml('dusk="roster-'.$soon->id.'"')->assertDontSeeHtml('dusk="roster-'.$later->id.'"')
        ->set('open', 'solo-'.$later->id)
        ->assertSeeHtml('dusk="roster-'.$later->id.'"')->assertDontSeeHtml('dusk="roster-'.$soon->id.'"')
        // not on this host's tab: another host's trip, or one that is not there at all
        ->set('open', 'solo-'.$strangers->id)->assertSeeHtml('dusk="roster-'.$soon->id.'"')->assertDontSee('Not Mine')
        ->set('open', 'solo-999999')->assertSeeHtml('dusk="roster-'.$soon->id.'"');
});

it('marks the open trip in the list, and only that one', function () {
    $host = datesHost();
    $soon = datesTrip($host, 'Soon Trip');
    $later = datesTrip($host, 'Later Trip');
    $later->departure->update(['starts_at' => now()->addMonths(2), 'ends_at' => now()->addMonths(2)->addDays(2)]);

    $page = Livewire::actingAs($host)->test(Index::class)->set('open', 'solo-'.$later->id);

    expect($page->html())->toMatch('/id="rail-solo-'.$later->id.'"[^>]*aria-current="true"/')
        ->and(substr_count($page->html(), 'aria-current="true"'))->toBe(1);
});

it('shows a phone the list until a trip is chosen, then that trip', function () {
    $host = datesHost();
    $trip = datesTrip($host);
    $screens = function ($page) {
        preg_match('/<nav[^>]*aria-label="Your trips"[^>]*>/', $page->html(), $list);
        preg_match('/<section[^>]*aria-labelledby="offering-title-[^"]*"[^>]*>/', $page->html(), $open);
        // the chips and the search narrow the list, so they go with it
        preg_match('/<div[^>]*dusk="list-controls"[^>]*>/', $page->html(), $controls);

        return [$list[0] ?? '', $open[0] ?? '', $controls[0] ?? ''];
    };

    $page = Livewire::actingAs($host)->test(Index::class);
    [$list, $open, $controls] = $screens($page);
    expect($list)->not->toContain('max-lg:hidden')->and($open)->toContain('max-lg:hidden')->and($controls)->not->toContain('max-lg:hidden');

    $page->set('open', 'solo-'.$trip->id);
    [$list, $open, $controls] = $screens($page);
    expect($list)->toContain('max-lg:hidden')->and($open)->not->toContain('max-lg:hidden')->and($controls)->toContain('max-lg:hidden');
});

it('makes each trip chosen its own history entry, so a phone goes back to the list', function () {
    $trip = datesTrip(datesHost());

    expect(Livewire::actingAs($trip->host)->test(Index::class)->html())->toContain('&quot;as&quot;:&quot;trip&quot;,&quot;use&quot;:&quot;push&quot;');
});
