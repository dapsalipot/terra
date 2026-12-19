<?php

use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;

uses(DatabaseTruncation::class);

it('opens a stamp to its bookings and closes it again, on a phone', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);
    $place = Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
    $trip = Trip::factory()->create(['title' => 'Pulag Sunrise Climb', 'place_id' => $place->id]);
    $departure = TripDeparture::factory()->create(['trip_id' => $trip->id, 'starts_at' => now()->subDays(7)]);
    Reservation::factory()->confirmed()->create(['trip_departure_id' => $departure->id, 'joiner_id' => $joiner->id]);

    $this->browse(function (Browser $browser) use ($joiner, $place) {
        $browser->loginAs($joiner)->resize(375, 812)->visit('/my-passport')
            ->waitFor("@passport-stamp-{$place->id}")->assertSeeIn('@passport-count', '1 stamp')
            ->assertMissing('@passport-panel');

        $height = $browser->script("return document.querySelector('[dusk=passport-stamp-{$place->id}]').getBoundingClientRect().height")[0];
        expect($height)->toBeGreaterThanOrEqual(44);
        $browser->screenshot('passport-phone');

        $browser->click("@passport-stamp-{$place->id}")->waitFor('@passport-panel')
            ->assertSeeIn('@passport-panel', 'Pulag Sunrise Climb')->assertSeeIn('@passport-panel', 'Open booking')
            ->screenshot('passport-phone-open')
            ->keys('@passport-close', '{escape}')->waitUntilMissing('@passport-panel');

        $browser->pause(200);
        expect($browser->script("return document.activeElement.getAttribute('dusk')")[0])->toBe("passport-stamp-{$place->id}")
            ->and($browser->script('return document.documentElement.scrollWidth <= window.innerWidth')[0])->toBeTrue();

        $browser->resize(1280, 900)->visit('/my-passport')->waitFor("@passport-stamp-{$place->id}")
            ->click("@passport-stamp-{$place->id}")->waitFor('@passport-panel')->screenshot('passport-desktop');
    });
});
