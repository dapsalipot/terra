<?php

use App\Livewire\Host\IdCheck;
use App\Models\HostVerification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
});

/** The card with everything filled in, ready to send. */
function filledIdCheck(User $host)
{
    return Livewire::actingAs($host)->test(IdCheck::class)
        ->set('idType', 'passport')
        ->set('idPhoto', UploadedFile::fake()->image('id.jpg'))
        ->set('selfie', UploadedFile::fake()->image('me.jpg'))
        ->set('consent', true);
}

it('stores the photos privately and waits for review', function () {
    $host = User::factory()->host()->create();

    filledIdCheck($host)->call('send')->assertHasNoErrors()->assertSee('waiting for review');

    $check = HostVerification::sole();
    expect($check->status)->toBe('pending')->and($check->user_id)->toBe($host->id)->and($check->consented_at)->not->toBeNull();
    Storage::disk('local')->assertExists([$check->id_path, $check->selfie_path]);
    expect(Storage::disk('public')->allFiles('host-verifications'))->toBe([]);
});

it('needs an ID type, both photos and consent', function () {
    Livewire::actingAs(User::factory()->host()->create())->test(IdCheck::class)
        ->call('send')->assertHasErrors(['idType', 'idPhoto', 'selfie', 'consent']);

    expect(HostVerification::count())->toBe(0);
});

it('refuses a second send while one is waiting', function () {
    $host = User::factory()->host()->create();
    filledIdCheck($host)->call('send');

    filledIdCheck($host)->call('send')->assertStatus(403);

    expect(HostVerification::count())->toBe(1);
});

it('refuses a joiner', function () {
    Livewire::actingAs(User::factory()->create(['role' => 'joiner']))->test(IdCheck::class)->assertStatus(403);
});

it('needs a payout account first', function () {
    $host = User::factory()->host()->create();
    $host->hostProfile->update(['payment_methods' => []]);

    Livewire::actingAs($host)->test(IdCheck::class)->assertSee('Add a payout account first')->assertDontSeeHtml('wire:submit="send"')
        ->call('send')->assertStatus(403);
});

it('shows why one was not approved, and takes another', function () {
    $host = User::factory()->host()->create();
    HostVerification::factory()->create(['user_id' => $host->id, 'status' => 'rejected', 'reason' => 'The ID photo is blurred']);

    Livewire::actingAs($host)->test(IdCheck::class)->assertSee('The ID photo is blurred')->assertSeeHtml('wire:submit="send"');
});

it('asks again after the accounts change', function () {
    $host = User::factory()->host()->create();
    HostVerification::factory()->create(['user_id' => $host->id, 'status' => 'approved']);

    Livewire::actingAs($host)->test(IdCheck::class)->assertSee('Your accounts changed')->assertSeeHtml('wire:submit="send"');

    $host->hostProfile->forceFill(['verified_at' => now()])->save();

    Livewire::actingAs($host->fresh())->test(IdCheck::class)->assertSee('Your ID is checked')->assertDontSeeHtml('wire:submit="send"');
});
