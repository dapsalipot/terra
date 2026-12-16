<?php

use App\Models\HostProfile;
use App\Models\HostVerification;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/** A waiting check for a fresh host, with its two photos on the private disk. */
function waitingCheck(array $attrs = []): HostVerification
{
    $check = HostVerification::factory()->create($attrs);
    Storage::disk('local')->put($check->id_path, 'id');
    Storage::disk('local')->put($check->selfie_path, 'selfie');

    return $check;
}

it("deletes a host's ID files with the account", function () {
    Storage::fake('local');
    $check = waitingCheck();

    $check->user->delete();

    Storage::disk('local')->assertMissing([$check->id_path, $check->selfie_path]);
    expect(HostVerification::count())->toBe(0);
});

/** A checked host with two payout accounts. */
function checkedProfile(): HostProfile
{
    $profile = User::factory()->host()->create()->hostProfile;
    $profile->forceFill([
        'payment_methods' => [
            ['label' => 'GCash', 'name' => 'Ana Cruz', 'detail' => '0917 000 0001', 'qr' => null, 'active' => true],
            ['label' => 'BPI', 'name' => 'Ana Cruz', 'detail' => '1234', 'qr' => null, 'active' => true],
        ],
    ])->save();
    $profile->forceFill(['verified_at' => now()])->save();

    return $profile->fresh();
}

it('loses the tick when money can go somewhere new', function (Closure $change) {
    $profile = checkedProfile();

    $profile->update(['payment_methods' => $change($profile->payment_methods)]);

    expect($profile->fresh()->isVerified())->toBeFalse();
})->with([
    'a new account' => [fn (array $m) => [...$m, ['label' => 'Maya', 'name' => 'Ana Cruz', 'detail' => '0918']]],
    'a new number' => [fn (array $m) => [array_merge($m[0], ['detail' => '0999']), $m[1]]],
    'a new name' => [fn (array $m) => [array_merge($m[0], ['name' => 'Ben Cruz']), $m[1]]],
    'a new method name' => [fn (array $m) => [array_merge($m[0], ['label' => 'Maya']), $m[1]]],
    'a new QR' => [fn (array $m) => [array_merge($m[0], ['qr' => 'qr/other.png']), $m[1]]],
]);

it('keeps the tick when nothing new can be paid', function (Closure $change) {
    $profile = checkedProfile();

    $profile->update(['payment_methods' => $change($profile->payment_methods)]);

    expect($profile->fresh()->isVerified())->toBeTrue();
})->with([
    'saved unchanged' => [fn (array $m) => $m],
    'reordered' => [fn (array $m) => array_reverse($m)],
    'switched off' => [fn (array $m) => [array_merge($m[0], ['active' => false]), $m[1]]],
    'one removed' => [fn (array $m) => [$m[0]]],
]);
