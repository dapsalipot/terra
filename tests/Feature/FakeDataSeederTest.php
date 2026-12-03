<?php

use App\Livewire\Reservations\Register;
use App\Mail\BookingMail;
use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\Visibility;
use App\Support\VisitedProvinces;
use Database\Seeders\DemoSeeder;
use Database\Seeders\FakeDataSeeder;
use Database\Seeders\PlaceSeeder;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/**
 * A seeder is code that only ever runs by hand, which is exactly the code that rots quietly.
 * These run a small world and check the shape of what comes out.
 */
function seedSmallWorld(): void
{
    (new PlaceSeeder)->run();

    $seeder = new FakeDataSeeder;
    $seeder->hosts = 3;
    $seeder->joiners = 12;
    $seeder->tripsPerHost = [2, 2];
    $seeder->departuresPerTrip = [3, 3];
    $seeder->run();
}

it('creates hosts, joiners and an admin that can each reach their own area', function () {
    seedSmallWorld();

    expect(User::where('role', 'host')->count())->toBe(3)
        // The twelve, and the demo traveler.
        ->and(User::where('role', 'joiner')->count())->toBe(13)
        ->and(User::where('role', 'admin')->count())->toBe(1);

    // Every host is reachable at a handle: a host without one is invisible in the directory,
    // which filters on `handle is not null`.
    expect(User::where('role', 'host')->whereNull('handle')->count())->toBe(0);

    // And each has a profile, or their public page is a blank shell.
    User::where('role', 'host')->get()->each(
        fn (User $h) => expect($h->hostProfile)->not->toBeNull()
    );
});

it('puts a booking in every state the app can be in', function () {
    seedSmallWorld();

    $statuses = Reservation::query()->distinct()->pluck('status');

    // Not an exact set — the distribution is random — but the states that drive genuinely
    // different screens all have to be represented or the seed is not worth running.
    expect($statuses)->toContain('confirmed')
        ->and($statuses)->toContain('cancelled')
        ->and(Reservation::whereNotNull('fully_paid_at')->count())->toBeGreaterThan(0);
});

it('never leaves a live paid booking without a boarding pass', function () {
    seedSmallWorld();

    /*
     * The invariant the seeder exists to respect. markFullyPaid() mints a pass per traveller,
     * so a paid booking with a passless traveller means something wrote the row directly and
     * skipped the service — the pass page would then be blank for no visible reason.
     *
     * Cancelled bookings are excluded on purpose: cancelling revokes the pass but keeps
     * `fully_paid_at` as the record of money that came in and is now owed back.
     */
    $passless = Reservation::whereNotNull('fully_paid_at')
        ->where('status', '!=', 'cancelled')
        ->whereHas('participants', fn ($q) => $q->whereNull('pass_code'))
        ->count();

    expect($passless)->toBe(0);
});

it('snapshots a refund on every booking cancelled after money arrived', function () {
    seedSmallWorld();

    // cancel() reads what was paid before it moves the status. If that ordering were ever
    // reversed, money() would already read zero and these would all be null.
    $cancelledAfterPaying = Reservation::where('status', 'cancelled')->whereNotNull('fully_paid_at')->get();

    expect($cancelledAfterPaying)->not->toBeEmpty();
    $cancelledAfterPaying->each(fn (Reservation $r) => expect((float) $r->refund_due)->toBeGreaterThan(0));
});

it('gives every seat a traveller', function () {
    seedSmallWorld();

    // party_size is what capacity is measured in, so a booking with fewer travellers than seats
    // is a roster row that cannot be checked in.
    $short = Reservation::withCount('participants')
        ->get()
        ->filter(fn (Reservation $r) => $r->participants_count < $r->party_size);

    expect($short)->toBeEmpty();
});

it('produces trips a person would actually want to click', function () {
    seedSmallWorld();

    // Two offerings of three dates for each of the three hosts, a trip to a date, and the demo traveler's two.
    expect(Trip::where('status', 'published')->count())->toBe(20)
        ->and(Trip::whereNull('place_id')->count())->toBe(0);

    // Dates of one offering share a group, with one already run so history and rosters are not empty.
    $offerings = Trip::whereNotNull('trip_group_id')->with('departures')->get()->groupBy('trip_group_id');

    expect($offerings)->toHaveCount(6);
    $offerings->each(fn ($dates) => expect($dates)->toHaveCount(3)
        ->and($dates->filter(fn (Trip $t) => $t->departures->first()->starts_at->isPast()))->toHaveCount(1));
});

