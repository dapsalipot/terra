<?php

use App\Livewire\Admin\Dashboard;
use App\Models\Place;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

/** The console as the address in the browser would open it: `?tab=trips&filter=down`. */
function consoleAt(array $query = [])
{
    return Livewire::withQueryParams($query)->test(Dashboard::class);
}

function aHost(string $name): User
{
    return User::factory()->create(['role' => 'host', 'name' => $name]);
}

function aReview(Trip $trip, array $with = []): Review
{
    return Review::create($with + ['joiner_id' => User::factory()->create()->id, 'reviewable_type' => Trip::class,
        'reviewable_id' => $trip->id, 'rating' => 4, 'body' => 'Good pace']);
}

it('opens on an overview of the platform and lists only what is waiting on staff', function () {
    $host = aHost('Ridgeline');
    Trip::factory()->published()->count(2)->create(['host_id' => $host->id]);
    $down = Trip::factory()->create(['host_id' => $host->id, 'status' => 'archived']);
    aReview($down, ['hidden_at' => now()]);
    aHost('Gone Quiet')->forceFill(['suspended_at' => now()])->save();
    User::factory()->create(['role' => 'joiner'])->noteAskedForPremium();

    $page = consoleAt()->assertSet('tab', 'overview')->assertSee('On your desk');

    // Two joiners: the one who asked for Premium, and the one who wrote the hidden review.
    expect($page->viewData('counts'))->toMatchArray(['trips' => 2, 'hosts' => 2, 'joiners' => 2])
        ->and($page->viewData('desk'))->toMatchArray(['down' => 1, 'hidden' => 1, 'suspended' => 1, 'premium' => 1, 'places' => 0]);

    // Each thing waiting opens the list it counts; what there is none of is not listed at all.
    $page->assertSeeHtml('href="'.e(route('admin.dashboard', ['tab' => 'trips', 'filter' => 'down'])).'"')
        ->assertSeeHtml('href="'.e(route('admin.dashboard', ['tab' => 'premium', 'filter' => 'waiting'])).'"')
        ->assertSee('Hosts suspended')->assertDontSee('Places added by hosts');
});

it('says all clear when nothing is waiting', function () {
    consoleAt()->assertSee('All clear')->assertDontSee('Hosts suspended');
});

it('narrows trips, hosts and reviews by their chips, and counts what each chip would show', function () {
    $host = aHost('Ridgeline');
    $live = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => 'Pulag hike']);
    Trip::factory()->create(['host_id' => $host->id, 'status' => 'archived', 'title' => 'Taken down hike']);
    aHost('Gone Quiet')->forceFill(['suspended_at' => now()])->save();
    aReview($live, ['body' => 'Kept words']);
    aReview($live, ['body' => 'Set aside words', 'hidden_at' => now()]);

    $trips = consoleAt(['tab' => 'trips']);
    expect($trips->viewData('filterCounts'))->toMatchArray(['all' => 2, 'live' => 1, 'down' => 1]);
    $trips->set('filter', 'down')->assertSee('Taken down hike')->assertDontSee('Pulag hike')
        ->set('filter', 'live')->assertSee('Pulag hike')->assertDontSee('Taken down hike');

    consoleAt(['tab' => 'hosts', 'filter' => 'suspended'])->assertSee('Gone Quiet')->assertDontSee('Ridgeline');
    consoleAt(['tab' => 'hosts', 'filter' => 'active'])->assertSee('Ridgeline')->assertDontSee('Gone Quiet');

    consoleAt(['tab' => 'reviews', 'filter' => 'hidden'])->assertSee('Set aside words')->assertDontSee('Kept words');
    consoleAt(['tab' => 'reviews', 'filter' => 'visible'])->assertSee('Kept words')->assertDontSee('Set aside words');
});

it('calls a place unused only when no trip uses it, as its place or as a stop', function () {
    $by = aHost('Adder')->id;
    $made = fn (string $name) => Place::factory()->inProvince('benguet')->create(['name' => $name, 'added_by' => $by, 'added_at' => now()]);
    [$home, $stop, $spare] = [$made('Used as home'), $made('Used as a stop'), $made('Used by nobody')];
    $trip = Trip::factory()->create(['place_id' => $home->id]);
    $trip->syncDestinations([['place_id' => $home->id], ['place_id' => $stop->id]]);

    // The rows, not the page: every row's merge picker names every place.
    $page = consoleAt(['tab' => 'places', 'filter' => 'unused']);

    expect($page->viewData('rows')->pluck('id')->all())->toBe([$spare->id])
        ->and($page->viewData('filterCounts'))->toMatchArray(['all' => 3, 'unused' => 1]);
});

