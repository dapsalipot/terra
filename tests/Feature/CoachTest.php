<?php

use App\Models\User;
use App\Support\Coach;

/*
 * The site tour walks a new host round the console and a new joiner round the public site, by the parts of the navigation. It finds
 * each part by a `data-coach` key that the layouts print, so what has to hold is that every stop's key is printed by the page of
 * the role it is for: a link renamed or moved without its key would quietly make the tour shorter. How it moves and looks is
 * tried in a browser (tests/Browser/CoachTourTest).
 */

/** The keys the page prints as data-coach, one for each token (an attribute may carry several, separated by a space). */
function coachKeysOn(string $html): array
{
    preg_match_all('/data-coach="([^"]+)"/', $html, $found);

    return collect($found[1])->flatMap(fn ($tokens) => explode(' ', $tokens))->unique()->values()->all();
}

it('has a tour for a host and a tour for a joiner, and none for staff or a guest', function () {
    expect(Coach::stops(User::factory()->host()->make()))->toBe(Coach::HOST)
        ->and(Coach::stops(User::factory()->make()))->toBe(Coach::JOINER)
        ->and(Coach::stops(User::factory()->make(['role' => 'admin'])))->toBe([])
        ->and(Coach::stops(null))->toBe([]);
});

it('gives every stop a key, a title and a line, and no key twice in one tour', function (array $stops) {
    foreach ($stops as $stop) {
        expect($stop)->toHaveKeys(['key', 'title', 'text'])
            ->and($stop['key'])->toMatch('/^[a-z-]+$/')
            ->and($stop['title'])->not->toBeEmpty()
            ->and($stop['text'])->not->toBeEmpty();
    }

    expect(collect($stops)->pluck('key')->duplicates())->toBeEmpty();
})->with([
    'host' => [Coach::HOST],
    'joiner' => [Coach::JOINER],
]);

it('is printed by the host console for every stop of the host tour', function () {
    $html = $this->actingAs(User::factory()->host()->create())->get(route('host.dashboard'))->assertOk()->getContent();

    expect(coachKeysOn($html))->toContain(...collect(Coach::HOST)->pluck('key')->all());
});

it('is printed by the public site for every stop of the joiner tour', function () {
    $html = $this->actingAs(User::factory()->create())->get(route('my.trips'))->assertOk()->getContent();

    expect(coachKeysOn($html))->toContain(...collect(Coach::JOINER)->pluck('key')->all());
});

it('marks a phone tab and a sidebar link that mean the same thing with the same key', function () {
    // New trip is the sidebar's raised button and the tab bar's raised disc; Trips a sidebar link and a tab; More only a tab.
    $html = $this->actingAs(User::factory()->host()->create())->get(route('host.dashboard'))->getContent();

    expect(substr_count($html, 'data-coach="new-trip"'))->toBe(2)
        ->and(substr_count($html, 'data-coach="trips"'))->toBe(2)
        ->and(substr_count($html, 'data-coach="more"'))->toBe(1)
        // a tab that opens a sheet is a button, and carries the key as well as a link does
        ->and($html)->toMatch('/<button[^>]*data-coach="more"/');
});

it('mounts the tour for a host and a joiner, and for nobody else', function () {
    $this->actingAs(User::factory()->host()->create())->get(route('host.dashboard'))->assertSeeHtml('dusk="coach-root"');
    $this->actingAs(User::factory()->create())->get(route('my.trips'))->assertSeeHtml('dusk="coach-root"');

    // staff have their own console, which has none, and a guest has no account to walk round
    $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.dashboard'))->assertOk()->assertDontSeeHtml('dusk="coach-root"');
    auth()->logout();
    $this->get(route('help'))->assertOk()->assertDontSeeHtml('dusk="coach-root"');
});

it('puts a way to start the tour on the Help page, for a host and a joiner only', function () {
    $this->actingAs(User::factory()->host()->create())->get(route('help'))->assertSeeHtml('dusk="help-tour"')->assertSee('Take the tour');
    $this->actingAs(User::factory()->create())->get(route('help'))->assertSeeHtml('dusk="help-tour"');

    $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('help'))->assertDontSeeHtml('dusk="help-tour"');
    auth()->logout();
    $this->get(route('help'))->assertDontSeeHtml('dusk="help-tour"')->assertDontSee('Take the tour');
});
