<?php

use App\Livewire\Admin\HostChecks;
use App\Mail\HostCheckMail;
use App\Models\HostVerification;
use App\Models\User;
use App\Support\PaymentDetails;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
});

function checkAdmin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

function fingerprintOf(HostVerification $check): string
{
    return PaymentDetails::fingerprint($check->user->hostProfile->fresh()->payment_methods);
}

it('lists waiting checks with every payout account', function () {
    $check = waitingCheck();
    $check->user->hostProfile->update(['payment_methods' => [
        ['label' => 'GCash', 'name' => 'Ana Cruz', 'detail' => '0917 000 0001'],
        ['label' => 'BPI', 'name' => 'Ana Cruz', 'detail' => '1234 5678', 'active' => false],
    ]]);

    $this->actingAs(checkAdmin())->get(route('admin.dashboard', ['tab' => 'verify']))->assertOk()
        ->assertSee($check->user->name)->assertSee('0917 000 0001')->assertSee('1234 5678')
        ->assertSee(route('admin.host-check.photo', [$check, 'id']), false);
});

it('approving sets the tick and emails the host', function () {
    $check = waitingCheck();
    $admin = checkAdmin();

    Livewire::actingAs($admin)->test(HostChecks::class)->call('approve', $check->id, fingerprintOf($check));

    expect($check->fresh())->status->toBe('approved')->reviewed_by->toBe($admin->id)
        ->and($check->user->hostProfile->fresh()->isVerified())->toBeTrue();
    Mail::assertSent(HostCheckMail::class, fn ($mail) => $mail->hasTo($check->user->email));
});

it('rejecting needs a reason, deletes the photos and emails it', function () {
    $check = waitingCheck();
    [$id, $selfie] = [$check->id_path, $check->selfie_path];
    $page = Livewire::actingAs(checkAdmin())->test(HostChecks::class)->call('reject', $check->id)->assertHasErrors("reason.{$check->id}");

    $page->set("reason.{$check->id}", 'The ID photo is blurred')->call('reject', $check->id)->assertHasNoErrors();

    expect($check->fresh())->status->toBe('rejected')->reason->toBe('The ID photo is blurred')->id_path->toBeNull();
    Storage::disk('local')->assertMissing([$id, $selfie]);
    Mail::assertSent(HostCheckMail::class, fn ($mail) => str_contains($mail->render(), 'The ID photo is blurred'));
});

it('refuses approval when the accounts changed since the page loaded', function () {
    $check = waitingCheck();
    $seen = fingerprintOf($check);
    $check->user->hostProfile->update(['payment_methods' => [['label' => 'Maya', 'name' => 'Someone Else', 'detail' => '0999']]]);

    Livewire::actingAs(checkAdmin())->test(HostChecks::class)->call('approve', $check->id, $seen)->assertHasErrors('check');

    expect($check->fresh()->status)->toBe('pending')->and($check->user->hostProfile->fresh()->isVerified())->toBeFalse();
});

it('cannot decide a check twice', function () {
    $check = waitingCheck(['status' => 'rejected']);

    Livewire::actingAs(checkAdmin())->test(HostChecks::class)->call('approve', $check->id, fingerprintOf($check))->assertHasErrors('check');

    expect($check->fresh()->status)->toBe('rejected');
});

it('only an admin can open a photo', function () {
    $check = waitingCheck();
    $url = route('admin.host-check.photo', [$check, 'selfie']);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($check->user)->get($url)->assertNotFound();   // the admin middleware hides the console
    $response = $this->actingAs(checkAdmin())->get($url)->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $this->get(str_replace('selfie', 'passwd', $url))->assertNotFound();
});
