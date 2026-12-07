<?php

use App\Livewire\Host\Trips\Create;
use App\Models\Trip;
use Livewire\Livewire;

/*
 * A departure's dates are one range, picked in a calendar sheet the whole list shares: the first day, then the last. The calendar cannot
 * pick a last day before the first, but a draft saved under the old pair of date boxes can hold one and a payload can be tampered with,
 * so the server holds the order too.
 */

it('refuses a last day before the first, beside the dates it belongs to', function () {
    $first = now()->addWeeks(2);

    $form = wizardAtReview(newWizardHost())
        ->set('departures.0.starts_at', $first->toDateString())
        ->set('departures.0.ends_at', $first->copy()->subDay()->toDateString())
        ->call('publish');

    $form->assertHasErrors(['departures.0.ends_at'])->assertSet('step', 4);
    expect($form->errors()->first('departures.0.ends_at'))->toBe('The last day cannot be before the first day.')
        ->and(Trip::count())->toBe(0);
});

it('takes one day or a run of days', function (?int $extra) {
    $first = now()->addWeeks(2)->startOfDay();
    $last = $extra === null ? null : $first->copy()->addDays($extra)->toDateString();

    $trip = publishViaWizard([
        'departures.0.starts_at' => $first->toDateString(),
        'departures.0.ends_at' => (string) $last,
    ])->sole();

    expect($trip->departure->starts_at->toDateString())->toBe($first->toDateString())
        ->and($trip->departure->ends_at?->toDateString())->toBe($last);
})->with([
    'no last day' => null,
    'the same day' => 0,
    'two days on' => 2,
    'a month on' => 30,
]);

it('checks the last day of every date, not just the first', function () {
    $second = now()->addWeeks(3);

    wizardAtReview(newWizardHost(), dates: 2)
        ->set('departures.1.starts_at', $second->toDateString())
        ->set('departures.1.ends_at', $second->copy()->subDays(2)->toDateString())
        ->call('publish')
        ->assertHasErrors(['departures.1.ends_at'])
        ->assertHasNoErrors(['departures.0.ends_at']);

    expect(Trip::count())->toBe(0);
});

// Set on the step itself: the review step summarises the dates by reading them, and a payload no calendar could have written is not its concern.
it('names a last day it cannot read, and asks for the first day rather than comparing against nothing', function () {
    $form = wizardAtReview(newWizardHost())->call('goToStep', 4)->set('departures.0.ends_at', 'soon')->call('next');

    $form->assertHasErrors(['departures.0.ends_at'])->assertSet('step', 4);
    expect($form->errors()->first('departures.0.ends_at'))->toBe('The last day field must be a valid date.');

    wizardAtReview(newWizardHost())->call('goToStep', 4)
        ->set('departures.0.starts_at', '')
        ->set('departures.0.ends_at', now()->addWeeks(3)->toDateString())
        ->call('next')
        ->assertHasErrors(['departures.0.starts_at'])
        ->assertHasNoErrors(['departures.0.ends_at']);
});

it('does not hold an edit to the order of its locked dates', function () {
    $trip = publishViaWizard(['departures.0.capacity' => 6])->sole();
    // The dates are locked once a trip is published, so a host could not put an old pair right, and is not asked to.
    $trip->departure->update(['starts_at' => now()->addWeek(), 'ends_at' => now()->addDays(2)]);

    saveTripEdit($trip, ['departures.0.capacity' => 8]);

    expect($trip->fresh()->departure->capacity)->toBe(8);
});

it('tells the page which row it added, so the calendar can open on it', function () {
    Livewire::actingAs(newWizardHost())->test(Create::class)
        ->call('addDeparture')
        ->assertDispatched('departure-added', index: 1)
        ->call('addDeparture')
        ->assertDispatched('departure-added', index: 2);
});

it('draws each date as one field and a head count, with one calendar for the whole list', function () {
    $form = wizardAtReview(newWizardHost(), dates: 2)->call('goToStep', 4);

    $form->assertSeeHtml('dusk="dep-0-dates"')
        ->assertSeeHtml('dusk="dep-1-dates"')
        ->assertSeeHtml('dusk="dep-0-capacity"')
        ->assertSeeHtml('dusk="dep-0-remove"')
        ->assertSeeHtml('dusk="dep-1-remove"')
        ->assertDontSeeHtml('type="date"');

    expect(substr_count($form->html(), 'data-date-sheet'))->toBe(1);
});

it('gives a lone date no remove button', function () {
    wizardAtReview(newWizardHost())->call('goToStep', 4)
        ->assertSeeHtml('dusk="dep-0-dates"')
        ->assertDontSeeHtml('dusk="dep-0-remove"');
});

it('shows a date people can book as fixed text, with no calendar to change it', function () {
    $trip = publishViaWizard()->sole();

    $form = Livewire::actingAs($trip->host)->test(Create::class, ['trip' => $trip->fresh()])->call('goToStep', 4);

    $form->assertSee('This date is fixed')->assertDontSeeHtml('dusk="dep-0-dates"');
    expect($form->html())->not->toContain('data-date-sheet');
});
