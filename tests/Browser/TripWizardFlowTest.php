<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TripWizardFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_a_host_publishes_a_multi_destination_trip(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

        $pulag = Place::factory()->create(['name' => 'Mount Pulag', 'country' => 'Philippines']);
        Place::factory()->create(['name' => 'Sagada', 'country' => 'Philippines']);

        $this->browse(function (Browser $browser) use ($host, $pulag) {
            $browser->loginAs($host)
                ->visit('/host/trips/create')
                ->waitForText('New trip')
                ->waitFor('@destination-search')
                // options are <button>s, so click the dusk hook rather than clickLink()
                ->type('@destination-search', 'pulag')
                ->waitFor('@place-option-'.$pulag->id)
                ->click('@place-option-'.$pulag->id)
                ->waitForText('Mount Pulag')
                ->waitFor('@wizard-next')
                ->click('@wizard-next')
                // step 2 is the trip itself: title, story, photos
                ->waitForText('The trip')
                ->waitFor('@trip-title')
                ->type('@trip-title', 'Dusk Traverse')
                ->click('@wizard-next')
                ->waitForText('Everything a joiner gets')
                ->waitFor('@wizard-next')
                ->click('@wizard-next')
                ->waitForText('Logistics')
                ->waitFor('@dep-0-dates');

            $this->pickDates($browser, 'dep-0-dates', now()->addWeek()->format('Y-m-d'));

            // the price has a step of its own, after the dates
            $browser->click('@wizard-next')
                ->waitFor('@trip-price')
                ->type('@trip-price', '1500')
                // Continue is at the foot of a long step, and the next one has to open at its top, not wherever this was scrolled to.
                ->tap(fn (Browser $b) => $b->script('window.scrollTo(0, document.body.scrollHeight)'))
                ->click('@wizard-next')
                ->waitForText('Review & publish')
                ->waitUntil('window.scrollY === 0')
                ->waitFor('@wizard-publish')
                ->click('@wizard-publish')
                // The title is on the wizard's own review step too, so it cannot say the publish went
                // through. The publish button only goes when the trips list replaces the wizard.
                ->waitUntilMissing('@wizard-publish')
                ->waitForText('Dusk Traverse');
        });

        $this->assertDatabaseHas('trips', ['title' => 'Dusk Traverse', 'place_id' => $pulag->id]);
    }

    public function test_a_host_grades_the_trail_and_it_reaches_the_public_page(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        $pulag = Place::factory()->create(['name' => 'Mount Pulag', 'country' => 'Philippines', 'category' => 'hike']);

        $this->browse(function (Browser $browser) use ($host, $pulag) {
            $browser->loginAs($host)
                ->visit('/host/trips/create')
                ->waitForText('New trip')
                ->waitFor('@destination-search')
                ->type('@destination-search', 'pulag')
                ->waitFor('@place-option-'.$pulag->id)
                ->click('@place-option-'.$pulag->id)
                ->waitForText('Mount Pulag')
                // the trail sits inside the destination card, no disclosure to open
                ->waitForText('The trail')
                ->waitFor('@hike-masl-'.$pulag->id)
                ->type('@hike-masl-'.$pulag->id, '2922')
                ->type('@hike-distance_km-'.$pulag->id, '14.5')
                ->click('@hike-difficulty-5-'.$pulag->id)
                ->waitForText('Major climb')
                ->click('@hike-type-traverse-'.$pulag->id)
                // the feature tiles are always on screen now
                ->click('@hike-feature-monkey_trail-'.$pulag->id)
                ->click('@wizard-next')
                ->waitForText('The trip')
                ->waitFor('@trip-title')
                ->type('@trip-title', 'Graded Traverse')
                ->click('@wizard-next')
                ->waitForText('Everything a joiner gets')
                ->waitFor('@wizard-next')
                ->click('@wizard-next')
                ->waitForText('Logistics')
                ->waitFor('@dep-0-dates');

            $this->pickDates($browser, 'dep-0-dates', now()->addWeek()->format('Y-m-d'));

            $browser->click('@wizard-next')
                ->waitFor('@trip-price')
                ->type('@trip-price', '1500')
                ->click('@wizard-next')
                ->waitForText('Review & publish')
                ->waitFor('@wizard-publish')
                ->click('@wizard-publish')
                // The publish button only goes when the trips list replaces the wizard, with the new trip's link ready.
                ->waitUntilMissing('@wizard-publish')
                ->waitFor('@just-published');

            // The trail section only exists on the trip page, so that is where the host's link leads.
            $slug = Trip::where('title', 'Graded Traverse')->sole()->slug;

            $browser->visit('/t/'.$slug)
                ->waitForText('The trail')
                ->assertSee('Graded Traverse')
                ->assertSee('2,922 m')
                ->assertSee('Major climb')
                ->assertSee('Monkey trail');
        });

        $this->assertDatabaseHas('trip_hike_details', [
            'masl' => 2922, 'difficulty' => 5, 'trail_type' => 'traverse',
        ]);
    }
}
