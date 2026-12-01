<?php

use App\Models\User;
use Livewire\Livewire;
use Livewire\Volt\Volt;

it('registers a host with a handle and a host profile', function () {
    Volt::test('pages.auth.register')
        ->set('name', 'Ridgeline')
        ->set('email', 'ridge@example.com')
        ->set('role', 'host')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->call('register');

    $host = User::where('email', 'ridge@example.com')->first();
    expect($host->role)->toBe('host')
        ->and($host->handle)->toBe('ridgeline')
        ->and($host->isHost())->toBeTrue()
        ->and($host->hostProfile)->not->toBeNull()
        ->and($host->hostProfile->currency)->toBe('PHP');
});

it('registers a joiner with no handle or host profile', function () {
    Volt::test('pages.auth.register')
        ->set('name', 'Mika Ramos')
        ->set('email', 'mika@example.com')
        ->set('role', 'joiner')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->call('register');

    $joiner = User::where('email', 'mika@example.com')->first();
    expect($joiner->role)->toBe('joiner')
        ->and($joiner->handle)->toBeNull()
        ->and($joiner->hostProfile)->toBeNull();
});

it('rejects an invalid role', function () {
    Volt::test('pages.auth.register')
        ->set('name', 'X')
        ->set('email', 'x@example.com')
        ->set('role', 'driver')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->call('register')
        ->assertHasErrors('role');
});

it('asks which side first, and names the page and its button after the answer', function () {
    Volt::test('pages.auth.register')
        ->assertSeeInOrder(['Create your joiner account', "I'm signing up as a", 'Joiner', 'Find and reserve trips', 'id="name"', 'Create joiner account'], false)
        ->set('role', 'host')
        ->assertSee('Create your host account')
        ->assertSee('Create host account')
        ->assertSee('joinr.ph takes no cut');
});

it('offers Google to both sides, through a button that takes the chosen side along', function () {
    config(['services.google.client_id' => 'test-google-id', 'services.google.client_secret' => 'test-google-secret']);

    foreach (['joiner', 'host'] as $side) {
        // opened from the side's link: after a change, in-order checks would read Livewire's update, not the page
        Livewire::withQueryParams(['role' => $side]);

        Volt::test('pages.auth.register')->assertSet('role', $side)
            ->assertSeeInOrder(['Continue with Google', 'or use your email', 'id="name"'], false)
            // a plain link would start Google without the side, so sign-up uses a button
            ->assertSee('wire:click="continueWith(\'google\')"', false)
            ->assertDontSee('href="'.route('social.redirect', 'google').'"', false);
    }
});

it('has exactly one main heading on each sign-in page', function (string $page) {
    expect(substr_count($this->get($page)->assertOk()->getContent(), '<h1'))->toBe(1);
})->with(['/register', '/login', '/forgot-password']);

it('has no em-dashes anywhere in the sign-up page copy', function (string $page) {
    expect(strip_tags($this->get($page)->assertOk()->getContent()))->not->toContain('—');
})->with(['/register', '/register?role=host']);
