<?php

use App\Livewire\Onboarding\Welcome;
use App\Models\User;
use Livewire\Livewire;

/*
 * The card that offers a new account the tour of the site. It is offered to hosts and joiners made from now on, once: the migration marks
 * every account that already exists as answered, and either button marks the one that pressed it. It is only an offer, so nothing here
 * redirects, and nothing starts the tour except the button.
 */

it('is for an account that has not answered, and for no other', function () {
    expect(User::factory()->newAccount()->make()->needsWelcome())->toBeTrue()
        ->and(User::factory()->newAccount()->host()->make()->needsWelcome())->toBeTrue()
        // every account the factory makes has answered, unless a test asks for a new one
        ->and(User::factory()->make()->needsWelcome())->toBeFalse()
        // staff know the place
        ->and(User::factory()->newAccount()->make(['role' => 'admin'])->needsWelcome())->toBeFalse();
});

it('does not ask an account that was loaded without the column', function () {
    User::factory()->newAccount()->create();

    // nothing in what was read says it has not been asked, so it is not
    expect(User::query()->select('id', 'role')->first()->needsWelcome())->toBeFalse();
});

it('marks an account once, and keeps the time of the first answer', function () {
    $user = User::factory()->newAccount()->create();
    $this->travelTo(now()->startOfSecond());

    $user->markWelcomed();
    $first = $user->fresh()->welcomed_at;
    expect($first)->not->toBeNull()->and($first->equalTo(now()))->toBeTrue()->and($user->needsWelcome())->toBeFalse();

    $this->travel(3)->days();
    $user->markWelcomed();

    expect($user->fresh()->welcomed_at->equalTo($first))->toBeTrue();
});

it('is not something a request can fill in', function () {
    $user = User::factory()->newAccount()->create();

    $user->fill(['welcomed_at' => now()])->save();

    expect($user->fresh()->welcomed_at)->toBeNull();
});

it('offers the tour to a new host in the words of the console, and a new joiner in plain ones', function () {
    $host = User::factory()->newAccount()->host()->create();
    Livewire::actingAs($host)->test(Welcome::class)
        ->assertSeeHtml('dusk="welcome"')->assertSee('Welcome to joinr.ph')->assertSee('in your console')
        ->assertSee('Take the 1-minute tour')->assertSee('Skip')->assertSee('You can take it again from Help');

    $joiner = User::factory()->newAccount()->create();
    Livewire::actingAs($joiner)->test(Welcome::class)
        ->assertSeeHtml('dusk="welcome"')->assertSee('Want a one-minute tour of where things are?')->assertDontSee('your console');
});

it('goes once it is answered, and the account is marked', function () {
    $user = User::factory()->newAccount()->create();

    Livewire::actingAs($user)->test(Welcome::class)
        ->assertSeeHtml('dusk="welcome"')
        ->call('answered')
        ->assertDontSeeHtml('dusk="welcome"')->assertDontSee('Welcome to joinr.ph');

    expect($user->fresh()->welcomed_at)->not->toBeNull();

    // and it is not there next time
    Livewire::actingAs($user->fresh())->test(Welcome::class)->assertDontSeeHtml('dusk="welcome"');
});

it('is not offered to an account that has answered, to staff or to nobody', function () {
    Livewire::actingAs(User::factory()->create())->test(Welcome::class)->assertDontSeeHtml('dusk="welcome"');
    Livewire::actingAs(User::factory()->newAccount()->create(['role' => 'admin']))->test(Welcome::class)->assertDontSeeHtml('dusk="welcome"');

    // a guest has no dashboard to find it on, but the component is safe to ask
    Livewire::test(Welcome::class)->assertDontSeeHtml('dusk="welcome"')->call('answered')->assertOk();
});

it('sits on a new host\'s dashboard and a new joiner\'s, and on nobody else\'s', function () {
    $this->actingAs(User::factory()->newAccount()->host()->create())->get(route('host.dashboard'))->assertOk()->assertSeeHtml('dusk="welcome"');
    $this->actingAs(User::factory()->newAccount()->create())->get(route('my.trips'))->assertOk()->assertSeeHtml('dusk="welcome"');

    $this->actingAs(User::factory()->host()->create())->get(route('host.dashboard'))->assertOk()->assertDontSeeHtml('dusk="welcome"');
    $this->actingAs(User::factory()->create())->get(route('my.trips'))->assertOk()->assertDontSeeHtml('dusk="welcome"');
});

it('gives the keyboard somewhere to go when the card leaves: a box of its own, not the page', function () {
    $card = Livewire::actingAs(User::factory()->newAccount()->create())->test(Welcome::class)->html();

    expect($card)->toMatch('/tabindex="-1"[^>]*dusk="welcome-root"/')->toContain('$root.focus({ preventScroll: true })');

    // the page's main stays unfocusable: a focusable one takes the focus off any field in a pop-up inside it (see PopupKeyboardTest)
    $host = $this->actingAs(User::factory()->host()->create())->get(route('host.dashboard'))->getContent();
    $joiner = $this->actingAs(User::factory()->create())->get(route('my.trips'))->getContent();

    expect($host)->not->toMatch('/<main[^>]*tabindex/')->and($joiner)->not->toMatch('/<main[^>]*tabindex/');
});

it('lets the tour start from the button without asking the page to go anywhere', function () {
    $html = Livewire::actingAs(User::factory()->newAccount()->create())->test(Welcome::class)->html();

    // the button sends the event the tour listens for, and then answers the card: no link, no redirect
    expect($html)->toContain("\$dispatch('coach-start')")->toContain('$wire.answered()')
        ->and($html)->not->toContain('href=')->not->toContain('wire:navigate');
});
