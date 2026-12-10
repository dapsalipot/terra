<?php

use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\PremiumVouchers;
use App\Livewire\Premium\Voucher;
use App\Models\PremiumVoucher;
use App\Models\User;
use App\Support\Premium;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->voucher = PremiumVoucher::mint('chat group', null);
});

it('opens for a guest without claiming anything, and asks them to sign up or in', function () {
    $this->get(route('premium.voucher', $this->voucher->code))->assertOk()->assertSee('A year of Premium')->assertSee('Sign up');

    expect($this->voucher->fresh()->isClaimed())->toBeFalse();
});

it('is a 404 for a code that does not exist', function () {
    $this->get(route('premium.voucher', 'nope'))->assertNotFound();
});

it('sends a guest to sign up and brings them back to the voucher', function () {
    Livewire::test(Voucher::class, ['code' => $this->voucher->code])->call('goTo', 'register')->assertRedirect(route('register'));

    expect(session('url.intended'))->toBe(route('premium.voucher', $this->voucher->code));
});

it('gives a joiner a year of Premium when they tap', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);

    Livewire::actingAs($joiner)->test(Voucher::class, ['code' => $this->voucher->code])->call('claim')->assertSee('Premium is on for your account');

    $until = Carbon::parse(Premium::today())->addYear()->toDateString();
    expect($joiner->fresh()->isPremium())->toBeTrue()
        ->and($joiner->fresh()->premium_until->toDateString())->toBe($until)
        ->and($this->voucher->fresh()->redeemed_by)->toBe($joiner->id);
});

it('works for a host account too', function () {
    $host = User::factory()->create(['role' => 'host']);

    Livewire::actingAs($host)->test(Voucher::class, ['code' => $this->voucher->code])->call('claim');

    expect($host->fresh()->isPremium())->toBeTrue();
});

it('can be claimed once only', function () {
    $first = User::factory()->create(['role' => 'joiner']);
    $second = User::factory()->create(['role' => 'joiner']);

    Livewire::actingAs($first)->test(Voucher::class, ['code' => $this->voucher->code])->call('claim');
    Livewire::actingAs($second)->test(Voucher::class, ['code' => $this->voucher->code])->assertSee('already been used')->call('claim');

    expect($second->fresh()->isPremium())->toBeFalse()->and($this->voucher->fresh()->redeemed_by)->toBe($first->id);
});

it('shows the one who claimed it their year again, not an error', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $this->voucher->claimFor($joiner);

    $this->actingAs($joiner)->get(route('premium.voucher', $this->voucher->code))->assertSee('Premium is on for your account');
});

it('adds a year after the end of Premium they already have', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $end = Carbon::parse(Premium::today())->addMonths(3)->toDateString();
    $joiner->turnPremiumOn($end);

    $this->voucher->claimFor($joiner);

    expect($joiner->fresh()->premium_until->toDateString())->toBe(Carbon::parse($end)->addYear()->toDateString());
});

it('starts again from today when their Premium has ended', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $joiner->turnPremiumOn(); // then ends in the past
    $joiner->forceFill(['premium_until' => Carbon::parse(Premium::today())->subMonth()->toDateString()])->save();

    $this->voucher->claimFor($joiner);

    expect($joiner->fresh()->isPremium())->toBeTrue()
        ->and($joiner->fresh()->premium_until->toDateString())->toBe(Carbon::parse(Premium::today())->addYear()->toDateString());
});

it('does not use up a voucher on Premium that never ends', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $joiner->turnPremiumOn();

    expect($this->voucher->claimFor($joiner))->toBe(PremiumVoucher::ALREADY_OPEN_ENDED)->and($this->voucher->fresh()->isClaimed())->toBeFalse();
});

it('does not give staff a year', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    expect($this->voucher->claimFor($admin))->toBe(PremiumVoucher::STAFF)->and($this->voucher->fresh()->isClaimed())->toBeFalse();
});

it('lets staff make a batch, and take back an unused link', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $panel = Livewire::actingAs($admin)->test(PremiumVouchers::class)->set('count', 3)->set('label', 'FB group')->call('generate')->assertHasNoErrors();

    expect(PremiumVoucher::where('label', 'FB group')->count())->toBe(3);

    $panel->call('revoke', $this->voucher->id);
    expect(PremiumVoucher::find($this->voucher->id))->toBeNull();
});

it('keeps a claimed voucher when staff try to take it back', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->voucher->claimFor(User::factory()->create(['role' => 'joiner']));

    Livewire::actingAs($admin)->test(PremiumVouchers::class)->call('revoke', $this->voucher->id);

    expect(PremiumVoucher::find($this->voucher->id))->not->toBeNull();
});

it('refuses anyone but staff the voucher panel', function () {
    Livewire::actingAs(User::factory()->create(['role' => 'host']))->test(PremiumVouchers::class)->assertNotFound();
});

it('shows the panel on the admin Premium tab', function () {
    Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)
        ->set('tab', 'premium')->assertSee('Voucher links')->assertSee('chat group');
});
