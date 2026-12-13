<?php

use App\Livewire\Host\Dashboard;
use App\Livewire\Host\Roster;
use App\Livewire\Host\Trips\Create;
use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use App\Services\ModerationService;
use App\Services\ReservationService;
use App\Support\HostCompleteness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * Pin the clock. These tests seed departures at now()+N days and assert they appear in the
 * current month's grid, which only holds when the month has room left — the grid renders whole
 * weeks, so late in a month now()+3 can fall past its final cell. Mid-month keeps the fixtures
 * meaningful; individual tests travel elsewhere when the date is the point.
 */
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-07-15 09:00:00'));
});

function dashHost(): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'host'.Str::random(8)]);
    HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

    return $host;
}

/**
 * Publish one schedule on a given date, with optional price settings.
 *
 * The wizard takes only a date still to come, and some of these tests need a trip that has already run, so a past date is
 * published for tomorrow and then moved: the calendar reads the stored date, not how it got there.
 */
function schedule(User $host, string $date, array $set = [], string $title = 'Pulag Sunrise'): Trip
{
    $place = Place::factory()->create();
    $published = Carbon::parse($date)->gt(now()->startOfDay()) ? $date : now()->addDay()->toDateString();

    $test = Livewire::actingAs($host)->test(Create::class)
        ->call('addDestination', $place->id)
        ->call('next')
        ->set('title', $title)
        ->set('price', '2000');

    foreach ($set as $key => $value) {
        $test->set($key, $value);
    }

    $test->call('next')->call('next')
        ->set('departures', [['starts_at' => $published, 'ends_at' => '', 'capacity' => 10]])
        ->call('next')
        ->call('publish');

    $trip = Trip::where('title', $title)->latest('id')->first();

    if ($published !== $date) {
        $trip->departures()->update(['starts_at' => $date]);
    }

    return $trip;
}

it('shows this month by default and moves between months', function () {
    $host = dashHost();

    Livewire::actingAs($host)->test(Dashboard::class)
        ->assertSet('month', now()->format('Y-m'))
        ->assertSee(now()->format('F Y'))
        ->call('shiftMonth', 1)
        ->assertSet('month', now()->addMonthNoOverflow()->format('Y-m'))
        ->assertSee(now()->addMonthNoOverflow()->format('F Y'))
        ->call('shiftMonth', -2)
        ->assertSee(now()->subMonthNoOverflow()->format('F Y'))
        ->call('today')
        ->assertSet('month', now()->format('Y-m'));
});

it('puts each schedule on its own day in the calendar', function () {
    $host = dashHost();
    $soon = now()->addDays(3);

    $trip = schedule($host, $soon->toDateString(), [], 'On The Grid');
    $departure = $trip->departures->sole();

    Livewire::actingAs($host)->test(Dashboard::class)
        ->assertSee('On The Grid')
        // the card links straight to that schedule's dashboard
        ->assertSee(route('host.roster', $departure), false);
});

it('puts only the viewed month in the calendar', function () {
    $host = dashHost();

    schedule($host, now()->addDays(2)->toDateString(), [], 'This Month');
    schedule($host, now()->addMonthsNoOverflow(3)->toDateString(), [], 'Far Future');

    // "Next up" is deliberately month-independent, so assert on the grid's own data
    Livewire::actingAs($host)->test(Dashboard::class)
        ->assertViewHas('monthDepartures', fn ($d) => $d->pluck('trip.title')->all() === ['This Month'])
        ->call('shiftMonth', 3)
        ->assertViewHas('monthDepartures', fn ($d) => $d->pluck('trip.title')->all() === ['Far Future']);
});

it('survives a malformed month in the URL', function () {
    $host = dashHost();

    Livewire::actingAs($host)->test(Dashboard::class, ['month' => 'not-a-month'])
        ->assertOk()
        ->assertSee(now()->format('F Y'));
});

it('never shows another host’s schedules', function () {
    $mine = dashHost();
    $theirs = dashHost();

    schedule($mine, now()->addDays(4)->toDateString(), [], 'Mine');
    schedule($theirs, now()->addDays(5)->toDateString(), [], 'Theirs');

    Livewire::actingAs($mine)->test(Dashboard::class)
        ->assertSee('Mine')
        ->assertDontSee('Theirs');
});

