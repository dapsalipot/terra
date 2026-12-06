<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * My trips is every trip in a list, and the open trip beside it with a card for each of its dates. From a laptop's width the two
 * sit side by side; below it they are two screens, the list and then the trip tapped, and the way back is a button on the trip
 * or the browser's own Back.
 */
class MyTripsLayoutFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    /** A host with two published trips, one sooner than the other. @return array{User, Trip, Trip} */
    private function hostWithTwoTrips(): array
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

        return [
            $host,
            $this->trip($host, 'Dawn climb', 'Mount Pulag', now()->addWeek()),
            $this->trip($host, 'Surf week', 'Cloud Nine', now()->addWeeks(3)),
        ];
    }

    private function trip(User $host, string $title, string $place, CarbonInterface $starts): Trip
    {
        $trip = Trip::factory()->published()->create([
            'host_id' => $host->id, 'title' => $title, 'place_id' => Place::factory()->create(['name' => $place]),
        ]);
        TripDeparture::factory()->for($trip)->create(['starts_at' => $starts]);

        return $trip;
    }

    public function test_a_laptop_shows_every_trip_in_the_list_and_opens_the_one_picked(): void
    {
        [$host, $sooner, $later] = $this->hostWithTwoTrips();

        $this->browse(function (Browser $browser) use ($host, $sooner, $later) {
            $browser->loginAs($host)
                ->resize(1440, 900)
                ->visit('/host/trips')
                // the soonest trip is open to begin with, and the other is in the list, with none of its dates drawn
                ->waitFor('@roster-'.$sooner->id)
                ->assertVisible('@open-solo-'.$later->id)
                ->assertMissing('@roster-'.$later->id)
                ->assertAttribute('@open-solo-'.$sooner->id, 'aria-current', 'true')
                ->click('@open-solo-'.$later->id)
                ->waitFor('@roster-'.$later->id)
                ->waitUntilMissing('@roster-'.$sooner->id)
                // the list stays put, and marks the trip that is open now rather than the one that was
                ->assertVisible('@open-solo-'.$sooner->id)
                ->assertAttribute('@open-solo-'.$later->id, 'aria-current', 'true')
                ->assertScript("document.querySelector('[dusk=\"open-solo-{$sooner->id}\"]').hasAttribute('aria-current')", false)
                // and the address names the trip, so a reload or a shared link lands on it
                ->waitUntil("location.search.includes('trip=solo-{$later->id}')");

            $browser->resize(1920, 1080);
        });
    }

    public function test_a_phone_goes_from_the_list_to_a_trip_and_the_button_goes_back_without_leaving_the_trip_in_the_history(): void
    {
        [$host, $sooner, $later] = $this->hostWithTwoTrips();

        $this->browse(function (Browser $browser) use ($host, $sooner, $later) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $sooner, $later) {
                $browser->loginAs($host)
                    // a page before the list, so Back has somewhere to go
                    ->visit('/host')
                    ->visit('/host/trips')
                    // the list is the first screen: every trip, and no dates yet
                    ->waitFor('@open-solo-'.$sooner->id)
                    ->assertVisible('@open-solo-'.$later->id)
                    ->assertMissing('@roster-'.$sooner->id)
                    ->assertMissing('@all-trips')
                    // tapping a trip opens it in place of the list, and the focus goes with it
                    ->click('@open-solo-'.$later->id)
                    ->waitFor('@roster-'.$later->id)
                    ->assertMissing('@open-solo-'.$sooner->id)
                    ->waitUntil("document.activeElement.id === 'offering-title-solo-{$later->id}'")
                    // the button on the trip is the way back, and the focus lands on the trip it came from
                    ->click('@all-trips')
                    ->waitFor('@open-solo-'.$later->id)
                    ->assertMissing('@roster-'.$later->id)
                    ->waitUntil("document.activeElement.id === 'rail-solo-{$later->id}'")
                    // it stepped back rather than added the list on top of the trip, so Back now leaves the page
                    ->back()
                    ->waitUntil("location.pathname === '/host'");
            });
        });
    }

    public function test_a_phones_back_button_goes_from_a_trip_to_the_list(): void
    {
        [$host, $sooner, $later] = $this->hostWithTwoTrips();

        $this->browse(function (Browser $browser) use ($host, $sooner, $later) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $sooner, $later) {
                $browser->loginAs($host)
                    ->visit('/host/trips')
                    ->waitFor('@open-solo-'.$sooner->id)
                    ->click('@open-solo-'.$sooner->id)
                    ->waitFor('@roster-'.$sooner->id)
                    ->waitUntil("location.search.includes('trip=solo-{$sooner->id}')")
                    ->back()
                    ->waitFor('@open-solo-'.$later->id)
                    ->assertMissing('@roster-'.$sooner->id)
                    ->assertQueryStringMissing('trip');
            });
        });
    }
}
