<?php

use App\Livewire\Admin\Dashboard;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->asked = User::factory()->create(['role' => 'joiner', 'name' => 'Asked Joiner']);
    $this->asked->noteAskedForPremium();
    $this->on = User::factory()->create(['role' => 'host', 'name' => 'Premium Host']);
    $this->on->turnPremiumOn();
    $this->other = User::factory()->create(['role' => 'joiner', 'name' => 'Other Person', 'email' => 'other@example.test']);
    $this->desk = Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)->set('tab', 'premium');
});

it('lists who asked or has Premium, with totals', function () {
    $this->desk->assertSee('Asked Joiner')->assertSee('Premium Host')->assertDontSee('Other Person')
        ->assertSee('1 asked · 1 with Premium now');
});

it('finds any account and switches Premium on, with an optional end date', function () {
    $until = now('Asia/Manila')->addMonth()->toDateString();

    $this->desk->set('search', 'other@example.test')->assertSee('Other Person')
        ->set("premiumUntil.{$this->other->id}", $until)->call('premiumOn', $this->other->id)->assertHasNoErrors();

    expect($this->other->fresh()->isPremium())->toBeTrue()
        ->and($this->other->fresh()->premium_until->toDateString())->toBe($until);
});

it('refuses an end date in the past', function () {
    $this->desk->set("premiumUntil.{$this->asked->id}", now('Asia/Manila')->subDay()->toDateString())
        ->call('premiumOn', $this->asked->id)->assertHasErrors("premiumUntil.{$this->asked->id}")
        ->assertSee('Pick today or a later date.');

    expect($this->asked->fresh()->isPremium())->toBeFalse();
});

it('switches Premium off', function () {
    $this->desk->call('premiumOff', $this->on->id);

    expect($this->on->fresh()->isPremium())->toBeFalse();
});

it('shows whether each account is on, until when, ended, waiting or off', function () {
    $this->on->turnPremiumOn(now('Asia/Manila')->addWeek()->toDateString());
    $ended = User::factory()->create(['role' => 'joiner']);
    $ended->turnPremiumOn(now('Asia/Manila')->subDay()->toDateString());

    $this->desk->call('$refresh')
        ->assertSee('On until '.now('Asia/Manila')->addWeek()->format('j M Y'))
        ->assertSee('Ended '.now('Asia/Manila')->subDay()->format('j M Y'))
        ->assertSee('Waiting')->assertSee('Never asked');

    // An account that never asked is simply off, and only shows when it is looked for.
    $this->desk->set('search', 'other@example.test')->assertSee('Other Person')->assertSee('Off');
});

it('never switches Premium on for staff', function () {
    $staff = User::factory()->create(['role' => 'admin']);

    $this->desk->call('premiumOn', $staff->id)->assertForbidden();

    expect($staff->fresh()->isPremium())->toBeFalse();
});