it('counts payments waiting on the host', function () {
    $host = dashHost();
    $trip = schedule($host, now()->addDays(6)->toDateString());
    $departure = $trip->departures->sole();

    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 2, 'status' => 'payment_submitted']);
    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 1, 'status' => 'awaiting_payment']);
    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 3, 'status' => 'confirmed']);

    Livewire::actingAs($host)->test(Dashboard::class)
        ->assertViewHas('toConfirm', 1)
        ->assertViewHas('awaitingPayment', 1)
        ->assertViewHas('confirmedGuests', 3);
});

// ── the per-schedule dashboard ────────────────────────────────────────────────

/**
 * A booking whose payment the host has verified — the thing that credits money now that
 * confirming a seat no longer does.
 */
function withVerifiedPayment(Reservation $r, User $host): Reservation
{
    $r->paymentSubmissions()->create([
        'reference_no' => '9021', 'submitted_at' => now(),
        'confirmed_at' => now(), 'confirmed_by' => $host->id,
    ]);

    return $r->fresh();
}

it('adds up what is expected, collected and outstanding', function () {
    $host = dashHost();
    $trip = schedule($host, now()->addWeek()->toDateString());   // 2000 per person, pay in full
    $departure = $trip->departures->sole();

    withVerifiedPayment(Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 2, 'status' => 'confirmed']), $host);   // 4000 in
    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 1, 'status' => 'payment_submitted']);  // 2000 expected, not yet verified

    Livewire::actingAs($host)->test(Roster::class, ['departure' => $departure])
        ->assertViewHas('money', fn ($m) => $m['expected'] === 6000.0
            && $m['collected'] === 4000.0
            && $m['outstanding'] === 2000.0);
});

it('leaves a cancelled booking out of the money', function () {
    $host = dashHost();
    $trip = schedule($host, now()->addWeek()->toDateString());
    $departure = $trip->departures->sole();

    withVerifiedPayment(Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 2, 'status' => 'confirmed']), $host);
    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 5, 'status' => 'cancelled']);

    Livewire::actingAs($host)->test(Roster::class, ['departure' => $departure])
        ->assertViewHas('money', fn ($m) => $m['expected'] === 4000.0 && $m['outstanding'] === 0.0);
});

it('counts only the deposit as collected and flags the balance', function () {
    $host = dashHost();
    $trip = schedule($host, now()->addWeek()->toDateString(), ['deposit' => '500']);
    $departure = $trip->departures->sole();

    $r = withVerifiedPayment(Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 2, 'status' => 'confirmed']), $host);

    // 2 × 2000 expected, 2 × 500 taken up front, 3000 still owed on the day
    expect($r->fresh()->money())->toBe(['total' => 4000.0, 'paid' => 1000.0, 'due' => 3000.0])
        ->and($r->fresh()->owesBalance())->toBeTrue();

    Livewire::actingAs($host)->test(Roster::class, ['departure' => $departure])
        ->assertViewHas('money', fn ($m) => $m['collected'] === 1000.0 && $m['outstanding'] === 3000.0)
        // Same guarantee, sharper wording: the chip now names the amount still owed rather
        // than saying "Balance due" and leaving the host to work it out.
        // The money column states the numbers; the chip used to narrate them in words.
        ->assertSee('3,000 due');
});

it('does not flag a balance when the trip is paid in full', function () {
    $host = dashHost();
    $trip = schedule($host, now()->addWeek()->toDateString());
    $departure = $trip->departures->sole();

    $r = withVerifiedPayment(Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 1, 'status' => 'confirmed']), $host);

    expect($r->fresh()->owesBalance())->toBeFalse();

    Livewire::actingAs($host)->test(Roster::class, ['departure' => $departure])
        ->assertDontSee('Balance due');
});

