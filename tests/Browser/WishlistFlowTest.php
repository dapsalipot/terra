<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;

uses(DatabaseTruncation::class);

it('saves a place from a trip page and finds it on Your trips, on a phone', function () {
    $joiner = wishJoiner();
    $trip = wishTrip(trip: ['title' => 'Pulag Sunrise']);

    $this->browse(function (Browser $browser) use ($joiner, $trip) {
        $browser->loginAs($joiner)->resize(375, 812)->visit('/t/'.$trip->slug)
            ->waitFor('@save-wish')->click('@save-wish')->waitForText('On your wishlist');
        expect($browser->script("return document.querySelector('[dusk=save-wish]').getBoundingClientRect().height")[0])->toBeGreaterThanOrEqual(44);
        $browser->screenshot('wishlist-trip');

        // A date listed after the save. Neither has been seen in the list yet, so both count as new there.
        wishTrip(trip: ['title' => 'Pulag Traverse', 'place_id' => $trip->place_id]);

        $browser->visit('/my-trips')->waitFor('@my-wishlist')->assertSeeIn('@my-wishlist', '2 new')
            ->click('@my-wishlist')->waitFor('@wish-list')
            ->assertSeeIn('@wish-list', 'Pulag Sunrise')->assertSeeIn('@wish-list', 'Pulag Traverse')->assertPresent('@wish-new')
            ->screenshot('wishlist-list')
            ->click('@wish-emails')->waitFor("[dusk=wish-emails][aria-checked='false']");
        expect($browser->script('return document.documentElement.scrollWidth <= window.innerWidth')[0])->toBeTrue()
            ->and($joiner->fresh()->wantsWishlistEmails())->toBeFalse();

        // Below the calendar on a desktop too, and it loads only once scrolled to.
        $browser->resize(1280, 900)->visit('/my-trips')->click('@my-wishlist')->waitFor('@wish-list')->pause(300)->screenshot('wishlist-desktop');
    });
});
