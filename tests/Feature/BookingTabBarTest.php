<?php

use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripMeetup;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Support\Str;

/** A confirmed, unpaid booking on a trip with a pickup and a drop-off, one traveller with a pass. */
function tabbedBooking(?User $joiner, array $overrides = [], bool $withPoints = true, bool $withPass = true): Reservation
{
    $host = User::factory()->create(['role' => 'host']);
    HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'price' => 2000]);
    $departure = TripDeparture::factory()->for($trip)->create(['capacity' => 10, 'starts_at' => now()->addWeek()]);

    if ($withPoints) {
        TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 0, 'label' => 'Cubao terminal', 'time' => '22:00']);
        TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'dropoff', 'position' => 0, 'label' => 'Baguio drop', 'address' => 'Session Road']);
    }

    $reservation = Reservation::factory()->for($departure, 'departure')->create(array_merge([
        'joiner_id' => $joiner?->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'party_size' => 1,
    ], $overrides));

    ReservationParticipant::factory()->for($reservation)->create([
        'position' => 1, 'is_booker' => true, 'pass_code' => $withPass ? 'TRA-TABBOOKING01' : null,
    ]);

    return $reservation;
}

/** The booking page's own jump targets as [label => [id, tabindex, open]], in page order: what the Actions tray lists. */
function jumpTargets(string $html): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $targets = [];

    foreach ((new DOMXPath($dom))->query('//*[@data-jump]') as $el) {
        $targets[$el->getAttribute('data-jump')] = [
            'id' => $el->getAttribute('id'),
            'tabindex' => $el->getAttribute('tabindex'),
            'open' => $el->getAttribute('data-jump-open'),
        ];
    }

    return $targets;
}

it('puts the tab bar on a joiner\'s booking, with Home lit and no Menu button', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $reservation = tabbedBooking($joiner);

    $this->actingAs($joiner)->get(route('reservations.show', ['token' => $reservation->public_token]))
        ->assertOk()
        ->assertSee('data-tabbar="site"', false)
        ->assertDontSee('dusk="site-menu"', false)
        ->assertDontSee('dusk="menu-sheet"', false)
        ->assertSee('dusk="actions-sheet"', false)
        ->assertSeeHtml('dusk="tab-home"');

    expect($this->actingAs($joiner)->get(route('reservations.show', ['token' => $reservation->public_token]))->getContent())
        ->toMatch('/aria-current="page"\s+dusk="tab-home"/');
});

it('puts the bar on a guest\'s booking too, ending on a way to log in', function () {
    $reservation = tabbedBooking(null);

    $this->get(route('reservations.show', ['token' => $reservation->public_token]))
        ->assertOk()
        ->assertSee('data-tabbar="site"', false)
        ->assertSee('dusk="tab-login"', false);
});

it('marks each detail section as somewhere the Actions tray can jump to, and focus', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $reservation = tabbedBooking($joiner);

    $html = $this->actingAs($joiner)->get(route('reservations.show', ['token' => $reservation->public_token]))->assertOk()->getContent();
    $targets = jumpTargets($html);

    expect(array_keys($targets))->toBe(['Trip & payment', 'Who\'s going', 'Pay PHP 2,000', 'Check-in pass', 'Where to meet', 'Calendar & link']);

    // a section is reached by its id and can take the focus; a sheet is opened by an event instead
    foreach ($targets as $label => $t) {
        if ($t['open'] !== '') {
            expect($t['id'], $label)->toBe('');

            continue;
        }

        expect($t['id'], $label)->not->toBe('')
            ->and($t['tabindex'], $label)->toBe('-1')
            ->and(substr_count($html, 'id="'.$t['id'].'"'), $label)->toBe(1);
    }

    expect($targets['Pay PHP 2,000']['open'])->toBe('open-pay');
});

it('lists only the sections this booking has', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    // requested, not yet granted: nothing to pay, no pass yet, and a trip with no pickup or drop-off
    $reservation = tabbedBooking($joiner, ['status' => 'pending', 'confirmed_at' => null], withPoints: false, withPass: false);

    $html = $this->actingAs($joiner)->get(route('reservations.show', ['token' => $reservation->public_token]))->assertOk()->getContent();

    expect(array_keys(jumpTargets($html)))->toBe(['Trip & payment', 'Who\'s going', 'Calendar & link']);
});

it('has the tray list the jump targets above the site links', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $reservation = tabbedBooking($joiner);

    $html = $this->actingAs($joiner)->get(route('reservations.show', ['token' => $reservation->public_token]))->assertOk()->getContent();
    $tray = Str::after($html, 'dusk="actions-sheet"');

    expect($tray)->toContain('dusk="jump-list"')
        ->and(strpos($tray, 'dusk="jump-list"'))->toBeLessThan(strpos($tray, route('my.map')));
});

it('swaps Pay for Proof sent once the receipt is with the host', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $reservation = tabbedBooking($joiner);
    app(ReservationService::class)->submitPayment($reservation, ['reference_no' => '9021']);

    $targets = jumpTargets($this->actingAs($joiner)->get(route('reservations.show', ['token' => $reservation->public_token]))->assertOk()->getContent());

    expect($targets)->toHaveKey('Proof sent')
        ->and($targets['Proof sent']['open'])->toBe('open-proof')
        ->and(array_keys($targets))->not->toContain('Pay PHP 2,000');
});