it('prices the roster from the live tier, not the flat price', function () {
    $host = dashHost();
    $trip = schedule($host, now()->addMonths(2)->toDateString(), [
        // the trip is two months out, so ending 50 days before it keeps the early rate in force today
        'priceTiers' => [['label' => 'Early bird', 'amount' => '1500', 'from_days' => '', 'until_days' => '50']],
    ]);
    $departure = $trip->departures->sole();

    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 2, 'status' => 'confirmed']);

    Livewire::actingAs($host)->test(Roster::class, ['departure' => $departure])
        ->assertViewHas('money', fn ($m) => $m['expected'] === 3000.0);   // 2 × 1500, not 2 × 2000
});

it('shows who booked and how to reach them', function () {
    $host = dashHost();
    $trip = schedule($host, now()->addWeek()->toDateString());
    $departure = $trip->departures->sole();

    $joiner = User::factory()->create(['name' => 'Ana Cruz', 'email' => 'ana@example.test', 'phone' => '09171234567']);
    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => $joiner->id,
        'party_size' => 2, 'status' => 'confirmed']);

    Livewire::actingAs($host)->test(Roster::class, ['departure' => $departure])
        ->call('openBooking', $departure->reservations()->value('id'))
        ->assertSee('Ana Cruz')
        ->assertSee('ana@example.test')
        ->assertSee('09171234567');
    // No "Booking" column any more: who pays and how to reach them sits under the traveller
    // it belongs to, rather than in a greyed column of its own.
});

it('refuses to open another host’s schedule dashboard', function () {
    $mine = dashHost();
    $theirs = dashHost();

    $trip = schedule($theirs, now()->addWeek()->toDateString(), [], 'Not Mine');

    test()->actingAs($mine)
        ->get(route('host.roster', $trip->departures->sole()))
        ->assertForbidden();
});

it('toggles between the calendar grid and a list', function () {
    $host = dashHost();
    $trip = schedule($host, now()->addDays(3)->toDateString(), [], 'Toggleable');
    $departure = $trip->departures->sole();

    $page = Livewire::actingAs($host)->test(Dashboard::class)
        ->assertSet('view', 'grid')
        ->assertViewHas('isList', false)
        // the grid renders its own card hook
        ->assertSee('cal-departure-'.$departure->id, false);

    $page->call('setView', 'list')
        ->assertSet('view', 'list')
        ->assertViewHas('isList', true)
        ->assertSee('list-departure-'.$departure->id, false)
        // the list says what the grid cell had no room for
        ->assertSee('left');

    $page->call('setView', 'grid')->assertSet('view', 'grid');
});

it('refuses a made-up view rather than rendering nothing', function () {
    $host = dashHost();

    Livewire::actingAs($host)->test(Dashboard::class)
        ->call('setView', 'spreadsheet')
        ->assertSet('view', 'grid');
});

it('keeps the chosen view in the URL', function () {
    $host = dashHost();

    // arriving with ?view=list must honour it without a click
    Livewire::actingAs($host)->test(Dashboard::class, ['view' => 'list'])
        ->assertSet('view', 'list')
        ->assertViewHas('isList', true);
});

it('lists the trips for the day picked on the phone calendar', function () {
    $host = dashHost();
    $day = now()->startOfMonth()->addDays(9);
    $other = now()->startOfMonth()->addDays(20);

    $a = schedule($host, $day->toDateString(), [], 'Picked Day');
    $b = schedule($host, $other->toDateString(), [], 'Other Day');

    Livewire::actingAs($host)->test(Dashboard::class)
        ->call('selectDate', $day->toDateString())
        ->assertSet('selectedDate', $day->toDateString())
        ->assertViewHas('selectedDepartures', fn ($d) => $d->pluck('trip.title')->all() === ['Picked Day'])
        ->call('selectDate', $other->toDateString())
        ->assertViewHas('selectedDepartures', fn ($d) => $d->pluck('trip.title')->all() === ['Other Day']);
});

it('keeps a day selected when it is tapped again', function () {
    $host = dashHost();
    $day = now()->startOfMonth()->addDays(9);
    schedule($host, $day->toDateString(), [], 'Sticky Day');

    Livewire::actingAs($host)->test(Dashboard::class)
        ->call('selectDate', $day->toDateString())
        ->call('selectDate', $day->toDateString())
        ->assertSet('selectedDate', $day->toDateString())
        ->assertViewHas('selectedDepartures', fn ($d) => $d->pluck('trip.title')->all() === ['Sticky Day']);
});

