<?php

use App\Livewire\Reservations\Register;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripMeetup;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * A booking remembers the one pickup and the one drop-off the joiner chose from the host's list.
 */

beforeEach(function () {
    $this->trip = Trip::factory()->create(['status' => 'published', 'price' => 3500]);
    $this->departure = TripDeparture::factory()->create(['trip_id' => $this->trip->id, 'capacity' => 10, 'status' => 'open']);
    $this->joiner = User::factory()->create();
    $this->actingAs($this->joiner);
});

function point(Trip $trip, string $kind, string $label, int $position = 0): TripMeetup
{
    return TripMeetup::create(['trip_id' => $trip->id, 'kind' => $kind, 'position' => $position, 'label' => $label, 'time' => '22:00', 'address' => 'EDSA']);
}

/** The form with everything but the choice filled in. */
function readyForm(Trip $trip): Testable
{
    return Livewire::test(Register::class, ['trip' => $trip])
        ->set('contact.first_name', 'Ada')->set('contact.last_name', 'Reyes')
        ->set('contact.email', 'ada@example.com')->set('contact.phone', '09171234567')
        ->set('participants.0.emergency_contact_name', 'Rosa Reyes')
        ->set('participants.0.emergency_contact_phone', '09171112222');
}

it('asks for a pickup and a drop-off when the host listed two of each', function () {
    point($this->trip, 'pickup', 'Cubao', 0);
    point($this->trip, 'pickup', 'Baguio', 1);
    point($this->trip, 'dropoff', 'Cubao drop', 0);
    point($this->trip, 'dropoff', 'Manila drop', 1);

    readyForm($this->trip)->call('submit')
        ->assertHasErrors(['pickupId' => 'required', 'dropoffId' => 'required'])
        ->assertSee('Choose where you will join the trip.')
        ->assertSee('Choose where you will get off.');

    expect(Reservation::count())->toBe(0);
});

it('stores the pickup and the drop-off the joiner chose', function () {
    point($this->trip, 'pickup', 'Cubao', 0);
    $baguio = point($this->trip, 'pickup', 'Baguio', 1);
    point($this->trip, 'dropoff', 'Cubao drop', 0);
    $manila = point($this->trip, 'dropoff', 'Manila drop', 1);

    readyForm($this->trip)->set('pickupId', (string) $baguio->id)->set('dropoffId', (string) $manila->id)
        ->call('submit')->assertHasNoErrors()->assertRedirect();

    $booking = Reservation::sole();

    expect($booking->pickup_id)->toBe($baguio->id)->and($booking->dropoff_id)->toBe($manila->id)
        ->and($booking->pickupPoints()->pluck('label')->all())->toBe(['Baguio'])
        ->and($booking->dropoffPoints()->pluck('label')->all())->toBe(['Manila drop']);
});

it('refuses a point of another trip, and a drop-off named as a pickup', function () {
    point($this->trip, 'pickup', 'Cubao', 0);
    point($this->trip, 'pickup', 'Baguio', 1);
    $drop = point($this->trip, 'dropoff', 'Cubao drop', 0);
    $elsewhere = point(Trip::factory()->create(['status' => 'published']), 'pickup', 'Elsewhere');

    readyForm($this->trip)->set('pickupId', (string) $elsewhere->id)->call('submit')->assertHasErrors(['pickupId']);
    readyForm($this->trip)->set('pickupId', (string) $drop->id)->call('submit')->assertHasErrors(['pickupId']);

    expect(Reservation::count())->toBe(0);
});

it('records a lone pickup without asking, and asks nothing when there are no points', function () {
    $only = point($this->trip, 'pickup', 'Cubao');

    readyForm($this->trip)->assertDontSee('Where will you join')->call('submit')->assertHasNoErrors()->assertRedirect();

    expect(Reservation::sole())->pickup_id->toBe($only->id)->dropoff_id->toBeNull();

    $bare = Trip::factory()->create(['status' => 'published']);
    TripDeparture::factory()->create(['trip_id' => $bare->id, 'capacity' => 10, 'status' => 'open']);
    $this->actingAs(User::factory()->create());

    readyForm($bare)->call('submit')->assertHasNoErrors()->assertRedirect();

    expect(Reservation::latest('id')->first())->pickup_id->toBeNull()->dropoff_id->toBeNull();
});

it('shows the choice card only for a kind with two or more points', function () {
    point($this->trip, 'pickup', 'Cubao', 0);
    point($this->trip, 'pickup', 'Baguio', 1);
    point($this->trip, 'dropoff', 'Cubao drop', 0);

    Livewire::test(Register::class, ['trip' => $this->trip])
        ->assertSee('Where will you join')->assertSee('Cubao')->assertSee('Baguio')
        ->assertSeeHtml('dusk="pickup-'.$this->trip->meetups->first()->id.'"')
        ->assertDontSeeHtml('dusk="dropoff-');
});

it('falls back to every point when the chosen one is removed', function () {
    point($this->trip, 'pickup', 'Cubao', 0);
    $baguio = point($this->trip, 'pickup', 'Baguio', 1);

    readyForm($this->trip)->set('pickupId', (string) $baguio->id)->call('submit')->assertRedirect();

    $booking = Reservation::sole();
    $baguio->delete();

    expect($booking->fresh()->pickup_id)->toBeNull()
        ->and($booking->fresh()->pickupPoints()->pluck('label')->all())->toBe(['Cubao']);
});

it('keeps the choice in the draft, and drops it if the point has gone', function () {
    point($this->trip, 'pickup', 'Cubao', 0);
    $baguio = point($this->trip, 'pickup', 'Baguio', 1);

    readyForm($this->trip)->set('pickupId', (string) $baguio->id);   // saves the draft
    Livewire::test(Register::class, ['trip' => $this->trip->fresh()])->assertSet('pickupId', (string) $baguio->id);

    $baguio->delete();

    Livewire::test(Register::class, ['trip' => $this->trip->fresh()])->assertSet('pickupId', null);
});

it('shows the chosen points in the confirm sheet', function () {
    point($this->trip, 'pickup', 'Cubao', 0);
    $baguio = point($this->trip, 'pickup', 'Baguio', 1);
    point($this->trip, 'dropoff', 'Cubao drop', 0);
    $manila = point($this->trip, 'dropoff', 'Manila drop', 1);

    readyForm($this->trip)->set('pickupId', (string) $baguio->id)->set('dropoffId', (string) $manila->id)
        ->call('review')->assertSet('showReview', true)->assertSeeHtmlInOrder(['review-sheet', 'Baguio', 'Manila drop']);
});
