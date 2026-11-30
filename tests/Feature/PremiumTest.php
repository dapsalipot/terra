<?php

use App\Livewire\Premium\GoButton;
use App\Models\User;
use App\Support\Premium;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Livewire\Volt\Volt;

beforeEach(fn () => config(['joinr.premium_email' => 'premium@example.test']));

it('puts the account in the email, whatever is in the name', function (string $role) {
    $url = Premium::mailto(User::factory()->create(['role' => $role, 'name' => 'Ana & Ben? #1', 'email' => 'ana@example.test']));

    expect($url)->toStartWith('mailto:premium@example.test?subject=');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    expect($query['subject'])->toBe("joinr.ph Premium ($role)")
        ->and($query['body'])->toContain('Name: Ana & Ben? #1', 'Email: ana@example.test', "Account: $role");
})->with(['host', 'joiner']);

it('says Premium is not open until the address is set', function () {
    config(['joinr.premium_email' => null]);
    $user = User::factory()->create(['role' => 'joiner']);

    expect(Premium::mailto($user))->toBeNull();
    Livewire::actingAs($user)->test(GoButton::class)->assertSee('Premium is not open yet')->assertDontSeeHtml('mailto:');
});

it('records the first tap only, and shows nothing to Premium', function () {
    $user = User::factory()->create(['role' => 'host']);
    Livewire::actingAs($user)->test(GoButton::class)->assertSee('Premium is arranged by email')->call('tapped');
    $first = $user->fresh()->premium_asked_at;
    $this->travel(2)->days();
    Livewire::actingAs($user)->test(GoButton::class)->call('tapped');
    expect($first)->not->toBeNull()->and($user->fresh()->premium_asked_at->equalTo($first))->toBeTrue();

    $user->turnPremiumOn();
    Livewire::actingAs($user->fresh())->test(GoButton::class)->assertDontSee('Go Premium');
});

it('sends a guest to sign up, then back', function () {
    Livewire::test(GoButton::class, ['returnTo' => url('/my-map')])->call('signUpFirst')->assertRedirect(route('register'));
    expect(session('url.intended'))->toBe(url('/my-map'));

    Volt::test('pages.auth.register')
        ->set('name', 'New Joiner')->set('email', 'new@example.test')
        ->set('password', 'password')->set('password_confirmation', 'password')
        ->call('register')->assertRedirect(url('/my-map'));
});

it('lasts through its end date in Philippine time', function () {
    $user = User::factory()->create(['role' => 'joiner']);
    $user->turnPremiumOn('2026-12-31');

    $this->travelTo(Carbon::parse('2026-12-31 23:59', 'Asia/Manila')->utc());
    expect($user->fresh()->isPremium())->toBeTrue()->and(User::premiumNow()->count())->toBe(1);

    $this->travelTo(Carbon::parse('2027-01-01 00:00', 'Asia/Manila')->utc());
    expect($user->fresh()->isPremium())->toBeFalse()->and(User::premiumNow()->count())->toBe(0);
});

it('cannot be switched on by filling in a form', function () {
    $user = User::factory()->create(['role' => 'joiner']);
    $user->fill(['premium_since' => now(), 'premium_until' => '2099-01-01', 'premium_asked_at' => now()])->save();

    expect($user->fresh()->isPremium())->toBeFalse()->and($user->fresh()->premium_asked_at)->toBeNull();
});
