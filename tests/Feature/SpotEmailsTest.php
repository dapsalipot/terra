<?php

use App\Mail\BookingMail;
use App\Models\TripMeetup;

/*
 * The booking emails that say when and where: "you're booked", "confirmed" and the day-before reminder.
 * Each lists the pickup points and a Directions link per spot. A mailable is rendered here, never sent.
 */

/** A live booking whose trip has one pinned pickup, unless $pin is false. */
function spotBooking(bool $pin = true)
{
    $booking = journeyBooking(['status' => 'confirmed', 'confirmed_at' => now()]);

    if ($pin) {
        TripMeetup::create([
            'trip_id' => $booking->departure->trip->id, 'kind' => 'pickup', 'position' => 0,
            'label' => 'Cubao & Aurora', 'time' => '22:00', 'lat' => 14.622, 'lng' => 121.053,
        ]);
    }

    return $booking;
}

it('lists the pickup point with a directions link in the booked, confirmed and day-before emails', function (string $kind) {
    $html = (new BookingMail(spotBooking(), $kind))->render();

    expect($html)
        ->toContain('Cubao &amp; Aurora')
        ->toContain('22:00')
        ->toContain('destination=14.622,121.053')
        ->toContain('Directions');
})->with(['booked', 'confirmed', 'pre_trip']);

it('never puts the Maps key in an email', function (string $kind) {
    config(['services.google.maps_key' => 'SECRETKEY']);

    expect((new BookingMail(spotBooking(), $kind))->render())->not->toContain('SECRETKEY');
})->with(['booked', 'confirmed', 'pre_trip']);

it('has no Directions link when the trip has no points', function (string $kind) {
    expect((new BookingMail(spotBooking(false), $kind))->render())->not->toContain('Directions');
})->with(['booked', 'confirmed', 'pre_trip']);
