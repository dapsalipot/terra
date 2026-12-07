<?php

use App\Livewire\Host\Trips\Create;
use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDraft;
use App\Models\User;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * A payment deadline in the wizard is "no deadline", "after I confirm" or "on trip day". There is no calendar date to
 * type: the wizard publishes one trip per date from a single form, so a typed date would be the deadline of every run.
 */

function dayHost(): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'host'.Str::random(8)]);
    HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

    return $host;
}

/** The wizard at its trip step, with a stop chosen and the price settings applied. */
function dayWizard(User $host, array $set = [])
{
    $test = Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', Place::factory()->create()->id)
        ->call('next')
        ->set('title', 'Two Dates Trip');

    foreach ($set as $key => $value) {
        $test->set($key, $value);
    }

    return $test;
}

/** Carry the wizard on from its trip step and publish it for these dates. */
function publishOn($test, array $dates)
{
    return $test->call('next')->call('next')
        ->set('departures', array_map(fn ($date) => ['starts_at' => $date, 'ends_at' => '', 'capacity' => 10], $dates))
        ->call('next')
        ->call('publish');
}

it('offers no deadline, after I confirm, or on trip day, and no calendar date', function () {
    dayWizard(dayHost(), ['price' => '3000', 'deposit' => '900'])
        ->assertSee('No deadline')
        ->assertSee('After I confirm')
        ->assertSee('On trip day')
        ->assertDontSee('On a date')
        ->assertDontSeeHtml('type="date" dusk="full-date"')
        ->assertDontSeeHtml('type="date" dusk="downpayment-date"');
});

it('says when it is due once on trip day is chosen, in the schedule beside it too', function () {
    dayWizard(dayHost(), ['price' => '3000', 'fullDueMode' => 'relative'])
        ->assertDontSee('Due by the end of the day each date starts')
        ->set('fullDueMode', 'tripday')
        ->assertSee('Due by the end of the day each date starts')
        ->assertSee('on trip day');
});

it('makes every date of one publish fall due on its own trip day', function () {
    $host = dayHost();

    publishOn(dayWizard($host, ['price' => '3000', 'deposit' => '900', 'downpaymentDueMode' => 'tripday', 'fullDueMode' => 'tripday']), [
        now()->addWeeks(2)->toDateString(),
        now()->addWeeks(6)->toDateString(),
    ])->assertHasNoErrors();

    $trips = Trip::where('host_id', $host->id)->get();

    expect($trips)->toHaveCount(2)
        ->and($trips->every(fn (Trip $t) => $t->downpayment_due_on_trip_day && $t->full_payment_due_on_trip_day))->toBeTrue()
        // one flag, not a date: the date each booking works to is the one its own trip starts on
        ->and($trips->every(fn (Trip $t) => $t->downpayment_due_hours === null && $t->full_payment_due_hours === null))->toBeTrue()
        ->and($trips->every(fn (Trip $t) => $t->downpayment_due_at === null && $t->full_payment_due_at === null))->toBeTrue();
});

it('keeps hours and drops the trip day when the host picks hours', function () {
    $host = dayHost();

    publishOn(dayWizard($host, ['price' => '3000', 'fullDueMode' => 'tripday'])
        ->set('fullDueMode', 'relative')->set('fullDueHours', '72'), [now()->addWeeks(2)->toDateString()]);

    $trip = Trip::where('host_id', $host->id)->sole();

    expect($trip->full_payment_due_hours)->toBe(72)
        ->and($trip->full_payment_due_on_trip_day)->toBeFalse();
});

it('drops a down payment deadline on a trip that takes no down payment', function () {
    $host = dayHost();

    publishOn(dayWizard($host, ['price' => '3000', 'deposit' => '900', 'downpaymentDueMode' => 'tripday', 'fullDueMode' => 'tripday'])
        ->set('deposit', ''), [now()->addWeeks(2)->toDateString()]);

    $trip = Trip::where('host_id', $host->id)->sole();

    // the balance deadline is now the only one, and the stale down payment one is not left to stamp onto bookings
    expect($trip->downpayment_due_on_trip_day)->toBeFalse()
        ->and($trip->full_payment_due_on_trip_day)->toBeTrue();
});

it('shows a saved trip-day deadline as chosen when the trip is edited or copied', function () {
    $host = dayHost();
    $trip = Trip::factory()->for($host, 'host')->create([
        'price' => 3000, 'deposit_amount' => 900,
        'downpayment_due_on_trip_day' => true, 'full_payment_due_hours' => 168,
    ]);

    Livewire::actingAs($host)->test(Create::class, ['trip' => $trip])
        ->assertSet('downpaymentDueMode', 'tripday')
        ->assertSet('fullDueMode', 'relative')
        ->assertSet('fullDueHours', '168');

    Livewire::actingAs($host)->test(Create::class, ['from' => $trip])
        ->assertSet('downpaymentDueMode', 'tripday');
});

it('reads a draft from when a deadline could be a typed date as on trip day', function () {
    $host = dayHost();
    TripDraft::create(['host_id' => $host->id, 'step' => 2, 'payload' => [
        'title' => 'Old draft', 'price' => '3000',
        'fullDueMode' => 'fixed', 'fullDueDate' => '2027-01-15',
        'downpaymentDueMode' => 'none',
    ]]);

    Livewire::actingAs($host)->test(Create::class)
        ->assertSet('title', 'Old draft')
        ->assertSet('fullDueMode', 'tripday')
        ->assertSet('downpaymentDueMode', 'none');
});
