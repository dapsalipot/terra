<?php

use App\Exceptions\TripOnHoldException;
use App\Livewire\Host\Trips\Create;
use App\Livewire\Host\Trips\Index;
use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Services\RegistrationService;
use App\Support\PaymentDetails;
use Livewire\Livewire;

/*
 * A joiner pays the host directly, so a trip with nowhere to send the money is not one to show anybody. Until its host has
 * saved a payment method with a name, an account number and the name on the account, their trips are on hold: out of every
 * listing and not open to the public by link or to new bookings. The host still sees them, and anyone who already booked
 * keeps their booking page.
 */

const GATE_READY = [['label' => 'GCash', 'name' => 'Juan Dela Cruz', 'detail' => '0917 000 0000', 'qr' => null]];

function gateHost(?array $methods = GATE_READY, string $handle = 'gatehost'): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => $handle]);
    HostProfile::factory()->for($host)->create(['payment_methods' => $methods]);

    return $host;
}

/** A published trip of the host's, with one open date a week out. */
function gateTrip(User $host): Trip
{
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => 'Gatekept Zephyr Traverse']);
    TripDeparture::factory()->create(['trip_id' => $trip->id, 'starts_at' => now()->addWeek(), 'capacity' => 10]);

    return $trip;
}

it('calls a host ready once one method has a name, a number and the name on the account', function () {
    expect(PaymentDetails::complete(GATE_READY))->toBeTrue()
        // a QR is a convenience, never a requirement
        ->and(PaymentDetails::complete([['label' => 'GCash', 'name' => 'Juan', 'detail' => '0917', 'qr' => 'qr/x.png']]))->toBeTrue()
        // one good method is enough, whatever else sits beside it
        ->and(PaymentDetails::complete([['label' => 'Maya', 'name' => '', 'detail' => ''], ...GATE_READY]))->toBeTrue();
});

it('is not ready while any of the three is missing, or the box is blank', function (?array $methods) {
    expect(PaymentDetails::complete($methods))->toBeFalse();
})->with([
    'nothing saved' => [null],
    'an empty list' => [[]],
    'no account name' => [[['label' => 'GCash', 'detail' => '0917 000 0000']]],
    'no number' => [[['label' => 'GCash', 'name' => 'Juan', 'detail' => '']]],
    'no method name' => [[['label' => '', 'name' => 'Juan', 'detail' => '0917']]],
    'only spaces' => [[['label' => '  ', 'name' => ' ', 'detail' => '   ']]],
    'half a method in each of two' => [[['label' => 'GCash', 'name' => '', 'detail' => '0917'], ['label' => '', 'name' => 'Juan', 'detail' => '0918']]],
]);

it('names what is still missing, on the method that is closest to done', function () {
    expect(PaymentDetails::missing(GATE_READY))->toBe([])
        ->and(PaymentDetails::missing(null))->toBe(['payment method'])
        ->and(PaymentDetails::missing([['label' => '', 'name' => '', 'detail' => '']]))->toBe(['payment method'])
        ->and(PaymentDetails::missing([['label' => 'GCash', 'detail' => '0917']]))->toBe(['account name'])
        ->and(PaymentDetails::missing([['label' => 'GCash'], ['label' => 'Maya', 'detail' => '0918']]))->toBe(['account name']);
});

it('keeps the stored flag in step with the methods, whenever the profile is saved', function () {
    $profile = HostProfile::factory()->for(User::factory()->create(['role' => 'host']))->create(['payment_methods' => GATE_READY]);

    expect($profile->fresh()->payments_ready)->toBeTrue();

    $profile->update(['payment_methods' => [['label' => 'GCash', 'detail' => '0917']]]);
    expect($profile->fresh()->payments_ready)->toBeFalse();

    $profile->update(['payment_methods' => GATE_READY]);
    expect($profile->fresh()->payments_ready)->toBeTrue();
});

it('lists a ready host\'s trip and holds back one with no way to be paid', function () {
    $ready = gateTrip(gateHost(GATE_READY, 'readyhost'));
    $held = gateTrip(gateHost([['label' => 'GCash', 'detail' => '0917']], 'heldhost'));
    $none = gateTrip(gateHost(null, 'nonehost'));

    $listed = Trip::listed()->pluck('id');

    expect($listed)->toContain($ready->id)->not->toContain($held->id)->not->toContain($none->id);
});

it('holds a host with no profile at all, and says so on the trip', function () {
    $host = User::factory()->create(['role' => 'host']);
    $trip = Trip::factory()->published()->create(['host_id' => $host->id]);

    expect($trip->isOnHold())->toBeTrue()
        ->and(Trip::listed()->pluck('id'))->not->toContain($trip->id)
        ->and(gateTrip(gateHost())->isOnHold())->toBeFalse();
});