it('opens on the soonest day that has something on it', function () {
    $host = dashHost();
    $past = now()->startOfMonth();                       // earlier this month
    $soon = now()->addDays(2);

    // only pick dates that stay inside the current month
    if ($soon->month !== now()->month) {
        $soon = now()->endOfMonth();
    }

    schedule($host, $past->toDateString(), [], 'Already Ran');
    schedule($host, $soon->toDateString(), [], 'Coming Up');

    Livewire::actingAs($host)->test(Dashboard::class)
        ->assertViewHas('selectedDepartures', fn ($d) => $d->pluck('trip.title')->contains('Coming Up'));
});

it('drops a selection that is not in the month being viewed', function () {
    $host = dashHost();
    $day = now()->startOfMonth()->addDays(9);
    schedule($host, $day->toDateString());

    Livewire::actingAs($host)->test(Dashboard::class)
        ->call('selectDate', $day->toDateString())
        ->call('shiftMonth', 6)
        // the old date is not in this month, so it must not leak trips into the panel
        ->assertViewHas('selectedDepartures', fn ($d) => $d->isEmpty());
});

it('shows the right month even when today is the 31st', function () {
    // Carbon fills unparsed fields from today, so parsing "2026-06" on a 31st yields 31 June,
    // which overflows into July. Short months were silently unreachable a few days each month.
    $this->travelTo(Carbon::parse('2026-07-31 09:00:00'));

    $host = dashHost();

    Livewire::actingAs($host)->test(Dashboard::class)
        ->set('month', '2026-06')
        ->assertSee('June 2026')
        ->assertDontSee('July 2026');

    // February from a 31st is the harshest case: three days of overflow.
    Livewire::actingAs($host)->test(Dashboard::class)
        ->set('month', '2026-02')
        ->assertSee('February 2026');
});

/** One calendar entry's markup, from the link that carries `$dusk` to its closing tag. */
function calendarEntry(string $html, string $dusk): string
{
    preg_match('#<a [^>]*dusk="'.preg_quote($dusk, '#').'".*?</a>#s', $html, $link);

    return $link[0] ?? '';
}

it('marks a taken-down trip wherever the calendar draws it', function () {
    $host = dashHost();
    $day = now()->addDays(3);
    $down = schedule($host, $day->toDateString(), [], 'Gone Dark');
    $live = schedule($host, $day->toDateString(), [], 'Still Up');
    app(ModerationService::class)->unpublish($down);

    $html = Livewire::actingAs($host)->test(Dashboard::class)->html();

    // the month grid, the phone's list under it, and the event list
    foreach (['cal-departure-%d-'.$day->toDateString(), 'day-trip-%d', 'list-departure-%d'] as $entry) {
        expect(calendarEntry($html, sprintf($entry, $down->departure->id)))
            ->toContain('Gone Dark')->toContain('Taken down')->not->toContain(' left');
        expect(calendarEntry($html, sprintf($entry, $live->departure->id)))
            ->toContain('Still Up')->not->toContain('Taken down');
    }

    // a phone's grid has only dots, so the day's own label has to say it
    expect($html)->toContain('aria-label="'.$day->format('j F').', 2 trips, 1 taken down"');
});

it('marks a taken-down trip in Next up too, with no bar of seats filling', function () {
    $host = dashHost();
    $day = now()->addDays(3);
    $down = schedule($host, $day->toDateString(), [], 'Gone Dark');
    $live = schedule($host, $day->toDateString(), [], 'Still Up');
    app(ModerationService::class)->unpublish($down);

    $html = Livewire::actingAs($host)->test(Dashboard::class)->html();

    expect(calendarEntry($html, 'next-up-'.$down->departure->id))
        ->toContain('Gone Dark')->toContain('Taken down')->not->toContain('bg-moss');
    expect(calendarEntry($html, 'next-up-'.$live->departure->id))
        ->toContain('Still Up')->not->toContain('Taken down')->toContain('bg-moss');
});

