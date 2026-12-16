<?php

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
