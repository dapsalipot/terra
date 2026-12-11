<?php

use App\Livewire\Joiner\Dashboard;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripMeetup;
use App\Models\User;
use Livewire\Livewire;

/*
 * Where to meet, on the joiner's own pages: the dashboard's next-trip card, the booking flow's summary and (below) the check-in pass.
 * Each reads the trip's real pickup points; a trip with none keeps the one-line meeting point it always had.
 */

/** A published trip with a pinned pickup at 22:00 and, when asked, a second one that is only a name. */
function spotsTrip(bool $bare = false, array $trip = []): Trip
{
    $trip = Trip::factory()->published()->create($trip + ['meetup_point' => 'Cubao terminal']);

    TripMeetup::create([
        'trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 0, 'label' => 'Cubao & Aurora',
        'time' => '22:00', 'address' => 'EDSA', 'lat' => 14.622, 'lng' => 121.053,
    ]);

    if ($bare) {
        TripMeetup::create(['trip_id' => $trip->id, 'kind' => 'pickup', 'position' => 1, 'label' => 'Baguio stop']);
    }

    return $trip->fresh();
}

it('lists each pickup with its time, address and a Directions link', function () {
    $this->blade('<x-meet-spots :trip="$trip" />', ['trip' => spotsTrip()])
        ->assertSee('Cubao &amp; Aurora', false)
        ->assertSee('22:00')
        ->assertSee('EDSA')
        ->assertSee('destination=14.622,121.053', false)
        ->assertSee('Directions');
});

it('leaves the Directions link out when asked', function () {
    $this->blade('<x-meet-spots :trip="$trip" :directions="false" />', ['trip' => spotsTrip()])
        ->assertSee('Cubao &amp; Aurora', false)
        ->assertSee('22:00')
        ->assertDontSee('Directions');
});

it('gives a pickup that is only a name no link and no empty brackets', function () {
    $html = (string) $this->blade('<x-meet-spots :trip="$trip" />', ['trip' => spotsTrip(bare: true)]);

    expect($html)->toContain('Baguio stop')
        ->and(substr_count($html, 'Directions'))->toBe(1)   // the pinned one only
        ->and($html)->not->toContain('()');
});

it('keeps the one-line meeting point when a trip has no pickup points', function () {
    $trip = Trip::factory()->published()->create(['meetup_point' => 'Jeepney stop at the market']);

    $this->blade('<x-meet-spots :trip="$trip" />', ['trip' => $trip])
        ->assertSee('Jeepney stop at the market')
        ->assertDontSee('Directions');
});

it('prints nothing when a trip has neither', function () {
    $trip = Trip::factory()->published()->create(['meetup_point' => null]);

    expect(trim((string) $this->blade('<x-meet-spots :trip="$trip" />', ['trip' => $trip])))->toBe('');
});

it('shows the pickups on the joiner dashboard next-trip card', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $trip = spotsTrip();
    $departure = TripDeparture::factory()->create(['trip_id' => $trip->id, 'capacity' => 10, 'starts_at' => now()->addWeeks(2)]);
    Reservation::factory()->create(['trip_departure_id' => $departure->id, 'joiner_id' => $joiner->id, 'status' => 'confirmed']);

    Livewire::actingAs($joiner)->test(Dashboard::class)
        ->assertSee('Meet at')
        ->assertSee('Cubao &amp; Aurora', false)
        ->assertSee('22:00')
        ->assertSee('destination=14.622,121.053', false);
});

it('shows the time and name, but no Directions, in the booking flow summary', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $trip = spotsTrip();
    TripDeparture::factory()->create(['trip_id' => $trip->id, 'capacity' => 10, 'starts_at' => now()->addWeeks(2)]);

    $this->actingAs($joiner)->get(route('trips.join', $trip))->assertOk()
        ->assertSee('Cubao &amp; Aurora', false)
        ->assertSee('22:00')
        ->assertDontSee('Directions');
});

/** The pass of a confirmed booking on $trip's departure, drawn as the booking page and the print page draw it. */
function spotsPass(?Trip $trip = null): string
{
    $booking = journeyBooking(['status' => 'confirmed', 'confirmed_at' => now()], $trip ? TripDeparture::factory()->for($trip)->create(['capacity' => 10, 'starts_at' => now()->addWeek()]) : null);
    $participant = ReservationParticipant::factory()->for($booking)->create(['position' => 0, 'first_name' => 'Ada', 'last_name' => 'Reyes', 'birthday' => '1998-04-02']);

    return (string) test()->blade('<x-check-in-pass :participant="$p" :reservation="$r" />', ['p' => $participant, 'r' => $booking->fresh()]);
}

it('lists the pickups on the check-in pass and keeps Directions out of print', function () {
    $html = spotsPass(spotsTrip());

    expect($html)->toContain('Meet at')
        ->toContain('Cubao &amp; Aurora')
        ->toContain('22:00')
        ->toContain('destination=14.622,121.053')
        ->toMatch('/print:hidden">Directions/')
        ->toContain('col-span-2');   // several pickups get the whole width of the pass
});

it('keeps the one-line meeting point on the pass when a trip has no pickups', function () {
    $html = spotsPass(Trip::factory()->published()->create(['meetup_point' => 'Jeepney stop at the market']));

    expect($html)->toContain('Meet at')->toContain('Jeepney stop at the market')->not->toContain('Directions')
        ->and($html)->not->toContain('col-span-2');   // the old four-cell grid, no extra row or empty cell
});

it('shows a dash on the pass when a trip has no meeting place at all', function () {
    $html = spotsPass(Trip::factory()->published()->create(['meetup_point' => null]));

    expect($html)->toContain('Meet at')->toContain('—')->and($html)->not->toContain('col-span-2');
});