it('marks a cancelled departure wherever the calendar draws it', function () {
    $host = dashHost();
    $day = now()->addDays(3);
    $off = schedule($host, $day->toDateString(), [], 'Called Off');
    $live = schedule($host, $day->toDateString(), [], 'Still Going');
    app(ReservationService::class)->cancelDeparture($off->departure, 'Typhoon');

    $html = Livewire::actingAs($host)->test(Dashboard::class)->html();

    // the month grid, the phone's list under it, and the event list: grey, labelled, and never "10 left" or "Full"
    foreach (['cal-departure-%d-'.$day->toDateString(), 'day-trip-%d', 'list-departure-%d'] as $entry) {
        expect(calendarEntry($html, sprintf($entry, $off->departure->id)))
            ->toContain('Called Off')->toContain('Cancelled')->not->toContain(' left')->not->toContain('bg-moss')->not->toContain('glass-moss');
        expect(calendarEntry($html, sprintf($entry, $live->departure->id)))
            ->toContain('Still Going')->not->toContain('Cancelled');
    }

    // a phone's grid has only dots, so the day's own label has to say it
    expect($html)->toContain('aria-label="'.$day->format('j F').', 2 trips, 1 cancelled"');
});

it('names both reasons on a day that has a taken-down trip and a cancelled one', function () {
    $host = dashHost();
    $day = now()->addDays(3);
    $down = schedule($host, $day->toDateString(), [], 'Gone Dark');
    $off = schedule($host, $day->toDateString(), [], 'Called Off');
    app(ModerationService::class)->unpublish($down);
    app(ReservationService::class)->cancelDeparture($off->departure);

    $html = Livewire::actingAs($host)->test(Dashboard::class)->html();

    // which one is named first is the order the day lists them in, so only the words are pinned
    preg_match('/aria-label="'.preg_quote($day->format('j F'), '/').'([^"]*)"/', $html, $label);
    expect($label[1])->toContain(', 2 trips')->toContain('1 taken down')->toContain('1 cancelled');
    expect(calendarEntry($html, 'cal-departure-'.$down->departure->id.'-'.$day->toDateString()))->toContain('Taken down')->not->toContain('Cancelled');
});

it('leaves a cancelled departure out of Next up, where there is nothing left to run', function () {
    $host = dashHost();
    $day = now()->addDays(3);
    $off = schedule($host, $day->toDateString(), [], 'Called Off');
    $live = schedule($host, $day->toDateString(), [], 'Still Going');
    app(ReservationService::class)->cancelDeparture($off->departure, 'Typhoon');

    $html = Livewire::actingAs($host)->test(Dashboard::class)->html();

    expect(calendarEntry($html, 'next-up-'.$off->departure->id))->toBe('');
    expect(calendarEntry($html, 'next-up-'.$live->departure->id))->toContain('Still Going');
});

// ──────────────────────────────────────── go-live, needs-you and money

/** A host whose saved methods cannot take a payment yet. */
function unpaidHost(?array $methods = null): User
{
    $host = dashHost();
    $host->hostProfile->update(['payment_methods' => $methods]);

    return $host->fresh();
}

it('shows no hold banner to a host who can be paid', function () {
    Livewire::actingAs(dashHost())->test(Dashboard::class)
        ->assertDontSeeHtml('dusk="hold-banner"')
        ->assertSeeHtml('dusk="go-live-payment"')   // the checklist still lists payment details, as done
        ->assertSee('Saved');
});

it('tells a host with no payment details that their trips are held, and where to fix it', function () {
    $host = unpaidHost();
    schedule($host, now()->addWeek()->toDateString());

    Livewire::actingAs($host)->test(Dashboard::class)
        ->assertSeeHtml('dusk="hold-banner"')
        ->assertSee('Your trips are not showing yet')
        ->assertSee('1 published trip is hidden until then')
        ->assertSee('Still needed: payment method')
        ->assertSee(route('host.payments'), false);
});

it('asks before a first trip rather than speaking of trips that are hidden', function () {
    Livewire::actingAs(unpaidHost())->test(Dashboard::class)
        ->assertSee('Add payment details before you go live')
        ->assertDontSee('hidden until then');
});

it('names the part of a half-filled method that is still missing', function () {
    Livewire::actingAs(unpaidHost([['label' => 'GCash', 'detail' => '0917 000 0000']]))->test(Dashboard::class)
        ->assertSee('Still needed: account name');
});

