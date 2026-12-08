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
 * A payment deadline in the wizard is "no deadline", "after I confirm", "on trip day" or a number of days before the trip.
 * There is no calendar date to type: the wizard publishes one trip per date from a single form, so a typed date would be
 * the deadline of every run. On trip day is stored as zero days before.
 */

function dayHost(): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'host'.Str::random(8)]);
    HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

    return $host;
}

/** The wizard at its pricing step, with a stop and a title chosen and the price settings applied. */
function dayWizard(User $host, array $set = [])
{
    $test = Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', Place::factory()->create()->id)
        ->set('title', 'Two Dates Trip')
        ->call('goToStep', 5);

    foreach ($set as $key => $value) {
        $test->set($key, $value);
    }

    return $test;
}

/** Carry the wizard on from its pricing step and publish it for these dates. */
function publishOn($test, array $dates)
{
    return $test
        ->set('departures', array_map(fn ($date) => ['starts_at' => $date, 'ends_at' => '', 'capacity' => 10], $dates))
        ->call('next')
        ->call('publish');
}

it('offers no deadline, after I confirm, on trip day, or days before, and no calendar date', function () {
    dayWizard(dayHost(), ['price' => '3000', 'deposit' => '900', 'confirmMode' => 'manual'])
        ->assertSee('No deadline')
        ->assertSee('After I confirm')
        ->assertSee('On trip day')
        ->assertSee('Before the trip')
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

it('asks how many days, and says it in the schedule, once days before the trip is chosen', function () {
    dayWizard(dayHost(), ['price' => '3000', 'fullDueMode' => 'before'])
        ->assertSeeHtml('dusk="full-days"')
        ->assertDontSee('Due by the end of the day each date starts')
        ->set('fullDueDays', '7')
        ->assertSee('7 days before the trip')
        ->set('fullDueDays', '1')
        ->assertSee('1 day before the trip');
});

it('makes every date of one publish fall due on its own trip day', function () {
    $host = dayHost();

    publishOn(dayWizard($host, ['price' => '3000', 'deposit' => '900', 'downpaymentDueMode' => 'tripday', 'fullDueMode' => 'tripday']), [
        now()->addWeeks(2)->toDateString(),
        now()->addWeeks(6)->toDateString(),
    ])->assertHasNoErrors();

    $trips = Trip::where('host_id', $host->id)->get();

    expect($trips)->toHaveCount(2)
        // one count, not a date: the day each booking works to is the one its own trip starts on
        ->and($trips->every(fn (Trip $t) => $t->downpayment_due_days_before === 0 && $t->full_payment_due_days_before === 0))->toBeTrue()
        ->and($trips->every(fn (Trip $t) => $t->downpayment_due_hours === null && $t->full_payment_due_hours === null))->toBeTrue();
});

it('stores days before the trip as the count, the same on every date it publishes', function () {
    $host = dayHost();

    publishOn(dayWizard($host, ['price' => '3000', 'deposit' => '900', 'downpaymentDueMode' => 'before', 'downpaymentDueDays' => '14', 'fullDueMode' => 'before', 'fullDueDays' => '7']), [
        now()->addWeeks(4)->toDateString(),
        now()->addWeeks(8)->toDateString(),
    ])->assertHasNoErrors();

    $trips = Trip::where('host_id', $host->id)->get();

    expect($trips)->toHaveCount(2)
        ->and($trips->every(fn (Trip $t) => $t->downpayment_due_days_before === 14 && $t->full_payment_due_days_before === 7))->toBeTrue()
        ->and($trips->every(fn (Trip $t) => $t->downpayment_due_hours === null && $t->full_payment_due_hours === null))->toBeTrue();
});

it('wants a number of days, between 1 and a year, when days before the trip is chosen', function () {
    $wizard = dayWizard(dayHost(), ['price' => '3000', 'fullDueMode' => 'before']);

    $wizard->call('next')->assertHasErrors(['fullDueDays']);
    $wizard->set('fullDueDays', '0')->call('next')->assertHasErrors(['fullDueDays']);
    $wizard->set('fullDueDays', '366')->call('next')->assertHasErrors(['fullDueDays']);
    $wizard->set('fullDueDays', 'soon')->call('next')->assertHasErrors(['fullDueDays']);
    $wizard->set('fullDueDays', '30')->call('next')->assertHasNoErrors(['fullDueDays']);
});

it('does not ask for days on a mode that does not use them', function () {
    dayWizard(dayHost(), ['price' => '3000', 'fullDueMode' => 'before', 'fullDueDays' => '', 'deposit' => '900', 'downpaymentDueMode' => 'before'])
        ->set('fullDueMode', 'tripday')
        ->set('downpaymentDueMode', 'none')
        ->call('next')
        ->assertHasNoErrors(['fullDueDays', 'downpaymentDueDays']);
});

it('keeps hours and drops the days when the host picks hours', function () {
    $host = dayHost();

    publishOn(dayWizard($host, ['price' => '3000', 'fullDueMode' => 'tripday'])
        ->set('fullDueMode', 'relative')->set('fullDueHours', '72'), [now()->addWeeks(2)->toDateString()]);

    $trip = Trip::where('host_id', $host->id)->sole();

    expect($trip->full_payment_due_hours)->toBe(72)
        ->and($trip->full_payment_due_days_before)->toBeNull();
});

it('drops a down payment deadline on a trip that takes no down payment', function () {
    $host = dayHost();

    publishOn(dayWizard($host, ['price' => '3000', 'deposit' => '900', 'downpaymentDueMode' => 'before', 'downpaymentDueDays' => '14', 'fullDueMode' => 'tripday'])
        ->set('deposit', ''), [now()->addWeeks(2)->toDateString()]);

    $trip = Trip::where('host_id', $host->id)->sole();

    // the balance deadline is now the only one, and the stale down payment one is not left to stamp onto bookings
    expect($trip->downpayment_due_days_before)->toBeNull()
        ->and($trip->full_payment_due_days_before)->toBe(0);
});

it('shows a saved deadline as chosen when the trip is edited or copied', function () {
    $host = dayHost();
    $trip = Trip::factory()->for($host, 'host')->create([
        'price' => 3000, 'deposit_amount' => 900,
        'downpayment_due_days_before' => 0, 'full_payment_due_days_before' => 10,
    ]);

    Livewire::actingAs($host)->test(Create::class, ['trip' => $trip])
        ->assertSet('downpaymentDueMode', 'tripday')
        ->assertSet('fullDueMode', 'before')
        ->assertSet('fullDueDays', '10');

    Livewire::actingAs($host)->test(Create::class, ['from' => $trip])
        ->assertSet('downpaymentDueMode', 'tripday')
        ->assertSet('fullDueMode', 'before')
        ->assertSet('fullDueDays', '10');

    $hours = Trip::factory()->for($host, 'host')->create(['price' => 3000, 'full_payment_due_hours' => 168]);

    Livewire::actingAs($host)->test(Create::class, ['trip' => $hours])
        ->assertSet('fullDueMode', 'relative')
        ->assertSet('fullDueHours', '168');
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

it('keeps the days a draft was left with', function () {
    $host = dayHost();
    TripDraft::create(['host_id' => $host->id, 'step' => 2, 'payload' => [
        'title' => 'Half done', 'price' => '3000', 'fullDueMode' => 'before', 'fullDueDays' => '5',
    ]]);

    Livewire::actingAs($host)->test(Create::class)
        ->assertSet('fullDueMode', 'before')
        ->assertSet('fullDueDays', '5');
});
