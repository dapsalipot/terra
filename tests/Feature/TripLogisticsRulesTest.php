<?php

use App\Livewire\Host\Trips\Create;
use App\Models\Trip;
use App\Services\ReservationService;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/*
 * The wizard's third step takes the date and the room. A trip dated in the past is never listed and cannot be booked, and
 * a limit below the seats already held would leave a trip fuller than its own limit.
 */

it('refuses a start date that has already come', function (string $date) {
    $this->travelTo('2026-12-03 10:00:00');
    $host = newWizardHost();

    $form = wizardAtReview($host)->set('departures.0.starts_at', $date)->call('publish');

    $form->assertHasErrors(['departures.0.starts_at']);
    expect($form->errors()->first('departures.0.starts_at'))->toBe('Pick a date after today: a trip that has already started cannot be booked.')
        ->and(Trip::count())->toBe(0);
})->with([
    'yesterday' => '2026-12-02',
    'a month ago' => '2026-11-03',
    'today, which opened at midnight' => '2026-12-03',
]);

it('takes tomorrow, and a date several weeks on', function (string $date) {
    $this->travelTo('2026-12-03 10:00:00');

    $trips = publishViaWizard(['departures.0.starts_at' => $date]);

    expect($trips)->toHaveCount(1);
})->with(['tomorrow' => '2026-12-04', 'next spring' => '2027-03-14']);

it('checks every date, not just the first', function () {
    $this->travelTo('2026-12-03 10:00:00');

    wizardAtReview(newWizardHost(), dates: 2)->set('departures.1.starts_at', '2026-11-20')->call('publish')
        ->assertHasErrors(['departures.1.starts_at'])
        ->assertHasNoErrors(['departures.0.starts_at']);

    expect(Trip::count())->toBe(0);
});

it('leaves the date of a trip people can book alone when it is edited, even once it has passed', function () {
    $trip = publishViaWizard(['departures.0.capacity' => 6])->sole();
    $trip->departure->update(['starts_at' => now()->subWeek(), 'ends_at' => now()->subDays(6)]);

    // The date is locked in an edit and was never the host's to change here.
    saveTripEdit($trip, ['departures.0.capacity' => 8]);

    expect($trip->fresh()->departure->capacity)->toBe(8);
});

/** A trip made in the wizard with room for `$capacity` and `$held` seats of it booked. */
function tripWithSeatsHeld(int $capacity, int $held): Trip
{
    $trip = publishViaWizard(['departures.0.capacity' => $capacity])->sole();
    app(ReservationService::class)->reserve($trip->departure, ['guest_name' => 'Ana Cruz', 'party_size' => $held]);

    return $trip;
}

it('refuses a limit below the seats already held, and says how many', function () {
    Mail::fake();
    $trip = tripWithSeatsHeld(capacity: 6, held: 4);

    $form = Livewire::actingAs($trip->host)->test(Create::class, ['trip' => $trip->fresh()])
        ->set('departures.0.capacity', 3)
        ->call('publish');

    $form->assertHasErrors(['departures.0.capacity']);
    expect($form->errors()->first('departures.0.capacity'))->toBe('4 seats are held by bookings already, so this cannot go below 4.')
        ->and($trip->fresh()->departure->capacity)->toBe(6);
});

it('takes a limit equal to the seats held, and counts only the seats still held', function () {
    Mail::fake();
    $trip = tripWithSeatsHeld(capacity: 6, held: 4);

    saveTripEdit($trip, ['departures.0.capacity' => 4]);
    expect($trip->fresh()->departure->capacity)->toBe(4);

    // Let go of those seats, and the limit can fall to what is left.
    $trip->departure->reservations->each(fn ($r) => app(ReservationService::class)->cancel($r, 'Cancelled by your host'));
    saveTripEdit($trip, ['departures.0.capacity' => 2]);

    expect($trip->fresh()->departure->capacity)->toBe(2);
});