it('lets a host go once the details are saved, with no banner and the checklist marked saved', function () {
    $host = unpaidHost();
    $host->hostProfile->update(['payment_methods' => [['label' => 'GCash', 'name' => 'Juan Dela Cruz', 'detail' => '0917 000 0000']]]);

    Livewire::actingAs($host->fresh())->test(Dashboard::class)
        ->assertDontSeeHtml('dusk="hold-banner"')
        ->assertSee('Saved');
});

// ──────────────────────────────────────── the first steps on the go-live card

/** A host whose page is filled in all the way, so the card has nothing left to ask about the page. */
function finishedPageHost(): User
{
    $host = dashHost();
    $host->forceFill(['avatar' => 'avatars/me.jpg'])->save();
    $host->hostProfile->forceFill([
        'cover_photo' => 'covers/me.jpg', 'tagline' => 'Slow hikes', 'bio' => str_repeat('A long bio. ', 5), 'location' => 'Baguio',
        'vibes' => ['chill', 'scenic'], 'highlights' => ['One reason', 'Another'], 'links' => ['instagram' => 'https://instagram.com/me'],
    ])->save();
    \App\Models\Post::factory()->create(['host_id' => $host->id]);

    return $host->fresh();
}

/** Whether the card's button for a step is the one primary button (the step to do next) or a plain one. */
function stepIsNext(string $html, string $step): bool
{
    return (bool) preg_match('/dusk="go-live-'.$step.'"\s+class="con-btn shrink-0 con-btn-primary"/', $html);
}

it('shows a new host the steps to a first booking, and which one is next', function () {
    $host = dashHost();
    expect(HostCompleteness::for($host)['percent'])->toBeLessThan(100);

    // nothing posted: the trip is the next step, and the booking behind it has to wait
    $html = Livewire::actingAs($host)->test(Dashboard::class)
        ->assertSee('Get started')->assertDontSee('Finish your page')
        ->assertSee('Publish your first trip')->assertSee('Get your first booking')
        ->assertSee('Comes once a trip is live.')->assertDontSeeHtml('dusk="go-live-booking"')
        ->html();
    expect(stepIsNext($html, 'trip'))->toBeTrue();

    // a trip is live: it is done, and getting someone to book it is next
    $trip = schedule($host, now()->addWeek()->toDateString());
    $html = Livewire::actingAs($host)->test(Dashboard::class)
        ->assertSee('Get started')->assertSee('1 trip published.')->assertSee('Share the link, a Facebook post or a QR code from My trips.')
        ->assertSeeHtml('dusk="go-live-booking"')->assertSee(route('host.trips.index'), false)
        ->html();
    expect(stepIsNext($html, 'trip'))->toBeFalse()->and(stepIsNext($html, 'booking'))->toBeTrue();

    // the first booking, even one still waiting on its payment: both steps are done, and only the page is left
    Reservation::create(['trip_departure_id' => $trip->departures->sole()->id, 'joiner_id' => User::factory()->create()->id, 'party_size' => 1, 'status' => 'pending']);
    Livewire::actingAs($host)->test(Dashboard::class)
        ->assertSee('Finish your page')->assertDontSee('Get started')->assertDontSee('Comes once a trip is live.')
        // the card is back to what it was: the first steps are behind this host, and are not listed as done for ever
        ->assertDontSee('Publish your first trip')->assertDontSee('Get your first booking')->assertDontSeeHtml('dusk="go-live-booking"');
});

it('does not ask a host whose trips are held to share a link nobody can open', function () {
    $host = unpaidHost();
    $trip = schedule($host, now()->addWeek()->toDateString());
    expect($trip->fresh()->isOnHold())->toBeTrue();

    // published, but not live until it says where to send the money: the hold banner and the payment row say what to do
    Livewire::actingAs($host)->test(Dashboard::class)
        ->assertSee('Comes once a trip is live.')->assertDontSee('Share the link')->assertDontSeeHtml('dusk="go-live-booking"');
});

