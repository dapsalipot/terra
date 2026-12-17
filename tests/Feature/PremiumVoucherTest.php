<?php

use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\PremiumVouchers;
use App\Livewire\Premium\Voucher;
use App\Models\PremiumVoucher;
use App\Models\User;
use App\Support\Premium;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->voucher = PremiumVoucher::mint('chat group', null);
});

it('opens for a guest without claiming anything, and asks them to sign up or in', function () {
    $this->get(route('premium.voucher', $this->voucher->code))->assertOk()->assertSee('3 months of Premium')->assertSee('Sign up');

    expect($this->voucher->fresh()->isClaimed())->toBeFalse();
});

it('is a 404 for a code that does not exist', function () {
    $this->get(route('premium.voucher', 'nope'))->assertNotFound();
});

it('sends a guest to sign up and brings them back to the voucher', function () {
    Livewire::test(Voucher::class, ['code' => $this->voucher->code])->call('goTo', 'register')->assertRedirect(route('register'));

    expect(session('url.intended'))->toBe(route('premium.voucher', $this->voucher->code));
});

it('gives a joiner three months of Premium when they tap', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);

    Livewire::actingAs($joiner)->test(Voucher::class, ['code' => $this->voucher->code])->call('claim')->assertSee('Premium is on for your account');

    $until = Carbon::parse(Premium::today())->addMonthsNoOverflow(3)->toDateString();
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

it('shows the one who claimed it their Premium again, not an error', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $this->voucher->claimFor($joiner);

    $this->actingAs($joiner)->get(route('premium.voucher', $this->voucher->code))->assertSee('Premium is on for your account');
});

it('adds three months after the end of Premium they already have', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $end = Carbon::parse(Premium::today())->addMonths(3)->toDateString();
    $joiner->turnPremiumOn($end);

    $this->voucher->claimFor($joiner);

    expect($joiner->fresh()->premium_until->toDateString())->toBe(Carbon::parse($end)->addMonthsNoOverflow(3)->toDateString());
});

it('starts again from today when their Premium has ended', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $joiner->turnPremiumOn(); // then ends in the past
    $joiner->forceFill(['premium_until' => Carbon::parse(Premium::today())->subMonth()->toDateString()])->save();

    $this->voucher->claimFor($joiner);

    expect($joiner->fresh()->isPremium())->toBeTrue()
        ->and($joiner->fresh()->premium_until->toDateString())->toBe(Carbon::parse(Premium::today())->addMonthsNoOverflow(3)->toDateString());
});

it('does not use up a voucher on Premium that never ends', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $joiner->turnPremiumOn();

    expect($this->voucher->claimFor($joiner))->toBe(PremiumVoucher::ALREADY_OPEN_ENDED)->and($this->voucher->fresh()->isClaimed())->toBeFalse();
});

it('does not give staff Premium', function () {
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

it('prints ready sign-up links from the terminal, one for each voucher asked for', function (string $type, string $side) {
    PremiumVoucher::query()->delete();

    expect(Artisan::call('vouchers:make', ['type' => $type, 'count' => 3]))->toBe(0);

    $made = PremiumVoucher::orderBy('id')->get();
    expect($made)->toHaveCount(3)
        ->and(explode("\n", trim(Artisan::output())))->toBe($made->map->url()->all())
        ->and($made->pluck('side')->unique()->all())->toBe([$side]);
})->with([['host', 'host'], ['organizer', 'host'], ['joiner', 'joiner']]);

it('makes no voucher for a type or a count it does not understand', function (array $given) {
    PremiumVoucher::query()->delete();

    expect(Artisan::call('vouchers:make', $given))->toBe(1)->and(PremiumVoucher::count())->toBe(0);
})->with([
    [['type' => 'admin']],
    [['type' => 'host', 'count' => 0]],
    [['type' => 'host', 'count' => 51]],
    [['type' => 'host', 'count' => 'two']],
]);

it('takes a guest straight from such a link to sign-up on that side, claiming nothing', function (string $side) {
    $voucher = PremiumVoucher::mint(null, null, $side);

    $this->get($voucher->url())->assertRedirect(route('register', ['role' => $side]));

    expect($voucher->fresh()->isClaimed())->toBeFalse()->and(session('url.intended'))->toBe($voucher->url());
})->with(['host', 'joiner']);

it('turns Premium on by itself once they are back from signing up', function () {
    $voucher = PremiumVoucher::mint(null, null, 'host');
    $this->get($voucher->url());
    $host = User::factory()->create(['role' => 'host']);

    $this->actingAs($host)->get($voucher->url())->assertOk()->assertSee('Premium is on for your account');

    expect($host->fresh()->isPremium())->toBeTrue()->and($voucher->fresh()->redeemed_by)->toBe($host->id);
});

it('still waits for a tap from someone already signed in', function () {
    $voucher = PremiumVoucher::mint(null, null, 'host');

    $this->actingAs(User::factory()->create(['role' => 'host']))->get($voucher->url())->assertOk()->assertSee('Claim my free months');

    expect($voucher->fresh()->isClaimed())->toBeFalse();
});

it('keeps a voucher to its own side, and leaves it unused for the other', function (string $side, string $other) {
    $voucher = PremiumVoucher::mint(null, null, $side);
    $user = User::factory()->create(['role' => $other]);

    Livewire::actingAs($user)->test(Voucher::class, ['code' => $voucher->code])
        ->assertSee("for {$side} accounts")->assertDontSee('Claim my free months')
        ->call('claim');

    expect($user->fresh()->isPremium())->toBeFalse()->and($voucher->fresh()->isClaimed())->toBeFalse();
})->with([['host', 'joiner'], ['joiner', 'host']]);

it('tells a guest a used link is used, without sending them to sign up', function () {
    $voucher = PremiumVoucher::mint(null, null, 'joiner');
    $voucher->claimFor(User::factory()->create(['role' => 'joiner']));

    $this->get($voucher->url())->assertOk()->assertSee('already been used');
});

it('brings a new host from the link through sign-up to a claimed year', function () {
    $this->voucher->update(['side' => 'host']);
    $this->get($this->voucher->url());

    Volt::test('pages.auth.register')->set('role', 'host')->set('name', 'New Host')->set('email', 'new@host.test')
        ->set('password', 'password-123')->set('password_confirmation', 'password-123')->call('register')
        ->assertRedirect(route('premium.voucher', $this->voucher->code));

    Livewire::test(Voucher::class, ['code' => $this->voucher->code])->assertSee('Premium is on for your account');

    expect(User::where('email', 'new@host.test')->sole())->role->toBe('host')->isPremium()->toBeTrue();
});

it('says three months in the terms', function () {
    $this->get(route('terms'))->assertSee('gives one account 3 months of free Premium')->assertDontSee('one free year');
});
