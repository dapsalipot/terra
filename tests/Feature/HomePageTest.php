<?php

use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Trip;
use App\Models\User;
use App\Support\SignupTour;
use Illuminate\Support\Str;

function homeHost(string $handle = 'ridgeline', string $name = 'Ridgeline Club'): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => $handle, 'name' => $name]);
    HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

    return $host;
}

function homeTrips(User $host, string $category, int $count): void
{
    $place = Place::factory()->create(['category' => $category]);

    Trip::factory()->published()->count($count)->create(['host_id' => $host->id, 'place_id' => $place->id]);
}

it('opens on a search and the trips that are leaving soon', function () {
    Trip::factory()->published()->create(['host_id' => homeHost()->id, 'title' => 'Mount Rinjani Traverse']);

    $this->get('/')->assertOk()
        ->assertSeeText('Find your next group trip')
        ->assertSee('role="search"', false)
        ->assertSeeText('Departing soon')
        ->assertSeeText('Mount Rinjani Traverse');
});

it('runs the trail pattern behind the whole page', function () {
    // On the root element, so it spans the page from the nav to the footer rather than one band of it.
    $this->get('/')->assertOk()->assertSee('class="trail-bg"', false);
});

it('is called joinr.ph and never stops to explain the word joiner', function () {
    $page = $this->get('/')->assertOk()
        ->assertSee('<title>joinr.ph</title>', false)
        ->assertDontSeeText('a joiner is someone')
        ->assertDontSeeText('where joiners find')
        ->assertSee('&copy; '.date('Y').' joinr.ph', false);

    // The old name as a word of its own: the search's "Terrain" is not it.
    expect(strip_tags($page->getContent()))->not->toMatch('/\bTerra\b/');
});

it('searches the catalogue rather than a page of its own', function () {
    homeTrips(homeHost(), 'hike', 1);

    $this->get('/')->assertOk()
        ->assertSee('action="'.route('trips.index').'"', false)
        ->assertSee('name="search"', false);
});

it('looks like a marketplace while nothing is listed, without counting what is not there', function () {
    $this->get('/')->assertOk()
        ->assertSeeText('Find your next group trip')
        ->assertSee('role="search"', false)
        ->assertSee('category=surf', false)
        ->assertSeeText('Where to next?')
        ->assertSee(route('trips.index', ['province' => 'palawan']), false)
        ->assertSeeText('82 provinces. How many will you fill?')
        ->assertSeeText('Host your Trips on joinr.ph')
        ->assertSeeText('Be one of the first hosts joiners see.')
        ->assertDontSeeText('open trips')
        ->assertDontSeeText('No trips')
        ->assertSee('https://creativecommons.org/licenses/by/3.0/igo/', false);
});

it('opens on a full screen of photo with the bar clear over it, however many trips there are', function (int $trips) {
    if ($trips) {
        homeTrips(homeHost(), 'hike', $trips);
    }

    $this->get('/')->assertOk()
        ->assertSee('dusk="home-hero"', false)
        ->assertSee('is-overlay is-over', false)
        ->assertSee('href="#below-hero"', false)
        ->assertSee('id="below-hero"', false);
})->with([0, 12]);

// The hero alone: the nav, the hosting section and the footer carry the same links further down.
function homeHero(string $html): string
{
    return Str::betweenFirst($html, 'dusk="home-hero"', '</section>');
}

// "joiner" is an everyday word here, like "traveller": a label for a person, not an idea to sell.
it('says what the site is for on the first screen, in plain words', function () {
    expect(homeHero($this->get('/')->assertOk()->getContent()))
        ->toContain('Find your next group trip')
        ->toContain('Join a departure led by a local host. Pick a trip, reserve a seat, and show up.')
        ->not->toContain('Be a joiner');
});

// No carpool wording, and neither greeting the site used to open with.
it('never says carpool or an old greeting', function (string $page) {
    expect($this->get($page)->assertOk()->getContent())->not->toMatch('/carpool|sama\s+ka|join\s+ka\s+na/i');
})->with(['/', '/register', '/register?role=host', '/login', '/forgot-password']);

