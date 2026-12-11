<?php

use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Support\PassQr;
use Illuminate\Support\Str;

it('draws the pass code as a 720 pixel PNG', function () {
    $png = PassQr::png('TRA-EK78QWWWKRWU', '#2F6F7E');

    expect(getimagesizefromstring($png))->toMatchArray([0 => 720, 1 => 720, 'mime' => 'image/png']);
});

it('puts the host colour on the code, and falls back to moss for a colour it cannot read', function () {
    $ocean = PassQr::png('TRA-EK78QWWWKRWU', '#2F6F7E');

    expect(PassQr::png('TRA-EK78QWWWKRWU', 'not-a-colour'))->toBe(PassQr::png('TRA-EK78QWWWKRWU', '#5E6B44'))
        ->and($ocean)->not->toBe(PassQr::png('TRA-EK78QWWWKRWU', '#5E6B44'));
});

it('serves each host their own colour on the pass code', function () {
    $code = fn (string $accent) => (function () use ($accent) {
        $host = User::factory()->create(['role' => 'host']);
        HostProfile::factory()->for($host)->create(['accent' => $accent]);
        $trip = Trip::factory()->published()->create(['host_id' => $host->id]);
        $departure = TripDeparture::factory()->create(['trip_id' => $trip->id]);
        $reservation = Reservation::factory()->create(['trip_departure_id' => $departure->id, 'status' => 'confirmed']);
        $participant = ReservationParticipant::factory()->for($reservation)->create(['pass_code' => 'TRA-'.strtoupper(Str::random(12))]);

        return $this->get(route('passes.qr', ['participant' => $participant, 'token' => $reservation->public_token]))->assertOk()->getContent();
    })();

    expect($code('ocean'))->not->toBe($code('terra'));
});
