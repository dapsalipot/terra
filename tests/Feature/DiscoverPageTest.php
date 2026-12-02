<?php

use App\Livewire\Discover;
use App\Models\HostProfile;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\Support\Handles;
use Livewire\Livewire;

it('opens to guests and links each screen to the host, the trip and booking', function () {
    $trip = discoverTrip();
    discoverPost($trip, ['body' => 'Sea of clouds at dawn']);

    $this->get('/discover')->assertOk()
        ->assertSee('Sea of clouds at dawn')
        ->assertSee(route('hosts.show', $trip->host), false)
        ->assertSee(route('trips.show', $trip), false)
        ->assertSee(route('trips.join', $trip), false);
});

it('shows a host View trip, not Book', function () {
    $trip = discoverTrip();
    discoverPost($trip);
    $viewer = User::factory()->create(['role' => 'host']);
    HostProfile::factory()->for($viewer)->create();

    $this->actingAs($viewer)->get('/discover')->assertOk()
        ->assertSee('View trip')
        ->assertDontSee(route('trips.join', $trip), false);
});

it("shows the host's rating and written reviews, or No reviews yet", function () {
    $rated = discoverTrip();
    $rated->host->hostProfile->update(['rating' => 4.7]);
    foreach (['One', 'Two'] as $body) {
        Review::factory()->create(['reviewable_type' => Trip::class, 'reviewable_id' => $rated->id, 'body' => $body]);
    }
    discoverPost($rated);

    $this->get('/discover')->assertSee('4.7')->assertSee('2 reviews')->assertDontSee('No reviews');

    $quietHost = User::factory()->create(['role' => 'host', 'handle' => 'quiet']);
    HostProfile::factory()->for($quietHost)->create(['rating' => null]);
    discoverPost(discoverTrip([], $quietHost));

    $this->get('/discover')->assertSee('No reviews');
});

it('shows a host with no handle as plain text', function () {
    $host = User::factory()->create(['role' => 'host', 'handle' => null, 'name' => 'Handleless Hosts']);
    HostProfile::factory()->for($host)->create();
    discoverPost(discoverTrip([], $host));

    $this->get('/discover')->assertOk()->assertSee('Handleless Hosts')->assertDontSee('/@', false);
});

it('loads the next batch with no repeats and marks the end', function () {
    foreach (range(1, 10) as $n) {
        discoverPost(discoverTrip(), ['created_at' => now()->subMinutes($n)]);
    }

    $page = Livewire::test(Discover::class);
    expect($page->get('screens'))->toHaveCount(8);
    $page->assertSet('done', false)->assertDontSeeHtml('dusk="discover-end"');

    $page->call('loadMore');
    expect(array_unique(array_column($page->get('screens'), 'key')))->toHaveCount(10);
    $page->assertSet('done', true)->assertSeeHtml('dusk="discover-end"');
});

it('says there is nothing yet, with a way to Explore', function () {
    Livewire::test(Discover::class)
        ->assertSet('done', true)
        ->assertSeeHtml('dusk="discover-end"')
        ->assertSee(route('trips.index'), false);
});

it('opens the reviews panel and closes it again', function () {
    $trip = discoverTrip();
    discoverPost($trip);
    Review::factory()->create(['reviewable_type' => Trip::class, 'reviewable_id' => $trip->id, 'body' => 'Lovely climb']);

    $page = Livewire::test(Discover::class)->assertDontSee('Lovely climb');

    $page->call('openReviews', $trip->host_id)
        ->assertSet('reviewsHostId', $trip->host_id)
        ->assertSee('Lovely climb');

    $page->call('closeReviews')->assertSet('reviewsHostId', null)->assertDontSee('Lovely climb');

    $stranger = User::factory()->create(['role' => 'host']);
    $page->call('openReviews', $stranger->id)->assertStatus(404);
});

it('puts Discover on the phone bar in place of Hosts, and in the top bar and footer', function () {
    $home = $this->get('/')->assertOk()
        ->assertSee('dusk="tab-discover"', false)
        ->assertDontSee('dusk="tab-hosts"', false)
        ->assertSee('<footer', false);

    expect($home->getContent())->toContain('href="'.route('discover').'"');

    $page = $this->get('/discover')->assertOk()->assertDontSee('<footer', false);

    expect($page->getContent())->toMatch('/aria-current="page"\s+dusk="tab-discover"/');
});

it('reserves discover as a handle', function () {
    expect(Handles::RESERVED)->toContain('discover');
});