// The app books a trip's one date. Given two, the booking page opens on the first, which here had already run.
it('gives every trip one date, and a booking form to each that has not left', function () {
    seedSmallWorld();

    expect(Trip::withCount('departures')->pluck('departures_count')->unique()->all())->toBe([1]);

    $upcoming = Trip::whereHas('departures', fn ($q) => $q->where('starts_at', '>', now()))->get();

    expect($upcoming)->toHaveCount(12);
    $upcoming->each(fn (Trip $t) => Livewire::test(Register::class, ['trip' => $t])->assertSet('closed', false));
});

it('gives every demo trip one date too', function () {
    (new PlaceSeeder)->run();
    (new DemoSeeder)->run();

    expect(Trip::withCount('departures')->pluck('departures_count')->unique()->all())->toBe([1])
        ->and(Trip::whereHas('departures', fn ($q) => $q->where('starts_at', '>', now()))->exists())->toBeTrue();
});

it('marks two of the first host\'s trips for the listing choices, and no one else\'s', function () {
    seedSmallWorld();

    // Without these a demo has no "Link only" or "Followers first" chip to look at, and nothing unlisted to click through to.
    // Upcoming trips, so what is reached by its link can still be booked.
    $trips = User::where('role', 'host')->orderBy('id')->first()->trips()
        ->whereHas('departures', fn ($q) => $q->where('starts_at', '>', now()))->orderBy('id')->get();

    expect($trips[0]->visibility)->toBe(Visibility::LINK)
        ->and($trips[1]->visibility)->toBe(Visibility::FOLLOWERS)
        ->and($trips[1]->public_at->between(now()->addDays(3)->subMinute(), now()->addDays(3)->addMinute()))->toBeTrue()
        ->and(Trip::where('visibility', '!=', Visibility::PUBLIC)->count())->toBe(2);
});

it('gives the demo traveler finished, confirmed trips in two provinces, Palawan one of them', function () {
    seedSmallWorld();

    $traveler = User::where('email', 'traveler@terra.test')->sole();
    $bookings = Reservation::where('joiner_id', $traveler->id)->with('departure', 'participants')->get();

    // By the map's own count, which is what the demo is for.
    expect(VisitedProvinces::for($traveler))->toEqual(['palawan' => 1, 'benguet' => 1])
        // A trip of its own for each past run: two past dates of one trip would count once.
        ->and($bookings->pluck('departure.trip_id')->unique())->toHaveCount(2);

    $bookings->each(fn (Reservation $r) => expect($r->status)->toBe('confirmed')
        ->and($r->departure->starts_at->isPast())->toBeTrue()
        ->and($r->isFullyPaid())->toBeTrue()
        ->and($r->participants->sole()->pass_code)->not->toBeNull());
});

it('makes the demo traveler on its own, as on the dev site, and adds nothing the second time', function () {
    // A database that already has a host and the places, and nothing else the seeder made.
    (new PlaceSeeder)->run();
    HostProfile::factory()->for(User::factory()->create(['role' => 'host']))->create();

    $traveler = (new FakeDataSeeder)->demoTraveler();

    // Mail is faked even when the method runs alone: these asserts only exist on the fake.
    // Two bookings, each confirmed (one email) and then marked fully paid for a named traveller (the pass-ready one).
    Mail::assertSent(BookingMail::class, 4);

    $counts = fn () => [User::count(), Trip::count(), TripDeparture::count(), Reservation::count(), ReservationParticipant::count()];
    $first = $counts();

    expect((new FakeDataSeeder)->demoTraveler()->is($traveler))->toBeTrue()
        ->and($counts())->toBe($first)
        ->and($first)->toBe([2, 2, 2, 2, 2]);
});

it('checks in only people who were actually on a trip that already ran', function () {
    seedSmallWorld();

    $earlyCheckIns = ReservationParticipant::whereNotNull('checked_in_at')
        ->whereHas('reservation.departure', fn ($q) => $q->where('starts_at', '>', now()))
        ->count();

    expect($earlyCheckIns)->toBe(0);
});

it('adds to the world on a second run instead of colliding with the first', function () {
    seedSmallWorld();
    seedSmallWorld();

    /*
     * Accounts are numbered predictably so you can type host3@terra.test from memory, which
     * means a naive second run tries to create host1 again. The second run has to pick up the
     * count where the first left off.
     */
    expect(User::where('role', 'host')->count())->toBe(6)
        // The demo traveler is made once.
        ->and(User::where('role', 'joiner')->count())->toBe(25);

    // The moderator is the exception: there is one of them, however many times this runs.
    expect(User::where('email', 'admin@terra.test')->count())->toBe(1);
});
