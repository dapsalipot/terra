<?php

use App\Livewire\Host\Payments;
use App\Livewire\Host\Profile;
use App\Models\HostProfile;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * The Payments page is where a host makes their trips visible: until one account carries a method, an account number
 * and the name on it, nothing they publish is shown. So the page says which of the two states they are in, in words, says what each
 * account still lacks, and sends them to the right part of the page from everywhere that asks for it.
 */

const PAYOUT_READY = [['label' => 'GCash', 'name' => 'Juan Dela Cruz', 'detail' => '0917 000 0000', 'qr' => null]];

function payoutHost(array $methods): User
{
    static $n = 0;

    $host = User::factory()->create(['role' => 'host', 'handle' => 'payhost'.++$n, 'name' => 'Pay Host']);
    HostProfile::factory()->for($host)->create(['payment_methods' => $methods]);

    return $host;
}

it('says plainly that a host with no usable account is not live yet', function () {
    $host = payoutHost([['label' => 'GCash', 'name' => '', 'detail' => '0917 000 0000', 'qr' => null]]);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'accounts')
        ->assertSeeHtml('dusk="payout-state"')
        ->assertSee('Required to go live')
        ->assertDontSee('Ready to receive payments')
        ->assertSee('Your trips stay hidden until one account below');
});

it('says what an account still lacks, and nothing about one that is ready', function () {
    $incomplete = payoutHost([['label' => 'GCash', 'name' => '', 'detail' => '', 'qr' => null]]);

    Livewire::actingAs($incomplete)->test(Payments::class)->set('tab', 'accounts')
        ->assertSee('Still needed: account number, account name')
        ->assertDontSee('Ready for joiners');

    $ready = payoutHost(PAYOUT_READY);

    Livewire::actingAs($ready)->test(Payments::class)->set('tab', 'accounts')
        ->assertSee('Ready to receive payments')
        ->assertSee('Ready for joiners')
        ->assertDontSee('Required to go live')
        ->assertDontSee('Still needed');
});

it('counts the published trips a missing account is holding back', function () {
    $host = payoutHost([]);
    Trip::factory()->published()->count(2)->create(['host_id' => $host->id]);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'accounts')
        ->assertSee('2 published trips are waiting on this');

    $one = payoutHost([]);
    Trip::factory()->published()->create(['host_id' => $one->id]);

    Livewire::actingAs($one)->test(Payments::class)->set('tab', 'accounts')->assertSee('1 published trip is waiting on this');
});

it('shows a blank row as not filled in rather than as an error', function () {
    $host = payoutHost([['label' => '', 'name' => '', 'detail' => '', 'qr' => null]]);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'accounts')
        ->assertSee('Not filled in yet')
        ->assertDontSee('Still needed');
});

it('turns the state over as soon as the details are saved', function () {
    $host = payoutHost([]);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'accounts')
        ->assertSee('Required to go live')
        ->set('payment_methods', PAYOUT_READY)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Ready to receive payments')
        ->assertDontSee('Required to go live');

    expect($host->hostProfile->fresh()->payments_ready)->toBeTrue();
});

it('tells the host a save worked through the toast, where they are looking', function () {
    $host = payoutHost(PAYOUT_READY);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'accounts')
        ->call('save')
        ->assertDispatched('notify', 'Payment details saved.');
});

it('keeps the payout form off Your page, and points the rail at the Payments page', function () {
    $held = payoutHost([]);

    $html = Livewire::actingAs($held)->test(Profile::class)->html();

    expect($html)->not->toContain('id="getting-paid"')->not->toContain('dusk="payout-accounts"')
        ->and($html)->toContain('href="'.route('host.payments', ['tab' => 'accounts']).'"')
        ->and($html)->toContain('Required before your trips show');

    $ready = payoutHost(PAYOUT_READY);

    expect(Livewire::actingAs($ready)->test(Profile::class)->html())->toContain('Ready. Your trips can show.');
});

it('opens for a host and is out of reach of everyone else', function () {
    $this->actingAs(payoutHost([]))->get(route('host.payments'))->assertOk()->assertSee('Payments');

    $this->actingAs(User::factory()->create(['role' => 'joiner']))->get(route('host.payments'))->assertForbidden();
});

it('lists the parts of the page, each saying what finishing it adds to the completeness bar', function () {
    $host = payoutHost([]);

    // a bare host has no vibes, reasons or links: 15, 15 and 5 of the 100
    Livewire::actingAs($host)->test(Profile::class)
        ->assertSeeHtml(['dusk="part-top"', 'dusk="part-about"', 'dusk="part-vibes"', 'dusk="part-why"', 'dusk="part-links"'])
        ->assertSee('Adds 15 percent to your page.')
        ->assertSee('Adds 5 percent to your page.');
});

it('stores an e-wallet QR against its payment method', function () {
    Storage::fake('public');
    $host = payoutHost([]);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'accounts')
        ->set('payment_methods', [
            ['label' => 'GCash', 'detail' => '0917 000 0000', 'qr' => null],
            ['label' => 'Bank transfer', 'detail' => '•••• 4821', 'qr' => null],
        ])
        ->set('payment_qr.0', UploadedFile::fake()->image('gcash-qr.png'))
        ->call('save')
        ->assertHasNoErrors();

    $methods = $host->hostProfile->fresh()->payment_methods;

    expect($methods[0]['qr'])->not->toBeNull()
        // the QR belongs to the method it was uploaded against, not to all of them
        ->and($methods[1]['qr'] ?? null)->toBeNull();

    Storage::disk('public')->assertExists($methods[0]['qr']);
});

it('removes a QR without deleting the payment method', function () {
    Storage::fake('public');
    $host = payoutHost([]);

    $component = Livewire::actingAs($host)->test(Payments::class)->set('tab', 'accounts')
        ->set('payment_methods', [['label' => 'GCash', 'detail' => '0917 000 0000', 'qr' => null]])
        ->set('payment_qr.0', UploadedFile::fake()->image('qr.png'))
        ->call('save');

    $stored = $host->hostProfile->fresh()->payment_methods[0]['qr'];

    $component->call('removeQr', 0)->call('save');

    $methods = $host->hostProfile->fresh()->payment_methods;

    expect($methods)->toHaveCount(1)
        ->and($methods[0]['label'])->toBe('GCash')
        ->and($methods[0]['qr'])->toBeNull();

    Storage::disk('public')->assertMissing($stored);
});

it('drops payment methods left blank', function () {
    $host = payoutHost([]);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'accounts')
        ->set('payment_methods', [
            ['label' => 'GCash', 'detail' => '0917 000 0000'],
            ['label' => '', 'detail' => ''],
        ])
        ->call('save')
        ->assertHasNoErrors();

    expect($host->hostProfile->fresh()->payment_methods)->toHaveCount(1);
});