it('puts creating an account and hosting a trip on the first screen for a guest', function () {
    expect(homeHero($this->get('/')->assertOk()->getContent()))
        ->toContain('href="'.route('register').'"')
        ->toContain('Create an account')
        ->toContain('href="'.route('register', ['role' => 'host']).'"')
        ->toContain('Host your Trips')
        ->toContain('joinr.ph takes no cut');
});

it('offers a host their next trip on the hero, not an account they already have', function () {
    $this->actingAs(homeHost());

    expect(homeHero($this->get('/')->assertOk()->getContent()))
        ->toContain('href="'.route('host.trips.create').'"')
        ->toContain('Create a trip')
        ->not->toContain('Create an account')
        ->not->toContain('Host your Trips');
});

it('keeps both off the hero for a joiner, who has an account and chose that side', function () {
    $this->actingAs(User::factory()->create(['role' => 'joiner']));

    expect(homeHero($this->get('/')->assertOk()->getContent()))
        ->toContain('role="search"')
        ->not->toContain('dusk="hero-cta"')
        ->not->toContain('Create an account')
        ->not->toContain('Host your Trips')
        ->not->toContain('href="#joiners"')
        ->not->toContain('href="#hosts"');
});

it('offers a guest what each account gets, beside its sign-up button', function () {
    expect(homeHero($this->get('/')->assertOk()->getContent()))
        ->toContain('href="#joiners"')->toContain('For Joiners')
        ->toContain('href="#hosts"')->toContain('For Hosts');
});

it('offers a signed-in host only what hosts get', function () {
    $this->actingAs(homeHost());

    expect(homeHero($this->get('/')->assertOk()->getContent()))
        ->toContain('href="#hosts"')->toContain('For Hosts')->not->toContain('href="#joiners"');
});

it('has a section for each hero link to land on', function (?string $role, array $there, array $gone) {
    if ($role) {
        $this->actingAs($role === 'host' ? homeHost() : User::factory()->create(['role' => $role]));
    }

    $page = $this->get('/')->assertOk();

    foreach ($there as $id) {
        $page->assertSee("id=\"{$id}\"", false);
    }
    foreach ($gone as $id) {
        $page->assertDontSee("id=\"{$id}\"", false);
    }
})->with([
    'a guest' => [null, ['joiners', 'hosts'], []],
    'a host' => ['host', ['joiners', 'hosts'], []],
    'a joiner' => ['joiner', ['joiners'], ['hosts']],
]);

it('keeps real trips above the places while there are only a few', function () {
    homeTrips(homeHost(), 'hike', 3);

    $this->get('/')->assertOk()
        ->assertSeeInOrder(['dusk="departing-soon"', 'dusk="destinations"', 'dusk="home-map"'], false)
        ->assertDontSeeText('open trips');
});

it('keeps places and the map below the real trips, and counts again once there are enough', function () {
    homeTrips(homeHost(), 'hike', 4);

    $this->get('/')->assertOk()
        ->assertSeeInOrder(['dusk="home-hero"', 'dusk="departing-soon"', 'dusk="destinations"', 'dusk="home-map"'], false)
        ->assertSeeText('open trips');
});

it('shows a joiner their own map rather than an example', function () {
    $this->actingAs(User::factory()->create(['role' => 'joiner']))->get('/')->assertOk()
        ->assertSeeText('Your map is waiting.')
        ->assertSee('aria-label="Your map: 0 of 82 provinces filled"', false)
        ->assertSee(route('my.map'), false)
        ->assertDontSeeText('Example map.');
});

it('ignores the design preview anywhere but a local machine', function () {
    homeTrips(homeHost(), 'hike', 4);

    $this->get('/?preview=launch')->assertOk()
        ->assertSee('dusk="departing-soon"', false)
        ->assertDontSee('aria-label="Design preview"', false);
});

it('lists each kind of trip that exists as a way into the catalogue', function () {
    $host = homeHost();
    homeTrips($host, 'hike', 1);
    homeTrips($host, 'island', 1);

    // The footer lists every kind there is; the strip under the search lists only the ones with trips.
    $strip = Str::betweenFirst($this->get('/')->assertOk()->getContent(), 'aria-label="Trip types"', '</nav>');

    expect($strip)
        ->toContain('category=hike')
        ->toContain('category=island')
        ->not->toContain('category=surf');
});

