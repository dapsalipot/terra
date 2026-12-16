<?php

use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;

const HOST_CHECKED = 'ID checked by joinr.ph. The account names matched their ID.';
const HOST_UNCHECKED = "joinr.ph hasn't checked this host's ID. Only send money if you know and trust them.";

function payHost(bool $checked): User
{
    $host = User::factory()->host()->create(['handle' => 'pay-host-'.str()->random(6)]);

    if ($checked) {
        $host->hostProfile->forceFill(['verified_at' => now()])->save();
    }

    return $host;
}

it('says on the booking page whether the host was checked, and that joinr.ph holds no money', function (bool $checked) {
    $trip = Trip::factory()->published()->create(['host_id' => payHost($checked)->id]);
    $departure = TripDeparture::factory()->create(['trip_id' => $trip->id, 'capacity' => 10, 'starts_at' => now()->addWeeks(2)]);
    $booking = Reservation::factory()->create(['trip_departure_id' => $departure->id, 'status' => 'confirmed', 'confirmed_at' => now()]);

    $this->get(route('reservations.show', $booking->public_token))->assertOk()
        ->assertSeeText($checked ? HOST_CHECKED : HOST_UNCHECKED)
        ->assertDontSeeText($checked ? HOST_UNCHECKED : HOST_CHECKED)
        ->assertSeeText("joinr.ph doesn't hold or refund payments. Check the account name in your payment app before you send.");
})->with(['checked' => true, 'not checked' => false]);

it('says the same in short on the host page', function (bool $checked) {
    $this->get(route('hosts.show', [payHost($checked)->handle, 'tab' => 'about']))->assertOk()
        ->assertSeeText($checked ? HOST_CHECKED : HOST_UNCHECKED)
        ->assertDontSeeText($checked ? HOST_UNCHECKED : HOST_CHECKED)
        ->assertSeeText("joinr.ph doesn't hold payments.");
})->with(['checked' => true, 'not checked' => false]);