it('lists the trip again the moment the details are saved', function () {
    $host = gateHost(null);
    $trip = gateTrip($host);

    expect(Trip::listed()->pluck('id'))->not->toContain($trip->id);

    $host->hostProfile->update(['payment_methods' => GATE_READY]);

    expect(Trip::listed()->pluck('id'))->toContain($trip->id);
});

it('keeps a held trip out of the trips page and the home page, whoever is asking', function () {
    $trip = gateTrip(gateHost(null));

    $this->get(route('trips.index'))->assertOk()->assertDontSee($trip->title);
    $this->actingAs($trip->host)->get(route('trips.index'))->assertOk()->assertDontSee($trip->title);
});

it('shows the host their own held trip on their own page, but the public nothing', function () {
    $host = gateHost(null);
    $trip = gateTrip($host);

    $this->get(route('hosts.show', $host))->assertOk()->assertDontSee($trip->title);
    $this->actingAs($host)->get(route('hosts.show', $host))->assertOk()->assertSee($trip->title);
});

it('turns the public away from a held trip\'s page and its join page', function () {
    $trip = gateTrip(gateHost(null));

    $this->get(route('trips.show', $trip))->assertNotFound();
    $this->get(route('trips.join', $trip))->assertNotFound();
});

it('lets the host, an admin and someone who already booked open a held trip', function () {
    $host = gateHost(null);
    $trip = gateTrip($host);
    $booker = User::factory()->create(['role' => 'joiner']);
    Reservation::factory()->create(['trip_departure_id' => $trip->departures()->first()->id, 'joiner_id' => $booker->id, 'status' => 'confirmed']);

    $this->actingAs($host)->get(route('trips.show', $trip))->assertOk();
    $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('trips.show', $trip))->assertOk();
    $this->actingAs($booker)->get(route('trips.show', $trip))->assertOk();
    $this->actingAs(User::factory()->create(['role' => 'joiner']))->get(route('trips.show', $trip))->assertNotFound();
});

it('refuses a new booking on a held trip even when the form was already open', function () {
    $trip = gateTrip(gateHost(null));

    expect(fn () => app(RegistrationService::class)->register($trip->departures()->first(), [
        'party_size' => 1,
        'contact' => ['first_name' => 'Ada', 'middle_name' => null, 'last_name' => 'Reyes', 'email' => 'ada@example.com', 'phone' => '09171234567'],
        'booker_is_traveling' => true,
        'participants' => [['first_name' => 'Ada', 'last_name' => 'Reyes', 'birthday' => '1998-04-02', 'gender' => 'female']],
        'create_account' => false,
        'actor' => null,
    ]))->toThrow(TripOnHoldException::class);

    expect(Reservation::count())->toBe(0);
});

it('leaves a booking that was made before the hold exactly as it was', function () {
    $host = gateHost();
    $trip = gateTrip($host);
    $reservation = Reservation::factory()->create(['trip_departure_id' => $trip->departures()->first()->id, 'status' => 'confirmed']);

    $host->hostProfile->update(['payment_methods' => null]);

    $this->get(route('reservations.show', ['token' => $reservation->public_token]))->assertOk();
});

it('marks a held trip as not live on My trips, and says what to add', function () {
    $host = gateHost(null);
    $trip = gateTrip($host);

    Livewire::actingAs($host)->test(Index::class)
        ->assertSeeHtml('dusk="hold-banner"')
        ->assertSeeHtml('dusk="hold-chip-'.$trip->id.'"')
        ->assertSee('Not live yet')
        ->assertSee('1 published trip is hidden until then');
});

it('shows neither the banner nor the chip on My trips once the details are saved', function () {
    $host = gateHost();
    $trip = gateTrip($host);

    Livewire::actingAs($host)->test(Index::class)
        ->assertDontSeeHtml('dusk="hold-banner"')
        ->assertDontSeeHtml('dusk="hold-chip-'.$trip->id.'"')
        ->assertSee($trip->title);
});

it('warns on the wizard\'s review step that a trip will not show, and stays quiet once the details are saved', function () {
    $held = gateHost(null);
    $place = Place::factory()->create();

    $review = fn ($host) => Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', $place->id)->call('next')
        ->set('title', 'Warned Trip')->set('price', '2000')
        ->call('next')->call('next')
        ->set('departures', [['starts_at' => now()->addWeek()->toDateString(), 'ends_at' => '', 'capacity' => 10]])
        ->call('next')->call('next');

    $review($held)->assertSee('This trip will not show until you add payment details')->assertSeeHtml('dusk="hold-banner"');
    $review(gateHost(GATE_READY, 'readyreview'))->assertDontSeeHtml('dusk="hold-banner"');
});