it('sorts Premium into waiting, on now and ended', function () {
    $waiting = User::factory()->create(['role' => 'joiner', 'name' => 'Waiting Joiner']);
    $waiting->noteAskedForPremium();
    $on = User::factory()->create(['role' => 'host', 'name' => 'Premium Host']);
    $on->noteAskedForPremium();
    $on->turnPremiumOn();
    $ended = User::factory()->create(['role' => 'joiner', 'name' => 'Ended Joiner']);
    $ended->noteAskedForPremium();
    $ended->forceFill(['premium_since' => now()->subMonths(3), 'premium_until' => now('Asia/Manila')->subMonth()->toDateString()])->save();

    consoleAt(['tab' => 'premium', 'filter' => 'waiting'])->assertSee('Waiting Joiner')->assertDontSee('Premium Host')->assertDontSee('Ended Joiner');
    consoleAt(['tab' => 'premium', 'filter' => 'on'])->assertSee('Premium Host')->assertDontSee('Waiting Joiner')->assertDontSee('Ended Joiner');
    consoleAt(['tab' => 'premium', 'filter' => 'ended'])->assertSee('Ended Joiner')->assertDontSee('Waiting Joiner')->assertDontSee('Premium Host');
});

it('shows one host\'s trips when followed from the host, and says whose', function () {
    [$alpha, $beta] = [aHost('Alpha Hosts'), aHost('Beta Hosts')];
    Trip::factory()->published()->create(['host_id' => $alpha->id, 'title' => 'Alpha hike']);
    Trip::factory()->published()->create(['host_id' => $beta->id, 'title' => 'Beta hike']);

    $page = consoleAt(['tab' => 'trips', 'host' => $alpha->id])
        ->assertSee('Alpha hike')->assertDontSee('Beta hike')->assertSee('Showing the trips of');

    // The chips count that host's trips, so they agree with the list under them.
    expect($page->viewData('filterCounts'))->toMatchArray(['all' => 1, 'live' => 1, 'down' => 0]);

    $page->set('host', null)->assertSee('Beta hike')->assertDontSee('Showing the trips of');
});

it('falls back to the overview and the whole list when the address names something that is not there', function () {
    consoleAt(['tab' => 'nonsense', 'filter' => 'down'])->assertSet('tab', 'overview')->assertSet('filter', 'all');

    // `suspended` is a hosts chip, not a trips one.
    consoleAt(['tab' => 'trips', 'filter' => 'suspended'])->assertSet('tab', 'trips')->assertSet('filter', 'all');
});

it('starts each section clean', function () {
    consoleAt(['tab' => 'trips', 'filter' => 'down', 'q' => 'hike', 'host' => 5])
        ->set('tab', 'hosts')
        ->assertSet('filter', 'all')->assertSet('search', '')->assertSet('host', null);
});

it('tells a chip that found nothing from a search that found nothing', function () {
    Trip::factory()->published()->create(['title' => 'Pulag hike']);

    $page = consoleAt(['tab' => 'trips', 'filter' => 'down'])
        ->assertSee('Nothing is taken down')->assertDontSee('No trips match that');

    $page->set('search', 'zzzz')->assertSee('No trips match that')->assertSee('Show everything')
        ->call('clear')->assertSet('filter', 'all')->assertSet('search', '')->assertSee('Pulag hike');
});

it('has its own shell, with every section one tap away and the toast ready', function () {
    $this->get(route('admin.dashboard', ['tab' => 'hosts']))->assertOk()
        ->assertSeeHtml('dusk="tab-hosts"')->assertSeeHtml('aria-current="page"')
        ->assertSeeHtml('href="'.route('admin.dashboard', ['tab' => 'places']).'"')
        ->assertSeeHtml('dusk="more-sheet"')->assertSeeHtml('dusk="toast"')
        ->assertSee('View public site');
});

it('tells staff what each decision did', function () {
    $trip = Trip::factory()->published()->create();

    consoleAt(['tab' => 'trips'])->call('unpublish', $trip->id)->assertDispatched('notify')
        ->call('republish', $trip->id)->assertDispatched('notify');
});

it('shrugs off an address whose host is not a number', function () {
    Trip::factory()->published()->create(['title' => 'Pulag hike']);

    $this->get(route('admin.dashboard', ['tab' => 'trips', 'host' => 'abc']))->assertOk()->assertSee('Pulag hike');
});

it('does not link a taken-down trip to a public page that is gone', function () {
    $live = Trip::factory()->published()->create(['title' => 'Pulag hike']);
    $down = Trip::factory()->create(['status' => 'archived', 'title' => 'Taken down hike']);
    aReview($down);

    consoleAt(['tab' => 'trips'])->assertSeeHtml('href="'.route('trips.show', $live).'"')
        ->assertSee('Taken down hike')->assertDontSeeHtml('href="'.route('trips.show', $down).'"');

    // A review of it names the trip without sending staff to a 404.
    consoleAt(['tab' => 'reviews'])->assertSee('Taken down hike')->assertDontSeeHtml('href="'.route('trips.show', $down).'"');
});