it('keeps the card for a host whose page is finished until someone has booked, and then puts it away', function () {
    $host = finishedPageHost();
    expect(HostCompleteness::for($host)['percent'])->toBe(100);

    // a finished page and nothing else: the card is still there for the trip
    Livewire::actingAs($host)->test(Dashboard::class)->assertSeeHtml('dusk="go-live"')->assertSee('Get started');

    $trip = schedule($host, now()->addWeek()->toDateString());
    Livewire::actingAs($host)->test(Dashboard::class)->assertSeeHtml('dusk="go-live"')->assertSee('Get started');

    Reservation::create(['trip_departure_id' => $trip->departures->sole()->id, 'joiner_id' => User::factory()->create()->id, 'party_size' => 1, 'status' => 'confirmed']);
    Livewire::actingAs($host)->test(Dashboard::class)->assertDontSeeHtml('dusk="go-live"');
});

it('leaves Add details as the one primary button while payment details are missing', function () {
    $html = Livewire::actingAs(unpaidHost())->test(Dashboard::class)
        ->assertSee('Get ready to go live')->assertSee('Publish your first trip')
        ->html();

    expect(stepIsNext($html, 'trip'))->toBeFalse()
        ->and($html)->toMatch('/dusk="go-live-payment"\s+class="con-btn shrink-0 con-btn-primary"/');
});

it('lists what waits on the host, each row opening that roster', function () {
    $host = dashHost();
    $trip = schedule($host, now()->addWeek()->toDateString(), [], 'Needy Trip');
    $departure = $trip->departures->sole();

    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id, 'party_size' => 1, 'status' => 'payment_submitted']);
    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id, 'party_size' => 1, 'status' => 'payment_submitted']);
    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id, 'party_size' => 1, 'status' => 'cancelled', 'refund_due' => 500]);
    // a refund already sent is not waiting on anyone
    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id, 'party_size' => 1, 'status' => 'cancelled', 'refund_due' => 900, 'refunded_at' => now()]);

    $html = Livewire::actingAs($host)->test(Dashboard::class)->html();

    expect(calendarEntry($html, 'need-proof-'.$departure->id))->toContain('2 payments to confirm')->toContain('Needy Trip')->toContain(route('host.roster', $departure))
        ->and(calendarEntry($html, 'need-refund-'.$departure->id))->toContain('1 refund to send');
});

it('leaves out Needs you when nothing waits, and offers a first trip to a host with none', function () {
    $host = dashHost();

    Livewire::actingAs($host)->test(Dashboard::class)
        ->assertSee('You have no trips yet.')->assertSee(route('host.trips.create'), false);

    schedule($host, now()->addWeek()->toDateString());

    Livewire::actingAs($host)->test(Dashboard::class)
        ->assertDontSeeHtml('dusk="needs-you"')->assertDontSee('Nothing is waiting on you.')->assertSeeHtml('dusk="money"');
});

it('states what has been received, what is still to arrive, and what is overdue or owed back', function () {
    $host = dashHost();
    $trip = schedule($host, now()->addWeek()->toDateString(), ['deposit' => '500']);   // 2000 each, 500 up front
    $departure = $trip->departures->sole();

    // 2 seats: 4000 booked, 1000 received, 3000 to arrive — and the balance was due yesterday
    $late = withVerifiedPayment(Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id,
        'party_size' => 2, 'status' => 'confirmed', 'full_payment_due_at' => now()->subDay()]), $host);
    Reservation::create(['trip_departure_id' => $departure->id, 'joiner_id' => User::factory()->create()->id, 'party_size' => 1,
        'status' => 'cancelled', 'refund_due' => 700]);

    $html = Livewire::actingAs($host)->test(Dashboard::class)->html();

    expect($late->fresh()->paymentOverdue())->toBeTrue()
        ->and(strip_tags($html))->toContain('of PHP 4,000 booked')
        ->toContain('PHP 3,000')
        ->toContain('1 overdue · PHP 3,000')
        ->toContain('PHP 700')
        ->toContain('1 booking');
});

it('keeps a quiet dashboard from showing a statement of nothing', function () {
    Livewire::actingAs(dashHost())->test(Dashboard::class)
        ->assertSee('Nothing booked yet.')
        ->assertDontSee('Still to arrive');
});
