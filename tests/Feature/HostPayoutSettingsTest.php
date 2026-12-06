<?php

use App\Livewire\Host\Profile;
use App\Models\HostProfile;
use App\Models\Trip;
use App\Models\User;
use Livewire\Livewire;

/*
 * "Getting paid" on Your page is where a host makes their trips visible: until one account carries a method, an account number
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

    Livewire::actingAs($host)->test(Profile::class)
        ->assertSeeHtml('dusk="payout-state"')
        ->assertSee('Required to go live')
        ->assertDontSee('Ready to receive payments')
        // the rail says it too, as a link to the part that fixes it
        ->assertSee('Required before your trips show')
        ->assertSeeHtml('href="#getting-paid"');
});

it('says what an account still lacks, and nothing about one that is ready', function () {
    $incomplete = payoutHost([['label' => 'GCash', 'name' => '', 'detail' => '', 'qr' => null]]);

    Livewire::actingAs($incomplete)->test(Profile::class)
        ->assertSee('Still needed: account number, account name')
        ->assertDontSee('Ready for joiners');

    $ready = payoutHost(PAYOUT_READY);

    Livewire::actingAs($ready)->test(Profile::class)
        ->assertSee('Ready to receive payments')
        ->assertSee('Ready for joiners')
        ->assertDontSee('Required to go live')
        ->assertDontSee('Still needed');
});

it('counts the published trips a missing account is holding back', function () {
    $host = payoutHost([]);
    Trip::factory()->published()->count(2)->create(['host_id' => $host->id]);

    Livewire::actingAs($host)->test(Profile::class)
        ->assertSee('2 published trips are waiting on this');

    $one = payoutHost([]);
    Trip::factory()->published()->create(['host_id' => $one->id]);

    Livewire::actingAs($one)->test(Profile::class)->assertSee('1 published trip is waiting on this');
});

it('shows a blank row as not filled in rather than as an error', function () {
    $host = payoutHost([['label' => '', 'name' => '', 'detail' => '', 'qr' => null]]);

    Livewire::actingAs($host)->test(Profile::class)
        ->assertSee('Not filled in yet')
        ->assertDontSee('Still needed');
});

it('turns the state over as soon as the details are saved', function () {
    $host = payoutHost([]);

    Livewire::actingAs($host)->test(Profile::class)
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

    Livewire::actingAs($host)->test(Profile::class)
        ->call('save')
        ->assertDispatched('notify', 'Profile saved.');
});

it('has a jump link for every part of the page, and marks the one that is holding trips back', function () {
    $held = payoutHost([]);

    $html = Livewire::actingAs($held)->test(Profile::class)->html();

    foreach (['identity', 'personality', 'look', 'links', 'getting-paid'] as $id) {
        expect($html)->toContain('href="#'.$id.'"')->toContain('id="'.$id.'"');
    }

    // a dot and its words, so it is not colour alone
    expect($html)->toContain('— required');

    $ready = payoutHost(PAYOUT_READY);

    expect(Livewire::actingAs($ready)->test(Profile::class)->html())->not->toContain('— required');
});

it('links each unfinished item on the completeness list to where it is filled in', function () {
    $host = payoutHost([]);

    Livewire::actingAs($host)->test(Profile::class)
        ->assertSeeHtml('href="#look"')
        ->assertSeeHtml('href="#identity"');
});
