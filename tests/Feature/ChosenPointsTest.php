<?php

use App\Livewire\Reservations\Register;
use App\Mail\BookingMail;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripMeetup;
use App\Models\User;
use App\Support\Ics;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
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

/** A confirmed booking on a trip with two pickups (Cubao, Baguio) and two drop-offs, that chose the second of each. */
function bookedWithChoice(bool $choose = true): Reservation
{
    $trip = Trip::factory()->create(['status' => 'published', 'meetup_point' => 'Old line']);
    $departure = TripDeparture::factory()->create(['trip_id' => $trip->id, 'capacity' => 10, 'starts_at' => now()->addWeek()]);
    point($trip, 'pickup', 'Cubao pickup', 0);
    $baguio = TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 1, 'label' => 'Baguio pickup', 'time' => '05:30', 'address' => 'Session Road', 'lat' => 16.4, 'lng' => 120.6]);
    point($trip, 'dropoff', 'Cubao drop-off', 0);
    $manila = point($trip, 'dropoff', 'Manila drop-off', 1);

    $booking = Reservation::factory()->create([
        'trip_departure_id' => $departure->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'contact_email' => 'ada@example.com',
        'pickup_id' => $choose ? $baguio->id : null, 'dropoff_id' => $choose ? $manila->id : null,
    ]);
    ReservationParticipant::factory()->for($booking)->create(['position' => 0, 'pass_code' => 'TRA-'.strtoupper(Str::random(12))]);

    return $booking->fresh();
}

it('lists only the chosen pickup and drop-off on the booking page, and every point for a booking that chose none', function () {
    $this->get(route('reservations.show', bookedWithChoice()->public_token))->assertOk()
        ->assertSee('Baguio pickup')->assertSee('Manila drop-off')
        ->assertDontSee('Cubao pickup')->assertDontSee('Cubao drop-off');

    $this->get(route('reservations.show', bookedWithChoice(false)->public_token))->assertOk()
        ->assertSee('Cubao pickup')->assertSee('Baguio pickup')->assertSee('Cubao drop-off')->assertSee('Manila drop-off');
});

it('names only the chosen pickup on the check-in pass', function () {
    $booking = bookedWithChoice();
    $participant = $booking->participants->first();

    $html = (string) $this->blade('<x-check-in-pass :participant="$p" :reservation="$r" />', ['p' => $participant, 'r' => $booking]);

    expect($html)->toContain('Baguio pickup')->not->toContain('Cubao pickup');
});

it('names only the chosen pickup in the booking emails', function (string $kind) {
    Mail::to('ada@example.com')->send(new BookingMail(bookedWithChoice(), $kind));

    $html = app('mail.manager')->mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getHtmlBody();

    expect($html)->toContain('Baguio pickup')->not->toContain('Cubao pickup');
})->with(['booked', 'confirmed', 'pre_trip']);

it('puts only the chosen pickup in the calendar invite', function () {
    $ics = preg_replace("/\r\n[ \t]/", '', Ics::single(bookedWithChoice(), 'trips'));

    expect($ics)->toContain('LOCATION:Baguio pickup\\, Session Road')->toContain('GEO:16.4;120.6')
        ->toContain('Meet at 05:30\\, Baguio pickup')->not->toContain('Cubao pickup');
});

it('asks for the points on a group booking too, where the booker card steps aside', function () {
    $trip = $this->trip;
    point($trip, 'pickup', 'Cubao', 0);
    point($trip, 'pickup', 'Baguio', 1);
    point($trip, 'dropoff', 'Cubao drop', 0);
    point($trip, 'dropoff', 'Manila drop', 1);

    $form = readyForm($trip)->set('partySize', 2)->set('bookerIsTraveling', true)
        ->assertSee('Where will you join')->assertSeeHtml('dusk="choose-points"');

    $form->call('review')->assertHasErrors(['pickupId' => 'required', 'dropoffId' => 'required'])
        ->assertSee('Choose where you will join the trip.');
});