it('gives a kind of trip its own row only when it has enough trips to fill one', function () {
    $host = homeHost();
    homeTrips($host, 'hike', 4);
    homeTrips($host, 'island', 3);

    // Each row is a labelled region, which is a firmer thing to look for than a word that the (random)
    // trip titles or the footer might happen to contain too.
    $this->get('/')->assertOk()
        ->assertSee('aria-label="Hikes"', false)
        ->assertDontSee('aria-label="Islands"', false);
});

it('puts the hosts who have trips to join in front of the ones who do not', function () {
    $busy = homeHost('ridgeline', 'Ridgeline Club');
    homeTrips($busy, 'hike', 1);
    homeHost('quietco', 'Quiet Collective');

    $this->get('/')->assertOk()
        ->assertSeeText('Top hosts')
        ->assertSeeText('Ridgeline Club')
        ->assertDontSeeText('Quiet Collective');
});

function homeXPath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();

    return new DOMXPath($dom);
}

/** @return array<string, list<string>> step title => features, in one layout of one account's steps */
function homeSteps(string $html, string $role, string $layout): array
{
    $xpath = homeXPath($html);
    $steps = [];

    foreach ($xpath->query("//*[@data-home-steps='{$role}']//*[@{$layout}]") as $step) {
        $steps[trim($xpath->query('.//h4', $step)->item(0)->textContent)] = array_map(
            fn (DOMNode $item) => trim($item->textContent),
            iterator_to_array($xpath->query('.//ul[@data-tour-features]/li', $step)),
        );
    }

    return $steps;
}

it('shows everything each account does, in both layouts, from the sign-up tour\'s list', function () {
    $html = $this->get('/')->assertOk()->getContent();

    foreach (['joiner', 'host'] as $role) {
        $tour = array_column(SignupTour::STEPS[$role], 'features', 'title');

        expect(homeSteps($html, $role, 'data-home-step'))->toBe($tour)
            ->and(homeSteps($html, $role, 'data-home-panel'))->toBe($tour);
    }
});

it('keeps each Premium note with its own step', function () {
    $xpath = homeXPath($this->get('/')->assertOk()->getContent());

    foreach (['data-home-step', 'data-home-panel'] as $layout) {
        $keys = array_map(fn (DOMElement $step) => $step->getAttribute($layout),
            iterator_to_array($xpath->query("//*[@{$layout}][.//*[@data-tour-premium]]")));

        expect($keys)->toBe(['map', 'post']);
    }
});

it('heads each account\'s part in its own words', function () {
    $this->get('/')->assertOk()
        ->assertSeeText('For joiners · Your Philippines')->assertSeeText('With a joiner account')
        ->assertSeeText('For hosts')->assertSeeText('With a host account');
});

it('tells organisers they can host for free, and sends them to host registration', function () {
    $this->get('/')->assertOk()
        ->assertSeeText('Host your Trips on joinr.ph')
        ->assertSeeText('joinr.ph takes no cut')
        ->assertDontSeeText('Create your host account')
        ->assertDontSeeText('Welcome your guests')
        ->assertSee(route('register', ['role' => 'host']), false);
});

it('keeps the hosting pitch away from a joiner, who chose a side', function () {
    $this->actingAs(User::factory()->create(['role' => 'joiner']))
        ->get('/')
        ->assertOk()
        ->assertDontSeeText('Host your Trips on joinr.ph')
        ->assertDontSeeText('Create your next trip')
        ->assertSee('data-home-steps="joiner"', false)
        ->assertDontSee('data-home-steps="host"', false);
});

it('offers a host their next trip instead of the sign-up pitch', function () {
    $this->actingAs(User::factory()->create(['role' => 'host', 'handle' => 'ridgeline']))
        ->get('/')
        ->assertOk()
        ->assertSeeText('Create your next trip')
        ->assertSee(route('host.trips.create'), false)
        ->assertDontSeeText('Host your Trips on joinr.ph')
        ->assertDontSeeText('Create your host account')
        ->assertSee('data-home-steps="host"', false);
});

it('has no em-dashes anywhere in the page copy', function () {
    // The page is meant to read as plain sentences; a dash standing in for a comma is the habit to keep out.
    homeTrips(homeHost(), 'hike', 2);

    expect(strip_tags($this->get('/')->getContent()))->not->toContain('—');
});
