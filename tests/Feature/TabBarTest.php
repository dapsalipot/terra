<?php

use App\Models\HostProfile;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Livewire\Volt\Volt;

function tabbarHost(): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline']);
    HostProfile::factory()->for($host)->create();

    return $host;
}

/** The phone bar of the public site as [test hook => where it goes], in the order it is drawn; null for the button that opens the tray. */
function siteTabs(string $html): array
{
    $tabs = [];

    foreach (siteXpath($html)->query('//nav[@data-tabbar="site"]//*[@dusk]') as $tab) {
        $tabs[$tab->getAttribute('dusk')] = $tab->getAttribute('href') ?: null;
    }

    return $tabs;
}

/** Where each row of the Actions tray goes, in order. */
function trayLinks(string $html): array
{
    $links = [];

    foreach (siteXpath($html)->query('//*[@dusk="actions-sheet"]//nav//a') as $link) {
        $links[] = $link->getAttribute('href');
    }

    return $links;
}

function siteXpath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);

    return new DOMXPath($dom);
}

it('gives a guest Home, Explore, Actions, Discover and a way to log in, in that order', function () {
    $html = $this->get('/trips')->assertOk()
        ->assertSee('data-tabbar="site"', false)
        ->assertSee("const key = 'joinr.tab.site'", false)
        ->getContent();

    expect(siteTabs($html))->toBe([
        'tab-home' => route('home'),
        'tab-explore' => route('trips.index'),
        'tab-actions' => null,
        'tab-discover' => route('discover'),
        'tab-login' => route('login'),
    ]);
});

// Home is where an account lands, so the first tab leads there; the bar has the same five places for everyone.
it('leads a joiner home to their trips and ends on their account', function () {
    $html = $this->actingAs(User::factory()->create(['role' => 'joiner']))->get('/trips')->assertOk()->getContent();

    expect(siteTabs($html))->toBe([
        'tab-home' => route('my.trips'),
        'tab-explore' => route('trips.index'),
        'tab-actions' => null,
        'tab-discover' => route('discover'),
        'tab-account' => route('profile'),
    ]);
});

it('sends a host home to the console from the public site', function () {
    $html = $this->actingAs(tabbarHost())->get('/trips')->assertOk()->getContent();

    expect(siteTabs($html))->toHaveKey('tab-home', route('host.dashboard'))
        ->toHaveKeys(['tab-explore', 'tab-actions', 'tab-discover', 'tab-account']);
});

it('raises Actions in the middle as the one button that opens a tray rather than a page', function () {
    $html = $this->get('/trips')->assertOk()->getContent();

    expect(array_keys(siteTabs($html))[2])->toBe('tab-actions')
        ->and(Str::before(Str::after($html, 'dusk="tab-actions"'), '</button>'))->not->toContain('href=')
        ->and($html)->toMatch('/<button[^>]*aria-haspopup="dialog"[^>]*dusk="tab-actions"/')
        ->and($html)->toMatch('/class="tab\s+is-action"[^>]*>\s*<span class="tab-icon">/')
        ->and($html)->toContain('dusk="actions-sheet"');
});

it('keeps Home lit on the pages of a joiner\'s trips', function () {
    $html = $this->actingAs(User::factory()->create(['role' => 'joiner']))->get(route('my.trips'))->assertOk()->getContent();

    expect($html)->toMatch('/aria-current="page"\s+dusk="tab-home"/');
});

it('offers a guest the hosts, hosting, signing up and help in the tray, and no way to log out', function () {
    $html = $this->get('/trips')->assertOk()->assertDontSee('dusk="more-logout"', false)->getContent();

    expect(trayLinks($html))->toBe([route('trips.map'), route('hosts.index'), route('register', ['role' => 'host']), route('register'), route('help')]);
});

it('offers a joiner their map and passport, the hosts and help in the tray, with a way to log out', function () {
    $html = $this->actingAs(User::factory()->create(['role' => 'joiner']))->get('/trips')->assertOk()
        ->assertSee('dusk="more-logout"', false)->getContent();

    expect(trayLinks($html))->toBe([route('trips.map'), route('my.map'), route('my.passport'), route('hosts.index'), route('help')]);
});

it('offers a host a new trip, their trips, the hosts and help in the tray', function () {
    $html = $this->actingAs(tabbarHost())->get('/trips')->assertOk()->assertSee('dusk="more-logout"', false)->getContent();

    expect(trayLinks($html))->toBe([route('trips.map'), route('host.trips.create'), route('host.trips.index'), route('hosts.index'), route('help')]);
});

it('marks the tab for the page you are on', function () {
    // aria-current is what the pill and the bold label hang off, so it has to be on exactly the right tab.
    expect($this->get('/trips')->getContent())
        ->toMatch('/aria-current="page"\s+dusk="tab-explore"/')
        ->not->toMatch('/aria-current="page"\s+dusk="tab-home"/');
});

it('carries the bar on a trip page too, with Explore lit', function () {
    $host = tabbarHost();
    $trip = Trip::factory()->published()->create(['host_id' => $host->id]);

    expect($this->get(route('trips.show', $trip))->assertOk()->assertSee('data-tabbar="site"', false)->getContent())
        ->toMatch('/aria-current="page"\s+dusk="tab-explore"/');
});

it('gives the host console its own tabs, with the primary action raised', function () {
    $this->actingAs(tabbarHost())
        ->get('/host')
        ->assertSee('data-tabbar="host"', false)
        ->assertSee('dusk="tab-new"', false)
        ->assertSee('is-action', false)
        ->assertSee('dusk="more-sheet"', false);
});

it('invites organisers to register from every public page', function () {
    $this->get('/trips')->assertSee(route('register', ['role' => 'host']), false);
});

it('preselects hosting when the registration link asks for it', function () {
    Livewire::withQueryParams(['role' => 'host']);

    Volt::test('pages.auth.register')->assertSet('role', 'host');
});

it('ignores any other role in the link', function () {
    Livewire::withQueryParams(['role' => 'admin']);

    Volt::test('pages.auth.register')->assertSet('role', 'joiner');
});
