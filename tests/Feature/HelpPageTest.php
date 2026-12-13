<?php

use App\Models\Trip;
use App\Models\User;
use App\Support\Glossary;
use App\Support\PaymentTerms;
use App\Support\Visibility;
use Illuminate\Support\Str;

/*
 * Help: how joinr.ph works in plain words. Public, opened in the shell of whoever is signed in, with the reader's own guide first and the
 * few special words below it, said once (Glossary) for this page and for the "?" beside a setting.
 */

function helpHost(): User
{
    return User::factory()->host()->create();
}

it('is open to a guest, and a root-level handle does not swallow it', function () {
    $this->get('/help')->assertOk()
        ->assertSee('Help')
        ->assertSee('Joining a trip')
        ->assertSee('Hosting trips')
        ->assertSee('Words we use')
        // public and worth finding: it says what it is, and a search may list it
        ->assertSee('<meta property="og:title" content="Help · joinr.ph">', false)
        ->assertDontSee('noindex');
});

it('opens inside the shell of whoever is signed in', function (string $role, string $mainId) {
    $this->actingAs(User::factory()->create(['role' => $role]))
        ->get('/help')
        ->assertOk()
        ->assertSeeHtml('id="'.$mainId.'"');
})->with([
    'a host' => ['host', 'host-main'],
    'an admin' => ['admin', 'admin-main'],
    'a joiner' => ['joiner', 'main'],
]);

it('puts the reader\'s own guide first', function () {
    $this->get('/help')->assertSeeInOrder(['Joining a trip', 'Hosting trips', 'Words we use']);
    $this->actingAs(User::factory()->create(['role' => 'joiner']))->get('/help')->assertSeeInOrder(['Joining a trip', 'Hosting trips']);
    $this->actingAs(helpHost())->get('/help')->assertSeeInOrder(['Hosting trips', 'Joining a trip', 'Words we use']);
});

it('offers ways into the console to a host only', function () {
    $into = route('host.profile');

    $this->get('/help')->assertOk()->assertDontSee('href="'.$into.'"', false);
    $this->actingAs(User::factory()->create(['role' => 'joiner']))->get('/help')->assertDontSee('href="'.$into.'"', false);
    $this->actingAs(helpHost())->get('/help')->assertSee('href="'.$into.'"', false);

    // what a joiner can open is offered to everyone
    $this->get('/help')->assertSee('href="'.route('trips.index').'"', false);
});

it('gives each guide numbered steps, and every term of the glossary an id to link to', function () {
    $html = $this->get('/help')->getContent();

    // Str::before(Str::after()) stops at the first </ol>; Str::between would run on to the last one and count both lists
    foreach (['joiner', 'host'] as $guide) {
        expect(substr_count(Str::before(Str::after($html, 'dusk="guide-'.$guide.'"'), '</ol>'), '<li'))->toBe(7);
    }

    foreach (array_keys(Glossary::all()) as $slug) {
        expect($html)->toContain('id="g-'.$slug.'"');
    }
});

it('reads the figures it quotes from the code, so the words cannot go stale', function () {
    $text = Glossary::get('proof-window')['text'];

    expect($text)->toContain(PaymentTerms::describeHours(Trip::DEFAULT_PROOF_HOURS))
        ->and(Glossary::get('visibility')['text'])->toContain(collect(Visibility::WINDOWS)->pluck(1)->join(', ', ' or '));

    // no placeholder is left in any line
    foreach (Glossary::all() as $entry) {
        expect($entry['text'])->not->toMatch('/:[a-z]/');
    }

    // and the host's own guide says the same two days the glossary does
    $this->actingAs(helpHost())->get('/help')->assertSee('then '.PaymentTerms::describeHours(Trip::DEFAULT_PROOF_HOURS).' to send proof of payment');
});

it('refuses a word it does not know, instead of showing nothing', function () {
    Glossary::get('proof-windows');
})->throws(InvalidArgumentException::class);

it('is linked from every menu', function () {
    $help = 'href="'.route('help').'"';

    // the footer, for a guest and for an account
    $this->get('/trips')->assertSee($help, false);
    $joiner = User::factory()->create(['role' => 'joiner']);
    $host = helpHost();
    $this->actingAs($joiner)->get('/trips')->assertSee($help, false)->assertSee('dusk="nav-help"', false);

    // a phone's Actions tray, whoever is looking
    foreach ([null, $joiner, $host] as $who) {
        // signed out for the guest's turn: the joiner is still signed in from above
        $who ? $this->actingAs($who) : auth()->logout();
        expect(auth()->id())->toBe($who?->id);
        $html = $this->get('/trips')->getContent();
        expect(Str::before(Str::after($html, 'dusk="actions-sheet"'), '</nav>'))->toContain($help);
    }

    // the host console: its sidebar and its More sheet
    $html = $this->actingAs($host)->get(route('host.dashboard'))->assertOk()->getContent();
    expect(substr_count($html, $help))->toBeGreaterThanOrEqual(2)
        ->and($html)->toContain('dusk="more-help"');

    // the admin console: its sidebar and its More sheet
    $html = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.dashboard'))->assertOk()->getContent();
    expect(substr_count($html, $help))->toBeGreaterThanOrEqual(2)
        ->and($html)->toContain('dusk="more-help"')->toContain('dusk="side-help"');
});

it('lights More on a phone while a console reads it', function (string $role) {
    $reader = $role === 'host' ? helpHost() : User::factory()->create(['role' => 'admin']);
    $html = $this->actingAs($reader)->get('/help')->getContent();

    // More is a button that opens the sheet, so it is lit with a class rather than aria-current
    expect($html)->toMatch('/class="tab is-active"\s+aria-haspopup="dialog"\s+dusk="tab-more"/');
})->with(['host', 'admin']);
